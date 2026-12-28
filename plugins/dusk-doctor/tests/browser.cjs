const {chromium}=require('playwright'),cp=require('node:child_process'),crypto=require('node:crypto'),fs=require('node:fs'),assert=require('node:assert/strict');
// Disposable fixture only, see QA.md. Run from the repository root.
if(process.env.DOCTOR_DISPOSABLE!=='yes') throw Error('Disposable site required');
const php=process.env.DOCTOR_PHP || 'php',site=process.env.DOCTOR_SITE,cli=process.env.DOCTOR_CLI;
const pass=crypto.randomUUID(),base='http://127.0.0.1:8894',dir='directory-assets/dusk-doctor/';
const wp=(...a)=>cp.execFileSync(php,[cli,'--path='+site,...a],{windowsHide:true}).toString().trim();
assert.equal(wp('option','get','home'),base);
assert.equal(wp('config','get','WP_ENVIRONMENT_TYPE'),'local');
wp('user','update','1','--user_pass='+pass,'--skip-email');
wp('user','meta','update','1','locale','de_DE');
const server=cp.spawn(php,['-S','127.0.0.1:8894','-t',site],{windowsHide:true,stdio:'ignore'});
(async()=>{
const browser=await chromium.launch({executablePath:process.env.DOCTOR_CHROME,headless:true});
try {
const p=await browser.newPage({viewport:{width:1440,height:1000}});
p.setDefaultTimeout(7500);
const errors=[];
p.on('pageerror',e=>errors.push(e.message));
const logo=fs.readFileSync('branding/logo.svg','utf8');
const pulse=fs.readFileSync('plugins/dusk-doctor/ui/pulse.svg','base64');
const banner=fs.readFileSync('plugins/dusk-doctor/tools/banner.svg','utf8').replace('pulse.svg','data:image/svg+xml;base64,'+pulse).replace('logo.svg','data:image/svg+xml;base64,'+Buffer.from(logo).toString('base64'));
for(const [kind,w,h] of [['icon',128,128],['icon',256,256],['banner',772,250],['banner',1544,500]]) {
  await p.setViewportSize({width:w,height:h});
  await p.setContent('<style>body{margin:0}svg{width:100%;height:100%;display:block}</style>'+(kind==='icon'?logo:banner));
  await p.screenshot({path:dir+kind+'-'+w+'x'+h+'.png',omitBackground:true});
}
await p.setViewportSize({width:1440,height:1000});
const page=base+'/wp-admin/admin.php?page=dusk-doctor';
assert.equal((await p.request.get(base+'/?rest_route=/dusk-doctor/v1/report')).status(),401);
await p.goto(base+'/wp-login.php');
await p.fill('#user_login','local');await p.fill('#user_pass',pass);await p.click('#wp-submit');
wp('eval-file','plugins/dusk-doctor/tests/history.php');
await p.goto(page);
await p.waitForTimeout(600);

await p.screenshot({path:'plugins/dusk-doctor/screenshots/doc-de.png'});
await p.click('#dd-mode [data-icon=dark]');
await p.mouse.move(0,0);
await p.screenshot({path:'plugins/dusk-doctor/screenshots/dark-de.png'});
await p.setViewportSize({width:390,height:900});
await p.screenshot({path:'plugins/dusk-doctor/screenshots/mobile-de.png'});
await p.setViewportSize({width:1440,height:1000});
await p.click('#dd-mode [data-icon=light]');
await p.click('#dd-tools');
assert.ok(await p.isVisible('#dd-search-tools'));
await p.click('#dd-tools');
assert.ok(!await p.isVisible('#dd-search-tools'));
const day=p.locator('#dd-bars button').nth(2);
await day.click();
assert.equal(await day.getAttribute('aria-pressed'),'true');
await day.click();
assert.match(await p.locator('#dd-state').innerText(),/Letzte Einträge/);
assert.equal((await p.request.post(base+'/wp-admin/admin-post.php',{form:{action:'dusk_doctor',task:'clear'}})).status(),403);
const clearForm={action:'dusk_doctor',task:'clear',_wpnonce:await p.locator('#dd [name=_wpnonce]').inputValue()};
assert.equal((await p.request.post(base+'/wp-admin/admin-post.php',{form:clearForm})).status(),403);
await p.click('#dd a[href="#conflicts"]');
const submitProbe=async fields=>p.request.post(base+'/wp-admin/admin-ajax.php',{form:{action:'dusk_doctor_probe',_ajax_nonce:await p.evaluate(()=>duskDoctor.ajax),...fields}});
assert.equal((await submitProbe({'skip[]':'dusk-doctor/dusk-doctor.php'})).status(),400);
assert.equal((await submitProbe({theme:'missing-test-theme'})).status(),403);
const grant=await (await submitProbe({})).json();
assert.ok(grant.success);
const control=await (await submitProbe({ticket:grant.data})).json();
assert.ok(control.success && control.data.active.includes('plugin-check/plugin.php'));
assert.equal(control.data.theme,wp('option','get','stylesheet'));
await p.check('#dd input[value^="plugin-check/"]');
const visitor=await browser.newPage();
const marker=base+'/?doctor_fixture=1';
assert.equal(await (await visitor.goto(marker)).text(),'present');
const second=await browser.newPage();
assert.equal((await second.request.post(base+'/wp-admin/admin-ajax.php',{form:{action:'dusk_doctor_probe',ticket:'invalid'}})).status(),400);
const ajaxResponses=[];
p.on('response',async r=>{
 if(r.url().endsWith('admin-ajax.php') && r.request().postData()?.includes('action=dusk_doctor_probe')) {console.log('Probe HTTP',r.status());ajaxResponses.push(await r.json());}
});
const original=wp('option','get','stylesheet');
await p.selectOption('#dd-theme','twentytwentyfour');
await p.click('#dd-probe');
await p.waitForFunction(()=>document.querySelector('#dd-results').textContent.includes('→'));
console.log(await p.locator('#dd-results').innerText());
assert.match(await p.locator('#dd-results').innerText(),/Test 1 /);
assert.equal(await (await visitor.goto(marker)).text(),'present');
assert.equal(ajaxResponses.length,2);
assert.equal(ajaxResponses[1].data.theme,'twentytwentyfour');
assert.equal(wp('option','get','stylesheet'),original);
assert.deepEqual(ajaxResponses[1].data.active,['dusk-doctor/dusk-doctor.php']);
const replay=await p.request.post(base+'/wp-admin/admin-ajax.php',{form:{action:'dusk_doctor_probe',ticket:ajaxResponses[0].data,_ajax_nonce:await p.evaluate(()=>duskDoctor.ajax)}});
assert.equal(replay.status(),409);
assert.match(wp('option','get','active_plugins','--format=json'),/plugin-check/);
await p.click('#dd a[href="#diagnostics"]');
const download=p.waitForEvent('download');
await p.click('#dd button[value=export]');
assert.ok(JSON.parse(fs.readFileSync(await (await download).path(),'utf8')).events.length);
await p.click('#dd a[href="#database"]');
await p.locator('#dd button[value="sample"]').click();
await p.waitForSelector('#dd-stream .dd-event');
await p.click('#dd a[href="#settings"]');await p.fill('#dd input[name=days]','7');
await p.click('#dd button[value=settings]');await p.waitForSelector('#dd button[value=settings]');
assert.equal(wp('option','get','dusk_doctor_settings','--format=json').includes('"days":7'),true);
wp('user','meta','update','1','locale','en_US');
await p.goto(page);await p.click('#dd-mode [data-icon=dark]');await p.waitForSelector('#dd-stream .dd-event');
assert.equal(await p.locator('#dd h1').innerText(),'Overview');
await p.screenshot({path:'plugins/dusk-doctor/screenshots/doc-en.png'});
for(const panel of ['health','recovery']){
 await p.click('#dd nav a[href="#'+panel+'"]');
 await p.waitForSelector('#dd section[data-panel~="'+panel+'"]');
 await p.mouse.move(0,0);
 await p.screenshot({path:'plugins/dusk-doctor/screenshots/'+panel+'-en.png'});
}
await p.click('#dd nav a[href="#overview"]');
await p.addScriptTag({path:require.resolve('axe-core/axe.min.js')});
const issues=[];
async function audit(mode){
 const violations=await p.evaluate(async()=> (await axe.run('#dd',{runOnly:['wcag2a','wcag2aa','wcag21a','wcag21aa']})).violations.map(v=>[v.id,v.nodes.slice(0,2).map(n=>n.target)]));
 if(violations.length)issues.push([mode,violations]);
}
for(const mode of ['light','auto','dark']){
 await p.click('#dd-mode [data-icon='+mode+']');
 await audit(mode);
}
await p.setViewportSize({width:768,height:1024});
await p.focus('#dd-menu');
await p.keyboard.press('Enter');
assert.ok(await p.isVisible('#dd nav'));
await p.focus('#dd nav a');
await p.keyboard.press('Escape');
assert.ok(await p.locator('#dd-menu').evaluate(n=>n===document.activeElement));
assert.ok(!await p.isVisible('#dd nav'));
if(!await p.isVisible('#dd nav'))await p.click('#dd-menu');
await p.click('#dd nav a[href="#health"]');
assert.equal(await p.locator('.dd-check').count(),13);
if(!await p.isVisible('#dd nav'))await p.click('#dd-menu');
await p.click('#dd nav a[href="#overview"]');
await p.setViewportSize({width:390,height:844});await p.screenshot({path:'plugins/dusk-doctor/screenshots/doc-mobile.png'});
for(const dir of ['ltr','rtl']){
await p.locator('html').evaluate((n,d)=>n.dir=d,dir);
for(const href of await p.locator('#dd nav a').evaluateAll(a=>a.map(e=>e.hash))){
if(!await p.isVisible('#dd nav'))await p.click('#dd-menu');
await p.click('#dd nav a[href="'+href+'"]');
if(dir==='ltr')await audit(href);
assert.equal(await p.locator('.dd-hero b').evaluate(n=>getComputedStyle(n).direction),'ltr');
assert.ok(await p.locator('#dd').evaluate(n=>n.scrollWidth<=n.clientWidth+1),dir+href);
}}
await p.evaluate(()=>{for(const n of document.querySelectorAll('#dd nav a,#dd h1,#dd h2'))n.append(' Überwachungsbenachrichtigungseinstellungen '.repeat(2));});
await p.click('#dd-menu');
assert.ok(await p.locator('#dd').evaluate(n=>n.scrollWidth<=n.clientWidth+1));
assert.deepEqual(errors,[]);
console.log(JSON.stringify(issues));assert.deepEqual(issues,[]);console.log('PASS');
}finally{await browser.close()}
})().catch(e=>{console.error(e);process.exitCode=1}).finally(()=>server.kill());
