<?php
// Offline copy-on-rotate. Keep the source generation intact until an independent recovery succeeds.
use Dusk\Backup\Vault;

if (PHP_SAPI !== 'cli' || realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== __FILE__ || $argc !== 4) {
    exit(2);
}
require_once __DIR__.'/offline-files.php';
require_once __DIR__.'/src/class-vault.php';
umask(0077);
$site=realpath($argv[1]);
$source=realpath($argv[2]);
$parent=realpath(dirname($argv[3]));
$target=$argv[3];
$old=(string)getenv('DUSK_BACKUP_PASSWORD');
$new=(string)getenv('DUSK_NEW_PASSWORD');
Vault::check($site && $source && $parent && $parent.DIRECTORY_SEPARATOR.basename($target)===$target
    && !file_exists($target) && !is_link($target) && !is_link($argv[2])
    && !str_starts_with(strtolower($target),strtolower($site.DIRECTORY_SEPARATOR))
    && !str_starts_with(strtolower($target),strtolower($source.DIRECTORY_SEPARATOR))
    && strlen($new)>=24 && !hash_equals($new,$old),'path');
$vault=new Vault($site,$source,null,$old);
$lock=new SplFileObject($source.'/lock','c');
Vault::check($lock->flock(LOCK_EX|LOCK_NB) && !glob($source.'/*.request') && !glob($source.'/transfer-*.part') &&
    !file_exists($source.'/stage.owner') &&
    !file_exists($source.'/queue') && !file_exists($source.'/restore.intent'),'busy');
$items=$vault->status()['items'];
Vault::check((bool)$items,'invalid');
$tmp=$target.'.building-'.bin2hex(random_bytes(8));
Vault::check(mkdir($tmp,0700),'write');
$next=new Vault($site,$tmp,null,$new);
$key=file_get_contents($tmp.'/auth.key');
foreach ($items as $item) {
    $id=$item['id'];
    Vault::check(preg_match('/^[0-9]{14}-[a-f0-9]{12}$/D',$id),'invalid');
    $in=new ZipArchive();
    $out=new ZipArchive();
    $path=$source.'/'.$id.'.zip';
    $file=$tmp.'/'.$id.'.zip';
    Vault::check(!is_link($path) && hash_equals($item['sha256'],hash_file('sha256',$path)) &&
        $in->open($path,ZipArchive::RDONLY)===true && $out->open($file,ZipArchive::CREATE|ZipArchive::EXCL)===true,'invalid');
    if ($item['encrypted']) {
        Vault::check($old!=='' && $in->setPassword($old),'key');
    }
    if ($in->getArchiveComment()) {
        $meta=json_decode($in->getArchiveComment(),true,512,JSON_THROW_ON_ERROR);
        $meta['encrypted']=true;
        Vault::check($out->setArchiveComment(json_encode($meta,JSON_THROW_ON_ERROR)),'write');
    }
    $parts=[];
    try {
        for ($i=0;$i<$in->count();++$i) {
            $name=$in->getNameIndex($i);
            $stream=$in->getStream($name);
            Vault::check((bool)$stream,'key');
            $part=$tmp.'/member-'.$i;
            $handle=fopen($part,'xb');
            $parts[]=$part;
            $size=stream_copy_to_stream($stream,$handle);
            fclose($handle);
            fclose($stream);
            $hash=hash_file('sha256',$part);
            Vault::check($size===$in->statIndex($i)['size'] && hash_equals($in->getCommentIndex($i),$hash),'invalid');
            Vault::check($out->addFile($part,$name) && $out->setCommentName($name,$hash) &&
                $out->setEncryptionName($name,ZipArchive::EM_AES_256,$new),'write');
        }
        Vault::check($out->close() && $in->close(),'write');
    } finally {
        unset($out,$in);
        foreach ($parts as $part) {
            Vault::check(unlink($part),'write');
        }
    }
    $item['sha256']=hash_file('sha256',$file);
    $item['encrypted']=true;
    $item['size']=filesize($file);
    $item['mac']=hash_hmac('sha256',json_encode($item,JSON_THROW_ON_ERROR),$key);
    $raw=json_encode($item,JSON_THROW_ON_ERROR);
    Vault::check(file_put_contents($tmp.'/'.$id.'.json',$raw)===strlen($raw),'write');
    $next->run('verify',['id'=>$id]);
}
Vault::check(!file_exists($target) && rename($tmp,$target),'write');
echo count($items)." verified archive(s). Retain both generations until recovery is tested.\n";
