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
wp_set_current_user(1);
update_option('dusk_full_test','new value');
$request = new WP_REST_Request('POST','/dusk-backup/v1/vault');
$request->set_body_params(['action'=>'queue','mode'=>'full','parent'=>$item['id']]);
Vault::check(200 === rest_do_request($request)->get_status(), 'queue request');
$steps=0;
while ($vault->status()['pending'] && ++$steps<100) {
    Vault::check((bool)wp_next_scheduled('dusk_backup_step'), 'worker event');
    wp_clear_scheduled_hook('dusk_backup_step');
    do_action('dusk_backup_step');
    Vault::check(!get_option('dusk_backup_attempts'), 'cron attempt');
}
$state=$vault->status();
$latest=array_column($state['items'],null,'id')[$state['job']['id']];
Vault::check(!$state['pending'] && $latest['reused']>100 && $latest['parent']===$item['id'], 'incremental');
$vault->run('verify',$latest);
Vault::check($latest['reused_tables']>0 && $latest['reused_tables']<count((new Dusk\Backup\Database($GLOBALS['wpdb']))->tables()),'table reuse');
$vault->run('delete',$item);
update_option('dusk_full_test','after incremental');
$vault->run('restore',['id'=>$latest['id'],'mode'=>'database']);
Vault::check(get_option('dusk_full_test')==='new value','independent table restore');
echo "Independent incremental restore with {$latest['reused_tables']} unchanged tables passed.\n";
echo "Cron steps $steps, reused {$latest['reused']} entries.\n";
unlink($file);
delete_option('dusk_full_test');
echo "Full backup and restore passed with {$item['count']} entries.\n";
