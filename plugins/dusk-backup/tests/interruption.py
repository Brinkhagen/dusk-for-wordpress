"""Terminate a separate PHP process after its first real file replacement."""
from pathlib import Path
import tempfile
import json
import subprocess
import time

root = Path(__file__).resolve().parents[1]
program = r"""
require 'offline-files.php';
require 'src/class-vault.php';
$v=new Dusk\Backup\Vault($argv[1],$argv[2],null,'fixture-only-password');
$args=['mode'=>'files','id'=>$argv[4],'resume'=>$argv[5]==='yes'];
echo json_encode($v->run($argv[3],$args));
"""
with tempfile.TemporaryDirectory() as work:
    site, store = Path(work)/'site', Path(work)/'private'
    site.mkdir()
    store.mkdir(mode=0o700)
    for i in range(600):
        (site/str(i)).write_text('archived')
    def cmd(action, ident='', resume='no'):
        return ['php','-r',program,str(site),str(store),action,ident,resume]
    def run(*args):
        return json.loads(subprocess.check_output(cmd(*args),cwd=root))
    ident = run('create')['id']
    for path in site.iterdir():
        path.write_text('live')
    proc = subprocess.Popen(cmd('restore',ident),cwd=root)
    deadline = time.monotonic()+90
    try:
        while not next(store.glob('restore-*.previous'), None):
            assert proc.poll() is None and time.monotonic()<deadline
            time.sleep(.001)
    finally:
        if proc.poll() is None:
            proc.kill()
        proc.wait()
    marker=store/'restore.intent'
    raw=marker.read_bytes()
    safety=json.loads(raw)['safety']
    def denied(*args):
        p=subprocess.run(cmd(*args),cwd=root,capture_output=True)
        assert p.returncode and b'interrupted' in p.stdout+p.stderr
    denied('delete',safety)
    denied('create')
    denied('restore',ident)
    denied('restore',safety,'yes')
    marker.write_bytes(raw.replace(ident.encode(),safety.encode()))
    denied('restore',safety,'yes')
    marker.write_bytes(raw)
    run('restore',ident,'yes')
    assert all((site/str(i)).read_text()=='archived' for i in range(600))
    assert not marker.exists() and not list(store.glob('restore-*'))
    assert len(list(store.glob('*.json')))==2
    run('restore',safety)
    assert all((site/str(i)).read_text()=='live' for i in range(600))
    print('Process kill, authenticated replay, cleanup and original safety rollback passed.')

    rotated=store.parent/'rotated'
    import os
    env=dict(os.environ,DUSK_BACKUP_PASSWORD='fixture-only-password',DUSK_NEW_PASSWORD='a-new-synthetic-secret-for-rotation')
    rotate=['php','rotate.php',str(site),str(store),str(rotated)]
    for marker in ('stage.owner','account-demo.request','transfer-demo.part'):
        (store/marker).touch()
        assert subprocess.run(rotate,cwd=root,env=env,capture_output=True).returncode and not rotated.exists()
        (store/marker).unlink()
    subprocess.run(rotate,cwd=root,env=env,check=True)
    assert (store/'auth.key').read_bytes()!=(rotated/'auth.key').read_bytes()
    assert subprocess.run(rotate,cwd=root,env=env,capture_output=True).returncode
    old=cmd('verify',ident)
    old[4]=str(rotated)
    assert subprocess.run(old,cwd=root,capture_output=True).returncode
    old[2]=program.replace('fixture-only-password',env['DUSK_NEW_PASSWORD'])
    old[5]='restore'
    subprocess.run(old,cwd=root,check=True,stdout=subprocess.PIPE)
    assert all((site/str(i)).read_text()=='archived' for i in range(600))
    print('Key rotation, password replacement, old-key rejection and restore passed')
