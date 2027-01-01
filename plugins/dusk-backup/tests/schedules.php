<?php
use Dusk\Backup\Schedules;
use Dusk\Backup\Vault;
if (!defined('WP_CLI') || getenv('DUSK_TEST_SITE')!=='disposable') exit(1);
wp_set_current_user(1);
$call=static function($params){
    $request=new WP_REST_Request('POST','/dusk-backup/v1/vault');
    $request->set_body_params($params);
    return rest_do_request($request);
};
$base=['action'=>'plan','mode'=>'database','interval'=>'daily','at'=>'04:20','profile'=>'new','keep'=>1];
$first=$call($base+['name'=>'Köln']);
$second=$call(['name'=>'مساء','interval'=>'weekly','weekday'=>3]+$base);
Vault::check($first->get_status()===200 && $second->get_status()===200,'schedules');
$a=$first->get_data()['saved'];
$b=$second->get_data()['saved'];
$profiles=Schedules::profiles();
Vault::check($a!==$b && $profiles[$a]['next'] && $profiles[$b]['next'],'distinct cron events');
Vault::check($second->get_data()['next']===min($profiles[$a]['next'],$profiles[$b]['next']),'earliest');
Vault::check(409===$call(['at'=>'25:42','profile'=>$a,'name'=>'invalid']+$base)->get_status(),'invalid');
Vault::check($profiles[$a]['next']===Schedules::profiles()[$a]['next'],'preserve valid event');
foreach([$a,$b,$a] as $id)do_action('dusk_backup_tick',$id);
$items=Dusk\Backup\Plugin::vault()->status()['items'];
foreach([$a,$b] as $id){
    Vault::check(count(array_filter($items,fn($i)=>($i['profile']??'')===$id))===1,'retention isolation');
    $delete=['action'=>'remove_plan','profile'=>$id];
    Vault::check($call($delete)->get_status()===409,'delete confirmation');
    Vault::check($call($delete+['confirm'=>$id])->get_status()===200 && !wp_next_scheduled('dusk_backup_tick',[$id]),'delete');
}
Vault::check(count($items)===count(Dusk\Backup\Plugin::vault()->status()['items']),'preserve archives');
$third=$call(['name'=>'Worker','mode'=>'files','exclude'=>"wp-admin\nwp-includes\nwp-content"]+$base);
Vault::check(200===$third->get_status(),'file schedule');
$c=$third->get_data()['saved'];
foreach ([1,2] as $cycle) {
    do_action('dusk_backup_tick',$c);
    $active=Dusk\Backup\Plugin::vault();
    Vault::check($active->status()['pending'] && wp_next_scheduled('dusk_backup_step'),'armed file batch');
    for ($i=0;$i<12 && $active->status()['pending'];++$i) {
        wp_clear_scheduled_hook('dusk_backup_step');
        do_action('dusk_backup_step');
    }
    $points=array_filter($active->status()['items'],fn($i)=>($i['profile']??'')===$c);
    Vault::check(!$active->status()['pending'] && count($points)===1 && reset($points)['kind']==='scheduled','file retention');
    $active->run('verify',reset($points));
}
Vault::check($call(['action'=>'remove_plan','profile'=>$c,'confirm'=>$c])->get_status()===200,'remove file plan');
echo "Scheduled file queue and independent retention passed.\n";
echo "Independent schedule events, validation, rotation and removal passed.\n";
