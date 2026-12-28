const {chromium}=require('playwright'),cp=require('node:child_process'),crypto=require('node:crypto'),fs=require('node:fs'),assert=require('node:assert/strict');
// Disposable fixture only, see QA.md. Run from the repository root.
if(process.env.DOCTOR_DISPOSABLE!=='yes') throw Error('Disposable site required');
const php=process.env.DOCTOR_PHP || 'php',site=process.env.DOCTOR_SITE,cli=process.env.DOCTOR_CLI;
const pass=crypto.randomUUID(),base='http://127.0.0.1:8894';
const wp=(...a)=>cp.execFileSync(php,[cli,'--path='+site,...a],{windowsHide:true}).toString().trim();
assert.equal(wp('option','get','home'),base);
assert.equal(wp('config','get','WP_ENVIRONMENT_TYPE'),'local');
wp('user','update','1','--user_pass='+pass,'--skip-email');
wp('user','meta','update','1','locale','en_US');
const server=cp.spawn(php,['-S','127.0.0.1:8894','-t',site],{windowsHide:true,stdio:'ignore'});
(async()=>{
const browser=await chromium.launch({executablePath:process.env.DOCTOR_CHROME,headless:true});
try {
const p=await browser.newPage({viewport:{width:1440,height:1000}});
p.setDefaultTimeout(7500);
const errors=[];
p.on('pageerror',e=>errors.push(e.message));
const page=base+'/wp-admin/admin.php?page=dusk-doctor';
assert.equal((await p.request.get(base+'/?rest_route=/dusk-doctor/v1/report')).status(),401);
await p.goto(base+'/wp-login.php');
await p.fill('#user_login','local');await p.fill('#user_pass',pass);await p.click('#wp-submit');
wp('eval-file','plugins/dusk-doctor/tests/history.php');
wp('eval',"delete_transient( 'dusk_doctor_js_1' );");
await p.goto(page);
await p.waitForSelector('#dd-stream .dd-event');
const bundle=require('node:path').join(require('node:path').dirname(require.resolve('@guidepup/virtual-screen-reader')),'../esm/index.browser.js');
await p.evaluate(async code=>{
 const url=URL.createObjectURL(new Blob([code],{type:'text/javascript'}));
 try {window.reader=(await import(url)).virtual;} finally {URL.revokeObjectURL(url);}
},fs.readFileSync(bundle,'utf8'));
async function read(selector){
 return p.evaluate(async selector=>{
  const v=window.reader;
  await v.start({container:document.querySelector(selector)});
  try{
   for(let i=0;i<110;i++){
    if(await v.lastSpokenPhrase()==='end of document')return await v.spokenPhraseLog();
    await v.next();
   }
   return await v.spokenPhraseLog();
  }finally{await v.stop();}
 },selector);
}
const key=k=>p.keyboard.press(k);
const focused=selector=>p.evaluate(s=>document.activeElement.matches(s),selector);
assert.equal(await p.getByRole('main').count(),1);
const spoken=await read('#dd');
assert.ok(spoken.includes('link, Overview, current page'));
assert.ok(spoken.includes('heading, Overview, level 1'));
assert.ok(spoken.includes('button, System, pressed'));
assert.ok(spoken.includes('button, Filters, 1 control, not expanded'));
assert.equal(spoken.filter(v=>/^button, .* · Events [0-9]+, not pressed/.test(v)).slice(0,7).length,7);
assert.equal(await p.locator('#dd-bars').getByRole('button').count(),7);
await p.focus('#dd-bars button');
await key('Space');
assert.equal(await p.locator('#dd-bars button[aria-pressed=true]').count(),1);
assert.match(await p.locator('#dd-match').textContent(),/Matching events/);
await key('Space');
await p.focus('#dd-tools');
await key('Enter');
await key('Tab');
assert.ok(await focused('#dd-search'));
await p.keyboard.type('absent-record');
assert.match(await p.locator('#dd-match').textContent(),/Matching events · 0/);
await key('Tab');
assert.ok(await focused('#dd-filter'));
await key('Shift+Tab');
assert.ok(await focused('#dd-search'));
console.log('PASS Virtual reading, chart, filters and live status');
await p.setViewportSize({width:390,height:844});
for(let i=0;i<2;++i){
 await p.focus('#dd-menu');
 await key('Enter');
 assert.ok(await focused('nav a[aria-current=page]'));
 await key('Enter');
 await p.waitForFunction(()=>document.activeElement.matches('#dd h1'));
}
await p.focus('#dd-menu');
await key('Space');
await key('Tab');
assert.ok(await focused('nav a[href="#health"]'));
await key('Enter');
await p.waitForFunction(()=>document.activeElement.matches('#dd h1')&&document.activeElement.textContent==='Site Health');
assert.equal(await p.locator('#dd .dd-check:visible').count(),13);
assert.equal(await p.locator('#dd #dd-nav').isVisible(),false);
await p.focus('#dd-menu');
await key('Enter');
await key('Escape');
assert.ok(await focused('#dd-menu'));
console.log('PASS Keyboard menu, same route, focus return and section change');
await p.setViewportSize({width:1440,height:1000});
for(const href of await p.locator('#dd nav a').evaluateAll(a=>a.map(e=>e.hash))){
 await p.locator('#dd nav a[href="'+href+'"]').press('Enter');
 await p.waitForFunction(h=>document.querySelector('#dd nav a[aria-current=page]').hash===h,href);
 const tree=await p.locator('#dd').ariaSnapshot();
 assert.match(tree,/heading .+level=1/);
 assert.doesNotMatch(tree,/^\s*- (button|combobox|searchbox|spinbutton|checkbox|link)(?:$| \[|:)/m,href);
}
await p.locator('#dd input[name=days]').fill('8');
await p.locator('#dd input[name=days]').press('Enter');
await p.waitForURL(/saved=1#settings/);
assert.equal(JSON.parse(wp('option','get','dusk_doctor_settings','--format=json')).days,8);
await p.locator('#dd input[name=days]').fill('7');
await p.locator('#dd button[value=settings]').press('Enter');
await p.waitForLoadState('load');
assert.equal(JSON.parse(wp('option','get','dusk_doctor_settings','--format=json')).days,7);
assert.deepEqual(errors,[]);
console.log('PASS Twelve accessible section trees, named controls and keyboard settings');
const sent=[];
p.on('request',req=>{if(req.postData()?.includes('action=dusk_doctor_fault'))sent.push(req.postData());});
await p.evaluate(()=>{window.dispatchEvent(new CustomEvent('unhandledrejection',{detail:'private-fault-marker'}));});
await p.waitForTimeout(1200);
assert.equal(sent.length,1);
assert.ok(!sent[0].includes('private-fault-marker'));
const recorded=JSON.parse(wp('eval','echo wp_json_encode(array_slice(Dusk\\Doctor\\events(),0,5));'));
assert.ok(recorded.some(e=>e.kind==='javascript'));
assert.ok(!JSON.stringify(recorded).includes('private-fault-marker'));
console.log('PASS Browser fault recorded without message');
}finally{await browser.close()}
})().catch(e=>{console.error(e);process.exitCode=1}).finally(()=>server.kill());
