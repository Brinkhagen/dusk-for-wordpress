from pathlib import Path
import zipfile,hashlib,sys
plugin=Path('../../plugins/dusk-builder')
out=Path(sys.argv[1]).resolve()
out.mkdir(exist_ok=True,parents=True)
path=out/'dusk-builder-1.0.0-alpha.4.zip'
with zipfile.ZipFile(path,'w') as archive:
 for name in sorted(['LICENSE','widgets.php','workspace.php','route.php','elements.php','interactions.js','contact.php','inbox.php','sections.php','logo.svg','menu.svg','editor.js','editor.css','document.php','repository.php','dusk-builder.php','readme.txt','languages/dusk-builder-ar.mo','languages/dusk-builder-ar-dusk-builder.json','languages/dusk-builder-de_DE.mo','languages/dusk-builder-de_DE-dusk-builder.json']):
  data=(plugin/name).read_bytes()
  if not name.endswith('.mo'):data=data.replace(b'\r\n',b'\n')
  entry=zipfile.ZipInfo('dusk-builder/'+name,(2026,1,1,0,0,0))
  entry.create_system=3
  entry.external_attr=0o100644<<16
  archive.writestr(entry,data)
print(hashlib.sha256(path.read_bytes()).hexdigest(),path.name)
