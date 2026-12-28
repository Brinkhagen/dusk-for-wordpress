"""Regenerate the translation baseline after running wp i18n make-pot."""
import json
from pathlib import Path
import re

root = Path(__file__).resolve().parents[1]
pot = root / 'languages/dusk-backup.pot'
template = pot.read_text(encoding='utf8')
template = re.sub(r'^"(?:POT-Creation-Date|X-Generator):.*\n', '', template, flags=re.M)
template = re.sub(r'^# Copyright \(C\) \d+ ', '# Copyright (C) 2026 ', template)
template = template.replace('https://wordpress.org/support/plugin/dusk-backup',
                            'https://github.com/Brinkhagen/dusk-for-wordpress/issues')
js = (root / 'assets/admin.js').read_text(encoding='utf8')
php = (root / 'src/class-plugin.php').read_text(encoding='utf8')
pairs = re.findall(r"t\(__\('([^']+)','dusk-backup'\),'([^']+)'\)", js)
pairs += re.findall(r"'([^'\n]+)'\s*=> '([^'\n]+)'", php.split('$messages = array(')[1].split(');')[0])
translations = dict(pairs)
assert all(translations[key] == value for key, value in pairs)
assert len(pairs) == js.count('t(__(') + 11
sources = re.findall('^msgid "(.+)"$', template, re.M)
po = template.replace('Language-Team: LANGUAGE <LL@li.org>', 'Language: de_DE').replace(
    '"MIME-Version:', '"Plural-Forms: nplurals=2; plural=(n != 1);\\n"\n"MIME-Version:')
for source in sources:
    if source == 'Backup':
        assert 'msgid_plural "Backups"' in template
        po = po.replace('msgstr[0] ""\nmsgstr[1] ""', 'msgstr[0] "Backup"\nmsgstr[1] "Backups"')
        continue
    if source in ('BRINKHAGEN', 'DUSK Backup') or source.startswith('https://'):
        translations[source] = source
    target = translations[source]
    assert target and re.findall(r'%\S+', source) == re.findall(r'%\S+', target)
    key = f'msgid "{source}"\nmsgstr '
    assert key + '""' in po
    po = po.replace(key + '""', key + json.dumps(target, ensure_ascii=False))
assert po.count('msgstr ""') == 1
pot.write_bytes(template.encode())
pot.with_name('dusk-backup-de_DE.po').write_bytes(po.encode())
print(len(sources), 'extracted messages with German development translations')
