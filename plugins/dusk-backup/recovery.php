<?php
// Shell-only file recovery. No HTTP entry point or WordPress bootstrap.
namespace Dusk\Backup;

if ( PHP_SAPI !== 'cli' || realpath( $_SERVER['SCRIPT_FILENAME'] ?? '' ) !== __FILE__ ) {
	exit;
}
require_once __DIR__ . '/offline-files.php';
require_once __DIR__ . '/src/class-vault.php';
if ( $argc < 3 || $argc > 4 ) {
	fwrite( STDERR, "Usage: php recovery.php SITE_ROOT PRIVATE_DIRECTORY [ARCHIVE_ID]\n" );
	exit( 2 );
}
try {
	$vault = new Vault( $argv[1], $argv[2], null, getenv( 'DUSK_BACKUP_PASSWORD' ) ?: '' );
	if ( $argc === 3 ) {
		foreach ( $vault->status()['items'] as $item ) {
			if ( $item['mode'] !== 'database' ) {
				echo $item['id'] . ' ' . $item['sha256'] . PHP_EOL;
			}
		}
		exit;
	}
	$selection = array(
		'id'   => $argv[3],
		'mode' => 'files',
	);
	$vault->run( 'verify', $selection );
	echo 'Overwrite files in ' . realpath( $argv[1] ) . '? Type the full archive ID: ';
	Vault::check( trim( (string) fgets( STDIN ) ) === $argv[3], 'cancelled' );
	$vault->run( 'restore', $selection );
	echo "Files restored. Additional files and database rows were left in place.\n";
} catch ( \Throwable $error ) {
	fwrite( STDERR, "Recovery stopped. Check the directory, permissions, archive ID and key.\n" );
	exit( 1 );
}
