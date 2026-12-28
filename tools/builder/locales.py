from pathlib import Path
import re, json,polib
root=Path('../../plugins/dusk-builder')
lang=root/'languages'
lang.mkdir(exist_ok=True)
pat=r"""(?:__|esc_html__)\(\s*['"]([^'"]+)['"],\s*['"]dusk-builder['"]"""
strings=sorted(set(["Compose responsive page layouts with a visual editor and local revisions."]+re.findall(pat,'\n'.join(p.read_text(encoding='utf-8') for p in Path('.').glob('*.tsx'))+'\n'.join(p.read_text(encoding="utf-8") for p in root.glob('*.php')))))
if not Path('de.json').exists():
 Path('de.json').write_text(json.dumps(dict.fromkeys(strings,''),indent=2))
 print('\n'.join(strings))
 exit()
de=json.loads(Path('de.json').read_text(encoding='utf-8'))
assert sorted(de)==strings and all(de.values()),set(strings)^set(de)
for locale in ('','de_DE'):
 po=polib.POFile()
 po.metadata={'Project-Id-Version':'DUSK Builder','Content-Type':'text/plain; charset=UTF-8','Language':locale,'Plural-Forms':'nplurals=2; plural=(n != 1);'}
 for k in strings:po.append(polib.POEntry(msgid=k,msgstr=de[k] if locale else ''))
 if locale:
  po.save('de_DE.po')
  po.save_as_mofile(str(lang/'dusk-builder-de_DE.mo'))
  data={'':{'lang':locale,'plural-forms':po.metadata['Plural-Forms']},**{k:[v] for k,v in de.items()}}
  (lang/'dusk-builder-de_DE-dusk-builder.json').write_text(json.dumps({'domain':'messages','locale_data':{'messages':data}},ensure_ascii=False),encoding='utf-8')
 else:po.save('dusk-builder.pot')
print(len(strings))
