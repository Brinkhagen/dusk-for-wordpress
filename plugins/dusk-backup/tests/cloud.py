"""Isolated API simulations. Requests are routed only to a disposable loopback HTTP server."""
from pathlib import Path
import http.client
from http.server import BaseHTTPRequestHandler,ThreadingHTTPServer
import json
import os
import re
import subprocess
import sys
from unittest.mock import patch
import tempfile
import threading
from urllib.parse import urlsplit, parse_qs

root=Path(__file__).resolve().parents[1]
sys.path.insert(0,str(root))
import cloud
import worker
from storage import Remote

cloud.CHUNK=1310720
os.environ['DUSK_CLIENT_ID']='fixture'
os.environ.pop('DUSK_CLIENT_SECRET',None)


class API(BaseHTTPRequestHandler):
    def log_message(self,*args):
        pass

    def reply(self,status=200,data=None,**headers):
        self.send_response(status)
        for key,value in headers.items():
            self.send_header(key,value)
        self.end_headers()
        if data is not None:
            self.wfile.write(data if isinstance(data,bytes) else json.dumps(data).encode())

    def route(self):
        target=self.headers['X-Fixture-URL']
        body=self.rfile.read(int(self.headers.get('Content-Length','0')))
        verb=self.command
        state=self.server
        objects=state.objects
        provider=state.provider
        if target==cloud.AUTH[provider][1]:
            grant=parse_qs(body.decode())
            assert grant['client_id']==['fixture']
            if grant['grant_type']==['authorization_code']:
                assert grant['code']==['approved'] and len(grant['code_verifier'][0])>=43
                return self.reply(data=dict(access_token='first',refresh_token='refresh',expires_in=3600))
            assert grant['refresh_token']==['refresh']
            return self.reply(data=dict(access_token='second',refresh_token='rotated',expires_in=3600))
        if target.startswith('https://signed.invalid/'):
            assert 'Authorization' not in self.headers
            if verb=='GET' and target.endswith('/upload'):
                return self.reply(data={'nextExpectedRanges':[str(len(state.partial))+'-']})
            if verb=='GET':
                return self.reply(data=objects[target.split('/')[-1]])
        else:
            if self.headers.get('Authorization')=='Bearer first':
                return self.reply(401)
            assert self.headers.get('Authorization')=='Bearer second'
        parsed=urlsplit(target)
        path=parsed.path
        if provider=='drive' and target.startswith(cloud.GOOGLE+'?'):
            params=parse_qs(parsed.query)
            assert params['spaces']==['appDataFolder']
            if 'pageToken' not in params:
                return self.reply(data={'files':[],'nextPageToken':'more'})
            return self.reply(data={'files':[dict(id=k,name=k) for k in objects]})
        if provider=='onedrive' and '/children' in path:
            if 'second' not in parsed.query:
                return self.reply(data={'value':[],'@odata.nextLink':cloud.GRAPH+'/special/approot/children?second'})
            return self.reply(data={'value':[dict(id=k,name=k,file={}) for k in objects]})
        if provider=='dropbox':
            if target==cloud.DROPBOX+'list_folder':
                return self.reply(data=dict(entries=[],cursor='more',has_more=True))
            if target==cloud.DROPBOX+'list_folder/continue':
                assert json.loads(body)['cursor']=='more'
                return self.reply(data=dict(entries=[{'name':k,'id':k,'.tag':'file'} for k in objects],has_more=False))
            if target==cloud.DROPBOX+'delete_v2':
                del objects[json.loads(body)['path'][1:]]
                return self.reply(data={})
            args=json.loads(self.headers['Dropbox-API-Arg'])
            if path.endswith('/download'):
                return self.reply(data=objects[args['path'][1:]])
            if path.endswith('/upload'):
                objects[args['path'][1:]]=body
                return self.reply(data={})
            if path.endswith('/start'):
                state.starts+=1
                state.partial=body
                return self.reply(data={'session_id':'fixture'})
            assert len(state.partial)==args['cursor']['offset']
            if state.fail:
                return self.reply(503)
            state.partial+=body
            if path.endswith('/finish'):
                objects[args['commit']['path'][1:]]=state.partial
            return self.reply(data={})
        if verb=='POST':
            state.partial=b''
            data=json.loads(body)
            name=data.get('name') or data['item']['name']
            if name.endswith('.zip'):
                state.starts+=1
            if provider=='drive':
                assert '/upload/drive/v3/files' in path and data['parents']==['appDataFolder']
                state.key=data['name']
                return self.reply(Location='https://www.googleapis.com/upload/session')
            assert path.endswith(':/createUploadSession') and data['item']['@microsoft.graph.conflictBehavior']=='fail'
            state.key=data['item']['name']
            return self.reply(data={'uploadUrl':'https://signed.invalid/upload'})
        if verb=='PUT' and not body:
            return self.reply(308,Range=f'bytes=0-{len(state.partial)-1}')
        if verb=='PUT':
            start,end,total=map(int,re.findall('[0-9]+',self.headers['Content-Range']))
            assert start==len(state.partial) and end-start+1==len(body)
            state.partial+=body
            if end+1==total:
                objects[state.key]=state.partial
                return self.reply(201,{'id':state.key})
            if state.fail:
                return self.reply(503)
            if provider=='drive':
                return self.reply(308,Range=f'bytes=0-{end}')
            return self.reply(202,{'nextExpectedRanges':[str(end+1)+'-']})
        if verb=='DELETE':
            del objects[path.split('/')[-1]]
            return self.reply(204)
        if provider=='onedrive':
            return self.reply(302,Location='https://signed.invalid/'+path.split('/')[-2])
        return self.reply(data=objects[path.split('/')[-1]])

    do_GET=do_POST=do_PUT=do_DELETE=route


