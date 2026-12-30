"""Provision a single isolated WordPress site from a verified DUSK full backup."""
import argparse
import getpass
import hashlib
import json
import os
from pathlib import Path
import re
import secrets
import subprocess
from zipfile import ZipFile

kit = Path(__file__).resolve().parent

def require(test, message):
    if not test:
        raise SystemExit(message)

def install():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('archive', type=Path)
    p.add_argument('sha256', help='Independent digest from the source site')
    p.add_argument('site', type=Path, help='New isolated document root')
    p.add_argument('vault', type=Path, help='New private path outside every document root')
    p.add_argument('url', help='New HTTPS site origin')
    p.add_argument('--confirm-host', help='Repeat the isolated destination hostname to proceed')
    p.add_argument('--provision-local-db',action='store_true',help='Create a random dedicated local database and restricted account for a managed stage')
    p.add_argument('--stage',action='store_true',help='Create a guarded staging clone on a private HTTPS host')
    args = p.parse_args()
    require(os.name=='posix','Run on a POSIX host with WP-CLI, PHP and PDO MySQL.')
    os.umask(0o077)
    for path in (args.site,args.vault):
        require(path.is_absolute() and path.resolve()==path and path.parent.is_dir()
                and not path.exists() and not path.is_symlink(),'Use two new absolute directories with existing parents and no links.')
    require(args.site!=args.vault and args.site.parent.stat().st_dev==args.vault.parent.stat().st_dev,
            'Use separate locations on the same filesystem.')
    require(re.fullmatch(r'https://[a-zA-Z0-9][a-zA-Z0-9.-]*',args.url)
            and args.url=='https://'+str(args.confirm_host) and args.confirm_host,'Confirm the HTTPS hostname.')
    require(args.archive.is_file() and not args.archive.is_symlink(),'Use a local regular file.')
    with args.archive.open('rb') as f:
        require(hashlib.file_digest(f,'sha256').hexdigest()==args.sha256,'Source digest mismatch.')
    with ZipFile(args.archive) as z:
        meta=json.loads(z.comment)
        version=meta.get('wordpress','')
        require(meta['format']==1 and meta['mode']=='full' and not meta.get('network')
                and re.fullmatch(r'\d+\.\d+(?:\.\d+)?',version),'Use a new full single-site backup.')
        require(not meta['encrypted'] or os.getenv('DUSK_BACKUP_PASSWORD'),'Set the source encryption password.')
        names=set(z.namelist())
        tables={x for x in names if x.startswith('rows/')}
        core='commentmeta comments links options postmeta posts term_relationships term_taxonomy termmeta terms usermeta users'
        require(tables>={'rows/'+meta['origin']['prefix']+name for name in core.split()}
                and {'site/wp-load.php','site/wp-settings.php','site/index.php'}<=names,
                'The full set of WordPress core tables is required.')
    require(not meta.get('stage') and (not args.stage or args.url!=meta['origin']['home']),'Choose a different destination for a non-staging source.')
    require(not args.provision_local_db or args.stage,'Database provisioning requires --stage')
    db=os.environ.get('DUSK_DB_NAME','')
    user=os.environ.get('DUSK_DB_USER','')
    port=os.environ.get('DUSK_DB_PORT','3306')
    require(all(re.fullmatch('[A-Za-z0-9_]+',s) for s in ((user,) if args.provision_local_db else (db,user))) and port.isdecimal()
            and 0<int(port)<65536,'Supply DUSK_DB_NAME, DUSK_DB_USER and optional DUSK_DB_PORT.')
    password=os.getenv('DUSK_DB_PASSWORD') or getpass.getpass('Local database password: ')
    require(password and password.strip()==password and not re.search(r'[\r\n\x00]',password),'Invalid password input.')
    if args.provision_local_db:
        # Derive the exact local client address as seen by this database server.
        # Never grant a wildcard host or inherit the provisioning identity in wp-config.
        db='dusk'+secrets.token_hex(10)
        assigned='dusk'+secrets.token_hex(10)
        credential=secrets.token_urlsafe(36)+'aA1!'
        print('Provisioning private database',db,'for',assigned,flush=True)
        setup=r'''
        try {
            [$port,$admin,$secret,$name,$user,$password]=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
            $pdo=new PDO("mysql:host=127.0.0.1;port=".$port,$admin,$secret,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
            $host=$pdo->query("SELECT SUBSTRING_INDEX(USER(), '@', -1)")->fetchColumn();
            if ($host!=='localhost' && !filter_var($host,FILTER_VALIDATE_IP)) exit(2);
            $account=$pdo->quote($user).'@'.$pdo->quote($host);
            $pdo->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4");
            $pdo->exec("CREATE USER ".$account." IDENTIFIED BY ".$pdo->quote($password));
            $pdo->exec("GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, DROP, INDEX, REFERENCES, CREATE TEMPORARY TABLES, LOCK TABLES, TRIGGER, SHOW VIEW ON `$name`.* TO ".$account);
        } catch (Throwable $e) { exit(3); }
        '''
        result=subprocess.run(['php','-r',setup],input=json.dumps([port,user,password,db,assigned,credential]),text=True)
        require(result.returncode==0,'Provisioning failed. Inspect the printed database and account before retrying.')
        password=credential
        user=assigned
    env=dict(os.environ,DUSK_DB_PASSWORD=password,DUSK_DB_PORT=port,DUSK_DB_NAME=db,DUSK_DB_USER=user)
    subprocess.run(['php','-r',"""
    $pdo = new PDO("mysql:host=127.0.0.1;port=".getenv("DUSK_DB_PORT").";dbname=".getenv("DUSK_DB_NAME"),
      getenv("DUSK_DB_USER"),getenv("DUSK_DB_PASSWORD"));
    if ($pdo->query("SHOW TABLES")->fetchColumn()!==false) {fwrite(STDERR,"Database must be empty.\\n");exit(2);}
    """],env=env,check=True)
    env.pop('DUSK_DB_PASSWORD')
    env.pop('MYSQL_PWD',None)
    env.pop('MYSQL_ROOT_PASSWORD',None)
    env.update(DUSK_BACKUP_IMPORT_SHA256=args.sha256,DUSK_INSTALL_ARCHIVE=str(args.archive.resolve()))
    args.site.mkdir(mode=0o700)
    args.vault.mkdir(mode=0o700)
    def wp(*cmd,secret=''):
        subprocess.run(['wp','--path='+str(args.site),*cmd],cwd=args.site,env=env,
                       input=secret+'\n',text=True,check=True)
    wp('core','download','--version='+version)
    wp('config','create','--dbhost=127.0.0.1:'+port,'--dbname='+db,'--dbuser='+user,
       '--prompt=dbpass',secret=password)
    wp('config','set','DUSK_BACKUP_DIR',str(args.vault))
    wp('config','set','DUSK_BACKUP_PUBLIC_ROOT',str(args.site))
    wp('config','set','DISABLE_WP_CRON','true','--raw')
    wp('core','install','--url='+args.url,'--title=DUSK','--admin_user=dusk_'+secrets.token_hex(8),
       '--admin_email=installer@example.invalid','--skip-email','--prompt=admin_password',secret=secrets.token_hex(32))
    wp('plugin','install',str(kit/'dusk-backup.zip'),'--activate')
    if args.stage:
        wp('config','set','WP_ENVIRONMENT_TYPE','staging')
        wp('config','set','DUSK_BACKUP_STAGE','true','--raw')
        wp('dusk-backup','stage','--archive='+str(args.archive.resolve()),'--yes')
        from stage import register
        register(args.site,args.vault,args.url,db,args.sha256,meta['origin'])
    else:
        wp('eval-file',str(kit/'import.php'))
    print('Restored. Keep access closed while reviewing users, permissions, server rules, caches and cron.')

if __name__=='__main__':
    install()
