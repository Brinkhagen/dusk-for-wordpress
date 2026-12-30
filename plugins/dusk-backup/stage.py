"""Manage an installer-owned stage from its private vault. POSIX only."""
import argparse
import hmac
import json
import os
import secrets
import re
import fcntl
from pathlib import Path
from zipfile import ZipFile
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
        || (get_option('dusk_backup_stage_source')!==$record['baseline'] &&
            !($mode==='refresh' && !empty($record['identity']) && !empty($record['refresh']) &&
              in_array(get_option('dusk_backup_stage_source'),[false,$record['refresh']],true)))) {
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

def register(site,vault,url,database,baseline,origin):
    require(not (vault/'stage.owner').exists(),'already managed')
    record=dict(root=str(site),vault=str(vault),url=url,database=database,baseline=baseline,
            config=digest(site/'wp-config.php'),inode=site.stat().st_ino,device=site.stat().st_dev,
            source={name:origin[name] for name in ('home','site','prefix')},
            retired=False,identity=secrets.token_hex(32))
    record['tables']=verify_db(site,record,'register')
    publish(vault,record)

def finish_retirement(vault,held,record):
    require(shutil.rmtree.avoids_symlink_attacks and not held.is_symlink(),'unsafe removal')
    if held.exists():
        require(held.is_dir() and held.stat().st_ino==record['inode'] and held.stat().st_dev==record['device'],
                'installation changed')
        require(not any(os.path.ismount(Path(parent)/name) for parent,dirs,_ in os.walk(held) for name in dirs),
                'nested mount')
        shutil.rmtree(held)
    record.pop('retiring')
    record['retired']=True
    publish(vault,record)
    print('Stage files retired. Vault retained. Managed tables removed:',bool(record.get('tables_removed')))

def nginx(record,options):
    """Emit a reviewable TLS-only vhost, never change the running server."""
    root=Path(record['root'])
    host=record['url'].removeprefix('https://')
    require(record['url']=='https://'+host and re.fullmatch(r'[A-Za-z0-9][A-Za-z0-9.-]*',host),'invalid host')
    cert,key,auth,socket=options
    for path in (root,cert,key,auth,socket):
        require(path and path.is_absolute() and path.resolve()==path and
                re.fullmatch(r'/[A-Za-z0-9_./-]+',str(path)),'absolute paths without links required')
    for path in (cert,key,auth):
        require(path.is_file() and path.stat().st_size>0 and not path.is_relative_to(root)
                and not path.is_relative_to(record['vault']),'separate host files required')
    require(not socket.is_relative_to(root) and not socket.is_relative_to(record['vault'])
            and not key.stat().st_mode & 0o007 and not auth.stat().st_mode & 0o007,'check host permissions')
    print(fr"""server {{
    listen 443 ssl;
    server_name {host};
    ssl_certificate {cert};
    ssl_certificate_key {key};
    ssl_protocols TLSv1.2 TLSv1.3;
    root {root};
    index index.php;
    access_log off;
    disable_symlinks on;
    auth_basic "Private stage";
    auth_basic_user_file {auth};
    add_header X-Robots-Tag "noindex, nofollow" always;
    add_header Cache-Control "private, no-store" always;
    add_header X-Content-Type-Options nosniff always;
    if ($host != {host}) {{ return 404; }}
    location ~* (?:/\.|/wp-config\.php|/wp-content/uploads/.*\.php|\.(?:sql|bak|log|ini|zip|phar|phtml)(?:$|/)) {{ return 404; }}
    location / {{ try_files $uri $uri/ /index.php?$args; }}
    location ~ \.php$ {{
        try_files $uri =404;
        include /etc/nginx/fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_param REMOTE_USER $remote_user;
        fastcgi_param HTTPS on;
        fastcgi_param HTTP_AUTHORIZATION "";
        fastcgi_param HTTP_PROXY "";
        fastcgi_pass unix:{socket};
    }}
    location ~* \.php {{ return 404; }}
    location ~* \.(?:css|js|json|html|png|jpe?g|gif|webp|svg|woff2?)$ {{ try_files $uri =404; }}
}}""")

def manage(vault,operation,confirm,archive=None,sha=None,remove_tables=None,host_files=None):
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
    if record.get('retiring'):
        require(operation in ('status','retire') and not root.exists(),'finish interrupted retirement first')
        if operation=='status':
            print('retiring',record['url'])
            return
        require(remove_tables==record['retiring']['tables'],'repeat original cleanup confirmation')
        with locked(vault):
            finish_retirement(vault,held,record)
        return
    require(root.is_dir()!=held.is_dir(),'ambiguous location')
    site=root if root.is_dir() else held
    config=site/'wp-config.php'
    require(site.stat().st_ino==record['inode'] and site.stat().st_dev==record['device']
            and not config.is_symlink() and digest(config)==record['config'],'installation changed')
    if remove_tables:
        require(operation=='retire' and remove_tables==record['database'] and record.get('identity'),'confirm managed database name')
    pending=record.get('refresh')
    if pending:
        require(operation in ('refresh','status') and site==root,'finish interrupted refresh')
        if operation=='status':
            print('refresh pending',record['url'],pending)
            return
        require(sha==pending,'repeat the original archive pin')
        verify_db(site,record,'refresh')
    elif not record.get('tables_removed'):
        verify_db(site,record)
    else:
        require(operation in ('status','retire'),'finish interrupted retirement')
    if operation=='nginx':
        require(site==root and host_files and record.get('identity'),'managed active stage required')
        nginx(record,host_files)
        return
    if operation=='status':
        print('active' if site==root else 'paused',record['url'],record['baseline'])
        return
    require(not (vault/'queue').exists() and not any(vault.glob('*.request')) and
            (pending or not (vault/'restore.intent').exists()) and
            all(pending and f'transfer-1-{pending}-' in p.name for p in vault.glob('transfer-*.part')),'pending recovery or transfer')
    if operation=='refresh':
        require(site==root and archive and archive.is_absolute() and archive.resolve()==archive and
                archive.is_file() and digest(archive)==sha,'pin a trusted full archive')
        with ZipFile(archive) as source:
            meta=json.loads(source.comment)
            require(meta.get('format')==1 and meta.get('mode')=='full' and not meta.get('stage') and
                    not meta.get('network') and meta['origin']['home']!=record['url'],'invalid refresh source')
        # Older signed registrations acquire an origin on their first explicitly pinned refresh.
        origin={name:meta['origin'][name] for name in ('home','site','prefix')}
        require(record.get('source',origin)==origin,'stage source installation changed')
        record['source']=origin
        if record.get('identity'):
            record['refresh']=sha
            publish(vault,record)
        subprocess.run(['wp','--path='+str(root),'dusk-backup','stage','--archive='+str(archive),'--yes']+(['--resume'] if pending else []),
                       env=dict(os.environ,DUSK_BACKUP_IMPORT_SHA256=sha),cwd=root,check=True)
        record.pop('refresh',None)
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
            record['retiring']={'tables':remove_tables}
            publish(vault,record)
            finish_retirement(vault,held,record)
        else:
            raise ValueError('unknown operation')

if __name__=='__main__':
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('vault',type=Path)
    p.add_argument('operation',choices=['status','pause','resume','refresh','retire','nginx'])
    p.add_argument('--confirm-origin')
    p.add_argument('--archive',type=Path)
    p.add_argument('--sha256')
    p.add_argument('--remove-tables',metavar='EXACT_DATABASE_NAME')
    for option in ['tls-cert','tls-key','password-file','fpm-socket']:
        p.add_argument('--'+option,type=Path)
    args=p.parse_args()
    identity(args.vault)
    guard=args.vault/'stage.lock'
    require(not guard.is_symlink(),'invalid stage lock')
    with guard.open('a+b') as handle:
        fcntl.flock(handle,fcntl.LOCK_EX|fcntl.LOCK_NB)
        manage(args.vault,args.operation,args.confirm_origin,args.archive,args.sha256,args.remove_tables,
               (args.tls_cert,args.tls_key,args.password_file,args.fpm_socket))
