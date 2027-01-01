<?php
use Dusk\Backup\Database;
use Dusk\Backup\Plugin;
use Dusk\Backup\Vault;

if (!defined('WP_CLI') || getenv('DUSK_TEST_SITE') !== 'disposable' || getenv('GITHUB_ACTIONS') !== 'true' || get_option('siteurl') !== 'http://localhost:8877') {
    exit(1);
}
global $wpdb;
$name=$wpdb->prefix.'dusk_fixture_'.bin2hex(random_bytes(5));
Vault::check(false !== $wpdb->query("CREATE TABLE $name (id int PRIMARY KEY, payload longtext NOT NULL) ENGINE=InnoDB"),'fixture');
try {
    for ($i=0; $i<10000; $i+=100) {
        $rows=array_map(static fn($n)=>"($n, REPEAT('x',2048))", range($i,$i+99));
        Vault::check(100===$wpdb->query("INSERT INTO $name VALUES ".implode(',',$rows)), 'insert');
    }
    $db = new Database($wpdb);
    $second = new mysqli('127.0.0.1',DB_USER,DB_PASSWORD,DB_NAME,(int)getenv('DUSK_DB_PORT'));
    $db->snapshot(static function() use ($second,$name,$wpdb) {
        $query="SELECT payload FROM $name WHERE id=0";
        $before=$wpdb->get_var($query);
        $second->query("UPDATE $name SET payload='new value' WHERE id=0");
        Vault::check($before === $wpdb->get_var($query),'read consistency');
    });
    Vault::check('new value'===$wpdb->get_var("SELECT payload FROM $name WHERE id=0"),'concurrent write');
    $parent=$wpdb->prefix.'dusk_parent';
    $child=$wpdb->prefix.'dusk_child';
    Vault::check(false!==$wpdb->query("CREATE TABLE $parent (id INT NOT NULL PRIMARY KEY) ENGINE=InnoDB"),'parent');
    Vault::check(false!==$wpdb->query("CREATE TABLE $child (id INT NOT NULL PRIMARY KEY, ref INT, n INT, doubled INT GENERATED ALWAYS AS (n*2) STORED, CONSTRAINT dusk_ref FOREIGN KEY(ref) REFERENCES $parent(id) ON DELETE CASCADE) ENGINE=InnoDB"),'child');
    $wpdb->query("INSERT INTO $parent VALUES (1)");
    $wpdb->query("INSERT INTO $child(id,ref,n) VALUES (10,1,7)");
    $vault=Plugin::vault();
    $both=$vault->run('create',['mode'=>'database','tables'=>[$child,$parent]]);
    $wpdb->query("DROP TABLE $child");
    $wpdb->query("DROP TABLE $parent");
    $vault->run('restore',$both);
    Vault::check(14===(int)$wpdb->get_var("SELECT doubled FROM $child WHERE id=10"),'generated');
    $wpdb->query("UPDATE $child SET n=9");
    $vault->run('restore',$both);
    Vault::check(14===(int)$wpdb->get_var("SELECT doubled FROM $child WHERE id=10"),'dependency order');
    $wpdb->query("DROP TABLE $child");
    $wpdb->query("DROP TABLE $parent");
    echo "WordPress ZIP foreign key and stored column reconstruction and repeat recovery passed.\n";
    $limited=getenv('DUSK_LIMITED_VAULT');
    if ($limited) {
        Vault::check(disk_total_space($limited)<=8388608,'isolated mount');
        $small=new Vault(ABSPATH,$limited,$db);
        $small->run('create',['mode'=>'database','tables'=>[$wpdb->options]]);
        try {
            $small->run('create',['mode'=>'database','tables'=>[$name]]);
            throw new RuntimeException('Unexpected success on limited filesystem');
        } catch (Throwable $e) {
            Vault::check(str_contains($e->getMessage(),'space') || str_contains($e->getMessage(),'write'),$e->getMessage());
        }
        Vault::check(count($small->status()['items'])===1 && !glob($limited.'/*.rows') && !glob($limited.'/*.part'),'partial publication');
        $small->run('verify',$small->status()['items'][0]);
        $folder=dirname(DUSK_BACKUP_DIR).'/limited-files';
        mkdir($folder,0700);
        file_put_contents($folder.'/data',random_bytes(1048576));
        $batch=new Vault($folder,$limited);
        $batch->worker('queue',['mode'=>'files']);
        file_put_contents($limited.'/reserved',str_repeat('x',disk_free_space($limited)-1048576));
        try {
            $batch->worker('step');
            throw new RuntimeException('Unexpected limited batch success');
        } catch (Throwable $error) {
            Vault::check($error->getMessage()==='space','file budget');
        }
        Vault::check($batch->status()['pending'] && count($batch->status()['items'])===1,'preserved queue');
        unlink($limited.'/reserved');
        $resumed=$batch->worker('step');
        $batch->run('verify',$resumed);
        Vault::check(count($batch->status()['items'])===2,'capacity recovery');
        echo "File queue recovered after space was returned.\n";
        echo "Real limited filesystem write failure, cleanup and prior archive verification passed.\n";
    }
    $vault=Plugin::vault();
    $jobRoot=dirname(DUSK_BACKUP_DIR).'/queue-root';
    $jobDir=dirname(DUSK_BACKUP_DIR).'/queue-private';
    mkdir($jobRoot,0700);
    mkdir($jobDir,0700);
    file_put_contents($jobRoot.'/seed','test');
    $queue=new Vault($jobRoot,$jobDir,$db);
    $queue->worker('queue',['mode'=>'full','tables'=>[$name]]);
    $interrupt=static function($sql) use ($name) {
        if (str_starts_with($sql,"SELECT * FROM `$name`") && str_ends_with($sql,'OFFSET 500')) {
            throw new RuntimeException('worker interrupted');
        }
        return $sql;
    };
    add_filter('query',$interrupt);
    try {
        $queue->worker('step');
        throw new RuntimeException('expected interruption');
    } catch (RuntimeException $error) {
        Vault::check('worker interrupted'===$error->getMessage(),$error->getMessage());
    } finally {
        remove_filter('query',$interrupt);
    }
    $pages=glob($jobDir.'/page-*.cache');
    Vault::check(count($pages)===2 && !glob($jobDir.'/*.rows'),'page checkpoint');
    $original=file_get_contents($pages[0]);
    file_put_contents($pages[0],$original.'x');
    try {
        $queue->worker('step');
        throw new RuntimeException('accepted invalid checkpoint');
    } catch (RuntimeException $error) {
        Vault::check('invalid'===$error->getMessage(),$error->getMessage());
    }
    file_put_contents($pages[0],$original);
    $wpdb->query("UPDATE $name SET payload='changed between snapshots' WHERE id=0");
    $check=static function($sql) use ($name) {
        if (str_starts_with($sql,"SELECT * FROM `$name`") && str_ends_with($sql,'OFFSET 250')) {
            throw new RuntimeException('unchanged page re-exported');
        }
        return $sql;
    };
    add_filter('query',$check);
    $queue=new Vault($jobRoot,$jobDir,$db);
    $result=$queue->worker('step');
    remove_filter('query',$check);
    Vault::check(!glob($jobDir.'/page-*.cache*') && !$queue->status()['pending'],'cleanup');
    $checkZip=new ZipArchive();
    $checkZip->open($jobDir.'/'.$result['id'].'.zip');
    $rows=$checkZip->getStream('rows/'.$name);
    fgets($rows);
    Vault::check(base64_decode(json_decode(fgets($rows),true)['payload'])==='changed between snapshots','stale row');
    fclose($rows);
    $checkZip->close();
    echo "Queued SQL page resume, tamper rejection and snapshot drift checks passed.\n";
    $item=$vault->run('create',['mode'=>'database','tables'=>[$name]]);
    $wpdb->query("DELETE FROM $name WHERE id>0");
    $vault->run('restore',$item);
    Vault::check(10000===(int)$wpdb->get_var("SELECT COUNT(*) FROM $name"),'large restore');
    $zip=new ZipArchive();
    $zip->open(DUSK_BACKUP_DIR.'/'.$item['id'].'.zip');
    $stream=$zip->getStream('rows/'.$name);
    $fault=fopen('php://temp','w+b');
    fwrite($fault,fgets($stream).fgets($stream)."{invalid\n");
    rewind($fault);
    try {
        $db->restore([$name=>$fault]);
        throw new RuntimeException('Malformed input was accepted');
    } catch (JsonException $expected) {
        Vault::check(10000===(int)$wpdb->get_var("SELECT COUNT(*) FROM $name"),'rollback');
    }
    $loseSession=static function($sql) use ($wpdb,$name) {
        if (str_starts_with($sql,"INSERT INTO `$name`")) {
            $wpdb->query('SET @dusk_backup_session = NULL');
        }
        return $sql;
    };
    add_filter('query',$loseSession);
    try {
        $db->restore([$name=>$zip->getStream('rows/'.$name)]);
        throw new RuntimeException('Session loss was accepted');
    } catch (RuntimeException $error) {
        Vault::check('database'===$error->getMessage() && 10000===(int)$wpdb->get_var("SELECT COUNT(*) FROM $name"),'session rollback');
    } finally {
        remove_filter('query',$loseSession);
    }
    echo "Database session loss rejected and transaction rolled back.\n";
    echo "10,000 rows, concurrent writer and forced SQL rollback passed.\n";
} finally {
    $wpdb->query("DROP TABLE $name");
}
