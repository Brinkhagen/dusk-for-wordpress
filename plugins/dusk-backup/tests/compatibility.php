<?php
// Synthetic records on the two hosted CI sites only.
use Dusk\Backup\Plugin;
use Dusk\Backup\Vault;

$folder=getenv('DUSK_FIXTURE');
if (!defined('WP_CLI') || getenv('DUSK_TEST_SITE')!=='disposable' || getenv('GITHUB_ACTIONS')!=='true' ||
    !is_dir($folder) || !in_array(home_url(),['http://localhost:8877','https://fresh.example'],true)) exit(1);
global $wpdb;
$command=$args[0];
$vault=Plugin::vault();
$start=hrtime(true);
Vault::check(class_exists('WC_Product_Simple') && class_exists('WPCF7_ContactForm') && defined('WPSEO_VERSION') &&
    in_array('classic-editor/classic-editor.php',get_option('active_plugins'),true),'activation');
if ($command==='seed') {
    $product=new WC_Product_Simple();
    $product->set_name('Prüfung — 東京');
    $product->set_regular_price('37.50');
    $product->set_sku('DUSK-COMPAT-01');
    $product->set_status('publish');
    $id=$product->save();
    $order=wc_create_order();
    Vault::check(!is_wp_error($order) && (bool)$order->add_product($product,2),'order');
    $order->calculate_totals();
    $order->save();
    $form=wp_insert_post(['post_type'=>'wpcf7_contact_form','post_title'=>'DUSK contact','post_status'=>'publish'],true);
    Vault::check(!is_wp_error($form),'form');
    update_post_meta($form,'_form','[text* dusk-name]');
    update_post_meta($id,'_yoast_wpseo_metadesc','DUSK · '.home_url('/sample'));
    update_option('classic-editor-replace','classic');
    update_option('dusk_compat_ids',[$id,$order->get_id(),$form]);
} elseif ($command==='backup') {
    $item=$vault->run('create',['mode'=>'database']);
    Vault::check($item['encrypted'] && copy(DUSK_BACKUP_DIR.'/'.$item['id'].'.zip',$folder.'/db.zip'),'archive');
    file_put_contents($folder.'/sha256',$item['sha256']);
    file_put_contents($folder.'/id',$item['id']);
    echo 'Encrypted database bytes '.$item['size'].PHP_EOL;
} elseif ($command==='mutate') {
    [$id,$oid,$form]=get_option('dusk_compat_ids');
    $product=wc_get_product($id);
    $product->set_regular_price('1.00');
    $product->save();
    wc_get_order($oid)->delete(true);
    delete_post_meta($form,'_form');
    delete_post_meta($id,'_yoast_wpseo_metadesc');
    update_option('classic-editor-replace','block');
    Vault::check(!wc_get_order($oid) && !get_post_meta($form,'_form',true),'mutation');
} elseif ($command==='restore') {
    $vault->run('restore',['id'=>file_get_contents($folder.'/id'),'mode'=>'database']);
} elseif ($command==='migrate') {
    Vault::check(home_url()==='https://fresh.example' && !get_option('dusk_compat_ids'),'target');
    $file=fopen($folder.'/db.zip','rb');
    $size=filesize($folder.'/db.zip');
    $offset=0;
    while ($offset<$size) {
        $part=$vault->receive(get_current_user_id(),$offset,$size,fread($file,1048576));
        $offset=$part['offset'];
    }
    fclose($file);
    $vault->run('restore',['id'=>$part['id'],'mode'=>'database']);
} elseif ($command==='verify') {
    [$id,$oid,$form]=get_option('dusk_compat_ids');
    $product=wc_get_product($id);
    $order=wc_get_order($oid);
    Vault::check($product && $product->get_name()==='Prüfung — 東京' && $product->get_sku()==='DUSK-COMPAT-01' &&
        (float)$product->get_regular_price()===37.5 && $order && $order->get_item_count()===2 && (float)$order->get_total()===75.0,'shop');
    Vault::check(WPCF7_ContactForm::get_instance($form)->prop('form')==='[text* dusk-name]','contact');
    Vault::check(get_post_meta($id,'_yoast_wpseo_metadesc',true)==='DUSK · '.home_url('/sample'),'seo');
    Vault::check(get_option('classic-editor-replace')==='classic','editor');
    echo 'Compatibility data verified on '.home_url().' prefix '.$wpdb->prefix.PHP_EOL;
} else exit(1);
printf("DUSK compat %s %.3f seconds, peak PHP %.1f MiB\n",$command,(hrtime(true)-$start)/1e9,memory_get_peak_usage(true)/1048576);
