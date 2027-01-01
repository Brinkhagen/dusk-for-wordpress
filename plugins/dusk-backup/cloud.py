"""DUSK operator client. Browser grants run on the operator's own computer."""
import argparse
import base64
import hashlib
import json
import os
from pathlib import Path
import re
import secrets
import tempfile
import time
from http.server import BaseHTTPRequestHandler, HTTPServer
from urllib.parse import parse_qs, urlencode, urlsplit, quote
from urllib.request import build_opener, HTTPRedirectHandler, Request
from urllib.error import HTTPError

from storage import Remote, replicate, require, digest

GRAPH = 'https://graph.microsoft.com/v1.0/me/drive'
GOOGLE = 'https://www.googleapis.com/drive/v3/files'
DROPBOX = 'https://api.dropboxapi.com/2/files/'
CONTENT = 'https://content.dropboxapi.com/2/files/'
MICROSOFT = 'https://login.microsoftonline.com/common/oauth2/v2.0/'
AUTH = {
    'drive': ('https://accounts.google.com/o/oauth2/v2/auth','https://oauth2.googleapis.com/token',
              'https://www.googleapis.com/auth/drive.appdata'),
    'dropbox': ('https://www.dropbox.com/oauth2/authorize','https://api.dropboxapi.com/oauth2/token',
                'files.metadata.read files.content.read files.content.write'),
    'onedrive': (MICROSOFT+'authorize',MICROSOFT+'token','offline_access Files.ReadWrite.AppFolder')
}
CHUNK = 10*1024*1024
REDIRECT = 'http://127.0.0.1:53687/callback'


class Direct(HTTPRedirectHandler):
    """Do not forward bearer tokens to redirects or upload hosts."""
    def redirect_request(self, *args):
        return None


def send(method, url, headers, body):
    require(urlsplit(url).scheme=='https','TLS required')
    req=Request(url,data=body,headers=headers,method=method)
    try:
        return build_opener(Direct()).open(req, timeout=90)
    except HTTPError as exc:
        return exc


def read(response):
    payload=response.read(8388609)
    require(len(payload)<=8388608,'oversized API response')
    return json.loads(payload) if payload else {}


def private_file(path, data):
    require(path.parent.is_dir() and not path.is_symlink(),'private credential directory required')
    require(os.name=='nt' or path.parent.stat().st_mode & 0o077==0,'credential directory must be private')
    with tempfile.NamedTemporaryFile(dir=path.parent,delete=False) as tmp:
        tmp.write(json.dumps(data).encode())
        tmp.flush()
        os.fsync(tmp.fileno())
    try:
        os.replace(tmp.name,path)
    finally:
        Path(tmp.name).unlink(missing_ok=True)


