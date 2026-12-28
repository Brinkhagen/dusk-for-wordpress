<?php
require_once dirname(__DIR__).'/offline-files.php';
require dirname(__DIR__) . '/src/class-vault.php';
use Dusk\Backup\Vault;

function expectFailure(callable $work, string $message): void {
    try {
        $work();
    } catch (RuntimeException $error) {
        Vault::check($error->getMessage() === $message, 'unexpected ' . $error->getMessage());
        return;
    }
    throw new Exception('Expected ' . $message);
}

$base = sys_get_temp_dir() . '/dusk-' . bin2hex(random_bytes(8));
mkdir($base);
mkdir($root = $base . '/site');
mkdir($store = $base . '/private', 0700);
expectFailure(fn() => new Vault($root, $root), 'vault');
$vault = new Vault($root, $store, null, bin2hex(random_bytes(20)));
file_put_contents($root . '/hello.txt', $bytes = random_bytes(1048576));
file_put_contents($root . '/skip', 'original');
$item = $vault->run('create', ['mode'=>'files','exclude'=>['skip']]);
Vault::check($item['count'] === 1, 'exclude');
file_put_contents($root . '/hello.txt', 'changed');
file_put_contents($root . '/skip', 'changed');
$vault->run('restore', $item);
Vault::check(file_get_contents($root . '/hello.txt') === $bytes && file_get_contents($root . '/skip') === 'changed', 'restore');
Vault::check(count($vault->status()['items']) === 2, 'safety');
$lock = fopen($store . '/lock', 'c');
flock($lock, LOCK_EX);
expectFailure(fn() => $vault->run('verify', $item), 'busy');
fclose($lock);
Vault::check(count($vault->status()['events']) === 2, 'history');
foreach (range(1,3) as $number) {
    $vault->run('scheduled', ['mode'=>'files','keep'=>1]);
}
Vault::check(count($vault->status()['items']) === 3, 'rotation');
file_put_contents($store . '/' . $item['id'] . '.zip', 'tamper', FILE_APPEND);
expectFailure(fn() => $vault->run('restore', $item), 'invalid');
expectFailure(fn() => $vault->run('delete', ['id'=>'../bad']), 'invalid');
$vault->run('delete', $item);
foreach (['../escape','C:/bad','/absolute','a/../b','..\\bad'] as $name) {
    expectFailure(fn() => (new ReflectionMethod($vault,'target'))->invoke($vault,$name), 'path');
}
foreach ([$root,$store] as $dir) {
    foreach (glob($dir . '/*') as $path) {
        unlink($path);
    }
    rmdir($dir);
}
rmdir($base);
echo "Encrypted restore, exclusions, safety, contention, tampering, traversal and deletion passed.\n";
