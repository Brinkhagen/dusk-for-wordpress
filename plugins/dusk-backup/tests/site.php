<?php
// Destructive integration test. Only run inside a disposable WordPress site.
use Dusk\Backup\Plugin;
use Dusk\Backup\Vault;

if (!defined('WP_CLI') || getenv('DUSK_TEST_SITE') !== 'disposable' || get_option('siteurl') !== 'http://localhost:8877') {
    exit(1);
}
$vault = Plugin::vault();
$file = ABSPATH . 'dusk-test-' . bin2hex(random_bytes(8));
$original = random_bytes(8192);
file_put_contents($file, $original);
update_option('dusk_full_test', 'before');
$item = $vault->run('create');
file_put_contents($file, 'after');
update_option('dusk_full_test', 'after');
$vault->run('restore', $item);
Vault::check(get_option('dusk_full_test') === 'before' && file_get_contents($file) === $original, 'full restore');
unlink($file);
delete_option('dusk_full_test');
echo "Full backup and restore passed with {$item['count']} entries.\n";
