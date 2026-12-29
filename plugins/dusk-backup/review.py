"""Prepare an offline distribution review bundle without publishing anything."""
from pathlib import Path
import csv
import re
import hashlib
import subprocess
import sys
import tempfile
from zipfile import ZipFile, ZipInfo, ZIP_DEFLATED

root=Path(__file__).resolve().parent
assets=root.parents[1]/'directory-assets'/'dusk-backup'
out=root/'dist'
files={}
def include(name,data):
    if name in files or not data:
        raise ValueError(name)
    files[name]=data

with tempfile.TemporaryDirectory() as work:
    for folder in (out,Path(work)):
        subprocess.run([sys.executable,str(root/'build.py'),str(folder)],check=True)
    for pattern in ['dusk-backup-*.zip','recovery/dusk-recovery-*.zip']:
        package,=Path(work).glob(pattern)
        data=package.read_bytes()
        if data!=(out/package.relative_to(work)).read_bytes():
            raise ValueError('Non-reproducible build')
        with ZipFile(package) as check:
            if check.testzip() or not all(any(n.endswith('/'+term) for n in check.namelist()) for term in ('LICENSE','NOTICE.txt')):
                raise ValueError('Package integrity')
        include(package.name,data)
for name in ['icon-128x128','icon-256x256','banner-772x250','banner-1544x500']+['screenshot-'+str(i) for i in range(1,5)]:
    data=(assets/(name+'.png')).read_bytes()
    if not data.startswith(b'\x89PNG\r\n\x1a\n'):
        raise ValueError(name)
    if not name.startswith('screenshot') and name.split('-')[1]!='x'.join(str(int.from_bytes(data[i:i+4],'big')) for i in (16,20)):
        raise ValueError(name)
    include('assets/'+name+'.png',data)
for f in [*sorted((root/'languages').glob('*.po')),root/'languages/dusk-backup.pot',root/'languages/readme-de_DE.txt',
          *sorted((root/'docs').glob('*.md')),root/'docs/locales.csv',root/'docs/wordpress-locales.csv',*sorted((root/'docs/screenshots').glob('*.png')),
          root/'readme.txt',root/'QA.md',root/'CHANGELOG.md',root/'README.md',root/'SECURITY.md',root/'LICENSE',root/'NOTICE.txt']:
    data=f.read_bytes()
    include(f.relative_to(root).as_posix(),data if f.suffix=='.png' else data.replace(b'\r\n',b'\n'))
with tempfile.TemporaryDirectory() as temp:
    subprocess.run(['php',sys.argv[1],'i18n','make-mo',str(root/'languages'),temp],check=True)
    include('languages/dusk-backup-de_DE.mo',(Path(temp)/'dusk-backup-de_DE.mo').read_bytes())
    draft=Path(temp)/'dusk-backup-de_DE.po'
    draft.write_bytes(files['languages/'+draft.name])
    subprocess.run(['php',sys.argv[1],'i18n','make-json',str(draft),temp],check=True)
    js,=Path(temp).glob('dusk-backup-de_DE-*.json')
    include('languages/'+js.name,js.read_bytes())

# Generate editable work files outside the installable ZIP. Never ship empty language packs.
template=files['languages/dusk-backup.pot'].decode()
template=re.sub(r'^"(?:Last-Translator|PO-Revision-Date):.*\n','',template,flags=re.M)
for row in csv.DictReader(files['docs/wordpress-locales.csv'].decode().splitlines()):
    locale=row['locale']
    if not re.fullmatch(r'[A-Za-z0-9_]+',locale):
        raise ValueError(locale)
    if locale in ('en_US','de_DE'):
        continue
    count=int(row['forms'])
    expression=row['expression']
    if count not in range(1,7) or not re.fullmatch(r'[n=<>!?:% 0-9&|()+*/-]+',expression):
        raise ValueError(locale)
    header=f'"Language: {locale}\\n"\n"Plural-Forms: nplurals={count}; plural={expression};\\n"'
    po=template.replace('"Language-Team: LANGUAGE <LL@li.org>\\n"',header)
    slots='\n'.join(f'msgstr[{i}] ""' for i in range(count))
    po=po.replace('msgstr[0] ""\nmsgstr[1] ""',slots)
    if header not in po or slots not in po:
        raise ValueError('Template changed')
    include('catalogs/dusk-backup-'+locale+'.po',po.encode())
kit='--kit' in sys.argv
if kit:
    from io import BytesIO
    repo=root.parents[1]
    paths=['plugins/dusk-backup','branding/logo.svg','branding/dusk-backup','branding/product-backup.jpg',
           'branding/product-backup.svg','directory-assets/dusk-backup','docs/products/dusk-backup.md',
           '.github/workflows/dusk-backup.yml','LICENSE','AGENTS.md']
    def git(*args):
        return subprocess.check_output(['git',*args],cwd=repo)
    if git('status','--porcelain','--',*paths):
        raise ValueError('Commit release inputs before packaging')
    head=git('rev-parse','HEAD').decode().strip()
    include('COMMIT.txt',(head+'\n').encode())
    plugin,=[k for k in files if k.startswith('dusk-backup-') and k.endswith('.zip')]
    include(plugin[:-4]+'-wporg.zip',files[plugin])
    source=git('archive','--format=zip','--prefix=dusk-source/',head,'--',*paths)
    with ZipFile(BytesIO(source)) as tree:
        if tree.testzip() or 'dusk-source/plugins/dusk-backup/build.py' not in tree.namelist():
            raise ValueError('Invalid source archive')
    include(plugin[:-4]+'-source.zip',source)
    if '--report' in sys.argv:
        report=Path(sys.argv[sys.argv.index('--report')+1]).read_bytes()
        if head.encode() not in report:
            raise ValueError('QA report must identify this commit')
        include('FINAL-QA.md',report)
include('SHA256SUMS.txt',''.join(hashlib.sha256(data).hexdigest()+'  '+name+'\n' for name,data in sorted(files.items())).encode())
target=out/(plugin[:-4]+'-review-kit.zip' if kit else 'dusk-backup-review.zip')
with ZipFile(target,'w') as archive:
    for name,data in sorted(files.items()):
        member=ZipInfo(name)
        member.create_system=3
        member.external_attr=0o100644<<16
        archive.writestr(member,data,compress_type=ZIP_DEFLATED)
with ZipFile(target) as archive:
    if archive.testzip() or any(archive.read(name)!=data for name,data in files.items()):
        raise ValueError('Review verification failed')
target.with_suffix('.zip.sha256').write_bytes((hashlib.sha256(target.read_bytes()).hexdigest()+'  '+target.name+'\n').encode())
print(target)
