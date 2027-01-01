<?php
// Ephemeral hosted fixture only. Kill this WP-CLI process inside an open restore transaction.
use Dusk\Backup\Plugin;

if ( 'true' !== getenv( 'GITHUB_ACTIONS' ) || 'disposable' !== getenv( 'DUSK_TEST_SITE' )
    || 'cli' !== PHP_SAPI || ! defined( 'WP_CLI' ) || ! WP_CLI || ! function_exists( 'posix_kill' ) ) {
    throw new RuntimeException( 'Requires isolated WP-CLI with POSIX signals' );
}

global $wpdb;
$prefix = 'INSERT INTO `' . $wpdb->options . '`';
add_filter( 'query', static function ( $sql ) use ( $prefix ) {
    static $rows = 0;
    if ( 'after' === getenv( 'DUSK_TEST_BOUNDARY' ) ) {
        if ( str_starts_with( $sql, $prefix ) ) {
            ++$rows;
        }
        if ( 'COMMIT' === $sql && $rows > 10 ) {
            global $wpdb;
            if ( ! $wpdb->dbh->commit() ) {
                throw new RuntimeException( 'Cannot commit fixture' );
            }
            fwrite( STDERR, "Stopping immediately after the SQL commit.\n" );
            posix_kill( getmypid(), 9 );
            throw new RuntimeException( 'Signal failed' );
        }
        return $sql;
    }
    if ( str_starts_with( $sql, $prefix ) && ++$rows === 10 ) {
        if ( 'daemon' === getenv( 'DUSK_TEST_BOUNDARY' ) ) {
            $barrier = getenv( 'DUSK_TEST_BARRIER' );
            touch( $barrier );
            for ( $i = 0; $i < 300 && file_exists( $barrier ); ++$i ) {
                usleep(100000);
                clearstatcache();
            }
            return $sql;
        }
        fwrite( STDERR, "Stopping after nine option inserts.\n" );
        posix_kill( getmypid(), 9 );
        throw new RuntimeException( 'Signal failed' );
    }
    return $sql;
} );
Plugin::vault()->run( 'restore', array( 'id' => getenv( 'DUSK_TEST_ARCHIVE' ), 'mode' => 'database' ) );
throw new RuntimeException( 'Restore did not reach expected interruption' );
