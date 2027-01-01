"""DUSK Backup Azure Blob and S3-compatible transport. Credentials stay in the operator environment."""
import argparse
import base64
import os
from pathlib import Path
import re
import subprocess
import tempfile
from urllib.parse import urlsplit
from storage import Remote, replicate, require

PROVIDERS={
    'aws':'AWS','r2':'Cloudflare','spaces':'DigitalOcean','dreamobjects':'Dreamhost',
    'gcs':'GCS','wasabi':'Wasabi','b2':'Other','vultr':'Other','s3':'Other'
}


class Bucket:
    def __init__(self,provider,bucket,prefix):
        require(re.fullmatch(r'[a-z0-9][a-z0-9.-]{1,61}[a-z0-9]',bucket) and '..' not in bucket,'bad bucket')
        require(re.fullmatch(r'[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)*',prefix),'bad object prefix')
        endpoint=os.environ['DUSK_S3_ENDPOINT']
        url=urlsplit(endpoint)
        require(url.scheme=='https' and url.hostname and not url.username and not url.password
                and not url.query and not url.fragment and url.path in ('','/'),'supply a trusted HTTPS endpoint')
        self.endpoint=endpoint.rstrip('/')
        self.base='dusk:'+bucket+'/'+prefix
        self.env={k:v for k,v in os.environ.items() if not k.startswith(('RCLONE_','DUSK_','AZURE_','AWS_'))}
        self.env.update(RCLONE_CONFIG_DUSK_TYPE='s3',
            RCLONE_CONFIG_DUSK_PROVIDER=PROVIDERS[provider],RCLONE_CONFIG_DUSK_ENDPOINT=endpoint.rstrip('/'),
            RCLONE_CONFIG_DUSK_REGION=os.environ['DUSK_S3_REGION'],
            RCLONE_CONFIG_DUSK_ACCESS_KEY_ID=os.environ['DUSK_S3_KEY'],
            RCLONE_CONFIG_DUSK_SECRET_ACCESS_KEY=os.environ['DUSK_S3_SECRET'],
            RCLONE_CONFIG_DUSK_NO_CHECK_BUCKET='true',
            RCLONE_CONFIG_DUSK_FORCE_PATH_STYLE='false' if os.getenv('DUSK_S3_VIRTUAL_HOST')=='1' else 'true')
        for key in ('REGION','ACCESS_KEY_ID','SECRET_ACCESS_KEY'):
            require(self.env['RCLONE_CONFIG_DUSK_'+key],'missing connection setting')
        if os.getenv('DUSK_S3_SESSION_TOKEN'):
            self.env['RCLONE_CONFIG_DUSK_SESSION_TOKEN']=os.environ['DUSK_S3_SESSION_TOKEN']
        if os.getenv('DUSK_S3_CA_CERT'):
            self.env['RCLONE_CA_CERT']=os.environ['DUSK_S3_CA_CERT']

    def run(self,*args):
        with tempfile.TemporaryDirectory() as temp:
            config=Path(temp)/'empty.conf'
            config.touch(mode=0o600)
            return subprocess.check_output(['rclone','--config',str(config),'--retries','3',
                                            '--low-level-retries','3',*args],env=self.env,text=True)

    def objects(self):
        return self.run('lsf','--files-only','--max-depth','1',self.base).splitlines()

    def put(self,name,path):
        self.run('copyto','--immutable',str(path),self.base+'/'+name)

    def get(self,name,path,limit):
        self.run('copyto','--max-transfer',str(limit+1),self.base+'/'+name,str(path))
        require(path.stat().st_size<=limit,'oversized object')

    def remove(self,name):
        self.run('deletefile',self.base+'/'+name)


class Azure(Bucket):
    """Use a fixed Azure public-cloud hostname or a separately trusted loopback emulator."""
    def __init__(self,container,prefix,account,key):
        require(re.fullmatch(r'[a-z0-9]{3,24}',account),'bad account')
        require(re.fullmatch(r'[a-z0-9][a-z0-9-]{1,61}[a-z0-9]',container) and '--' not in container,'bad container')
        require(re.fullmatch(r'[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)*',prefix),'bad object prefix')
        require(len(base64.b64decode(key,validate=True))==64,'bad account key')
        self.base='dusk:'+container+'/'+prefix
        self.endpoint='https://'+account+'.blob.core.windows.net'
        self.env={k:v for k,v in os.environ.items() if not k.startswith(('RCLONE_','DUSK_','AZURE_','AWS_'))}
        port=os.getenv('DUSK_AZURE_EMULATOR_PORT')
        if port:
            cert=Path(os.environ['DUSK_AZURE_CA_CERT'])
            require(port.isdecimal() and 0<int(port)<65536 and cert.is_absolute() and cert.is_file(),'invalid emulator settings')
            self.endpoint='https://127.0.0.1:'+port+'/'+account
            self.env['RCLONE_CA_CERT']=str(cert)
        self.env.update(RCLONE_CONFIG_DUSK_TYPE='azureblob',RCLONE_CONFIG_DUSK_ACCOUNT=account,
                        RCLONE_CONFIG_DUSK_KEY=key,RCLONE_CONFIG_DUSK_ENDPOINT=self.endpoint,
                        RCLONE_CONFIG_DUSK_NO_CHECK_CONTAINER='true')


def main():
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument('provider',choices=[*PROVIDERS,'azure'])
    parser.add_argument('action',choices=['list','push','verify','fetch','delete','replicate','dispatch'])
    parser.add_argument('bucket')
    parser.add_argument('prefix')
    parser.add_argument('--vault',type=Path)
    parser.add_argument('--archive')
    parser.add_argument('--confirm')
    parser.add_argument('--worker',metavar='ALIAS')
    parser.add_argument('--profile',default='')
    parser.add_argument('--keep',type=int,default=0)
    args=parser.parse_args()
    if args.provider=='azure':
        client=Azure(args.bucket,args.prefix,os.environ['DUSK_AZURE_ACCOUNT'],os.environ['DUSK_AZURE_KEY'])
    else:
        client=Bucket(args.provider,args.bucket,args.prefix)
    if args.action=='list':
        for name in sorted(client.objects()):
            if re.fullmatch(r'[0-9]{14}-[a-f0-9]{12}\.json',name):
                print(name[:-5])
        return
    require(args.vault,'vault required')
    destination=args.provider+':'+args.bucket+'/'+args.prefix
    if args.action=='dispatch':
        require(args.worker,'worker alias required')
        from worker import run
        run(args.vault,args.worker,destination,client,client.endpoint)
        return
    if args.action=='replicate':
        require(not args.archive,'replication selects its own archive')
        replicate(args.vault,destination,args.keep,args.confirm,args.profile,client)
    else:
        require(args.archive and not args.keep,'archive ID required')
        if args.action=='delete':
            require(args.archive==args.confirm,'repeat archive ID to delete')
        getattr(Remote(args.vault,destination,args.archive,client),args.action)()
    print('DUSK Backup',args.action,'complete')


if __name__=='__main__':
    main()
