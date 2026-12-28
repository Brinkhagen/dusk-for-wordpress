"""Build the standalone review archive with Python 3 and polib 1.2.0."""
from hashlib import sha256
import json
from pathlib import Path
from zipfile import ZipFile, ZipInfo
import polib

root = Path(__file__).resolve().parents[1]
langs = root / 'languages'
pot = polib.pofile(str(langs / 'dusk-doctor.pot'))
po = polib.pofile(str(langs / 'dusk-doctor-de_DE.po'))
assert {e.msgid for e in pot} == {e.msgid for e in po if e.translated()}
messages = {'': {'lang': 'de_DE', 'plural-forms': po.metadata['Plural-Forms'], 'domain': 'messages'}}
for entry in pot:
    if any(path.endswith('.js') for path, _ in entry.occurrences):
        messages[entry.msgid] = [po.find(entry.msgid).msgstr]
jed = {'domain': 'messages', 'locale_data': {'messages': messages}}
generated = {
    'languages/dusk-doctor-de_DE.mo': po.to_binary(),
    'languages/dusk-doctor-de_DE-dusk-doctor.json': json.dumps(jed, sort_keys=True).encode(),
}
paths = ['LICENSE', 'readme.txt', 'README.md', 'dusk-doctor.php', 'uninstall.php', 'rescue.php', 'package.php', 'tools/dusk-doctor-probe.php']
paths.extend(str(p.relative_to(root).as_posix()) for folder in ('lib', 'ui') for p in (root / folder).iterdir() if p.suffix in ('.js','.css','.php','.svg'))
files = {name: (root / name).read_bytes().replace(b'\r\n', b'\n') for name in paths}
out = Path('dusk-doctor-1.0.0-alpha.1.zip')
with ZipFile(out, 'w') as archive:
    for name, data in sorted((files | generated).items()):
        entry = ZipInfo('dusk-doctor/' + name)
        entry.create_system = 3
        entry.external_attr = 0o100644 << 16
        archive.writestr(entry, data)
checksum = sha256(out.read_bytes()).hexdigest()
out.with_suffix('.zip.sha256').write_bytes(f'{checksum}  {out.name}\n'.encode())
print(checksum)