class Grant:
    """One local client and refresh token per destination."""
    def __init__(self, provider, path, transport=send):
        self.provider=provider
        self.path=path
        self.transport=transport
        self.client=os.environ['DUSK_CLIENT_ID']
        self.secret=os.getenv('DUSK_CLIENT_SECRET')
        require(self.client and not path.is_symlink() and path.parent.is_dir(),'missing client or grant directory')
        require(os.name=='nt' or path.parent.stat().st_mode & 0o077==0,'private directory required')
        self.record={}
        if path.exists():
            require(os.name=='nt' or path.stat().st_mode & 0o077==0,'private grant file required')
            self.record=json.loads(path.read_bytes())
            require((self.record['provider'],self.record['client_id'])==(provider,self.client),'wrong grant')

    def begin(self,redirect=REDIRECT):
        self.state=secrets.token_urlsafe(32)
        self.verifier=secrets.token_urlsafe(64)
        challenge=base64.urlsafe_b64encode(hashlib.sha256(self.verifier.encode()).digest()).decode().rstrip('=')
        auth,_,scope=AUTH[self.provider]
        query=dict(client_id=self.client,redirect_uri=redirect,response_type='code',scope=scope,
                   code_challenge_method='S256',code_challenge=challenge,state=self.state)
        if self.provider=='drive':
            query.update(access_type='offline',prompt='consent')
        if self.provider=='dropbox':
            query.update(token_access_type='offline')
        return auth+'?'+urlencode(query)

    def complete(self, path):
        parts=urlsplit(path)
        fields=parse_qs(parts.query)
        require(parts.path=='/callback' and self.state and len(fields.get('state',[]))==1 and
                secrets.compare_digest(fields['state'][0], self.state),'invalid OAuth state')
        self.state=None
        require('error' not in fields and len(fields.get('code',[]))==1,'authorization declined')
        self.exchange(grant_type='authorization_code',code=fields['code'][0],
                      code_verifier=self.verifier,redirect_uri=REDIRECT)

    def connect(self, launch=None):
        require(not self.path.exists(),'choose an unused private grant file')
        grant=self
        class Callback(BaseHTTPRequestHandler):
            def log_message(self,*args):
                pass
            def do_GET(self):
                if self.headers.get('Host')!='127.0.0.1:53687' or urlsplit(self.path).path!='/callback':
                    self.send_error(404)
                    return
                try:
                    grant.complete(self.path)
                except Exception:
                    self.send_error(400)
                    return
                self.send_response(200)
                self.send_header('Cache-Control','no-store')
                self.send_header('Content-Type','text/plain; charset=utf-8')
                self.end_headers()
                self.wfile.write(b'DUSK Backup. You may close this window.')
        with HTTPServer(('127.0.0.1',53687),Callback) as server:
            server.timeout=2
            end=time.monotonic()+300
            if launch:
                require(launch(self.begin()),'browser unavailable')
            else:
                print('Open this link on this computer:', self.begin(),flush=True)
            while self.state and time.monotonic()<end:
                server.handle_request()
        require(self.path.exists(),'connection failed or expired')

    def exchange(self,**params):
        params['client_id']=self.client
        if self.secret:
            params['client_secret']=self.secret
        with self.transport('POST',AUTH[self.provider][1],{'Content-Type':'application/x-www-form-urlencoded'},
                            urlencode(params).encode()) as response:
            require(response.status==200,'token exchange failed')
            payload=read(response)
        previous=self.record if params['grant_type']=='refresh_token' else {}
        refresh=payload.get('refresh_token') or previous.get('refresh_token')
        require(refresh and payload.get('access_token') and payload.get('token_type','bearer').lower()=='bearer',
                'incomplete grant')
        self.record=dict(client_id=self.client,provider=self.provider,refresh_token=refresh,
                         generation=previous.get('generation') or secrets.token_hex(16),
                         access=payload['access_token'],expires=time.time()+int(payload['expires_in']))
        private_file(self.path,self.record)

    def token(self,force=False):
        require(self.record,'connect the account first')
        if force or self.record['expires']<time.time()+90:
            self.exchange(grant_type='refresh_token',refresh_token=self.record['refresh_token'])
        return self.record['access']


