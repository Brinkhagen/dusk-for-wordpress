<?php
use Dusk\Backup\Vault;
require dirname(__DIR__).'/offline-files.php';
require dirname(__DIR__).'/src/class-vault.php';
require dirname(__DIR__).'/src/class-changes.php';

$base=sys_get_temp_dir().'/dusk-delta-'.bin2hex(random_bytes(6));
mkdir($base,0700);
mkdir($root=$base.'/site');
mkdir($store=$base.'/vault',0700);
try {
    $v=new Vault($root,$store,null,bin2hex(random_bytes(16)));
    foreach(['same'=>'abc','equal-size'=>'xyz','gone'=>'0'] as $name=>$value)file_put_contents("$root/$name",$value);
    $a=$v->run('create',['mode'=>'files']);
    file_put_contents("$root/equal-size",'abc');
    unlink("$root/gone");
    foreach(range(1,63) as $i)file_put_contents("$root/extra-$i",'1');
    $b=$v->run('create',['mode'=>'files']);
    $args=['id'=>$b['id'],'parent'=>$a['id']];
    $initial=$v->status()['job'];
    $page=$v->run('compare',$args);
    $next=$v->run('compare',$args+['offset'=>50]);
    $all=array_merge($page['entries'],$next['entries']);
    Vault::check($page['counts']===['added'=>63,'modified'=>1,'removed'=>1] && $page['bytes']===62,'delta');
    Vault::check($page['total']===65 && count($page['entries'])===50 && count(array_unique(array_column($all,'path')))===65,'pages');
    Vault::check($v->status()['job']===$initial,'read only');
    $reverse=$v->run('compare',['parent'=>$b['id'],'id'=>$a['id']]);
    Vault::check($reverse['counts']['removed']===63 && $reverse['bytes']===-62,'reverse');
    $identical=$v->run('create',['mode'=>'files']);
    Vault::check(0===$v->run('compare',['parent'=>$b['id'],'id'=>$identical['id']])['total'],'identical');
    file_put_contents($store.'/'.$a['id'].'.zip','tamper',FILE_APPEND);
    foreach([$args,['id'=>$b['id'],'parent'=>$b['id']],$args+['offset'=>-1],['id'=>'../x','parent'=>$b['id']]] as $bad){
        try {
            $v->run('compare',$bad);
            throw new Exception('Unexpected comparison success');
        } catch(RuntimeException $error){
            Vault::check($error->getMessage()==='invalid','failed closed');
        }
    }
    echo "Verified encrypted comparison, paging, same-size changes, reverse, identity, tampering and lock state.\n";
} finally {
    foreach([$root,$store] as $dir){
        foreach(glob($dir.'/*') as $path)unlink($path);
        rmdir($dir);
    }
    rmdir($base);
}
