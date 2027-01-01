import zipfile, re, json, hashlib, csv, sys
from pathlib import Path
out=Path(sys.argv[1])
out.mkdir(exist_ok=True)
def digest(b):return hashlib.sha256(b).hexdigest()
patterns={
"symbols":r"\b(?:function|class|interface|trait|enum)\s+([\w]+)",
"controls":r"""(?:add_(?:responsive_|group_)?control|update_control|register_setting|get_option|register_post_meta|add_settings_field|start_controls_section|start_controls_tab)\s*\(\s*['"]([\w./:-]+)""",
"hooks":r"""(?:add_action|add_filter|do_action|apply_filters|register_rest_route|register_widget_type|register_block_type|register_post_type|register_rest_field|add_shortcode)\s*\(\s*['"]([\w./:-]+)""",
"dependencies":r"""(?:extends|implements|use|new)\s+([\w\\]+)""",
"services":r"""https?://([a-zA-Z0-9.-]+)""",
"methods":r"\b(?:wp_remote_\w+|wp_safe_remote_\w+|wp_enqueue_\w+|wp_register_\w+|register_\w+|get_settings_for_display|add_\w+control|render|serialize|fetch|localStorage|postMessage|Worker|WP_Query)\b"}
with (out/'features.csv').open('w',newline='',encoding='utf-8-sig') as file:
 w=csv.writer(file)
 w.writerow(['product','module','kind','path','bytes','sha256',*patterns,'status'])
 for name in ['elementor.4.4.4.zip','elementor-pro-4.4.3.zip']:
  path=Path.home()/'Downloads'/name
  print(name,digest(path.read_bytes()))
  z=zipfile.ZipFile(path)
  assert sum(i.file_size for i in z.infolist())<150000000
  groups=set()
  for i in z.infolist():
   b=z.read(i)
   if i.is_dir():continue
   p,rel=i.filename.split('/',1)
   group='/'.join(rel.split('/')[:2]) if rel.startswith(('modules/','includes/','core/')) else rel.split('/')[0]
   groups.add(group)
   s=b.decode('utf8','replace') if rel.endswith(('.php','.js','.css','.twig','.json','.md','.txt','.svg')) else ''
   kind='widget' if '/widgets/' in rel else Path(rel).suffix
   fields=[' | '.join(sorted(set(re.findall(pattern,s)))) for pattern in patterns.values()]
   w.writerow([p,group,kind,rel,len(b),digest(b),*fields,'INVENTORY_ONLY'])
   if rel.endswith('composer/installed.json'):
    data=json.loads(s)
    print([(a['name'],a['version']) for a in (data if isinstance(data,list) else data['packages'])])
  print(' '.join(sorted(g[8:] for g in groups if g.startswith('modules/'))))
