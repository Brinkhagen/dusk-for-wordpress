<?php
require_once dirname(__DIR__).'/offline-files.php';
use Dusk\Backup\Vault;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/src/class-vault.php';

final class VaultTest extends TestCase {
    private string $site;
    private string $store;

    protected function setUp(): void {
        $base = sys_get_temp_dir() . '/dusk-unit-' . bin2hex(random_bytes(6));
        mkdir($base);
        mkdir($this->site = $base . '/site');
        mkdir($this->store = $base . '/vault', 0700);
        file_put_contents($this->site . '/example', 'data');
    }

    protected function tearDown(): void {
        foreach ([$this->site, $this->store] as $dir) {
            foreach (glob($dir . '/*') as $file) {
                unlink($file);
            }
            rmdir($dir);
        }
        rmdir(dirname($this->site));
    }

    public function testRejectsChangedMetadata(): void {
        $vault = new Vault($this->site, $this->store);
        $item = $vault->run('create', ['mode'=>'files']);
        $path = $this->store . '/' . $item['id'] . '.json';
        file_put_contents($path, str_replace('"files"', '"full"', file_get_contents($path)));
        $this->expectExceptionMessage('invalid');
        $vault->status();
    }

    public function testRejectsMissingKeyWithoutReplacingIt(): void {
        $vault = new Vault($this->site, $this->store);
        $vault->run('create', ['mode'=>'files']);
        unlink($this->store . '/auth.key');
        $this->expectExceptionMessage('key');
        new Vault($this->site, $this->store);
    }

    public function testRejectsUnavailableEncryptionSecret(): void {
        $vault = new Vault($this->site, $this->store, null, bin2hex(random_bytes(16)));
        $item = $vault->run('create', ['mode'=>'files']);
        $other = new Vault($this->site, $this->store);
        $this->expectExceptionMessage('key');
        $other->run('restore', $item);
    }

    public function testRollbackOnDestinationConflict(): void {
        $vault = new Vault($this->site, $this->store);
        file_put_contents($this->site.'/second','second');
        $item = $vault->run('create',['mode'=>'files']);
        $zip = new ZipArchive();
        $zip->open($this->store.'/'.$item['id'].'.zip');
        $first = $this->site.'/'.substr($zip->getNameIndex(0),5);
        $second = $this->site.'/'.substr($zip->getNameIndex(1),5);
        $zip->close();
        file_put_contents($first,'live');
        unlink($second);
        mkdir($second);
        try {
            $vault->run('restore',$item);
            self::fail('Expected file/directory conflict');
        } catch (RuntimeException $error) {
            self::assertSame('write',$error->getMessage());
            self::assertSame('live', file_get_contents($first));
        } finally {
            rmdir($second);
        }
    }

    public function testExcludesSymbolicLinks(): void {
        if (DIRECTORY_SEPARATOR === '\\') {
            self::markTestSkipped('Requires link privileges on Windows');
        }
        symlink($this->store, $this->site . '/link');
        $vault = new Vault($this->site, $this->store);
        self::assertSame(1, $vault->run('create', ['mode'=>'files'])['count']);
    }
}
