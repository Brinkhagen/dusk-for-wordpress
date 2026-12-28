"""Pipe the WP-CLI core language list into this script to refresh locale coverage."""
from pathlib import Path
import json
import re
import sys

root=Path(__file__).resolve().parents[1]
languages=root/'languages'
locales={entry['language'] for entry in json.load(sys.stdin)}
assert {'en_US','de_DE'}<=locales
def messages(path):
    return set(re.findall(r'^msgid "(.+)"\n(?:msgid_plural ".+"\n)?msgstr(?:\[0\])? ".+"$',
                          path.read_text(encoding='utf8'),re.M))
all_ids=set(re.findall(r'^msgid "(.+)"$',(languages/'dusk-backup.pot').read_text(encoding='utf8'),re.M))
lines=['Locale,Extracted,Local translations,Status,Readme']
for code in sorted(locales):
    assert re.fullmatch('[a-zA-Z0-9_@-]+',code)
    catalog=languages/f'dusk-backup-{code}.po'
    n=len(messages(catalog)&all_ids) if catalog.is_file() else 0
    status='source' if code=='en_US' else ('unreviewed' if n else 'no local catalog')
    readme='source' if code=='en_US' else ('draft' if (languages/f'readme-{code}.txt').is_file() else 'none')
    lines.append(f'{code},{len(all_ids)},{n},{status},{readme}')
(root/'docs/locales.csv').write_bytes(('\n'.join(lines)+'\n').encode())
print(len(locales),'WordPress locales in the current core list')
