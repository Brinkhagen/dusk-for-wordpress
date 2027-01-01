"""Disposable TLS-only Azurite and Amazon S3 profile restore exercises. No cloud account."""
import base64
import json
import os
from pathlib import Path
import secrets
import socket
import subprocess
import sys
import tempfile
import time

root=Path(__file__).resolve().parents[1]
sys.path.insert(0,str(root))
import accounts
import configure
from storage import Remote,digest,valid_remote

for bad in ('aws:../x','aws:bucket/../x','aws:bucket..test/x','aws:bucket/test.ext','aws:bucket./x'):
    assert not valid_remote(bad)

def exercise(base,provider):
    vault=base/'vault'
    vault.mkdir(mode=0o700)
    profiles=base/'profiles'
    profiles.mkdir(mode=0o700)
    site=base/'site'
    site.mkdir()
    original=secrets.token_bytes(2*1024*1024)
    (site/'payload').write_bytes(original)
    env=dict(os.environ,DUSK_TEST_SECRET=secrets.token_hex(32))
    def php(action,ident=''):
        return json.loads(subprocess.check_output(['php','-r',r"""
require 'offline-files.php';
require 'src/class-vault.php';
$v=new Dusk\Backup\Vault($argv[1],$argv[2],null,getenv('DUSK_TEST_SECRET'));
echo json_encode($v->run($argv[3],['id'=>$argv[4],'mode'=>'files']));
""",str(site),str(vault),action,ident],cwd=root,env=env))
    item=php('create')
    ident=item['id']
    cert,key=base/'tls.crt',base/'tls.key'
    subprocess.run(['openssl','req','-x509','-newkey','rsa:2048','-nodes','-days','1',
        '-subj','/CN=localhost','-addext','subjectAltName=IP:127.0.0.1',
        '-keyout',str(key),'-out',str(cert)],check=True,stderr=subprocess.PIPE)
    with socket.socket() as sock:
        sock.bind(('127.0.0.1',0))
        port=str(sock.getsockname()[1])
    address='127.0.0.1:'+port
    secret=base64.b64encode(secrets.token_bytes(64)).decode()
    record=dict(provider=provider,alias=provider,namespace='restore',bucket='backups',key='testdusk',password=secret)
    if provider=='azure':
        os.environ.update(DUSK_AZURE_EMULATOR_PORT=port,DUSK_AZURE_CA_CERT=str(cert))
        server_env=dict(os.environ,AZURITE_ACCOUNTS='testdusk:'+secret)
        cmd=['node',os.environ['AZURITE_BLOB_JS'],'--location',str(base/'data'),'--blobHost','127.0.0.1',
            '--blobPort',port,'--cert',str(cert),'--key',str(key),'--silent','--skipApiVersionCheck','--disableTelemetry']
    else:
        os.environ.update(DUSK_S3_CA_CERT=str(cert))
        record['bucket']='dusk.backups'
        (base/'remote/dusk.backups').mkdir(parents=True)
        record.update(region='us-east-1',token='',virtual='0',endpoint='https://'+address)
        cmd=['rclone','serve','s3',str(base/'remote'),'--addr',address,'--auth-key','testdusk,'+secret,
            '--cert',str(cert),'--key',str(key)]
        server_env=dict(os.environ,RCLONE_CONFIG=str(base/'empty.conf'))
    server=subprocess.Popen(cmd,env=server_env,stdout=subprocess.DEVNULL,stderr=subprocess.PIPE,
        creationflags=getattr(subprocess,'CREATE_NO_WINDOW',0))
    try:
        for i in range(120):
            if server.poll() is not None:
                raise RuntimeError(server.stderr.read()[:400])
            with socket.socket() as probe:
                if probe.connect_ex(('127.0.0.1',int(port)))==0:
                    break
            time.sleep(.1)
        else:
            raise TimeoutError('no local service')
        target,client,_=configure.connect(profiles,record)
        if provider=='azure':
            client.run('mkdir','dusk:backups','--azureblob-no-check-container=false')
        _,invalid,_=configure.connect(profiles,dict(record,password=base64.b64encode(secrets.token_bytes(64)).decode()))
        try:
            invalid.run('lsf',invalid.base,'--retries','1','--low-level-retries','1','--log-level','EMERGENCY')
            raise AssertionError('unauthorized listing accepted')
        except subprocess.CalledProcessError:
            print(provider,'invalid credential denied')
        configure.save(profiles,record)
        accounts.supervise(profiles,provider,vault,'')
        remote=Remote(vault,target,ident,client)
        start=time.monotonic()
        remote.push()
        assert set(client.objects())=={ident+'.zip',ident+'.json'}
        try:
            remote.fetch()
            raise AssertionError('local overwrite')
        except ValueError:
            pass
        remote.catalog.unlink()
        remote.package.unlink()
        remote.fetch()
        assert digest(remote.package)==item['sha256']
        (site/'payload').write_bytes(b'mutated')
        php('restore',ident)
        assert (site/'payload').read_bytes()==original
        print(provider,'2 MiB encrypted transfer, readback, fetch and PHP restore passed',round(time.monotonic()-start,2),'s')
        broken=base/'mutated'
        data=bytearray(remote.package.read_bytes())
        data[len(data)//2]^=1
        broken.write_bytes(data)
        client.run('copyto','--ignore-times',str(broken),client.base+'/'+ident+'.zip')
        remote.package.unlink()
        remote.catalog.unlink()
        try:
            remote.fetch()
            raise AssertionError('tampered payload accepted')
        except ValueError as exc:
            assert 'digest' in str(exc)
        assert not remote.package.exists() and not remote.catalog.exists()
        print(provider,'same-length corruption denied, no partial local pair')
    finally:
        server.terminate()
        server.wait(timeout=15)

for provider in (sys.argv[1:] or ['azure','aws']):
    assert provider in ('azure','aws')
    with tempfile.TemporaryDirectory() as work:
        exercise(Path(work),provider)
