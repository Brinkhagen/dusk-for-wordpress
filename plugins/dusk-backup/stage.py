"""Manage an installer-owned stage from its private vault. POSIX only."""
import argparse
import hmac
import json
import os
from pathlib import Path
import shutil
import subprocess
from worker import locked,sign
from storage import require,digest
from cloud import private_file

def identity(vault):
    require(os.name=='posix' and vault.is_absolute() and vault.resolve()==vault and vault.is_dir()
            and vault.stat().st_mode & 0o077==0,'private vault required')
    key=vault/'auth.key'
    require(not key.is_symlink() and key.is_file() and key.stat().st_size==32,'vault identity required')
    return key.read_bytes()

def publish(vault,record):
    data=json.dumps(record,sort_keys=True)
    private_file(vault/'stage.owner',dict(data=data,mac=sign(identity(vault),'stage',data)))

def register(site,vault,url,database,baseline):
    require(not (vault/'stage.owner').exists(),'already managed')
    publish(vault,dict(root=str(site),vault=str(vault),url=url,database=database,baseline=baseline,
            config=digest(site/'wp-config.php'),inode=site.stat().st_ino,device=site.stat().st_dev,retired=False))

def manage(vault,operation,confirm,archive=None,sha=None):
    key=identity(vault)
    owner=vault/'stage.owner'
    require(not owner.is_symlink(),'invalid owner')
    data=json.loads(owner.read_bytes())
    require(hmac.compare_digest(data['mac'],sign(key,'stage',data['data'])),'stage ownership check failed')
    record=json.loads(data['data'])
    root=Path(record['root'])
    held=vault/'stage.paused'
    require(str(vault)==record['vault'] and root.is_absolute() and root.resolve()==root
        and not root.is_relative_to(vault) and not vault.is_relative_to(root)
        and not root.is_symlink() and not held.is_symlink(),'wrong installation')
    require(operation=='status' or confirm==record['url'],'confirm exact staging origin')
    if record['retired']:
        require(operation=='status','retired')
        print('retired',record['url'])
        return
    require(root.is_dir()!=held.is_dir(),'ambiguous location')
    site=root if root.is_dir() else held
    config=site/'wp-config.php'
    require(site.stat().st_ino==record['inode'] and site.stat().st_dev==record['device']
            and not config.is_symlink() and digest(config)==record['config'],'installation changed')
    if operation=='status':
        print('active' if site==root else 'paused',record['url'],record['baseline'])
        return
    require(not (vault/'restore.intent').exists() and not (vault/'queue').exists()
            and not any(vault.glob('remote-*.request')),'pending recovery or transfer')
    if operation=='refresh':
        require(site==root and archive and archive.is_absolute() and archive.resolve()==archive and
                archive.is_file() and digest(archive)==sha,'pin a trusted full archive')
        subprocess.run(['wp','--path='+str(root),'dusk-backup','stage','--archive='+str(archive),'--yes'],
                       env=dict(os.environ,DUSK_BACKUP_IMPORT_SHA256=sha),cwd=root,check=True)
        record['baseline']=sha
        publish(vault,record)
        return
    with locked(vault):
        if operation=='pause':
            require(site==root and not held.exists(),'already paused')
            root.rename(held)
        elif operation=='resume':
            require(site==held and not root.exists(),'site path occupied')
            held.rename(root)
        elif operation=='retire':
            require(site==held and shutil.rmtree.avoids_symlink_attacks,'pause first')
            require(not any(os.path.ismount(Path(parent)/name) for parent,dirs,_ in os.walk(held) for name in dirs),
                    'nested mount')
            shutil.rmtree(held)
            record['retired']=True
            publish(vault,record)
            print('Stage files retired. Keep the vault and decommission the separate database at the host.')
        else:
            raise ValueError('unknown operation')

if __name__=='__main__':
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('vault',type=Path)
    p.add_argument('operation',choices=['status','pause','resume','refresh','retire'])
    p.add_argument('--confirm-origin')
    p.add_argument('--archive',type=Path)
    p.add_argument('--sha256')
    args=p.parse_args()
    manage(args.vault,args.operation,args.confirm_origin,args.archive,args.sha256)
