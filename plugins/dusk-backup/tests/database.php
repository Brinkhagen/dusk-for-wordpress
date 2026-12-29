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
        echo "Real limited filesystem write failure, cleanup and prior archive verification passed.\n";
    }
    $vault=Plugin::vault();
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
