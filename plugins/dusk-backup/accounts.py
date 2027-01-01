"""Host-bound profile supervisor. No arbitrary endpoint or filesystem path from WordPress."""
import argparse
import json
import os
from pathlib import Path
import re
import secrets
import time
from urllib.parse import urlsplit
from cloud import Grant, AUTH, private_file
from configure import check, dispatch
from worker import locked, read_signed, write_status
from storage import require

def supervise(folder,alias,vault,redirect):
    check(folder)
    check(vault)
    require(not folder.is_relative_to(vault) and not vault.is_relative_to(folder),'separate locations required')
    require(re.fullmatch('[a-z][a-z0-9_-]{0,47}',alias),'invalid name')
    profile=folder/(alias+'.json')
    statefile=folder/(alias+'.state')
    grantfile=folder/(alias+'.grant')
    require(profile.is_file() and not any(p.is_symlink() for p in (profile,statefile,grantfile)),'private profile required')
    record=json.loads(profile.read_bytes())
    require(record['alias']==alias and (os.name=='nt' or profile.stat().st_mode & 0o077==0),'private alias required')
    provider=record['provider']
    oauth=provider in AUTH
    if oauth:
        uri=urlsplit(redirect)
        require(uri.scheme=='https' and uri.hostname and not uri.username and not uri.fragment and
                uri.query=='page=dusk-backup' and uri.path.endswith('/admin.php'),'register the exact HTTPS dashboard URL')
        os.environ.update(DUSK_CLIENT_ID=record['client'],DUSK_CLIENT_SECRET=record.get('secret',''))
        grant=Grant(provider,grantfile)
    identity=[provider,alias,record['namespace'],redirect,record.get('client'),record.get('endpoint'),record.get('bucket')]
    if provider=='azure':
        identity.append(record['key'])
    status=vault/('account-'+alias+'.status')
    request=vault/('account-'+alias+'.request')
    transfer=vault/('remote-'+alias+'.request')
    remote=vault/('remote-'+alias+'.status')
    with locked(vault):
        keyfile=vault/'auth.key'
        require(keyfile.is_file() and not keyfile.is_symlink() and keyfile.stat().st_size==32,'vault identity required')
        key=keyfile.read_bytes()
        state=json.loads(statefile.read_bytes()) if statefile.exists() else dict(identity=identity,
            mode='active' if not oauth or grant.record else 'detached',nonce=secrets.token_hex(16))
        require(identity==state['identity'],'new alias required')
        now=int(time.time())
        error=False
        if request.exists():
            job=read_signed(request,key,'account')
            require(job['alias']==alias and job['nonce']==state['nonce'],'invalid account request')
            require(not transfer.exists(),'finish outstanding transfer first')
            action=job['operation']
            try:
                require(abs(now-job['time'])<600,'expired request')
                if action=='pause' and state['mode']=='active':
                    state['mode']='paused'
                elif action=='enable' and state['mode']=='paused':
                    state['mode']='active'
                elif action=='disconnect' and oauth:
                    grantfile.unlink(missing_ok=True)
                    state['mode']='detached'
                elif action=='connect' and oauth and state['mode']=='detached':
                    require(now-state['issued']<600 and secrets.compare_digest(job['state'],state['state']),'expired authorization')
                    grant.exchange(grant_type='authorization_code',code=job['code'],code_verifier=state['verifier'],redirect_uri=redirect)
                    state['mode']='active'
                else:
                    raise ValueError('unsupported request')
            except Exception:
                error=True
            state.pop('url',None)
            state['nonce']=secrets.token_hex(16)
            request.unlink()
        if state['mode']!='active':
            require(not transfer.exists(),'outstanding transfer')
            remote.unlink(missing_ok=True)
        if state['mode']=='detached' and ('url' not in state or now-state['issued']>=600):
            state.update(url=grant.begin(redirect),state=grant.state,verifier=grant.verifier,issued=now)
        private_file(statefile,state)
        public=dict(alias=alias,provider=provider,mode=state['mode'],nonce=state['nonce'],
                    url=state.get('url',''),error=error,oauth=oauth)
        write_status(status,key,public)
    if state['mode']=='active':
        dispatch(folder,alias,vault)
    require(not error,'account update failed')

if __name__=='__main__':
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument('folder',type=Path)
    parser.add_argument('alias')
    parser.add_argument('vault',type=Path)
    parser.add_argument('--redirect',default='')
    args=parser.parse_args()
    try:
        supervise(args.folder,args.alias,args.vault,args.redirect)
    except Exception:
        raise SystemExit('DUSK Backup · Check account settings, worker permissions and pending transfers.') from None
