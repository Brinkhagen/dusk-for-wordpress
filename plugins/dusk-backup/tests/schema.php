<?php
use Dusk\Backup\Schema;
use Dusk\Backup\Vault;
require_once dirname(__DIR__).'/src/class-schema.php';
require_once dirname(__DIR__).'/src/class-vault.php';

$ddl = "CREATE TABLE `old_demo` (\n  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,\n  `name` varchar(80) NOT NULL DEFAULT 'demo',\n  PRIMARY KEY (`id`),\n  UNIQUE KEY `idx` (`name`(30))\n) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
Vault::check(str_starts_with(Schema::create('new_demo',$ddl),'CREATE TABLE `new_demo` ('),'prefix');
foreach ([$ddl.';',str_replace('bigint','other',$ddl),str_replace("'demo'","(version())",$ddl),str_replace('unsigned','/* comment */',$ddl),$ddl.' DATA DIRECTORY=foo'] as $bad) {
    try {
        Schema::create('new_demo',$bad);
    } catch (Throwable $e) {
        continue;
    }
    throw new RuntimeException('Unexpected definition accepted');
}
echo "Restricted schema compiler passed.\n";
