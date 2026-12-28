"""Run one dashboard transfer under the same advisory lock as WordPress."""
from contextlib import contextmanager
import hashlib
import hmac
import json
import os
from pathlib import Path
import re
import secrets
import subprocess
import tempfile
import time

from storage import Remote, require


@contextmanager
def locked(directory):
    lock=directory/'lock'
    require(not lock.is_symlink(),'invalid lock file')
    with lock.open('a+b') as handle:
        if os.name=='nt':
            import msvcrt
            handle.seek(0)
            msvcrt.locking(handle.fileno(),msvcrt.LK_NBLCK,1)
        else:
            import fcntl
            fcntl.flock(handle,fcntl.LOCK_EX|fcntl.LOCK_NB)
        yield


def sign(key,purpose,data):
    return hmac.new(key,(purpose+':'+data).encode(),hashlib.sha256).hexdigest()


def read_signed(path,key,purpose):
    require(not path.is_symlink(),'invalid record')
    raw=json.loads(path.read_bytes())
    require(hmac.compare_digest(raw['mac'],sign(key,purpose,raw['data'])),'record authentication failed')
    return json.loads(raw['data'])


def write_status(path,key,record):
    data=json.dumps(record,separators=(',',':'))
    envelope=dict(data=data,mac=sign(key,'destination',data))
    with tempfile.NamedTemporaryFile(dir=path.parent,delete=False) as handle:
        handle.write(json.dumps(envelope).encode())
        handle.flush()
        os.fsync(handle.fileno())
    try:
        os.replace(handle.name,path)
    finally:
        Path(handle.name).unlink(missing_ok=True)


def run(vault,alias,remote,backend=None,identity=''):
    """A fixed host configuration determines the destination. Never take a URL from a job."""
    require(re.fullmatch('[a-z][a-z0-9_-]{0,47}',alias),'invalid destination name')
    require(re.fullmatch(r'[A-Za-z0-9][A-Za-z0-9_-]*:[A-Za-z0-9_/-]+',remote),'invalid remote')
    root=Path(vault).resolve(strict=True)
    require(os.name=='nt' or root.stat().st_mode & 0o077==0,'private vault required')
    with locked(root):
        require(not (root/'restore.intent').exists() and not (root/'queue').exists(),'local task in progress')
        keyfile=root/'auth.key'
        require(keyfile.is_file() and not keyfile.is_symlink() and keyfile.stat().st_size==32,'missing vault key')
        key=keyfile.read_bytes()
        binding=sign(key,'binding',remote+'|'+identity)
        status=root/('remote-'+alias+'.status')
        request=root/('remote-'+alias+'.request')
        state={'alias':alias,'binding':binding,'nonce':secrets.token_hex(16),'items':[],
               'result':'ready','action':'','id':''}
        if status.exists():
            state=read_signed(status,key,'destination')
            require(state['binding']==binding and state['alias']==alias,'use a new alias for this destination')
        job=None
        if request.exists():
            job=read_signed(request,key,'transfer')
            require(job['alias']==alias and job['nonce']==state['nonce'] and job['action'] in ('push','verify','fetch'),
                    'invalid or expired operation')
            state.update(action=job['action'],id=job['id'],result='running',time=int(time.time()))
            write_status(status,key,state)
        try:
            if job:
                require(abs(time.time()-job['time'])<86400,'expired operation')
                point=Remote(root,remote,job['id'],backend)
                if job['action']!='fetch' or not (point.catalog.exists() and point.package.exists()):
                    getattr(point,job['action'])()
                else:
                    # An interrupted worker may already have published both verified files.
                    meta=point.metadata(point.catalog)
                    from storage import digest
                    require(not point.package.is_symlink() and digest(point.package)==meta['sha256'],'local conflict')
                    point.verify()
                state['result']='done'
            names=set(backend.objects() if backend else subprocess.check_output(
                ['rclone','lsf','--files-only','--max-depth','1',remote],text=True).splitlines())
            state['items']=sorted([n[:-5] for n in names if re.fullmatch(r'[0-9]{14}-[a-f0-9]{12}\.json',n)
                                   and n[:-5]+'.zip' in names],reverse=True)
            if not job and state['result']=='offline':
                state['result']='ready'
        except Exception:
            state['result']='error' if job else 'offline'
            raise
        finally:
            if job:
                request.unlink()
            state.update(nonce=secrets.token_hex(16),time=int(time.time()))
            write_status(status,key,state)
