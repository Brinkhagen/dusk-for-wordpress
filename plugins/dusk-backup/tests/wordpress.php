<?php
// Run only with WP-CLI against a disposable single site.
use Dusk\Backup\Vault;
use Dusk\Backup\Plugin;
if (getenv('DUSK_TEST_SITE') !== 'disposable' || !defined('WP_CLI')) {
    exit(1);
}
global $wpdb;
wp_set_current_user(0);
$request = new WP_REST_Request('GET','/dusk-backup/v1/vault');
Vault::check(rest_do_request($request)->get_status() === 401, 'guest');
wp_set_current_user(1);
Vault::check(rest_do_request($request)->get_status() === 200, 'admin');
$vault = Plugin::vault();
$value = ['city'=>'Köln', 'nested'=>['<test>',42]];
update_option('dusk_test', $value);
$item = $vault->run('create', ['mode'=>'database','tables'=>[$wpdb->options]]);
update_option('dusk_test', 'changed');
$vault->run('restore', $item);
Vault::check(get_option('dusk_test') === $value, 'option restore');
echo "REST access and serialized database roundtrip passed.\n";
