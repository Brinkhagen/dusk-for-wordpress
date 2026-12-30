"""Interrupt a real ZIP batch and restart independent PHP processes with strict budgets."""
import json
import os
from pathlib import Path
import subprocess
import tempfile
import time

root = Path(__file__).resolve().parents[1]
program = r"""
require 'offline-files.php';
require 'src/class-vault.php';
$v=new Dusk\Backup\Vault($argv[1],$argv[2],null,'fixture-password');
try {
    echo json_encode($v->worker($argv[3],['mode'=>'files','task'=>$argv[4]]),JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    echo json_encode(['error'=>$e->getMessage()]);
}
"""
with tempfile.TemporaryDirectory() as work:
    site, store = Path(work)/'site', Path(work)/'vault'
    site.mkdir()
    store.mkdir(mode=0o700)
    for i in range(1300):
        (site/f'{i:05}').write_bytes(os.urandom(2048))
    # A slow, incompressible entry in batch two gives the parent a reliable kill window.
    (site/'00300').write_bytes(os.urandom(8*1024*1024))

    def cmd(action='step', task=''):
        return ['php','-d','memory_limit=32M','-d','max_execution_time=15','-r',
                program,str(site),str(store),action,task]

    def run(*args):
        return json.loads(subprocess.check_output(cmd(*args),cwd=root,timeout=25))

    first=run('queue')
    assert first['state']=='starting'
    assert run('step','another-job')['error']=='busy'
    assert run()['total']==1300
    assert run()['count']==256
    proc=subprocess.Popen(cmd(),cwd=root,stdout=subprocess.PIPE)
    try:
        until=time.monotonic()+15
        while not (store/('work-'+first['task']+'-b.zip')).exists():
            assert time.monotonic()<until and proc.poll() is None
            time.sleep(.001)
        proc.kill()
        assert proc.wait(timeout=10)!=0
    finally:
        if proc.poll() is None:
            proc.kill()
            proc.wait()
    assert not list(store.glob('*.json'))
    assert run()['count']==512
    slots=sorted(store.glob('batch.[01]'),key=lambda f:json.loads(f.read_text())['sequence'])
    signed=slots[-1].read_bytes()
    slots[-1].write_bytes(signed.replace(b'"count":512',b'"count":999'))
    assert run()['error']=='invalid'
    slots[-1].write_bytes(signed)
    seen=[]
    for i in range(24):
        result=run()
        if 'id' in result:
            break
        assert 'error' not in result and not list(store.glob('*.json')),result
        if result['state']=='checking':
            seen.append(result['count'])
            if len(seen)==2:
                candidate=store/(result['task']+'.zip')
                with candidate.open('r+b') as handle:
                    original=handle.read(1)
                    handle.seek(0)
                    handle.write(bytes([original[0]^1]))
                assert run()['error']=='invalid' and not list(store.glob('*.json'))
                with candidate.open('r+b') as handle:
                    handle.write(original)
    assert result['count']==1300 and result['id']==first['task']
    assert seen[0]==0 and max(seen)>=1024
    assert not (store/'queue').exists() and len(list(store.glob('*.json')))==1
    assert not list(store.glob('work-*'))
    print('PASS 1300 encrypted entries, killed writer, signed cursor, interrupted verification, 32M/15s')
