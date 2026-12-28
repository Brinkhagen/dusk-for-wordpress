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
add_filter('dusk_backup_allow_operator','__return_false');
Vault::check(rest_do_request($request)->get_status()===403,'operator denied');
remove_filter('dusk_backup_allow_operator','__return_false');
$vault = Plugin::vault();
if (function_exists('wp_get_ability')) {
    $ability = wp_get_ability('dusk-backup/status');
    Vault::check($ability && $ability->execute()['count']===count($vault->status()['items']),'ability');
    wp_set_current_user(0);
    Vault::check(is_wp_error($ability->execute()),'anonymous ability');
    wp_set_current_user(1);
    echo "Read-only status ability and permission checks passed.\n";
}
$value = ['city'=>'Köln', 'nested'=>['<test>',42]];
update_option('dusk_test', $value);
$item = $vault->run('create', ['mode'=>'database','tables'=>[$wpdb->options]]);
update_option('dusk_test', 'changed');
$after=$vault->run('create',['mode'=>'database','tables'=>[$wpdb->options]]);
$compare=new WP_REST_Request('POST','/dusk-backup/v1/vault');
$compare->set_body_params(['action'=>'compare','parent'=>$item['id'],'id'=>$after['id']]);
wp_set_current_user(0);
Vault::check(401===rest_do_request($compare)->get_status(),'guest comparison');
$dispatch=new WP_REST_Request('POST','/dusk-backup/v1/vault');
$dispatch->set_body_params(['action'=>'dispatch','id'=>$item['id'],'alias'=>'unregistered','operation'=>'push']);
Vault::check(401===rest_do_request($dispatch)->get_status(),'guest dispatch');
wp_set_current_user(1);
Vault::check(409===rest_do_request($dispatch)->get_status(),'unknown destination');
$delta=rest_do_request($compare)->get_data();
Vault::check(1===$delta['tables'] && 1===$delta['counts']['modified'] && $wpdb->options===$delta['entries'][0]['path'],'table diff');
echo "Authorized comparison and denial for guest passed.\n";
$vault->run('restore', $item);
Vault::check(get_option('dusk_test') === $value, 'option restore');
echo "REST access and serialized database roundtrip passed.\n";
