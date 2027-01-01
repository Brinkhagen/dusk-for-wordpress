<?php
// Run through the separate provisioning kit on a fresh isolated site only.
use Dusk\Backup\Plugin;
use Dusk\Backup\Vault;

if ( PHP_SAPI !== 'cli' || ! defined( 'WP_CLI' ) || ! WP_CLI || ! getenv( 'DUSK_INSTALL_ARCHIVE' ) ) {
	exit( 2 );
}
$file = new SplFileObject( getenv( 'DUSK_INSTALL_ARCHIVE' ), 'rb' );
$size = $file->getSize();
$vault = Plugin::vault();
Vault::check( ! is_multisite() && ! $vault->status()['items'], 'origin' );
$offset = 0;
while ( $offset < $size ) {
	$part = $vault->receive( 1, $offset, $size, $file->fread( 1048576 ) );
	$offset = $part['offset'];
}
$item = $vault->run( 'verify', $part );
Vault::check( 'full' === $item['mode'] && isset( $item['origin'] ), 'origin' );
$vault->run( 'restore', $part );
