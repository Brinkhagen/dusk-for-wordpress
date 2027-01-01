<?php
use Dusk\Backup\Plugin;
use Dusk\Backup\Vault;

if (!defined('WP_CLI') || getenv('DUSK_TEST_SITE') !== 'disposable' || !is_multisite()) {
    exit(1);
}
wp_set_current_user(1);
Vault::check(is_super_admin() && Plugin::allowed(),'super admin');
$site = get_sites(['site__not_in'=>[get_main_site_id()],'number'=>1])[0];
$member = wp_create_user('network-member',wp_generate_password(32),'network-member@example.org');
add_user_to_blog($site->blog_id,$member,'administrator');
switch_to_blog($site->blog_id);
update_option('dusk_network_test', 'subsite data');
wp_set_current_user($member);
Vault::check(!Plugin::allowed(),'site admin');
restore_current_blog();
Vault::check(!Plugin::allowed(),'network denial');
wp_set_current_user(1);
$vault = Plugin::vault();
$item=$vault->run('create',['mode'=>'database']);
update_blog_option($site->blog_id,'dusk_network_test','changed');
$vault->run('restore',$item);
Vault::check('subsite data'===get_blog_option($site->blog_id,'dusk_network_test'),'network recovery');
echo "Network database recovery and subsite isolation passed.\n";
