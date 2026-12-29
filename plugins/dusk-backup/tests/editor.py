"""Exercise desktop editor field isolation and actions without sending credentials."""
import sys
import tkinter as tk
from tkinter import ttk
from pathlib import Path
from unittest.mock import patch

sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
import configure

for language in ('en','de'):
    records=[]
    def exercise(window):
        window.withdraw()
        frame,=window.winfo_children()
        fields=frame.winfo_children()
        select=next(w for w in fields if isinstance(w,ttk.Combobox))
        button=next(w for w in fields if isinstance(w,ttk.Button))
        entries=[w for w in fields if type(w) is ttk.Entry]
        def step(i=0):
            if i==len(configure.NAMES):
                window.destroy()
                return
            select.current(i)
            select.event_generate('<<ComboboxSelected>>')
            window.update_idletasks()
            if i:
                assert all(not field.get() for field in entries if field.cget('show')=='*')
            for field in entries:
                field.delete(0,'end')
                field.insert(0,'fixture')
            button.invoke()
            def wait():
                if button.instate(['disabled']):
                    window.after(20,wait)
                else:
                    step(i+1)
            wait()
        window.after(50,step)
        window.after(8000,window.destroy)
        window.tk.mainloop()
    with patch.object(tk.Tk,'mainloop',exercise),patch.object(configure,'save',lambda folder,record:records.append(record)):
        configure.editor(Path('.'),language,'drive')
    assert len(records)==len(configure.NAMES)
    for provider,record in zip(configure.NAMES,records):
        assert record['provider']==provider
        assert ('client' in record and 'secret' in record)==(provider in configure.AUTH)
        assert ('password' in record and 'endpoint' in record)==(provider in configure.PROVIDERS)
        if provider=='azure':
            assert {'key','password','bucket'}<=record.keys() and not {'endpoint','token','region'} & record.keys()
    print(language,'editor forms passed',len(records))
