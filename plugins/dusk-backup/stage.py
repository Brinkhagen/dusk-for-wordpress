"""Manage an installer-owned stage from its private vault. POSIX only."""
import argparse
import hmac
import json
import os
import secrets
import fcntl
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

def verify_db(site,record,action='check'):
    """Read live database identity through the installer's wp-config, even for a paused site."""
    script=r"""
    global $wpdb;
    $s=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    $mode=$s['operation'];
    $record=$s['owner'];
    if (!defined('DUSK_BACKUP_STAGE') || DUSK_BACKUP_STAGE!==true || wp_get_environment_type()!=='staging'
        || !DISABLE_WP_CRON || DUSK_BACKUP_DIR!==$record['vault'] || DUSK_BACKUP_PUBLIC_ROOT!==$record['root']
        || DB_NAME!==$record['database'] || $wpdb->get_var('SELECT DATABASE()')!==DB_NAME
        || is_multisite() || $wpdb->prefix!=='wp_' || get_option('home')!==$record['url']
        || get_option('dusk_backup_stage_source')!==$record['baseline']) {
        WP_CLI::error('Stage binding mismatch');
    }
    $tables=$wpdb->get_col('SHOW TABLES');
    sort($tables);
    if (!$tables || $wpdb->last_error) WP_CLI::error('Missing database');
    if ($mode==='register') {
        if (array_filter($tables,static fn($t)=>!preg_match('/^wp_[A-Za-z0-9_]+$/D',$t))) WP_CLI::error('Unexpected table');
        if (false===$wpdb->query('CREATE TABLE dusk_stage_identity (owner_id CHAR(64) PRIMARY KEY) ENGINE=InnoDB')
            || 1!==$wpdb->insert('dusk_stage_identity',['owner_id'=>$record['identity']])) WP_CLI::error('Registration failed');
        $tables[]='dusk_stage_identity';
        sort($tables);
    }
    if (!empty($record['identity']) && $wpdb->get_var('SELECT owner_id FROM dusk_stage_identity')!==$record['identity']) {
        WP_CLI::error('Stage owner changed');
    }
    if ($mode==='purge') {
        if (empty($record['identity']) || $tables!==$record['tables']) WP_CLI::error('Table inventory changed');
        foreach($tables as $t) {
            if ($t!=='dusk_stage_identity' && !preg_match('/^wp_[A-Za-z0-9_]+$/D',$t)) WP_CLI::error('Unexpected name');
        }
        if (false===$wpdb->query('DROP TABLE `'.implode('`,`',$tables).'`')) WP_CLI::error('Cleanup failed');
    }
    echo wp_json_encode($tables);
    """
    result=subprocess.run(['wp','--path='+str(site),'--skip-plugins','--skip-themes','eval',script],
        input=json.dumps(dict(owner=record,operation=action)),text=True,stdout=subprocess.PIPE,check=True,cwd=site)
    return json.loads(result.stdout)

def register(site,vault,url,database,baseline):
    require(not (vault/'stage.owner').exists(),'already managed')
    record=dict(root=str(site),vault=str(vault),url=url,database=database,baseline=baseline,
            config=digest(site/'wp-config.php'),inode=site.stat().st_ino,device=site.stat().st_dev,
            retired=False,identity=secrets.token_hex(32))
    record['tables']=verify_db(site,record,'register')
    publish(vault,record)

def manage(vault,operation,confirm,archive=None,sha=None,remove_tables=None):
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
    if remove_tables:
        require(operation=='retire' and remove_tables==record['database'] and record.get('identity'),'confirm managed database name')
    if not record.get('tables_removed'):
        verify_db(site,record)
    else:
        require(operation in ('status','retire'),'finish interrupted retirement')
    if operation=='status':
        print('active' if site==root else 'paused',record['url'],record['baseline'])
        return
    require(not (vault/'restore.intent').exists() and not (vault/'queue').exists()
            and not any(vault.glob('*.request')) and not any(vault.glob('transfer-*.part')),'pending recovery or transfer')
    if operation=='refresh':
        require(site==root and archive and archive.is_absolute() and archive.resolve()==archive and
                archive.is_file() and digest(archive)==sha,'pin a trusted full archive')
        subprocess.run(['wp','--path='+str(root),'dusk-backup','stage','--archive='+str(archive),'--yes'],
                       env=dict(os.environ,DUSK_BACKUP_IMPORT_SHA256=sha),cwd=root,check=True)
        record['baseline']=sha
        verify_db(root,record)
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
            if remove_tables and not record.get('tables_removed'):
                verify_db(held,record,'purge')
                record['tables_removed']=True
                publish(vault,record)
            shutil.rmtree(held)
            record['retired']=True
            publish(vault,record)
            print('Stage files retired. Vault retained. Managed tables removed:',bool(record.get('tables_removed')))
        else:
            raise ValueError('unknown operation')

if __name__=='__main__':
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('vault',type=Path)
    p.add_argument('operation',choices=['status','pause','resume','refresh','retire'])
    p.add_argument('--confirm-origin')
    p.add_argument('--archive',type=Path)
    p.add_argument('--sha256')
    p.add_argument('--remove-tables',metavar='EXACT_DATABASE_NAME')
    args=p.parse_args()
    identity(args.vault)
    guard=args.vault/'stage.lock'
    require(not guard.is_symlink(),'invalid stage lock')
    with guard.open('a+b') as handle:
        fcntl.flock(handle,fcntl.LOCK_EX|fcntl.LOCK_NB)
        manage(args.vault,args.operation,args.confirm_origin,args.archive,args.sha256,args.remove_tables)