def local(method,url,headers,body):
    conn=http.client.HTTPConnection('127.0.0.1',server.server_port,timeout=10)
    conn.request(method,'/',body=body,headers=dict(headers,**{'X-Fixture-URL':url}))
    return conn.getresponse()


def reject(work):
    try:
        work()
        raise AssertionError('unsafe operation accepted')
    except ValueError:
        pass


with tempfile.TemporaryDirectory() as temp, ThreadingHTTPServer(('127.0.0.1',0),API) as server:
    threading.Thread(target=server.serve_forever,daemon=True).start()
    base=Path(temp)
    vault=base/'private'
    site=base/'site'
    vault.mkdir(mode=0o700)
    site.mkdir()
    (site/'payload').write_bytes(os.urandom(2*cloud.CHUNK+89))
    result=subprocess.check_output(['php','-r',r"""
require 'offline-files.php';
require 'src/class-vault.php';
$v=new Dusk\Backup\Vault($argv[1],$argv[2],null,bin2hex(random_bytes(24)));
echo json_encode($v->run('scheduled',['mode'=>'files']));
""",str(site),str(vault)],cwd=root)
    ident=json.loads(result)['id']
    for provider in cloud.AUTH:
        server.objects={}
        server.provider=provider
        server.starts=0
        server.fail=False
        grant=cloud.Grant(provider,base/provider,local)
        url=grant.begin()
        denied=cloud.Grant(provider,base/'denied',local)
        denied.begin()
        reject(lambda:denied.complete('/callback?error=access_denied&state='+denied.state))
        assert not denied.path.exists()
        query=parse_qs(urlsplit(url).query)
        assert query['code_challenge_method']==['S256'] and query['redirect_uri']==[cloud.REDIRECT]
        reject(lambda:grant.complete('/callback?code=x&state=no'))
        class Captured:
            def __init__(self):
                self.event=threading.Event()
            def __call__(self,label,url,**kwargs):
                self.url=url
                self.event.set()
        output=Captured()
        with patch('builtins.print',output):
            auth=threading.Thread(target=grant.connect,daemon=True)
            auth.start()
            assert output.event.wait(5)
            state=parse_qs(urlsplit(output.url).query)['state'][0]
            callback='/callback?code=approved&state='+state
            conn=http.client.HTTPConnection('127.0.0.1',53687,timeout=10)
            conn.request('GET',callback)
            assert conn.getresponse().status==200
            conn.close()
            auth.join(10)
            assert not auth.is_alive() and grant.path.is_file()
        reject(lambda:grant.complete(callback))
        backend=cloud.Cloud(grant,'demo')
        target=provider+':demo'
        item=Remote(vault,target,ident,backend)
        server.fail=True
        reject(item.push)
        assert not server.objects
        server.fail=False
        assert server.starts==1 and len(server.partial)==cloud.CHUNK
        backend=cloud.Cloud(cloud.Grant(provider,base/provider,local),'demo')
        cloud.replicate(vault,target,1,target,backend=backend)
        assert server.starts==1 and not list(base.glob('.upload-*'))
        print(provider,'resumed failed upload without opening a second session')
        assert len(server.objects)==2
        assert cloud.Grant(provider,base/provider,local).record['refresh_token']=='rotated'
        item.push()
        reject(item.fetch)
        key='dusk-demo-'+ident+'.zip'
        saved=server.objects[key]
        server.objects[key]=b'bad'
        reject(item.verify)
        reject(item.push)
        reject(item.delete)
        server.objects[key]=saved
        item.package.unlink()
        item.catalog.unlink()
        item.fetch()
        assert item.package.read_bytes()==saved
        item.catalog.unlink()
        item.package.write_bytes(b'other')
        reject(item.fetch)
        assert not item.catalog.exists() and item.package.read_bytes()==b'other'
        item.package.write_bytes(saved)
        info=item.package.stat()
        item.fetch()
        assert item.catalog.exists() and item.package.stat().st_ino==info.st_ino
        item.delete()

        assert not server.objects
        generation=grant.record['generation']
        assert generation==cloud.Grant(provider,base/provider,local).record['generation']
        grant.exchange(grant_type='authorization_code',code='approved',redirect_uri=cloud.REDIRECT,code_verifier='a'*64)
        assert generation!=grant.record['generation']
        alias='archive'
        def dispatch(action,expected=True):
            result=subprocess.run(['php','-r',r'''
require 'offline-files.php';
require 'src/class-vault.php';
$v=new Dusk\Backup\Vault($argv[1],$argv[2]);
$v->dispatch('archive',$argv[3],$argv[4]);
''',str(site),str(vault),action,ident],cwd=root,capture_output=True)
            assert (result.returncode==0)==expected, result.stdout+result.stderr
        worker.run(vault,alias,target,backend)
        dispatch('delete',False)
        dispatch('push')
        dispatch('push',False)
        request=vault/'remote-archive.request'
        raw=request.read_bytes()
        request.write_bytes(raw.replace(b'push',b'pull'))
        reject(lambda:worker.run(vault,alias,target,backend))
        request.write_bytes(raw)
        worker.run(vault,alias,target,backend)
        request.write_bytes(raw)
        reject(lambda:worker.run(vault,alias,target,backend))
        request.unlink()
        dispatch('verify')
        worker.run(vault,alias,target,backend)
        dispatch('fetch',False)
        item.package.unlink()
        item.catalog.unlink()
        dispatch('fetch')
        worker.run(vault,alias,target,backend)
        assert item.package.read_bytes()==saved
        item.catalog.unlink()
        dispatch('fetch')
        worker.run(vault,alias,target,backend)
        assert item.catalog.exists() and item.package.read_bytes()==saved
        item.delete()
        import configure
        profile=dict(provider=provider,alias=provider,namespace='demo',client='fixture',secret='')
        grant.path.rename(base/(provider+'.grant'))
        with patch.object(configure,'Grant',lambda kind,path:cloud.Grant(kind,path,local)):
            configure.save(base,profile)
            reject(lambda:configure.save(base,profile))
            configure.dispatch(base,provider,vault)
        (vault/('remote-'+provider+'.status')).unlink()
        import accounts
        folder=base/('accounts-'+provider)
        folder.mkdir(mode=0o700)
        cloud.private_file(folder/(provider+'.json'),profile)
        def supervise():
            with patch.object(accounts,'Grant',lambda kind,path:cloud.Grant(kind,path,local)),patch.object(configure,'Grant',lambda kind,path:cloud.Grant(kind,path,local)):
                accounts.supervise(folder,provider,vault,'https://wp.example/wp-admin/admin.php?page=dusk-backup')
        key=(vault/'auth.key').read_bytes()
        def account(operation,**extra):
            status=worker.read_signed(vault/('account-'+provider+'.status'),key,'destination')
            import time
            data=json.dumps(dict(alias=provider,nonce=status['nonce'],time=int(time.time()),operation=operation,**extra))
            (vault/('account-'+provider+'.request')).write_text(json.dumps(dict(data=data,mac=worker.sign(key,'account',data))))
            supervise()
        supervise()
        url=worker.read_signed(vault/('account-'+provider+'.status'),key,'destination')['url']
        state=parse_qs(urlsplit(url).query)['state'][0]
        account('connect',state=state,code='approved')
        account('pause')
        assert not (vault/('remote-'+provider+'.status')).exists()
        account('enable')
        assert (vault/('remote-'+provider+'.status')).exists()
        account('disconnect')
        assert not (folder/(provider+'.grant')).exists()
        print(provider,'supervised consent, pause, enable and disconnect passed')
        print(provider,'private profile validation and dispatch passed')
        (vault/'remote-archive.status').unlink()
        print(provider,'PHP dispatch, tampered job, replay rejection and worker transfers passed')
        print(provider,'simulated OAuth rotation, paging, upload, readback, conflict, restore and delete passed')
    server.shutdown()
