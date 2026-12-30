<?php
use Dusk\Backup\Vault;
require dirname(__DIR__).'/offline-files.php';
require dirname(__DIR__).'/src/class-vault.php';

if (getenv('DUSK_WORKER_DIR')) {
    $location=getenv('DUSK_WORKER_DIR');
    $vault = new Vault($location.'/root',$location.'/vault',null,getenv('DUSK_TEST_PASSWORD'));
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
try {
    (new Vault($root,$store,null,'different-key'))->worker('step');
    throw new RuntimeException('worker accepted changed key');
} catch (RuntimeException $error) {
    Vault::check($error->getMessage()==='key','changed worker credentials');
}
putenv('DUSK_WORKER_DIR='.$dir);
$proc = proc_open([PHP_BINARY,__FILE__],[0=>STDIN,1=>STDOUT,2=>STDERR],$pipes);
$status=proc_close($proc);
Vault::check($status === 17,'first worker exit '.$status);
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
$task=json_decode(file_get_contents($store.'/queue'),true);
$partial=$store.'/'.$task['id'];
file_put_contents($partial.'.wp_options.rows','partial');
file_put_contents($partial.'.part','partial');
file_put_contents($store.'/unrelated.rows','retain');
$vault->worker('cancel');
Vault::check(!file_exists($partial.'.wp_options.rows') && !file_exists($partial.'.part') && file_exists($store.'/unrelated.rows'),'scoped cleanup');
$vault->run('verify',$result);
Vault::check(!$vault->status()['pending'],'cancel');
foreach ([$root,$store] as $path) {
    foreach(glob($path.'/*') as $file) unlink($file);
    rmdir($path);
}
rmdir($dir);
echo "Worker restarted after 256 files. Reused 318 entries. Independent encrypted ZIP verified after base deletion.\n";
