(() => {
'use strict';
const app = document.getElementById('dusk-backup');
const config = window.duskBackup;
let de = (localStorage.duskLang || config.lang) === 'de';
let theme = localStorage.duskTheme || 'system';
const system = matchMedia('(prefers-color-scheme: dark)');
function applyTheme() {
    const requested=localStorage.duskLang||config.locale||config.lang;
    try {app.lang=Intl.getCanonicalLocales(requested.replaceAll('_','-'))[0]||'en';}
    catch {app.lang=config.lang||'en';}
    if(localStorage.duskLang)app.dir='ltr';else app.removeAttribute('dir');
    app.classList.toggle('dark',theme==='dark'||(theme==='system'&&system.matches));
}
system.addEventListener('change',applyTheme);
let tab = 'home', data, active = false, fault = '', notice = '', filter = 'all', days = 14;
const __ = (source, domain) => [source, localStorage.duskLang ? source : wp.i18n.__(source,domain)];
const t = ([source,value], german) => escape(de && source===value ? german : value);
const escape = s => String(s ?? '').replace(/[&<>"']/g, c => '&#'+c.charCodeAt(0)+';');
const labels = () => ({
    ready:t(__('Connected','dusk-backup'),'Verbunden'),offline:t(__('Offline','dusk-backup'),'Offline'),running:t(__('Transferring','dusk-backup'),'Übertragung läuft'),
    push:t(__('Send to storage','dusk-backup'),'An Speicher senden'),fetch:t(__('Fetch archive','dusk-backup'),'Archiv abrufen'),
    remove_plan:t(__('Delete schedule','dusk-backup'),'Zeitplan löschen'),
    compare:t(__('Compare snapshots','dusk-backup'),'Sicherungen vergleichen'),
    queued:t(__('Queued','dusk-backup'),'In Warteschlange'), cancelled:t(__('Cancelled','dusk-backup'),'Abgebrochen'), queue:t(__('Background backup','dusk-backup'),'Hintergrundsicherung'), step:t(__('Continue','dusk-backup'),'Fortsetzen'), cancel:t(__('Cancel','dusk-backup'),'Abbrechen'),
    migration:t(__('Migration','dusk-backup'),'Migration'), imported:t(__('Imported','dusk-backup'),'Importiert'), system:t(__('System','dusk-backup'),'System'), dark:t(__('Dark','dusk-backup'),'Dunkel'), light:t(__('Light','dusk-backup'),'Hell'), log:t(__('Activity','dusk-backup'),'Aktivität'), home:t(__('Overview','dusk-backup'),'Übersicht'), list:t(__('Backups','dusk-backup'),'Backups'), plan:t(__('Schedule','dusk-backup'),'Zeitplan'),
    tools:t(__('Storage & system','dusk-backup'),'Speicher & System'), create:t(__('Create backup','dusk-backup'),'Backup erstellen'),
    full:t(__('Entire site','dusk-backup'),'Gesamte Website'), files:t(__('Files','dusk-backup'),'Dateien'), database:t(__('Database','dusk-backup'),'Datenbank'),
    download:t(__('Download','dusk-backup'),'Herunterladen'), verify:t(__('Verify','dusk-backup'),'Prüfen'), restore:t(__('Restore','dusk-backup'),'Wiederherstellen'), delete:t(__('Delete','dusk-backup'),'Löschen'),
    scheduled:t(__('Scheduled','dusk-backup'),'Geplant'), safety:t(__('Safety copy','dusk-backup'),'Sicherheitskopie'),
    all:t(__('All types','dusk-backup'),'Alle Typen'), off:t(__('Off','dusk-backup'),'Aus'), hourly:t(__('Hourly','dusk-backup'),'Stündlich'),
    daily:t(__('Daily','dusk-backup'),'Täglich'), weekly:t(__('Weekly','dusk-backup'),'Wöchentlich'), monthly:t(__('Monthly','dusk-backup'),'Monatlich'),
    custom:t(__('Custom','dusk-backup'),'Individuell'), building:t(__('Collecting files','dusk-backup'),'Dateien erfassen'),
    checking:t(__('Verifying integrity','dusk-backup'),'Integrität prüfen'), starting:t(__('Starting','dusk-backup'),'Starten'),
    restoring:t(__('Restoring','dusk-backup'),'Wiederherstellung läuft'), done:t(__('Completed','dusk-backup'),'Abgeschlossen'),
    error:t(__('Failed','dusk-backup'),'Fehlgeschlagen')
});
const paths = {
    home:'M3 3h7v7H3z M14 3h7v7h-7z M3 14h7v7H3z M14 14h7v7h-7z',
    log:'M2 12h5l3-8 4 16 3-8h5', list:'M3 5h18v6H3z M3 14h18v6H3z M6 8h1 M6 17h1',
    plan:'M4 5h16v16H4z M4 10h16 M8 3v4 M16 3v4',
    tools:'M3 14l3-10h12l3 10v6H3z M3 14h18 M6 17h1 M10 17h1',
    create:'M12 5v14 M5 12h14', verify:'M3 12l6 6L21 5',
    download:'M12 3v12 M6 9l6 6 6-6 M4 15v5h16v-5', restore:'M3 4v6h6 M3 10a9 9 0 1 1 2 8 M12 7v5l4 2',
    delete:'M4 6h16 M6 6l1 15h10l1-15 M9 6V3h6v3 M10 10v7 M14 10v7',
    migration:'M3 7h17l-4-4 M21 17H4l4 4', theme:'M21 13A9 9 0 0 1 11 3a9 9 0 1 0 10 10Z',
    locale:'M3 12h18 M12 3a9 9 0 1 0 0 18a9 9 0 1 0 0-18 M12 3c-6 5-6 13 0 18c6-5 6-13 0-18',
    close:'M6 6l12 12 M18 6L6 18', clock:'M12 7v5l3 2 M21 12a9 9 0 1 1-18 0 9 9 0 1 1 18 0'
};
const icon = name => paths[name] ? `<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="${paths[name]}"/></svg>` : '';
const button = (action, text, cls='', id='') => `<button type="button" class="${cls}" data-action="${action}" data-id="${escape(id)}" aria-label="${text}" title="${text}">${icon(action)}${cls.includes('square')?'':text}</button>`;
const date = stamp => stamp ? new Date(stamp*1000).toLocaleString(app.lang,{day:'2-digit', month:'short',hour:'2-digit',minute:'2-digit'}) : '—';
function siteTime(stamp){
    if(!stamp)return '—';
    const zone=data.timezone||'UTC';
    const match=/^([+-])([0-9]{2}):([0-9]{2})$/.exec(zone);
    const minutes=match?(match[1]==='-'?-1:1)*(Number(match[2])*60+Number(match[3])):0;
    try {
        return new Date((stamp+minutes*60)*1000).toLocaleString(app.lang,{day:'2-digit',month:'short',hour:'2-digit',minute:'2-digit',timeZone:match?'UTC':zone})+' · '+escape(zone);
    } catch {return date(stamp);}
}
const bytes = n => {
    const i = Math.min(4, Math.floor(Math.log(Math.max(1,n))/Math.log(1024)));
    return (n/1024**i).toLocaleString(app.lang,{maximumFractionDigits:1})+' '+['B','KB','MB','GB','TB'][i];
};
const options = (values, value) => values.map(v => `<option value="${v}" ${v===value?'selected':''}>${labels()[v]}</option>`).join('');
const sum = rows => rows.reduce((a,b)=>a+b.size,0);
const modes = ['full','database','files'];
function message(code) {
    return ({
        rollback:t(__('Rollback was incomplete. Stop writes and inspect the safety copy.','dusk-backup'),'Rollback unvollständig. Schreibzugriffe stoppen und Sicherheitskopie prüfen.'),
        serialized:t(__('Unsupported serialized data. No database changes committed.','dusk-backup'),'Nicht unterstützte Serialisierung. Datenbankänderungen wurden verworfen.'),
        origin:t(__('Check the source archive, its version and the SHA-256 configured on this host.','dusk-backup'),'Quellarchiv, Formatversion und den auf dem Zielserver hinterlegten SHA-256-Wert prüfen.'),
        vault:t(__('Set DUSK_BACKUP_DIR to a private writable directory outside DUSK_BACKUP_PUBLIC_ROOT in wp-config.php. Define both paths.','dusk-backup'),'In wp-config.php beide Pfade setzen. DUSK_BACKUP_DIR muss ein beschreibbarer privater Ordner außerhalb von DUSK_BACKUP_PUBLIC_ROOT sein.'),
        network:t(__('Use the main site of a single network and a recovery point with the same scope.','dusk-backup'),'Hauptwebsite eines einzelnen Netzwerks und Sicherung mit passendem Geltungsbereich verwenden.'),
        sodium:t(__('Enable the PHP Sodium extension.','dusk-backup'),'PHP-Sodium-Erweiterung aktivieren.'),
        zip:t(__('Enable the PHP ZIP extension.','dusk-backup'),'PHP-ZIP-Erweiterung aktivieren.'),
        space:t(__('Free more disk space.','dusk-backup'),'Mehr Speicherplatz freigeben.'),
        key:t(__('Check the archive password and vault key.','dusk-backup'),'Archivpasswort und Tresorschlüssel prüfen.'),
        interrupted:t(__('A restore was interrupted. Check the original site, vault and safety copy before replay.','dusk-backup'),'Wiederherstellung unterbrochen. Prüfe Website, Speicher und Sicherheitskopie vor dem Neustart.'),
        remote:t(__('Check the storage worker, its credentials and the remote archive.','dusk-backup'),'Prüfe den Speicherdienst, seine Zugangsdaten und das externe Archiv.'),
        schedule:t(__('Check the name, recurrence and WordPress cron settings.','dusk-backup'),'Prüfe Namen, Wiederholung und WordPress-Cron-Einstellungen.'),
        busy:t(__('Another job holds the lock.','dusk-backup'),'Ein anderer Auftrag läuft.'),
        invalid:t(__('Archive or checksum invalid. Verify your recovery point.','dusk-backup'),'Archiv oder Prüfsumme ungültig. Wiederherstellungspunkt prüfen.'),
        schema:t(__('Table selection or schema incompatible.','dusk-backup'),'Tabellenauswahl oder Schema inkompatibel.'),
        write:t(__('Check file permissions and disk capacity.','dusk-backup'),'Schreibrechte und Speicherplatz prüfen.'),
        path:t(__('Unsafe path or link detected.','dusk-backup'),'Unsicherer Pfad oder Link erkannt.'),
        database:t(__('Database operation failed. Check the database log.','dusk-backup'),'Datenbankvorgang fehlgeschlagen. Datenbankprotokoll prüfen.')
    })[code] || t(__('Request failed. Check access and job status before retrying.','dusk-backup'),'Anfrage fehlgeschlagen. Vor einem neuen Versuch Zugriff und Auftragsstatus prüfen.');
}
function chart(rows) {
    const points = Array.from({length:days},(_,i)=>{
        const start = new Date();
        start.setHours(0,0,0,0);
        start.setDate(start.getDate()-days+i+1);
        const end = new Date(start);
        end.setDate(end.getDate()+1);
        const items = rows.filter(r=>r.time*1000>=start && r.time*1000<end);
        return {day:start.toLocaleDateString(app.lang,{day:'2-digit',month:'short'}),total:sum(items),count:items.length};
    });
    const peak = Math.max(1,...points.map(p=>p.total));
    return `<section class="plot"><header><h2>${t(__('Backup history','dusk-backup'),'Backup-Verlauf')}</h2>${button('days',days+' '+t(__('days','dusk-backup'),'Tage')+' ↔')}</header>
    <div class="bars">${points.map(p=>{
        const count = localStorage.duskLang ? (p.count===1?'Backup':'Backups') : wp.i18n._n('Backup','Backups',p.count,'dusk-backup');
        const info=p.day+' · '+p.count.toLocaleString(app.lang)+' '+escape(count)+' · '+bytes(p.total);
        return `<button data-action="point" aria-label="${info}" title="${info}"><i style="height:${100*p.total/peak}%"></i></button>`;
    }).join('')}</div><footer><span>${points[0].day}</span><b id="detail" aria-live="polite">${bytes(points.reduce((a,b)=>a+b.total,0))}</b><span>${points.at(-1).day}</span></footer></section>`;
}
function comparePoints(rows) {
    const modal=app.querySelector('dialog'), l=labels();
    const groups=new Map();
    for(const row of rows){
        const key=row.mode+!!row.network;
        groups.set(key,(groups.get(key)||0)+1);
    }
    const available=rows.filter(r=>groups.get(r.mode+!!r.network)>1);
    const choice=r=>`<option value="${escape(r.id)}">${date(r.time)} · ${l[r.mode]} · ${escape(r.id.slice(-6))}</option>`;
    modal.innerHTML=`<header><h2 id="modal-heading">${l.compare}</h2>${button('close',t(__('Close','dusk-backup'),'Schließen'),'square')}</header>
    <div class="compare-grid"><label>${t(__('Selected snapshot','dusk-backup'),'Ausgewählte Sicherung')}<select id="to">${available.map(choice).join('')}</select></label>
    <label>${t(__('Compare with','dusk-backup'),'Vergleichen mit')}<select id="from"></select></label></div>
    <p>${t(__('Only archived contents are compared. Different filters can explain missing entries.','dusk-backup'),'Verglichen werden die Archivinhalte. Unterschiedliche Filter können fehlende Einträge erklären.')}</p>
    ${button('inspect',l.compare,'primary')}<div role="status" aria-live="polite" id="changes"></div>`;
    const from=modal.querySelector('#from'), to=modal.querySelector('#to'), output=modal.querySelector('#changes');
    const reset=()=>{
        const selected=available.find(r=>r.id===to.value);
        from.innerHTML=available.filter(r=>r.id!==selected.id && r.mode===selected.mode && !!r.network===!!selected.network).map(choice).join('');
        if(available.some(r=>r.id===selected.parent && r.mode===selected.mode && !!r.network===!!selected.network))from.value=selected.parent;
        output.replaceChildren();
    };
    reset();
    to.onchange=reset;
    from.onchange=()=>output.replaceChildren();
    const inspect=modal.querySelector('[data-action=inspect]');
    const show=async offset=>{
        if(inspect.disabled)return;
        inspect.disabled=to.disabled=from.disabled=true;
        output.innerHTML=`<p>${l.checking}</p><progress aria-label="${l.checking}"></progress>`;
        try {
            const result=await request({action:'compare',id:to.value,parent:from.value,offset});
            const labelsByStatus={
                added:t(__('Added','dusk-backup'),'Hinzugefügt'),
                modified:t(__('Modified','dusk-backup'),'Geändert'),
                removed:t(__('Missing','dusk-backup'),'Fehlend')
            };
            const fmt=n=>n.toLocaleString(app.lang);
            const end=offset+result.entries.length;
            output.innerHTML=`<div class="change-summary">${Object.entries(result.counts).map(([key,count])=>`<div><small>${labelsByStatus[key]}</small><b>${fmt(count)}</b></div>`).join('')}</div>
            <p>${t(__('Changed tables','dusk-backup'),'Geänderte Tabellen')} · ${fmt(result.tables)} · Δ ${result.bytes<0?'−':'+'}${bytes(Math.abs(result.bytes))}</p>
            ${result.entries.map(entry=>`<div class="change-line"><b>${labelsByStatus[entry.status]}</b><span>${l[entry.type]} · <bdi>${escape(entry.path)}</bdi></span><small>${bytes(entry.before)} → ${bytes(entry.after)}</small></div>`).join('') || `<p>${t(__('Identical contents','dusk-backup'),'Identische Inhalte')}</p>`}
            <footer>${offset?button('backpage',t(__('Previous','dusk-backup'),'Zurück')):''}<span>${fmt(end)} / ${fmt(result.total)}</span>${end<result.total?button('nextpage',t(__('Next','dusk-backup'),'Weiter')):''}</footer>`;
            if(offset)output.querySelector('[data-action=backpage]').onclick=()=>show(Math.max(0,offset-50));
            if(end<result.total)output.querySelector('[data-action=nextpage]').onclick=()=>show(end);
        } catch(e) { output.innerHTML=message(e.message); }
        finally { inspect.disabled=to.disabled=from.disabled=false; modal.scrollTop=0; }
    };
    inspect.onclick=()=>show(0);
    modal.onclose=()=>{modal.classList.remove('comparison');modal.onclose=null;};
    modal.classList.add('comparison');
    modal.showModal();
}
function history(rows) {
    const l=labels();
    const filtered=rows.filter(r=>filter==='all'||r.mode===filter);
    return `<section><header><h2>${t(__('Recovery points','dusk-backup'),'Wiederherstellungspunkte')}</h2>
    ${!data.pending && new Set(rows.map(r=>r.mode+!!r.network)).size<rows.length?button('compare',l.compare,'tint'):''}
    <select aria-label="${l.all}"  id="filter">${options(['all',...modes],filter)}</select></header>
    ${filtered.map(r=>`<article><div><strong>${l[r.mode]}</strong><small>${date(r.time)} · ${r.kind==='create'?t(__('Manual','dusk-backup'),'Manuell'):l[r.kind]}</small></div>
    <div>${bytes(r.size)}<small>${r.encrypted?'AES-256':'ZIP'} · ${r.count} ${t(__('entries','dusk-backup'),'Einträge')}${r.parent?' · '+(r.reused+(r.reused_tables||0)).toLocaleString(app.lang)+' '+t(__('reused','dusk-backup'),'wiederverwendet'):''}</small></div>
    <details><summary>SHA-256</summary>${r.stage?`<p>${t(__('Staging export. Use the promotion command with reviewed paths.','dusk-backup'),'Staging-Export. Verwende den Übertragungsbefehl mit geprüften Pfaden.')}</p><code>${escape(r.id)}</code>`:''}<code>${escape(r.sha256)}</code></details>
    <div class="actions">${['download','verify','restore','delete'].filter(a=>!r.stage||a!=='restore').map(a=>button(a,l[a],a==='restore'?'tint':'square',r.id)).join('')}</div></article>`).join('') || `<p>${t(__('No matching backups. Create a backup or change the filter.','dusk-backup'),'Keine passenden Backups. Erstelle ein Backup oder ändere den Filter.')}</p>`}</section>`;
}
let profile='';
function planner(){
    const l=labels();
    const names=t(__('Default schedule','dusk-backup'),'Standardzeitplan');
    const add=t(__('New schedule','dusk-backup'),'Neuer Zeitplan');
    const selected=data.profiles.find(p=>p.profile===profile);
    const heading=selected?(selected.name?escape(selected.name):names):add;
    return `<section class="plans"><header><h2>${l.plan}</h2>${button('addplan',add,'tint')}</header>
    <div class="plans-grid"><div class="plans-list">${data.profiles.map(p=>`<button data-action="pickplan" data-id="${escape(p.profile)}" aria-pressed="${p.profile===profile}"><b>${p.name?escape(p.name):names}</b><small>${l[p.mode||'full']} · ${l[p.interval||'off']}</small>${p.next?`<small>${siteTime(p.next)}</small>`:''}</button>`).join('')}</div>
    <div><h3>${heading}</h3>${selected?.profile?`<code>${escape(selected.profile)}</code>`:''}${form(true)}
    ${selected?.profile?button('remove_plan',l.remove_plan,'',profile):''}</div></div></section>`;
}
function adjustPlan(){
    const interval=app.querySelector('[name=interval]')?.value;
    if(!interval)return;
    for(const input of app.querySelectorAll('[data-intervals]')){
        input.hidden=!input.dataset.intervals.split(' ').includes(interval);
        for(const field of input.querySelectorAll('input,select'))field.disabled=input.hidden;
    }
}
function form(planning) {
    const l=labels(), p=(planning?data.profiles.find(r=>r.profile===profile):data.plan) || {};
    const field=(name,title)=>`<label>${title}<textarea name="${name}" rows="3">${escape((p[name]||[]).join('\n'))}</textarea></label>`;
    return `<form data-task="${planning?'plan':'create'}">
    ${planning?`<input type="hidden" name="profile" value="${escape(profile)}">
    <label>${t(__('Schedule name','dusk-backup'),'Name des Zeitplans')}<input type="text" name="name" ${profile?'required':''} value="${escape(p.name||'')}"></label>`:''}
    <label>${t(__('Scope','dusk-backup'),'Umfang')}<select name="mode">${options(modes,p.mode||'full')}</select></label>
    ${!planning?`<fieldset id="worker"><label><input type="checkbox" name="worker" checked> ${t(__('Run in the background with WP-Cron','dusk-backup'),'Im Hintergrund mit WP-Cron ausführen')}</label>
    <label>${t(__('Incremental backup','dusk-backup'),'Inkrementelle Sicherung')}<select name="parent"><option value="">${t(__('Start from scratch','dusk-backup'),'Ohne Ausgangssicherung')}</option>${data.items.filter(r=>!r.origin && r.mode!=='database' && r.encrypted===data.encrypted).map(r=>`<option value="${escape(r.id)}">${date(r.time)} · ${l[r.mode]} · ${bytes(r.size)}</option>`).join('')}</select></label>
    <small>${t(__('Reuses unchanged ZIP entries. Each result is independently restorable.','dusk-backup'),'Unveränderte ZIP-Einträge werden wiederverwendet. Jedes Ergebnis ist unabhängig wiederherstellbar.')}</small></fieldset>`:''}
    ${planning?`<label>${t(__('Frequency','dusk-backup'),'Häufigkeit')}<select name="interval">${options(['off','hourly','daily','weekly','monthly','custom'],p.interval||'off')}</select></label>
    <label data-intervals="daily weekly monthly">${t(__('Site time · monthly runs on day one','dusk-backup'),'Website-Zeit · monatlich am ersten Tag')}<input type="time" name="at" value="${escape(p.at||'')}" ${profile?'required':''}></label>
    <label data-intervals="weekly">${t(__('Weekday','dusk-backup'),'Wochentag')}<select name="weekday">${Array.from({length:7},(_,i)=>`<option value="${i+1}" ${i+1===(p.weekday||1)?'selected':''}>${new Date(2024,0,i+1).toLocaleDateString(app.lang,{weekday:'long'})}</option>`).join('')}</select></label>
    <label data-intervals="custom">${t(__('Custom interval in hours','dusk-backup'),'Individuelles Intervall in Stunden')}<input type="number" min="1" name="hours" value="${Number(p.hours||12)}"></label>
    <label>${t(__('Keep scheduled copies (0 = all)','dusk-backup'),'Geplante Kopien behalten (0 = alle)')}<input type="number" min="0" name="keep" value="${Number(p.keep||0)}"></label>
    <label><input type="checkbox" name="mail" ${p.mail?'checked':''}> ${t(__('Email the administrator','dusk-backup'),'Administrator per E-Mail informieren')}</label>`:''}
    <details><summary>${t(__('File and table filters','dusk-backup'),'Datei- und Tabellenfilter')}</summary>
    ${field('exclude',t(__('Exclude exact relative paths, one per line','dusk-backup'),'Relative Pfade ausschließen, einer pro Zeile'))}
    ${field('tables',t(__('Include tables, one per line. Blank includes all site tables.','dusk-backup'),'Tabellen einschließen, eine pro Zeile. Leer für alle Website-Tabellen.'))}</details>
    <p>${data.encrypted?'AES-256':t(__('Local ZIP without encryption','dusk-backup'),'Lokales ZIP ohne Verschlüsselung')}</p>
    <button class="primary">${planning?t(__('Save schedule','dusk-backup'),'Zeitplan speichern'):l.create}</button></form>`;
}
function migration(rows) {
    const imported=rows.filter(r=>r.kind==='imported');
    return `<section class="migrate"><h2>${t(__('Move a site','dusk-backup'),'Website umziehen')}</h2>
    <ol><li><b>${t(__('Authorize the source','dusk-backup'),'Quelle freigeben')}</b>
    <p>${t(__('Set DUSK_BACKUP_IMPORT_SHA256 on this server to the digest from the trusted source dashboard. Never use a digest supplied by an unknown sender.','dusk-backup'),'Setze DUSK_BACKUP_IMPORT_SHA256 auf diesem Server auf die Prüfsumme aus dem vertrauenswürdigen Quell-Dashboard. Keine Prüfsumme aus unbekannter Quelle verwenden.')}</p>
    ${data.import?'<code>'+escape(data.import)+'</code>':''}</li>
    <li><b>${t(__('Transfer and verify','dusk-backup'),'Übertragen und prüfen')}</b>
    ${data.import?`<label class="drop">${icon('migration')}${t(__('Drop a DUSK ZIP here or select a file','dusk-backup'),'DUSK-ZIP hier ablegen oder Datei auswählen')}<input type="file" id="archive" accept=".zip,application/zip"></label>`:`<p>${t(__('Waiting for server authorization.','dusk-backup'),'Wartet auf Freigabe am Server.')} ${button('reload',t(__('Check again','dusk-backup'),'Erneut prüfen'))}</p>`}</li>
    <li><b>${t(__('Review and restore','dusk-backup'),'Kontrollieren und wiederherstellen')}</b>
    <p>${t(__('Only restore trusted code. Use matching schemas. Keep the target configuration. Imported users will replace local users. Remove the authorization after transfer.','dusk-backup'),'Nur vertrauenswürdigen Code mit passenden Tabellenschemata wiederherstellen. Die Zielkonfiguration bleibt erhalten. Importierte Konten ersetzen lokale Benutzer. Freigabe nach Übertragung entfernen.')}</p></li></ol></section>
    ${imported.length?history(imported):''}`;
}
async function upload(file) {
    if(active || !file || !data.import) return;
    if(!file.size || !/\.zip$/i.test(file.name)){fault='invalid';render();return;}
    active=true;
    fault=notice='';
    const status=app.querySelector('#job');
    try {
        const checkpoint=await request({action:'uploaded',size:file.size});
        let offset=Number(checkpoint.offset);
        if(!Number.isSafeInteger(offset)||offset<0||offset>=file.size)throw new Error('invalid');
        if(offset&&!confirm(t(__('Continue the interrupted upload? Cancel to restart from zero.','dusk-backup'),'Unterbrochene Übertragung fortsetzen? Abbrechen startet von vorn.')+' · '+bytes(offset)))offset=0;
        while(offset<file.size) {
            status.innerHTML='<section>'+escape(file.name)+' · '+Math.floor(100*offset/file.size)+'%<progress aria-label="'+t(__('Upload','dusk-backup'),'Übertragung')+'" max="'+file.size+'" value="'+offset+'"></progress></section>';
            const chunk=file.slice(offset,offset+1048576);
            const response=await fetch(config.transfer,{method:'POST',headers:{'X-WP-Nonce':config.nonce,'Content-Type':'application/octet-stream','X-Dusk-Offset':String(offset),'X-Dusk-Size':String(file.size)},body:chunk});
            const result=await response.json();
            if(!response.ok || result.offset!==offset+chunk.size) throw new Error(String(result.code).replace('dusk_backup_',''));
            offset=result.offset;
        }
        data=await request();
        filter='all';
        notice=t(__('Verified. Select Restore below to continue.','dusk-backup'),'Geprüft. Zum Fortfahren unten Wiederherstellen wählen.');
    } catch(e) {fault=e.message||'error';}
    finally {active=false;render();}
}
for(const type of ['dragover','dragleave','drop'])app.addEventListener(type,e=>{
    const zone=e.target.closest('.drop');
    if(!zone)return;
    e.preventDefault();
    zone.classList.toggle('over',type==='dragover');
    if(type==='drop')upload(e.dataTransfer.files[0]);
});
const providers={drive:'Google Drive',dropbox:'Dropbox',onedrive:'OneDrive',aws:'Amazon S3',azure:'Azure Blob Storage',r2:'Cloudflare R2',spaces:'DigitalOcean Spaces',dreamobjects:'DreamObjects',gcs:'Google Cloud Storage',wasabi:'Wasabi',b2:'Backblaze B2',vultr:'Vultr',s3:'S3'};
function accounts(){
    if(!data.accounts?.length)return '';
    const actions={
        authorize:t(__('Authorize account','dusk-backup'),'Konto autorisieren'),
        pause:t(__('Pause transfers','dusk-backup'),'Übertragungen pausieren'),
        enable:t(__('Enable transfers','dusk-backup'),'Übertragungen aktivieren'),
        disconnect:t(__('Disconnect locally','dusk-backup'),'Lokal trennen')
    };
    return `<section><h2>${t(__('Storage accounts','dusk-backup'),'Speicherkonten')}</h2>${data.accounts.map(account=>{
        const state=account.mode==='active'?labels().ready:account.mode==='paused'?t(__('Paused','dusk-backup'),'Pausiert'):t(__('Authorization required','dusk-backup'),'Autorisierung erforderlich');
        const operations=account.mode==='detached'?['authorize']:[account.mode==='active'?'pause':'enable',...(account.oauth?['disconnect']:[])];
        return `<div class="account-row"><div><strong>${escape(account.alias)}</strong><small>${escape(providers[account.provider])} · ${account.queued?labels().queued:state}</small></div>
        ${account.error?`<p role="alert">${message('remote')}</p>`:''}
        <div class="actions">${!account.queued&&!data.stage&&location.protocol==='https:'?operations.map(op=>button(op,actions[op],'tint',account.alias)).join(''):''}</div></div>`;
    }).join('')}</section>`;
}
async function accountAction(operation,alias,values={}){
    active=true;
    try{
        const result=await request({action:'account',operation,alias,confirm:alias,...values});
        if(operation==='authorize'){
            const url=new URL(result.url);
            if(url.protocol!=='https:'||!['accounts.google.com','www.dropbox.com','login.microsoftonline.com'].includes(url.hostname))throw new Error('remote');
            sessionStorage.duskAccount=alias;
            location.assign(url.href);
            return;
        }
        notice=labels().queued;
        fault='';
        data=await request();
    }catch{fault='remote';}
    finally{active=false;render();}
}
function connection(){
    return `<section class="connector"><h2>${t(__('Connect cloud storage','dusk-backup'),'Cloud-Speicher verbinden')}</h2>
    <label>${t(__('Provider','dusk-backup'),'Anbieter')} <select id="provider">${Object.entries(providers).map(([id,name])=>`<option value="${id}">${name}</option>`).join('')}</select></label>
    <p>${t(__('Open the connection editor from the recovery kit on your computer. Replace the example path with a private folder outside WordPress.','dusk-backup'),'Starte den Verbindungsdialog aus dem Wiederherstellungspaket auf deinem Rechner. Ersetze den Beispielpfad durch einen privaten Ordner außerhalb von WordPress.')}</p>
    <code dir="ltr" id="command"></code><p id="requirements" aria-live="polite"></p>
    <p>${t(__('Transfer the private profile to the worker host securely. Run the worker regularly with the chosen name.','dusk-backup'),'Übertrage das private Profil sicher auf den Server. Starte den Dienst dort regelmäßig mit dem gewählten Namen.')}</p>
    <code dir="ltr">python3 configure.py /private/profiles --worker example --vault /private/vault</code>
    ${button('reload',t(__('Check connection','dusk-backup'),'Verbindung prüfen'),'tint')}</section>`;
}
function showProvider(){
    const provider=app.querySelector('#provider')?.value;
    if(!provider||!Object.hasOwn(providers,provider))return;
    app.querySelector('#command').textContent='python3 configure.py /private/profiles --lang '+(de?'de':'en')+' --provider '+provider;
    app.querySelector('#requirements').textContent=['drive','dropbox','onedrive'].includes(provider)
        ?t(__('Enter your client ID and authorize access in the browser. Register this redirect URL','dusk-backup'),'Gib deine Client-ID ein und autorisiere den Zugriff im Browser. Registriere diese Weiterleitungsadresse')+' · http://127.0.0.1:53687/callback'
        :provider==='azure'?t(__('Enter the storage account, container and account key in the private editor. Install rclone on both hosts.','dusk-backup'),'Gib Speicherkonto, Container und Kontoschlüssel im privaten Editor ein. Installiere rclone auf beiden Rechnern.')
        :t(__('Provide the bucket, region, HTTPS endpoint and access keys. Install rclone on both hosts.','dusk-backup'),'Gib Bucket, Region, HTTPS-Endpunkt und Zugangsschlüssel an. Installiere rclone auf beiden Rechnern.');
}
app.addEventListener('change',e=>{if(e.target.id==='provider')showProvider()});
for(const event of ['focusin','pointerover'])app.addEventListener(event,e=>{
    const point=e.target.closest('[data-action=point]');
    if(point)app.querySelector('#detail').textContent=point.title;
});
function destinations(){
    const l=labels();
    const encrypted=data.items.filter(r=>r.encrypted);
    const option=id=>`<option value="${escape(id)}">${escape(id)}</option>`;
    const list=data.remotes.map(remote=>{
        const stale=Math.abs(Date.now()/1000-remote.time)>=3600;
        const state=stale?l.offline:remote.queued?(remote.result==='running'?l.running:l.queued):l[remote.result];
        return `<section class="destination" data-alias="${escape(remote.alias)}">
        <header><h3>${escape(remote.alias)}</h3><b>${state}</b></header>
        <p>${t(__('Last contact','dusk-backup'),'Letzter Kontakt')} · ${siteTime(remote.time)}</p>
        ${remote.action?`<small>${l[remote.action]} · ${escape(remote.id)}</small>`:''}
        ${remote.result==='error'||stale||remote.result==='offline'?`<p role="alert">${message('remote')}</p>`:''}
        ${!stale && !remote.queued && remote.result!=='offline'?`
        ${encrypted.length?`<label>${t(__('Local encrypted archive','dusk-backup'),'Lokales verschlüsseltes Archiv')}<select data-location="local">${encrypted.map(r=>option(r.id)).join('')}</select></label>${button('push',l.push,'primary')}`:`<p>${t(__('Only encrypted archives can be sent.','dusk-backup'),'Nur verschlüsselte Archive können übertragen werden.')}</p>`}
        ${remote.items.length?`<label>${t(__('Remote recovery points','dusk-backup'),'Externe Wiederherstellungspunkte')} · ${remote.items.length.toLocaleString(app.lang)}<select data-location="remote">${remote.items.map(option).join('')}</select></label>
        <div class="actions">${button('checkremote',l.verify)}${button('fetch',l.fetch,'tint')}</div>`:`<small>${t(__('No remote snapshots listed.','dusk-backup'),'Keine externen Sicherungen gefunden.')}</small>`}`:
        remote.queued?`<progress aria-label="${l.queued}"></progress>`:''}</section>`;
    }).join('');
    return `<section><h2>${t(__('External storage','dusk-backup'),'Externer Speicher')}</h2><p>${list?t(__('Fetching an archive adds it to local storage without restoring the site.','dusk-backup'),'Der Abruf legt das Archiv lokal ab und verändert die Website nicht.'):t(__('No worker connected. Run the storage worker from the recovery kit on this host. Keep provider credentials outside WordPress.','dusk-backup'),'Kein Dienst verbunden. Starte den Speicherdienst aus dem Wiederherstellungspaket auf diesem Server. Bewahre die Zugangsdaten außerhalb von WordPress auf.')}</p></section><div class="remote-grid">${list}</div>`;
}
function adjustRemote(select){
    const fetchButton=select.closest('.destination').querySelector('[data-action=fetch]');
    fetchButton.disabled=data.items.some(r=>r.id===select.value);
    fetchButton.title=fetchButton.disabled?t(__('Already stored locally','dusk-backup'),'Bereits lokal gespeichert'):labels().fetch;
}
function render() {
    const l=labels(), rows=data?.items||[], total=sum(rows);
    applyTheme();
    const stat=(key,title,value)=>`<section class="stat"><small>${icon(key)}${title}</small><strong>${value}</strong></section>`;
    const share=m=>100*sum(rows.filter(r=>r.mode===m))/Math.max(total,1);
    const storage=`<section class="capacity"><h2>${t(__('Local storage','dusk-backup'),'Lokaler Speicher')}</h2>
    <div class="usage"><div class="ring" aria-hidden="true" style="--full:${share('full')}%;--db:${share('full')+share('database')}%;--rest:${total?100:0}%"></div><strong class="big">${bytes(total)}</strong></div><small>${bytes(data?.free||0)} ${t(__('available','dusk-backup'),'verfügbar')}</small>
    ${modes.map(m=>`<footer class="${m}"><span>${l[m]}</span><b>${bytes(sum(rows.filter(r=>r.mode===m)))}</b></footer>`).join('')}</section>`;
    let body='';
    if(data?.setup) {
        body=`<section class="setup"><h2>${t(__('Set up encrypted backups','dusk-backup'),'Verschlüsselte Backups einrichten')}</h2>
        <p>${t(__('Create a private folder next to this site. Confirm that no website, alias or public file share exposes this path.','dusk-backup'),'Erstelle einen privaten Ordner neben dieser Website. Prüfe, dass keine Website, kein Alias und keine öffentliche Freigabe auf diesen Pfad verweist.')}</p>
        <code>${escape(data.setup)}</code>
        <p>${t(__('Keep separate, protected copies of archive.secret and auth.key. You will need them for recovery.','dusk-backup'),'Bewahre archive.secret und auth.key getrennt und geschützt auf. Du brauchst beide zur Wiederherstellung.')}</p>
        ${button('setup',t(__('Confirm private location and set up','dusk-backup'),'Privaten Speicherort bestätigen und einrichten'),'primary')}</section>`;
    } else if(data) {
        if(tab==='home') body=`<div class="stats">${stat('list',t(__('Recovery points','dusk-backup'),'Wiederherstellungspunkte'),rows.length.toLocaleString(app.lang))}
        ${stat('clock',t(__('Last backup','dusk-backup'),'Letztes Backup'),date(rows[0]?.time))}
        ${stat('plan',t(__('Next backup','dusk-backup'),'Nächstes Backup'),data.next?siteTime(data.next):l.off)}</div>
        <div class="split">${chart(rows)}${storage}</div>${history(rows)}`;
        if(tab==='list') body=history(rows);
        if(tab==='migration') body=migration(rows);
        if(tab==='log') body='<section><h2>'+l.log+'</h2>'+ (data.events.map(event=>'<article><b>'+escape(l[event.action])+'</b><span>'+date(event.time)+'</span><span>'+escape(l[event.state])+'</span><code>'+escape(event.id)+'</code></article>').join('') || '<p>'+t(__('No recorded jobs.','dusk-backup'),'Noch keine Einträge.')+'</p>')+'</section>';
        if(tab==='plan') body=planner();
        if(tab==='tools') body=`<div class="split">${storage}<section><h2>${l.system}</h2>${data.managed?`<p><code>${escape(data.managed)}</code></p><p>${t(__('Store archive.secret and auth.key separately from your backups.','dusk-backup'),'Bewahre archive.secret und auth.key getrennt von deinen Backups auf.')}</p>`:''}<p>PHP ${escape(data.php)} · WordPress ${escape(data.wp)}</p><p>ZIP · SHA-256 · ${data.encrypted?'AES-256':t(__('Unencrypted','dusk-backup'),'Unverschlüsselt')}</p><p>WP-Cron · ${siteTime(data.next)}</p></section></div>${accounts()}${destinations()}${connection()}`;
    }
    app.innerHTML=`<header><div class="brand"><img width="44" height="44" alt="" src="${escape(config.logo)}"><div><h1>DUSK Backup</h1><small>BRINKHAGEN</small></div></div>
    <div class="actions">${button('lang',de?'EN':'DE')}${localStorage.duskLang?button('locale',t(__('Use WordPress language','dusk-backup'),'WordPress-Sprache verwenden'),'square'):''}<select id="theme" aria-label="${t(__('Appearance','dusk-backup'),'Darstellung')}">${options(['light','dark','system'],theme)}</select>${data&&!data.setup&&!data.recovery?button('create',l.create,'primary'):''}</div></header>
    <div class="desk"><nav aria-label="DUSK Backup" ${data?.setup||data?.recovery?'hidden':''}>${['home','list','migration','plan','log','tools'].filter(k=>!data?.network||k!=='migration').map(k=>button(k,l[k],tab===k?'selected':'')).join('')}</nav><div class="workspace">
    ${data&&!data.setup&&!data.recovery?`<header class="heading"><h2 tabindex="-1">${l[tab]}</h2><small class="seal">${icon(data.encrypted?'verify':'tools')}${data.encrypted?'AES-256':t(__('Unencrypted','dusk-backup'),'Unverschlüsselt')} · SHA-256</small></header>`:''}
    <div role="status" id="job"></div>${fault?`<section role="alert">${message(fault)} ${button('reload',t(__('Reload','dusk-backup'),'Neu laden'))}</section>`:''}
    ${data?.stage?`<section class="stage">${t(__('Staging · WordPress mail and outbound HTTP blocked · Search indexing disabled','dusk-backup'),'Staging · WordPress-E-Mails und ausgehende HTTP-Anfragen blockiert · Suchmaschinenindexierung deaktiviert')}</section>`:''}
    ${data?.network?`<section>${t(__('Network administration · Backups and restores affect all sites in this network.','dusk-backup'),'Netzwerkverwaltung · Sicherungen und Wiederherstellungen betreffen alle Websites dieses Netzwerks.')}</section>`:''}
    ${data?.recovery?`<section role="alert"><h2>${l.restore} · ${l[data.recovery.mode]}</h2><p>${message('interrupted')}</p><p><code>${escape(data.recovery.id)}</code> · ${l.safety} <code>${escape(data.recovery.safety)}</code></p>${Object.keys(data.recovery.selection||{}).length?t(__('Resume the approved asset transfer with WP-CLI.','dusk-backup'),'Setze die freigegebene Dateiübertragung mit WP-CLI fort.'):button('replay',t(__('Restart verified restore','dusk-backup'),'Geprüfte Wiederherstellung neu starten'),'primary')}</section>`:body}</div></div><dialog aria-labelledby="modal-heading"></dialog>`;
    adjustPlan();
    showProvider();
    app.querySelectorAll('[data-location=remote]').forEach(adjustRemote);
    app.querySelector('nav .selected')?.setAttribute('aria-current','page');
    progress();
}
function progress() {
    const job=data?.job, l=labels();
    if(data?.pending && !active) {
        const part=job?.total ? Math.floor(100*job.count/job.total) : 0;
        app.querySelector('#job').innerHTML=`<section><header><b>${data.attempts>=3?t(__('Paused after three attempts','dusk-backup'),'Nach drei Versuchen pausiert'):l[job?.state]||l.queue} · ${part}%</b><div class="actions">${button('step',l.step)}${button('cancel',l.cancel)}</div></header><progress aria-label="${l.queue}" value="${part}" max="100"></progress><small>${job?.count||0} / ${job?.total||'—'} · ${job?.reused||0} ${t(__('reused','dusk-backup'),'wiederverwendet')}</small></section>`;
        return;
    }
    const running=!data?.recovery && job && !['done','error','cancelled'].includes(job.state);
    app.querySelector('#job').innerHTML=active||running?`<section>${running?l[job.state]+' · '+(job.count||0)+' · '+bytes(job.bytes||0):t(__('Processing…','dusk-backup'),'In Bearbeitung…')}<progress aria-label="${t(__('Processing','dusk-backup'),'In Bearbeitung')}"></progress></section>`:
        notice? `<section>${notice}</section>`:job?`<p>${l[job.action]||''} · ${l[job.state]} · ${date(job.time)}</p>`:'';
}
async function request(payload) {
    const res=await fetch(config.endpoint,{method:payload?'POST':'GET',cache:'no-store',headers:{'X-WP-Nonce':config.nonce,'Content-Type':'application/json'},body:payload?JSON.stringify(payload):undefined});
    const result=await res.json();
    if(!res.ok) throw new Error(String(result.code).replace('dusk_backup_',''));
    return result;
}
// Foreground mode still commits each batch separately. Closing the tab leaves WP-Cron armed.
async function follow(task) {
    while(data?.pending && data.job?.task===task && !document.hidden) {
        await new Promise(resolve=>setTimeout(resolve,250));
        if(active || fault || !data?.pending || data.job?.task!==task || app.querySelector('dialog')?.open)return;
        await load({action:'step',task});
    }
}
async function load(payload,foreground=false) {
    if(active) return;
    active=true;
    fault=notice='';
    progress();
    try {
        if(['step','cancel'].includes(payload?.action) && data?.job?.task)payload.task=data.job.task;
        data=await request(payload);
        if(!data.pending)delete sessionStorage.duskForeground;
        else if(data.job?.task && (foreground || (!payload && sessionStorage.duskForeground===data.job.task && data.attempts<3))){
            sessionStorage.duskForeground=data.job.task;
            follow(data.job.task);
        }
        if(data.saved!=null)profile=data.saved;
        if(payload?.action==='dispatch')notice=labels().queued;
        if(payload && !['dispatch','setup','queue','step','cancel'].includes(payload.action)) notice=labels()[payload.action]+' · '+labels().done;
    } catch(e) {fault=e.message||'error';}
    finally {active=false;render();}
}
app.addEventListener('change',e=>{
    if(e.target.id==='theme'){theme=e.target.value;localStorage.duskTheme=theme;applyTheme();}
    if(e.target.id==='archive')upload(e.target.files[0]);
    if(e.target.dataset.location==='remote')adjustRemote(e.target);
    if(e.target.name==='interval')adjustPlan();
    if(e.target.name==='mode' && app.querySelector('#worker'))app.querySelector('#worker').hidden=e.target.value==='database';
    if(e.target.name==='parent' && e.target.value)app.querySelector('[name=worker]').checked=true;
    if(e.target.name==='worker' && !e.target.checked)app.querySelector('[name=parent]').value='';
    if(e.target.id==='filter'){filter=e.target.value;render();app.querySelector('#filter').focus();}
});
app.addEventListener('click',e=>{
    const b=e.target.closest('button[data-action]');
    if(!b || active) return;
    const {action:a,id}=b.dataset, l=labels();
    if(['authorize','disconnect','pause','enable'].includes(a)){
        if(a==='disconnect'&&!confirm(t(__('Remove the local grant? Revoke access separately with the provider.','dusk-backup'),'Lokale Freigabe entfernen? Widerrufe den Zugriff zusätzlich beim Anbieter.')))return;
        return accountAction(a,id);
    }
    if(['inspect','backpage','nextpage'].includes(a))return;
    if(a==='compare')return comparePoints(data.items);
    if(a==='addplan'||a==='pickplan'){
        profile=a==='addplan'?'new':id;
        notice='';render();app.querySelector('[name=name]')?.focus();return;
    }
    if(a==='remove_plan'){
        if(confirm(t(__('Delete this schedule and keep its existing backups?','dusk-backup'),'Zeitplan löschen und vorhandene Backups behalten?')))return load({action:a,profile:id,confirm:id});
        return;
    }
    if(['push','fetch','checkremote'].includes(a)){
        const holder=b.closest('.destination');
        const archive=holder.querySelector(a==='push'?'[data-location=local]':'[data-location=remote]').value;
        const alias=holder.dataset.alias;
        if(a==='push'&&!confirm(l.push+' · '+alias+' · '+archive+'?'))return;
        return load({action:'dispatch',alias,id:archive,operation:a==='checkremote'?'verify':a});
    }
    if(a==='point'){app.querySelector('#detail').textContent=b.title;return;}
    if(a==='close'){app.querySelector('dialog').close();return;}
    if(a==='reload') return load();
    if(a==='setup' && data.setup)return load({action:a,confirm:data.setup});
    if(a==='replay' && data.recovery){
        const {id,mode}=data.recovery;
        if(confirm(t(__('Overwrite this site again using the original restore point?','dusk-backup'),'Diese Website erneut mit dem ursprünglichen Wiederherstellungspunkt überschreiben?')))return load({action:'restore',id,mode,confirm:id,resume:true});
        return;
    }
    if(a==='step')return load({action:a},true);
    if(a==='cancel'){if(confirm(t(__('Discard this unfinished backup?','dusk-backup'),'Unfertige Sicherung verwerfen?')))return load({action:a});return;}
    if(a==='download'){
        active=true;
        request({action:a,id}).then(result=>{
            const url=new URL(result.url);
            if(url.origin!==location.origin)throw new Error('invalid');
            location.assign(url.href);
        }).catch(e=>{fault=e.message;render();}).finally(()=>{active=false;});
        return;
    }
    if(a==='verify') return load({action:a,id});
    if(['create','restore','delete'].includes(a)) {
        const modal=app.querySelector('dialog'), row=data.items.find(r=>r.id===id);
        modal.innerHTML=`<header><h2 id="modal-heading">${l[a]}</h2>${button('close',t(__('Close','dusk-backup'),'Schließen'),'square')}</header>`+
        (a==='create'?form(false):`<form data-task="${a}" data-id="${escape(id)}"><p>${row.origin?escape(row.origin.home)+' → '+escape(location.origin)+'<br>':''}${date(row.time)} · ${l[row.mode]} · ${bytes(row.size)}</p>
        ${a==='restore'?`<select aria-label="${l.restore}" name="mode">${options(row.mode==='full'?modes:[row.mode],row.mode)}</select><p>${t(__('Existing data will be overwritten after a safety backup. Additional files remain.','dusk-backup'),'Vorhandene Daten werden nach einer Sicherheitskopie überschrieben. Zusätzliche Dateien bleiben erhalten.')}</p>`:`<p>${t(__('Permanently remove this archive?','dusk-backup'),'Dieses Archiv endgültig löschen?')}</p>`}
        <label><input required type="checkbox" name="confirm" value="${escape(id)}"> ${t(__('I confirm this action','dusk-backup'),'Ich bestätige diesen Vorgang')}</label>
        <button class="primary">${l[a]}</button></form>`);
        if(a==='create')modal.querySelector('#worker').hidden=modal.querySelector('[name=mode]').value==='database';
        modal.showModal();
        return;
    }
    if(a==='migration')filter='all';
    if(a==='locale'){delete localStorage.duskLang;de=config.lang==='de';notice='';}
    if(a==='lang'){notice='';de=!de;localStorage.duskLang=de?'de':'en';}
    if(a==='days')days=days===14?30:14;
    if(['home','list','migration','plan','log','tools'].includes(a)){tab=a;notice='';render();app.querySelector('.heading h2')?.focus();return;}
    render();
});
app.addEventListener('submit',e=>{
    e.preventDefault();
    if(active)return;
    const f=e.target;
    app.querySelector('dialog').close();
    const values=Object.fromEntries(new FormData(f));
    const action=f.dataset.task==='create' && values.mode!=='database'?'queue':f.dataset.task;
    load({action,id:f.dataset.id,...values},action==='queue' && !values.worker);
});
setInterval(async()=>{
    if(!data || data.setup || document.hidden || (active && tab==='migration')) return;
    const before=data;
    try {
        const latest=await request();
        if(before!==data) return;
        if(active || !app.querySelector('dialog').open){
            const changed=(tab==='tools' && JSON.stringify([latest.remotes,latest.accounts])!==JSON.stringify([data.remotes,data.accounts])) || !!latest.recovery!==!!data.recovery || latest.pending!==data.pending || latest.attempts!==data.attempts || JSON.stringify(latest.job)!==JSON.stringify(data.job);
            data=latest;
            if(changed){notice='';if(!active && ['home','list','log','tools'].includes(tab))render();else progress();}
        }
    } catch { /* The next explicit request reports access failures. */ }
},3000);
const params=new URLSearchParams(location.search);
if(sessionStorage.duskAccount&&params.has('state')&&(params.has('code')||params.has('error'))){
    const alias=sessionStorage.duskAccount;
    delete sessionStorage.duskAccount;
    historyCleanup();
    tab='tools';
    if(params.get('code'))accountAction('connect',alias,{code:params.get('code'),state:params.get('state')});
    else{fault='remote';render();load();}
}else{render();load();}
function historyCleanup(){
    window.history.replaceState(null,'',location.pathname+'?page=dusk-backup');
}
})();
