"""Isolated protocol tests against temporary loopback endpoints."""
from pathlib import Path
import json
import os
import secrets
import socket
import subprocess
import sys
import tempfile
import time

root = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(root))
from storage import Remote, replicate

with tempfile.TemporaryDirectory() as test:
    base = Path(test)
    os.environ['RCLONE_CONFIG'] = str(base / 'empty.conf')
    (base / 'empty.conf').touch()
    (base / 'site').mkdir()
    (base / 'vault').mkdir(mode=0o700)
    (base / 'site' / 'upload').write_bytes(secrets.token_bytes(1048576))
    result = subprocess.check_output(['php','-r',"""
require 'offline-files.php';
require 'src/class-vault.php';
$v=new Dusk\\Backup\\Vault($argv[1],$argv[2],null,bin2hex(random_bytes(24)));
echo json_encode($v->run('create',['mode'=>'files']));
""", str(base/'site'), str(base/'vault')],cwd=root)
    archive = json.loads(result)['id']
    for protocol in ['sftp','ftp','webdav','s3','ftps']:
        folder = base / protocol
        folder.mkdir()
        (folder / 'backups').mkdir()
        with socket.socket() as sock:
            sock.bind(('127.0.0.1',0))
            address='127.0.0.1:'+str(sock.getsockname()[1])
        secret = secrets.token_hex(24)
        options = ['--auth-key','tester,'+secret] if protocol=='s3' else ['--user','tester','--pass',secret]
        if protocol=='sftp':
            hostkey=base/'test_host'
            subprocess.run(['ssh-keygen','-q','-t','ed25519','-N','','-f',str(hostkey)],check=True)
            options.extend(['--key',str(hostkey)])
            known=base/'known_hosts'
            known.write_text('[127.0.0.1]:'+address.split(':')[1]+' '+hostkey.with_suffix('.pub').read_text())
            os.environ['RCLONE_CONFIG_TEST_KNOWN_HOSTS_FILE']=str(known)
        if protocol=='ftps':
            cert, key = base/'cert.pem',base/'priv.pem'
            subprocess.run(['openssl','req','-x509','-newkey','rsa:2048','-nodes','-days','1',
                            '-subj','/CN=localhost','-addext','subjectAltName=IP:127.0.0.1',
                            '-keyout',str(key),'-out',str(cert)],check=True,stderr=subprocess.PIPE)
            options.extend(['--cert',str(cert),'--key',str(key)])
        backend='ftp' if protocol=='ftps' else protocol
        server=subprocess.Popen(['rclone','serve',backend,str(folder),'--addr',address]+options,
                                creationflags=getattr(subprocess,'CREATE_NO_WINDOW',0))
        try:
            time.sleep(1)
            os.environ['RCLONE_CONFIG_TEST_TYPE']=backend
            if protocol=='ftps':
                os.environ.update(RCLONE_CONFIG_TEST_EXPLICIT_TLS='true',RCLONE_CA_CERT=str(cert))
            if protocol=='s3':
                os.environ.update(RCLONE_CONFIG_TEST_PROVIDER='Other',RCLONE_CONFIG_TEST_ENDPOINT='http://'+address,
                                  RCLONE_CONFIG_TEST_ACCESS_KEY_ID='tester',RCLONE_CONFIG_TEST_SECRET_ACCESS_KEY=secret)
            else:
                password=subprocess.check_output(['rclone','obscure',secret],text=True).strip()
                os.environ.update(RCLONE_CONFIG_TEST_HOST='127.0.0.1',RCLONE_CONFIG_TEST_PORT=address.split(':')[1])
                os.environ.update(RCLONE_CONFIG_TEST_URL='http://'+address,RCLONE_CONFIG_TEST_USER='tester',
                                  RCLONE_CONFIG_TEST_PASS=password,RCLONE_CONFIG_TEST_VENDOR='other')
            remote=Remote(base/'vault','test:backups',archive)
            remote.push()
            remote.package.unlink()
            remote.catalog.unlink()
            remote.fetch()
            if protocol=='s3':
                def schedule(profile=''):
                    raw=subprocess.check_output(['php','-r',r'''
require 'offline-files.php';
require 'src/class-vault.php';
$v=new Dusk\Backup\Vault($argv[1],$argv[2],null,bin2hex(random_bytes(24)));
echo json_encode($v->run('scheduled',['mode'=>'files','profile'=>$argv[3]]));
''',str(base/'site'),str(base/'vault'),profile],cwd=root)
                    return json.loads(raw)['id']
                separate=schedule('named')
                replicate(base/'vault','test:backups',profile='named')
                first=schedule()
                replicate(base/'vault','test:backups')
                time.sleep(1.05)
                second=schedule()
                try:
                    replicate(base/'vault','test:backups',1,'other:backups')
                    raise AssertionError('unconfirmed rotation')
                except ValueError:
                    pass
                replicate(base/'vault','test:backups',1,'test:backups')
                assert not (folder/'backups'/(first+'.zip')).exists()
                Remote(base/'vault','test:backups',second).verify()
                Remote(base/'vault','test:backups',separate).verify()
                remote.verify()
                print('S3 scheduled replication, rotation confirmation and manual preservation passed')
            remote.delete()
            assert remote.package.exists() and remote.catalog.exists()
            assert not (folder/'backups'/(archive+'.zip')).exists()
            print(protocol,'upload, authenticated readback, fetch and removal passed')
        finally:
            server.terminate()
            server.wait()
