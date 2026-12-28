"""Build the standalone review archive with Python 3 and polib 1.2.0."""
from hashlib import sha256
import argparse
import json
import re
from pathlib import Path
from zipfile import ZipFile, ZipInfo
import polib

root = Path(__file__).resolve().parents[1]
langs = root / 'languages'
pot = polib.pofile(str(langs / 'dusk-doctor.pot'))
po = polib.pofile(str(langs / 'dusk-doctor-de_DE.po'))
parser = argparse.ArgumentParser()
parser.add_argument('--directory', action='store_true', help='Use WordPress.org language packs only')
args = parser.parse_args()
if (len(po) != len(pot) or not pot or po.metadata['Language'] != 'de_DE'
        or {e.msgid for e in pot} != {e.msgid for e in po if e.translated()}):
    raise ValueError('German catalog and source template differ')
for entry in po:
    placeholders = r'%(?:[0-9]+\$)?[sdf]'
    if sorted(re.findall(placeholders, entry.msgid)) != sorted(re.findall(placeholders, entry.msgstr)):
        raise ValueError('Translation placeholder mismatch: ' + entry.msgid)
if pot.metadata['X-Domain'] != root.name:
    raise ValueError('Unexpected translation domain')

messages = {'': {'lang': 'de_DE', 'plural-forms': po.metadata['Plural-Forms'], 'domain': 'messages'}}
for entry in pot:
    if any(path.endswith('.js') for path, _ in entry.occurrences):
        messages[entry.msgid] = [po.find(entry.msgid).msgstr]
jed = {'domain': 'messages', 'locale_data': {'messages': messages}}
generated = {
    'languages/dusk-doctor-de_DE.mo': po.to_binary(),
    'languages/dusk-doctor-de_DE-dusk-doctor.json': json.dumps(jed, sort_keys=True).encode(),
}
paths = ['NOTICE', 'LICENSE', 'CHANGELOG.md', 'SECURITY.md', 'readme.txt', 'README.md', 'dusk-doctor.php', 'uninstall.php', 'rescue.php', 'package.php', 'tools/dusk-doctor-probe.php']
paths.extend(['lib/class-ecosystem.php', 'lib/class-query-profile.php', 'lib/class-runtime.php',
              'lib/checks.php', 'lib/console.php', 'lib/journal.php', 'lib/view.php',
              'ui/doctor.css', 'ui/doctor.js', 'ui/logo.svg', 'ui/pulse.svg', 'ui/monitor.js'])
files = {name: (root / name).read_bytes().replace(b'\r\n', b'\n') for name in paths}
files['README.md'] = files['README.md'].replace(b'[RECOVERY.md](RECOVERY.md)', b'the offline recovery section below')
files['README.md'] += b'\n' + (root / 'RECOVERY.md').read_bytes().replace(b'\r\n', b'\n')
if args.directory:
    generated.clear()
    files['dusk-doctor.php'] = files['dusk-doctor.php'].replace(b' * Domain Path: /languages\n', b'')
    files['lib/console.php'] = files['lib/console.php'].replace(b", dirname( ENTRY ) . '/languages'", b"")
out = Path('dusk-doctor-1.0.0-wporg.zip' if args.directory else 'dusk-doctor-1.0.0.zip')
with ZipFile(out, 'w') as archive:
    for name, data in sorted((files | generated).items()):
        entry = ZipInfo('dusk-doctor/' + name)
        entry.create_system = 3
        entry.external_attr = 0o100644 << 16
        archive.writestr(entry, data)
checksum = sha256(out.read_bytes()).hexdigest()
out.with_suffix('.zip.sha256').write_bytes(f'{checksum}  {out.name}\n'.encode())
print(checksum)
