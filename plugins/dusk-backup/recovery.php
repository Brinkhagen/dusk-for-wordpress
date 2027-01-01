<?php
// Shell-only file recovery. No HTTP entry point or WordPress bootstrap.
namespace Dusk\Backup;

if ( PHP_SAPI !== 'cli' || realpath( $_SERVER['SCRIPT_FILENAME'] ?? '' ) !== __FILE__ ) {
	exit;
}
require_once __DIR__ . '/offline-files.php';
require_once __DIR__ . '/src/class-vault.php';
if ( $argc < 3 || $argc > 5 ) {
	fwrite( STDERR, "Usage: php recovery.php SITE_ROOT PRIVATE_DIRECTORY [ARCHIVE_ID [files|database|full]]\n" );
	exit( 2 );
}
try {
	$scope = $argv[4] ?? 'files';
	Vault::check( in_array( $scope, array( 'files', 'database', 'full' ), true ), 'mode' );
	$db = null;
	if ( 'files' !== $scope ) {
		require_once __DIR__ . '/offline-database.php';
		$db = new Offline_Database();
	}
	$vault = new Vault( $argv[1], $argv[2], $db, getenv( 'DUSK_BACKUP_PASSWORD' ) ?: '' );
	if ( $argc === 3 ) {
		if ( $vault->status()['recovery'] ) {
			echo 'Pending restore: ' . json_encode( $vault->status()['recovery'] ) . PHP_EOL;
		}
		foreach ( $vault->status()['items'] as $item ) {
			if ( ! isset( $item['origin'] ) ) {
				echo $item['id'] . ' ' . $item['mode'] . ' ' . $item['sha256'] . PHP_EOL;
			}
		}
		exit;
	}
	$selection = array(
		'id'   => $argv[3],
		'mode' => $scope,
	);
	$pending = $vault->status()['recovery'];
	if ( $pending ) {
		Vault::check( $pending['id'] === $argv[3] && $pending['mode'] === $scope, 'interrupted' );
		echo 'Replay interrupted restore. Original safety copy: ' . $pending['safety'] . PHP_EOL;
		$selection['resume'] = true;
	}
	$vault->run( 'verify', $selection );
	echo 'Restore ' . $scope . ' in ' . realpath( $argv[1] ) . '? Type the full archive ID: ';
	Vault::check( trim( (string) fgets( STDIN ) ) === $argv[3], 'cancelled' );
	$vault->run( 'restore', $selection );
	echo "Recovery completed. Check the site and clear any persistent object cache.\n";
} catch ( \Throwable $error ) {
	fwrite( STDERR, "Recovery stopped. Check the directory, permissions, archive ID and key.\n" );
	exit( 1 );
}
