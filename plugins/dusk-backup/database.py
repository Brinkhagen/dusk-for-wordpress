"""Native schema-preserving export for a dedicated, quiescent database on private encrypted storage."""
import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import subprocess
import tempfile
from storage import require, digest
from worker import locked

def atom(path,data):
    with tempfile.NamedTemporaryFile(dir=path.parent,delete=False) as f:
        f.write(json.dumps(data,sort_keys=True,separators=(',',':')).encode())
        f.flush()
        os.fsync(f.fileno())
    os.replace(f.name,path)

class Native:
    def __init__(self,name,engine,settings=None,runner=()):
        require(re.fullmatch('[a-zA-Z0-9_]{1,64}',name),'invalid database name')
        self.name=name
        self.engine=engine
        self.client=[*runner,engine]
        self.dump=[*runner,engine+'-dump' if engine=='mariadb' else 'mysqldump']
        if settings:
            require(settings.is_absolute() and settings.resolve()==settings and settings.is_file()
                    and (os.name=='nt' or settings.stat().st_mode & 0o077==0),'private client settings required')
            for cmd in (self.client,self.dump):
                cmd.append('--defaults-file='+str(settings))
        if engine=='mysql':
            self.dump+=['--set-gtid-purged=OFF','--no-tablespaces']
        self.dump+=['--single-transaction','--quick','--hex-blob','--triggers','--skip-dump-date',
                    '--skip-add-locks','--skip-lock-tables','--skip-add-drop-table']
        self.client+=['--batch','--skip-column-names','--local-infile=0','--binary-mode',name]

    def query(self,sql):
        return subprocess.check_output(self.client+['-e',sql]).decode().splitlines()

    def inventory(self):
        tables={}
        for row in self.query('SHOW FULL TABLES'):
            name,kind=row.split('\t')
            require(re.fullmatch('[a-zA-Z0-9_]{1,64}',name) and kind in ('BASE TABLE','VIEW'),'unsupported object')
            structure=self.query('SHOW CREATE TABLE `'+name+'`')
            if kind=='BASE TABLE':
                checksum=self.query('CHECKSUM TABLE `'+name+'` EXTENDED')[0].split('\t')[-1]
                require(checksum.isdecimal(),'no checksum')
                structure.append(checksum)
            tables[name]=[kind,hashlib.sha256(json.dumps(structure).encode()).hexdigest()]
        definitions=self.query("SELECT TRIGGER_NAME, EVENT_MANIPULATION, EVENT_OBJECT_TABLE, ACTION_TIMING, ACTION_STATEMENT, DEFINER, SQL_MODE FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() ORDER BY TRIGGER_NAME")
        routines=self.query("SELECT ROUTINE_TYPE, ROUTINE_NAME, DTD_IDENTIFIER, ROUTINE_DEFINITION, SQL_MODE, SECURITY_TYPE, DEFINER, IS_DETERMINISTIC, SQL_DATA_ACCESS FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA=DATABASE() ORDER BY ROUTINE_TYPE, ROUTINE_NAME")
        events=self.query("SELECT EVENT_NAME, DEFINER, TIME_ZONE, EVENT_DEFINITION, EVENT_TYPE, EXECUTE_AT, INTERVAL_VALUE, INTERVAL_FIELD, SQL_MODE, STARTS, ENDS, STATUS, ON_COMPLETION FROM information_schema.EVENTS WHERE EVENT_SCHEMA=DATABASE() ORDER BY EVENT_NAME")
        require(not self.query("SELECT 1 FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA=DATABASE() AND ROUTINE_DEFINITION IS NULL LIMIT 1"),'incomplete routine privileges')
        return dict(database=self.name,engine=self.engine,tables=tables,
                    programs=[hashlib.sha256(json.dumps(rows).encode()).hexdigest() if rows else None for rows in (routines,events)],
                    definitions=hashlib.sha256(json.dumps(definitions).encode()).hexdigest(),
                    triggers=hashlib.sha256(json.dumps(self.query('SHOW TRIGGERS')).encode()).hexdigest())

    def export(self,folder,limit=0):
        source=self.inventory()
        require(source['tables'],'empty source')
        state=folder/'progress'
        manifest=folder/'manifest'
        require(not manifest.exists() and not state.is_symlink(),'use an unfinished or new export directory')
        if state.exists():
            record=json.loads(state.read_bytes())
            require(record['source']==source,'source changed since checkpoint')
        else:
            require(not any(p.name!='lock' for p in folder.iterdir()),'new directory required')
            record=dict(source=source,files={})
            atom(state,record)
        groups=[[n] for n,(kind,_) in source['tables'].items() if kind=='BASE TABLE']
        views=[n for n,(kind,_) in source['tables'].items() if kind=='VIEW']
        if any(source['programs']):
            groups.insert(0,None)
        if views:
            groups.append(views)
        for i,group in enumerate(groups):
            path=folder/f'{i:08d}.sql'
            if path.name in record['files']:
                require(not path.is_symlink() and digest(path)==record['files'][path.name],'checkpoint damaged')
                continue
            with tempfile.NamedTemporaryFile(dir=folder,delete=False) as f:
                try:
                    command=self.dump+[self.name,*group] if group else self.dump+[
                        '--no-data','--no-create-info','--skip-triggers','--routines','--events',self.name]
                    subprocess.run(command,stdout=f,check=True)
                    f.flush()
                    os.fsync(f.fileno())
                except BaseException:
                    f.close()
                    Path(f.name).unlink(missing_ok=True)
                    raise
            os.replace(f.name,path)
            record['files'][path.name]=digest(path)
            atom(state,record)
            if limit and len(record['files'])>=limit:
                return None
        require(source==self.inventory(),'source changed during export')
        os.replace(state,manifest)
        return digest(manifest)

    def restore(self,folder,pin,confirm):
        manifest=folder/'manifest'
        require(confirm==self.name and not manifest.is_symlink() and digest(manifest)==pin,'confirm name and independent digest')
        record=json.loads(manifest.read_bytes())
        source=record['source']
        require(source['engine']==self.engine and source['database']==self.name and record['files'],'wrong target')
        require(not self.query('SHOW FULL TABLES') and
                not self.query('SELECT 1 FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA=DATABASE() LIMIT 1') and
                not self.query('SELECT 1 FROM information_schema.EVENTS WHERE EVENT_SCHEMA=DATABASE() LIMIT 1'),
                'empty isolated database required')
        if source.get('programs',[None,None])[1]:
            require(self.query('SELECT @@GLOBAL.event_scheduler') in (['OFF'],['DISABLED']),'disable event scheduler on isolated destination first')
        for i,(name,sha) in enumerate(sorted(record['files'].items())):
            path=folder/name
            require(name==f'{i:08d}.sql' and not path.is_symlink() and digest(path)==sha,'damaged dump')
        for name in sorted(record['files']):
            with (folder/name).open('rb') as f:
                subprocess.run(self.client,stdin=f,check=True)
        result=self.inventory()
        require(result['tables'].keys()==source['tables'].keys(),'object inventory mismatch')
        require(result['tables']==source['tables'],'restored structure or checksum mismatch')
        if 'programs' in source:
            require(result['programs']==source['programs'],'stored routine or event mismatch')
        if 'definitions' in source:
            require(result['definitions']==source['definitions'],'restored trigger mismatch')
        print('Native restore completed. Verify data, definers and privileges before enabling traffic.')

if __name__=='__main__':
    os.umask(0o077)
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument('engine',choices=['mysql','mariadb'])
    parser.add_argument('operation',choices=['export','restore'])
    parser.add_argument('database')
    parser.add_argument('folder',type=Path)
    parser.add_argument('--settings',required=True,type=Path)
    parser.add_argument('--confirm')
    parser.add_argument('--sha256')
    args=parser.parse_args()
    require(args.folder.is_absolute() and args.folder.resolve()==args.folder and args.folder.is_dir()
            and (os.name=='nt' or args.folder.stat().st_mode & 0o077==0),'private directory required')
    db=Native(args.database,args.engine,args.settings)
    with locked(args.folder):
        if args.operation=='export':
            print(db.export(args.folder))
        else:
            db.restore(args.folder,args.sha256,args.confirm)
