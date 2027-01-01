<?php
use Dusk\Backup\Vault;
require dirname(__DIR__).'/offline-files.php';
require dirname(__DIR__).'/src/class-vault.php';

$base = sys_get_temp_dir().'/dusk-'.bin2hex(random_bytes(8));
mkdir($base);
mkdir($root=$base.'/site');
mkdir($private=$base.'/private',0700);
$vault=new Vault($root,$private);
$file=$root.'/large.bin';
$handle=fopen($file,'xb');
for ($i=0;$i<128;$i++) {
    fwrite($handle,str_repeat(chr($i),1048576));
}
fclose($handle);
$hash=hash_file('sha256',$file);
$item=$vault->run('create',['mode'=>'files']);
file_put_contents($file,'replaced');
$vault->run('restore',$item);
Vault::check(hash_equals($hash,hash_file('sha256',$file)),'streaming');
echo "128 MiB file restored under ".ini_get('memory_limit')." PHP memory limit.\n";
if (PHP_OS_FAMILY==='Linux' && 'true'===getenv('GITHUB_ACTIONS')) {
    chmod($file,0000);
    clearstatcache();
    Vault::check(!is_readable($file),'permission fixture requires non-root');
    try {
        $vault->run('create',['mode'=>'files']);
        throw new Exception('Expected read permission failure');
    } catch (RuntimeException $error) {
        Vault::check('path'===$error->getMessage(),'permission');
    }
    chmod($file,0600);
    $handle=fopen($file,'wb');
    Vault::check(ftruncate($handle, (int)disk_free_space($private)+1048576),'sparse fixture');
    fclose($handle);
    clearstatcache();
    try {
        $vault->run('create',['mode'=>'files']);
        throw new Exception('Expected disk preflight failure');
    } catch (RuntimeException $error) {
        Vault::check('space'===$error->getMessage(),'capacity');
    }
    echo "Unreadable file and excess logical size rejected.\n";
}
foreach ([$root,$private] as $path) {
    foreach(glob($path.'/*') as $entry) unlink($entry);
    rmdir($path);
}
rmdir($base);