class Cloud:
    """App-scoped object operations. Paths never contain user-entered URLs."""
    def __init__(self,grant,namespace):
        require(re.fullmatch('[a-z0-9_]{1,60}',namespace),'invalid namespace')
        self.prefix='dusk-'+namespace+'-'
        self.grant=grant
        self.kind=grant.provider

    def request(self,method,url,*,payload=None,body=None,headers=None,auth=True,
                accept=(200,201,204),binary=None):
        headers=dict(headers or {})
        if payload is not None:
            body=json.dumps(payload).encode()
            headers['Content-Type']='application/json'
        for attempt in range(3):
            if auth:
                headers['Authorization']='Bearer '+self.grant.token()
            with self.grant.transport(method,url,headers,body) as response:
                status=response.status
                if status==401 and auth and attempt==0:
                    self.grant.token(True)
                    continue
                if status==429 and attempt<2:
                    time.sleep(min(30,max(1,int(response.headers.get('Retry-After','2')))))
                    continue
                require(status in accept,'cloud request failed (HTTP %s)'%status)
                if binary and status==200:
                    path,limit=binary
                    with path.open('xb') as f:
                        while block:=response.read(1048576):
                            require(f.tell()+len(block)<=limit,'remote object too large')
                            f.write(block)
                    return {},response.headers,status
                return read(response) if status not in (302,308) else {},response.headers,status
        raise ValueError('cloud unavailable')

    def objects(self):
        cursor=None
        result={}
        seen=set()
        while True:
            if self.kind=='drive':
                params={'spaces':'appDataFolder','fields':'nextPageToken,files(id,name)',
                        'q':"trashed=false and name contains '"+self.prefix+"'"}
                if cursor:
                    params['pageToken']=cursor
                page,_,_=self.request('GET',GOOGLE+'?'+urlencode(params))
                records=page['files']
                cursor=page.get('nextPageToken')
            elif self.kind=='dropbox':
                page,_,_=self.request('POST',DROPBOX+('list_folder/continue' if cursor else 'list_folder'),
                                      payload={'cursor':cursor} if cursor else {'path':''})
                records=[row for row in page['entries'] if row['.tag']=='file']
                cursor=page['cursor'] if page['has_more'] else None
            else:
                page,_,_=self.request('GET',cursor or GRAPH+'/special/approot/children?$select=id,name,file')
                records=[row for row in page['value'] if 'file' in row]
                cursor=page.get('@odata.nextLink')
                if cursor:
                    require(cursor.startswith('https://graph.microsoft.com/v1.0/'),'untrusted page')
            for item in records:
                key=item['name']
                if key.startswith(self.prefix):
                    name=key[len(self.prefix):]
                    require(name not in result,'duplicate remote object')
                    result[name]=quote(item['id'],safe='')
            if not cursor:
                return result
            require(cursor not in seen,'repeated page')
            seen.add(cursor)

    def drop(self,operation,args,body,**kwargs):
        return self.request('POST',CONTENT+operation,headers={'Dropbox-API-Arg':json.dumps(args),
                            'Content-Type':'application/octet-stream'},body=body,**kwargs)

    def put(self,name,path):
        size=path.stat().st_size
        require(size>0,'empty object')
        key=self.prefix+name
        require(self.grant.record,'connect the account first')
        if 'generation' not in self.grant.record:
            self.grant.record['generation']=secrets.token_hex(16)
            private_file(self.grant.path,self.grant.record)
        binding=[self.grant.provider,self.grant.path.name,self.grant.record['generation'],key]
        identity=hashlib.sha256(json.dumps(binding).encode()).hexdigest()
        checkpoint=self.grant.path.parent/('.upload-'+identity)
        require(not checkpoint.is_symlink(),'invalid checkpoint')
        if name in self.objects():
            with tempfile.TemporaryDirectory(dir=path.parent) as temp:
                other=Path(temp)/'existing'
                self.get(name,other,size)
                require(digest(other)==digest(path),'immutable remote conflict')
            checkpoint.unlink(missing_ok=True)
            return
        source=digest(path)
        pending=json.loads(checkpoint.read_bytes()) if checkpoint.exists() else None
        if pending:
            require(pending['source']==source and pending['size']==size,'source changed since checkpoint')
            if time.time()-pending['time']>3600:
                pending=None
        def remember(session,offset):
            private_file(checkpoint,dict(session=session,offset=offset,source=source,size=size,time=time.time()))
        if self.kind=='dropbox':
            commit={'path':'/'+key,'mode':'add','autorename':False,'strict_conflict':True}
            with path.open('rb') as f:
                if size<=CHUNK:
                    self.drop('upload',commit,f.read())
                    return
                if pending:
                    session=pending['session']
                    require(0<pending['offset']<size,'bad checkpoint')
                    f.seek(pending['offset'])
                else:
                    data,_,_=self.drop('upload_session/start',{'close':False},f.read(CHUNK))
                    session=data['session_id']
                    remember(session,f.tell())
                while f.tell()<size:
                    cursor={'session_id':session,'offset':f.tell()}
                    block=f.read(CHUNK)
                    require(block,'source changed')
                    if f.tell()==size:
                        self.drop('upload_session/finish',{'cursor':cursor,'commit':commit},block)
                    else:
                        self.drop('upload_session/append_v2',{'cursor':cursor},block)
                        remember(session,f.tell())
            checkpoint.unlink(missing_ok=True)
            return
        google=self.kind=='drive'
        resume=0
        if pending:
            session=pending['session']
            require(session.startswith('https://www.googleapis.com/' if google else 'https://'),'invalid upload session')
            if google:
                _,headers,status=self.request('PUT',session,body=b'',headers={'Content-Range':f'bytes */{size}'},accept=(308,404,410))
                if status==308:
                    match=re.fullmatch(r'bytes=0-([0-9]+)',headers.get('Range',''))
                    resume=int(match[1])+1 if match else 0
            else:
                result,_,status=self.request('GET',session,auth=False,accept=(200,404,410))
                if status==200:
                    resume=int(result['nextExpectedRanges'][0].split('-')[0])
            if status in (404,410):
                pending=None
            require(0<=resume<size,'invalid resume offset')
        if not pending and google:
            _,headers,_=self.request('POST',GOOGLE.replace('/drive/','/upload/drive/')+'?uploadType=resumable',
                                    payload={'name':key,'parents':['appDataFolder']},
                                    headers={'X-Upload-Content-Length':str(size)})
            session=headers['Location']
            require(session.startswith('https://www.googleapis.com/'),'untrusted upload URL')
        elif not pending:
            data,_,_=self.request('POST',GRAPH+'/special/approot:/'+key+':/createUploadSession',
                                  payload={'item':{'@microsoft.graph.conflictBehavior':'fail','name':key}})
            session=data['uploadUrl']
            require(session.startswith('https://'),'untrusted upload URL')
        remember(session,resume)
        with path.open('rb') as f:
            f.seek(resume)
            while f.tell()<size:
                offset=f.tell()
                block=f.read(CHUNK)
                require(block,'source changed')
                last=f.tell()==size
                result,headers,_=self.request('PUT',session,auth=google,body=block,
                    headers={'Content-Type':'application/octet-stream',
                             'Content-Range':f'bytes {offset}-{f.tell()-1}/{size}'},
                    accept=(200,201) if last else ((308,) if google else (202,)))
                if not last:
                    if google:
                        require(headers['Range']==f'bytes=0-{f.tell()-1}','upload offset mismatch')
                    else:
                        require(result['nextExpectedRanges'][0].split('-')[0]==str(f.tell()),'upload offset mismatch')

        checkpoint.unlink(missing_ok=True)

    def get(self,name,path,limit):
        ident=self.objects()[name]
        if self.kind=='drive':
            self.request('GET',GOOGLE+'/'+ident+'?alt=media',binary=(path,limit))
        elif self.kind=='dropbox':
            self.request('POST',CONTENT+'download',headers={'Dropbox-API-Arg':json.dumps({'path':'/'+self.prefix+name})},
                         binary=(path,limit))
        else:
            _,headers,status=self.request('GET',GRAPH+'/items/'+ident+'/content',accept=(200,302),binary=(path,limit))
            if status==302:
                url=headers['Location']
                require(url.startswith('https://'),'untrusted download URL')
                self.request('GET',url,auth=False,binary=(path,limit),accept=(200,))

    def remove(self,name):
        ident=self.objects()[name]
        if self.kind=='dropbox':
            self.request('POST',DROPBOX+'delete_v2',payload={'path':'/'+self.prefix+name})
        else:
            self.request('DELETE',(GOOGLE+'/' if self.kind=='drive' else GRAPH+'/items/')+ident)


