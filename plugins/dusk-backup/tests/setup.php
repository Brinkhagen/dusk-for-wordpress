<?php
use Dusk\Backup\Vault;
use Dusk\Backup\Plugin;
if ( !defined('WP_CLI') || getenv('DUSK_TEST_SITE') !== 'disposable' || defined('DUSK_BACKUP_DIR') ) {
    exit(1);
}
$call=static function($action='', $path=''){
    $request=new WP_REST_Request($action?'POST':'GET','/dusk-backup/v1/vault');
    if($action) $request->set_body_params(['action'=>$action,'confirm'=>$path]);
    return rest_do_request($request);
};
wp_set_current_user(0);
Vault::check(401===$call('setup')->get_status(),'guest setup');
wp_set_current_user(1);
putenv('DOCUMENT_ROOT='.dirname(ABSPATH));
Vault::check(409===$call()->get_status(),'ancestor root');
putenv('DOCUMENT_ROOT='.realpath(ABSPATH));
$path=$call()->get_data()['setup'];
Vault::check(dirname($path)===dirname(ABSPATH) && !file_exists($path),'private sibling');
Vault::check(409===$call('setup',ABSPATH)->get_status() && !file_exists($path),'wrong confirmation');
$result=$call('setup',$path);
Vault::check(200===$result->get_status() && $result->get_data()['encrypted'],'setup');
Vault::check(0700===(fileperms($path)&0777) && 0600===(fileperms($path.'/archive.secret')&0777),'permissions');
Vault::check(409===$call('setup',$path)->get_status(),'overwrite denied');
$vault=Plugin::vault();
$item=$vault->run('create',['mode'=>'database']);
Vault::check($item['encrypted'] && Plugin::vault()->run('verify',$item)['id']===$item['id'],'encrypted readback');
echo "Private setup, permissions, authorization and encrypted readback passed.\n";
