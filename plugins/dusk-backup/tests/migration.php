<?php
require_once __DIR__.'/schema.php';
require_once dirname(__DIR__).'/offline-files.php';
use Dusk\Backup\Migration;
use Dusk\Backup\Vault;
require_once dirname(__DIR__).'/src/class-vault.php';
require_once dirname(__DIR__).'/src/class-migration.php';
$from = ['home'=>'http://localhost:8877','site'=>'http://localhost:8877','root'=>'/var/old','prefix'=>'old_'];
$to = ['home'=>'https://target.example','site'=>'https://target.example','root'=>'/srv/wordpress','prefix'=>'new_'];
$m = new Migration($from,$to);
$fixture = static fn($c)=> ['nested'=>serialize(['Köln'=>[$c['home'].'/✓', null, 34, true]]), (object)['path'=>$c['root'].'/images'], json_encode($c['site'])];
Vault::check(serialize($fixture($to)) === $m->rewrite(serialize($fixture($from))), 'nested');
Vault::check('new_users' === $m->table('old_users'), 'table');
Vault::check(['meta_key'=>'new_capabilities','guid'=>$from['home']] === $m->row(['meta_key'=>'old_capabilities','guid'=>$from['home']],['meta_key'=>'varchar','guid'=>'text']), 'prefix');
try {
    $m->rewrite('s:1:"http://localhost:8877";');
    throw new Exception('Missing rejection');
} catch (RuntimeException $error) {
    Vault::check($error->getMessage()==='serialized', 'reason');
}
echo "Migration byte lengths, Unicode, nested data, JSON, object properties, role prefixes and invalid data passed.\n";
