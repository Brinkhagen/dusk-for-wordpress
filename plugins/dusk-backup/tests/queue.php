<?php
use Dusk\Backup\Vault;
require dirname(__DIR__).'/offline-files.php';
require dirname(__DIR__).'/src/class-vault.php';

if (isset($argv[1])) {
    $vault = new Vault($argv[1].'/root',$argv[1].'/vault',null,getenv('DUSK_TEST_PASSWORD'));
    $result = $vault->worker('step');
    Vault::check($result['count'] === 256,'batch');
    exit(17);
}
$dir = sys_get_temp_dir().'/dusk-'.bin2hex(random_bytes(6));
mkdir($dir);
mkdir($root=$dir.'/root');
mkdir($store=$dir.'/vault',0700);
$key=bin2hex(random_bytes(16));
putenv('DUSK_TEST_PASSWORD='.$key);
$vault = new Vault($root,$store,null,$key);
for ($i=0;$i<320;$i++) {
    file_put_contents($root.'/'.$i,random_bytes(200));
}
$original=$vault->run('create',['mode'=>'files']);
unlink($root.'/1');
file_put_contents($root.'/2','changed');
file_put_contents($root.'/extra','new');
$vault->worker('queue',['mode'=>'files','parent'=>$original['id']]);
$proc = proc_open([PHP_BINARY,__FILE__,$dir], [], $pipes);
Vault::check(proc_close($proc) === 17,'first worker');
Vault::check($vault->status()['pending'] && count($vault->status()['items'])===1,'unpublished');
$result = $vault->worker('step');
Vault::check($result['count'] === 320 && $result['reused'] === 318 && !$vault->status()['pending'],'reuse');
$vault->run('delete',$original);
$zip=new ZipArchive();
$zip->open($store.'/'.$result['id'].'.zip');
$zip->setPassword($key);
Vault::check(false===$zip->locateName('site/1') && 'changed'===$zip->getFromName('site/2') && 'new'===$zip->getFromName('site/extra'),'delta');
$zip->close();
$vault->run('verify',$result);
$vault->worker('queue',['mode'=>'files']);
$vault->worker('cancel');
Vault::check(!$vault->status()['pending'],'cancel');
foreach ([$root,$store] as $path) {
    foreach(glob($path.'/*') as $file) unlink($file);
    rmdir($path);
}
rmdir($dir);
echo "Worker restarted after 256 files. Reused 318 entries. Independent encrypted ZIP verified after base deletion.\n";
