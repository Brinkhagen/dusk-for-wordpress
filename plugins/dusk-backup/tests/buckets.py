"""Run signed object requests against a private local TLS fixture for each provider preset."""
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
from objectstore import Bucket,PROVIDERS
from storage import Remote

with tempfile.TemporaryDirectory() as work:
    base=Path(work)
    cert,key=base/'tls.crt',base/'tls.key'
    subprocess.run(['openssl','req','-x509','-newkey','rsa:2048','-nodes','-days','1',
                    '-subj','/CN=localhost','-addext','subjectAltName=IP:127.0.0.1',
                    '-keyout',str(key),'-out',str(cert)],check=True,stderr=subprocess.PIPE)
    private=base/'vault'
    private.mkdir(mode=0o700)
    site=base/'site'
    site.mkdir()
    (site/'payload').write_bytes(secrets.token_bytes(128*1024))
    item=json.loads(subprocess.check_output(['php','-r',r"""
require 'offline-files.php';
require 'src/class-vault.php';
$v=new Dusk\Backup\Vault($argv[1],$argv[2],null,bin2hex(random_bytes(24)));
echo json_encode($v->run('create',['mode'=>'files']));
""",str(site),str(private)],cwd=root))
    with socket.socket() as sock:
        sock.bind(('127.0.0.1',0))
        address='127.0.0.1:'+str(sock.getsockname()[1])
    secret=secrets.token_hex(24)
    os.environ.update(RCLONE_CONFIG=str(base/'empty.conf'),DUSK_S3_ENDPOINT='https://'+address,DUSK_S3_CA_CERT=str(cert),
                      DUSK_S3_KEY='tester',DUSK_S3_SECRET=secret,DUSK_S3_REGION='us-east-1')
    for name in ['DUSK_S3_SESSION_TOKEN','DUSK_S3_VIRTUAL_HOST']:
        os.environ.pop(name,None)
    (base/'empty.conf').touch()
    (base/'remote/backups').mkdir(parents=True)
    server=subprocess.Popen(['rclone','serve','s3',str(base/'remote'),'--addr',address,
                             '--auth-key','tester,'+secret,'--cert',str(cert),'--key',str(key)],
                             stderr=subprocess.PIPE,creationflags=getattr(subprocess,'CREATE_NO_WINDOW',0))
    try:
        time.sleep(1)
        assert server.poll() is None, server.stderr.read()[:400]
        for provider in PROVIDERS:
            import configure
            configure.save(base,dict(provider=provider,alias=provider,namespace=provider,bucket='backups',
                endpoint='https://'+address,key='tester',password=secret,region='us-east-1',token='',virtual='0'))
            configure.dispatch(base,provider,private)
            backend=Bucket(provider,'backups',provider)
            remote=Remote(private,provider+':backups',item['id'],backend)
            remote.push()
            assert item['id']+'.zip' in backend.objects()
            remote.catalog.unlink()
            remote.package.unlink()
            remote.fetch()
            remote.delete()
            assert not backend.objects()
            print(provider,'TLS upload, authenticated readback, listing, fetch and removal passed',flush=True)
    finally:
        server.terminate()
        server.wait()
