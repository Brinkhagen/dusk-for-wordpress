"""Local-only DUSK Backup connection editor and unattended runner."""
import argparse
import json
import os
from pathlib import Path
import re
import threading
import webbrowser
from cloud import AUTH, Cloud, Grant, private_file
from objectstore import Azure, Bucket, PROVIDERS
from storage import require
from worker import run

NAMES={'drive':'Google Drive','dropbox':'Dropbox','onedrive':'OneDrive','aws':'Amazon S3','azure':'Azure Blob Storage',
       'r2':'Cloudflare R2','spaces':'DigitalOcean Spaces','dreamobjects':'DreamObjects',
       'gcs':'Google Cloud Storage','wasabi':'Wasabi','b2':'Backblaze B2','vultr':'Vultr','s3':'S3'}
FIELDS={'alias':('Destination name','Zielname'),'namespace':('Folder','Ordner'),
        'client':('Client ID','Client-ID'),'secret':('Client secret (optional)','Client-Geheimnis (optional)'),
        'bucket':('Bucket','Bucket'),'endpoint':('HTTPS endpoint','HTTPS-Endpunkt'),
        'region':('Region','Region'),'key':('Access key','Zugriffsschlüssel'),
        'password':('Secret key','Geheimer Schlüssel'),'token':('Session token (optional)','Sitzungstoken (optional)')}

def check(path):
    require(path.is_absolute() and path.resolve()==path and path.is_dir(),'private directory required')
    require(os.name=='nt' or path.stat().st_mode & 0o077==0,'private permissions required')

def connect(folder,record,launch=None):
    check(folder)
    alias=record['alias']
    require(re.fullmatch('[a-z][a-z0-9_-]{0,47}',alias),'invalid alias')
    kind=record['provider']
    namespace=record['namespace']
    require(re.fullmatch('[a-zA-Z0-9_-]+',namespace),'invalid namespace')
    if kind in AUTH:
        os.environ.update(DUSK_CLIENT_ID=record['client'],DUSK_CLIENT_SECRET=record['secret'])
        path=folder/(alias+'.grant')
        grant=Grant(kind,path)
        if launch and not grant.record:
            grant.connect(launch)
        require(grant.record,'authorization required')
        return kind+':'+namespace,Cloud(grant,namespace),str(path)
    if kind=='azure':
        backend=Azure(record['bucket'],namespace,record['key'],record['password'])
        return 'azure:'+record['bucket']+'/'+namespace,backend,backend.endpoint
    require(kind in PROVIDERS,'unsupported provider')
    os.environ.update(DUSK_S3_ENDPOINT=record['endpoint'],DUSK_S3_KEY=record['key'],
                      DUSK_S3_SECRET=record['password'],DUSK_S3_REGION=record['region'],
                      DUSK_S3_SESSION_TOKEN=record['token'],DUSK_S3_VIRTUAL_HOST=record['virtual'])
    bucket=record['bucket']
    return kind+':'+bucket+'/'+namespace,Bucket(kind,bucket,namespace),record['endpoint']

def save(folder,record,launch=webbrowser.open):
    check(folder)
    alias=record['alias']
    require(re.fullmatch('[a-z][a-z0-9_-]{0,47}',alias),'invalid alias')
    path=folder/(alias+'.json')
    require(not path.exists() and not path.is_symlink(),'choose an unused alias')
    _,client,_=connect(folder,record,launch)
    list(client.objects())
    private_file(path,record)

def dispatch(folder,alias,vault):
    check(folder)
    require(re.fullmatch('[a-z][a-z0-9_-]{0,47}',alias) and not folder.is_relative_to(vault.resolve()),'invalid destination')
    path=folder/(alias+'.json')
    require(not path.is_symlink() and (os.name=='nt' or path.stat().st_mode & 0o077==0),'private file required')
    record=json.loads(path.read_bytes())
    require(record['alias']==alias,'wrong alias')
    run(vault,alias,*connect(folder,record))