def main():
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument('provider',choices=AUTH)
    parser.add_argument('action',choices=['connect','list','push','verify','fetch','delete','replicate','dispatch','forget'])
    parser.add_argument('grant',type=Path)
    parser.add_argument('--vault',type=Path)
    parser.add_argument('--namespace')
    parser.add_argument('--archive')
    parser.add_argument('--confirm')
    parser.add_argument('--worker',metavar='ALIAS')
    parser.add_argument('--profile',default='')
    parser.add_argument('--keep',type=int,default=0)
    args=parser.parse_args()
    require(args.grant.is_absolute() and args.grant==args.grant.resolve(),'use a private absolute grant path')
    grant=Grant(args.provider,args.grant)
    if args.action=='connect':
        grant.connect()
        return
    if args.action=='forget':
        require(args.confirm==args.provider and grant.record,'confirm provider to forget local grant')
        args.grant.unlink()
        return
    require(args.namespace,'specify a dedicated namespace')
    backend=Cloud(grant,args.namespace)
    if args.action=='list':
        for name in sorted(backend.objects()):
            if re.fullmatch(r'[0-9]{14}-[a-f0-9]{12}\.json',name):
                print(name[:-5])
        return
    require(args.vault and not args.grant.is_relative_to(args.vault.resolve()),'keep grants outside the vault')
    remote=args.provider+':'+args.namespace
    if args.action=='dispatch':
        require(args.worker,'worker alias required')
        from worker import run
        run(args.vault,args.worker,remote,backend,str(args.grant))
        return
    if args.action=='replicate':
        require(not args.archive,'replication selects the newest scheduled archive')
        replicate(args.vault,remote,args.keep,args.confirm,args.profile,backend)
    else:
        require(args.archive and not args.keep,'specify an archive')
        if args.action=='delete':
            require(args.confirm==args.archive,'confirm the archive ID before deletion')
        item=Remote(args.vault,remote,args.archive,backend)
        getattr(item,args.action)()
    print('DUSK Backup',args.action,'complete')


if __name__=='__main__':
    try:
        main()
    except (OSError,ValueError,TypeError,KeyError,IndexError) as error:
        # Never log bearer URLs, response bodies, authorization codes or credentials.
        message=str(error) if type(error) is ValueError and re.fullmatch('[a-zA-Z0-9 ()-]+',str(error)) else 'Check provider, credentials, permissions and connectivity.'
        raise SystemExit('DUSK Backup: '+message) from None
