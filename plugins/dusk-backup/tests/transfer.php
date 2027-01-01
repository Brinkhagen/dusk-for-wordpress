<?php
// Only run on disposable CI sites with an empty private transfer directory.
use Dusk\Backup\Plugin;
use Dusk\Backup\Vault;

if (!defined('WP_CLI') || getenv('DUSK_TEST_SITE') !== 'disposable' || !is_dir(getenv('DUSK_TEST_TRANSFER'))) {
    exit(1);
}
global $wpdb;
wp_set_current_user(1);
$work = getenv('DUSK_TEST_TRANSFER');
$fixture = static fn()=> ['url'=>home_url('/Köln'),'json'=>wp_json_encode(get_option('siteurl')),'path'=>ABSPATH.'wp-content','array'=>serialize([home_url()])];
$vault = Plugin::vault();
if ('source' === $args[0]) {
    $name=$wpdb->prefix.'dusk_inventory';
    Vault::check(false!==$wpdb->query("CREATE TABLE $name (id bigint unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY, label varchar(99) NOT NULL DEFAULT 'demo', amount decimal(10,2) DEFAULT NULL, UNIQUE KEY label_key (label(40))) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"),'create');
    $wpdb->query("INSERT INTO $name (label) VALUES ('custom')");
    update_option('dusk_transfer', $fixture());
    for ($i=0; $i<550; $i++) {
        add_option('dusk_page_'.$i, ['index'=>$i,'url'=>home_url()], '', false);
    }
    file_put_contents(ABSPATH.'transfer.bin',random_bytes(16777216));
    $item = $vault->run('create');
    copy(DUSK_BACKUP_DIR.'/'.$item['id'].'.zip',$work.'/package.zip');
    file_put_contents($work.'/digest',$item['sha256']);
    file_put_contents($work.'/filehash',hash_file('sha256',ABSPATH.'transfer.bin'));
    echo "Source snapshot produced.\n";
    return;
}
$config = hash_file('sha256',ABSPATH.'wp-config.php');
$size = filesize($work.'/package.zip');
$send = static function ($data,$offset,$total) {
    $request = new WP_REST_Request('POST','/dusk-backup/v1/transfer');
    $request->set_header('X-Dusk-Offset',(string)$offset);
    $request->set_header('X-Dusk-Size',(string)$total);
    $request->set_header('Content-Type','application/octet-stream');
    $request->set_body($data);
    return rest_do_request($request);
};
wp_set_current_user(0);
Vault::check(401 === $send('bad',0,3)->get_status(),'guest upload');
wp_set_current_user(1);
Vault::check(409 === $send('bad',0,3)->get_status(),'digest rejection');
$handle = fopen($work.'/package.zip','rb');
$offset=0;
while ($offset < $size) {
    $data = fread($handle,1048576);
    $result = $send($data,$offset,$size);
    $offset += strlen($data);
    if ($offset===1048576) {
        $request=new WP_REST_Request('POST','/dusk-backup/v1/vault');
        $request->set_body_params(['action'=>'uploaded','size'=>$size]);
        wp_set_current_user(0);
        Vault::check(401===rest_do_request($request)->get_status(),'anonymous resume');
        wp_set_current_user(1);
        $stored=rest_do_request($request)->get_data()['offset'];
        Vault::check($stored===$offset && !$vault->uploaded(1,$size+1) && !$vault->uploaded(2,$size),'resume identity');
        fclose($handle);
        $handle=fopen($work.'/package.zip','rb');
        Vault::check(0===fseek($handle,$stored),'resume seek');
        echo "Authorized transfer resumed after reopening source.\n";
    }
    Vault::check(200 === $result->get_status() && $result->get_data()['offset'] === $offset,'chunk');
}
fclose($handle);
$expected=$fixture();
Vault::check('https://target.example/Köln' === $expected['url'] && 'https://target.example' === json_decode($expected['json']), 'canonical HTTPS');
$vault->run('restore',['id'=>$result->get_data()['id']]);
Vault::check($config===hash_file('sha256',ABSPATH.'wp-config.php'),'target config');
Vault::check(file_get_contents($work.'/filehash')===hash_file('sha256',ABSPATH.'transfer.bin'),'file bytes');
$actual=get_option('dusk_transfer');
foreach ($expected as $field=>$value) {
    if (($actual[$field]??null)!==$value) {
        echo 'Mismatch in synthetic fixture: '. $field . ' ' . wp_json_encode([$value,$actual[$field]??null]) . PHP_EOL;
    }
}
Vault::check($expected===$actual,'target values');
Vault::check(get_option('dusk_page_549')['url']===home_url(),'paged rows');
Vault::check(get_option($wpdb->prefix.'user_roles') && get_user_meta(1,$wpdb->prefix.'capabilities',true),'target roles');
$name=$wpdb->prefix.'dusk_inventory';
Vault::check('custom'===$wpdb->get_var("SELECT label FROM $name WHERE id=1") && 2===count($wpdb->get_results("SHOW INDEX FROM $name")),'custom schema');
echo "Custom table, prefix, index and row reconstruction passed.\n";
echo "Chunked transfer, digest and access checks, 16 MiB file, domain, paths, roles and nested values passed.\n";