def editor(folder,lang,provider):
    import tkinter as tk
    from tkinter import ttk
    def tr(en,de):
        return de if lang=='de' else en
    win=tk.Tk()
    win.title('DUSK Backup · BRINKHAGEN')
    win.columnconfigure(0,weight=1)
    frame=ttk.Frame(win,padding=24)
    frame.grid(sticky='ew')
    frame.columnconfigure(1,weight=1)
    ttk.Label(frame,text=tr('Connect storage','Speicher verbinden'),font=('Segoe UI',16,'bold')).grid(columnspan=2,sticky='w',pady=8)
    ttk.Label(frame,text=tr('Provider','Anbieter')).grid(row=1,column=0,sticky='w')
    choice=ttk.Combobox(frame,values=list(NAMES.values()),state='readonly')
    choice.grid(row=1,column=1,sticky='ew')
    choice.set(NAMES[provider])
    rows={}
    for i,(key,title) in enumerate(FIELDS.items(),2):
        label=ttk.Label(frame,text=tr(*title))
        label.grid(row=i,column=0,sticky='w',padx=(0,12))
        entry=ttk.Entry(frame,width=40,show='*' if key in ('secret','password','token','key') else '')
        entry.grid(row=i,column=1,pady=4,sticky='ew')
        rows[key]=(label,entry)
    virtual=tk.StringVar(value='0')
    toggle=ttk.Checkbutton(frame,text=tr('Virtual host addressing','Virtuelle Hostadressierung'),variable=virtual)
    toggle.grid(row=14,columnspan=2,sticky='w')
    note=ttk.Label(frame,wraplength=460)
    note.grid(row=15,columnspan=2,pady=12,sticky='w')
    def kind():
        return list(NAMES)[choice.current()]
    def select(event=None):
        if event is not None:
            # Never carry credentials or a custom endpoint to a different provider.
            for field in ('client','secret','key','password','token','endpoint'):
                rows[field][1].delete(0,'end')
            virtual.set('0')
        oauth=kind() in AUTH
        azure=kind()=='azure'
        for field,title in {'bucket':('Container','Container'),'key':('Storage account','Speicherkonto'),'password':('Account key','Kontoschlüssel')}.items():
            rows[field][0].configure(text=tr(*(title if azure else FIELDS[field])))
        for key,pair in rows.items():
            visible=key in ('alias','namespace') or (key in ('client','secret'))==oauth
            if azure:
                visible=key in ('alias','namespace','bucket','key','password')
            for widget in pair:
                widget.grid() if visible else widget.grid_remove()
        toggle.grid_remove() if oauth or azure else toggle.grid()
        note.configure(text=tr('Use a new name. Private credentials are saved here','Neuen Namen verwenden. Zugangsdaten werden hier privat gespeichert')+' · '+str(folder))
        button.configure(text=tr('Authorize in browser','Im Browser autorisieren') if oauth else tr('Test and save','Testen und speichern'))
    def submit():
        record={k:e.get() for k,(_,e) in rows.items() if e.grid_info()}
        record.update(provider=kind(),virtual=virtual.get())
        button.state(['disabled'])
        choice.state(['disabled'])
        note.configure(text=tr('Checking connection…','Verbindung wird geprüft…'))
        def task():
            try:
                save(folder,record)
                message=tr('Connected. Worker name','Verbunden. Dienstname')+' · '+record['alias']
            except Exception:
                message=tr('Check name, permissions, consent and provider settings.','Name, Rechte, Zustimmung und Anbietereinstellungen prüfen.')
            def finish():
                button.state(['!disabled'])
                choice.state(['!disabled'])
                note.configure(text=message)
                for key in ('secret','password','token','key'):
                    rows[key][1].delete(0,'end')
            win.after(0,finish)
        threading.Thread(target=task,daemon=True).start()
    button=ttk.Button(frame,command=submit)
    button.grid(row=16,columnspan=2,sticky='ew')
    choice.bind('<<ComboboxSelected>>',select)
    select()
    win.mainloop()

if __name__=='__main__':
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument('folder',type=Path)
    parser.add_argument('--provider',choices=NAMES,default='drive')
    parser.add_argument('--lang',choices=['en','de'],default='en')
    parser.add_argument('--worker')
    parser.add_argument('--vault',type=Path)
    args=parser.parse_args()
    check(args.folder)
    if args.worker:
        require(args.vault,'missing vault')
        try:
            dispatch(args.folder,args.worker,args.vault)
        except Exception:
            raise SystemExit('DUSK Backup · Check account, permissions and worker settings.') from None
    else:
        editor(args.folder,args.lang,args.provider)
