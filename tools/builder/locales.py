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

for locale,source,plurals in [
 ('',None,'nplurals=2; plural=(n != 1);'),
 ('de_DE','de.json','nplurals=2; plural=(n != 1);'),
 ('ar','ar.json','nplurals=6; plural=n==0 ? 0 : n==1 ? 1 : n==2 ? 2 : n%100>=3 && n%100<=10 ? 3 : n%100>=11 && n%100<=99 ? 4 : 5;'),
]:
 values=json.loads(Path(source).read_text(encoding='utf-8')) if source else dict.fromkeys(strings,'')
 if source and (sorted(values)!=strings or not all(values.values())):
  raise ValueError((locale,set(strings)^set(values)))
 po=polib.POFile()
 po.metadata={'Project-Id-Version':'DUSK Builder','Content-Type':'text/plain; charset=UTF-8','Language':locale,'Plural-Forms':plurals}
 for k in strings:po.append(polib.POEntry(msgid=k,msgstr=values[k]))
 if locale:
  po.save(locale+'.po')
  po.save_as_mofile(str(lang/f'dusk-builder-{locale}.mo'))
  data={'':{'lang':locale,'plural-forms':plurals},**{k:[v] for k,v in values.items()}}
  (lang/f'dusk-builder-{locale}-dusk-builder.json').write_text(json.dumps({'domain':'messages','locale_data':{'messages':data}},ensure_ascii=False),encoding='utf-8')
 else:po.save('dusk-builder.pot')
 print(locale or 'source',len(strings))
