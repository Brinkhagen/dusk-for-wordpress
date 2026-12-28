<?php
/** Host-only, single-package staging checkpoint. Invoke through WP-CLI eval-file.
 *
 * @package DuskDoctor
 */

defined( 'ABSPATH' ) || exit;
( defined( 'WP_CLI' ) && WP_CLI && 'cli' === PHP_SAPI ) || exit;

( static function ( $arguments ) {
	global $wpdb;
	$fail = static function () {
		WP_CLI::error( __( 'Package operation stopped. Check the environment, private storage, package identifier and checkpoint digest. Preserve both directories for inspection.', 'dusk-doctor' ) );
	};
	if ( true !== WP_CLI::get_config( 'skip-plugins' ) || true !== WP_CLI::get_config( 'skip-themes' ) || is_multisite() || ! get_option( 'dusk_doctor_version' ) || 'production' === wp_get_environment_type() ) {
		$fail();
	}
	require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
	if ( ! WP_Upgrader::create_lock( 'dusk_doctor_recovery', HOUR_IN_SECONDS ) ) {
		WP_CLI::error( __( 'A recovery operation is already in progress.', 'dusk-doctor' ) );
	}
	register_shutdown_function( static fn() => WP_Upgrader::release_lock( 'dusk_doctor_recovery' ) );
	list( $action, $kind, $slug, $digest, $confirm ) = array_pad( $arguments, 5, '' );
	if ( ! in_array( $kind, array( 'plugin', 'theme' ), true ) || ! preg_match( '/^[a-z0-9][a-z0-9_-]{0,62}$/D', $slug ) || 'dusk-doctor' === $slug || ! in_array( $action, array( 'checkpoint', 'rollback' ), true ) ) {
		$fail();
	}
	$path = static function ( $name ) use ( $fail ) {
		$real = realpath( $name );
		if ( ! $real || is_link( $name ) || wp_normalize_path( $real ) !== untrailingslashit( wp_normalize_path( $name ) ) ) {
			$fail();
		}
		return $real;
	};
	require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
	require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
	$fs      = new WP_Filesystem_Direct( null );
	$storage = getenv( 'DUSK_DOCTOR_PRIVATE' );
	if ( ! $storage ) {
		$fail();
	}
	$vault  = $path( $storage );
	$parent = $path( 'plugin' === $kind ? WP_PLUGIN_DIR : WP_CONTENT_DIR . '/themes' );
	$root   = trailingslashit( strtolower( wp_normalize_path( realpath( ABSPATH ) ) ) );
	$base   = trailingslashit( strtolower( wp_normalize_path( $vault ) ) );
	$device = stat( $parent )['dev'];
	if ( ! is_dir( $vault ) || ! $fs->is_writable( $vault ) || str_starts_with( $base, $root ) || str_starts_with( $root, $base ) || ! str_starts_with( strtolower( wp_normalize_path( $parent ) ), $root ) || stat( $vault )['dev'] !== $device ) {
		$fail();
	}
	if ( '\\' !== DIRECTORY_SEPARATOR && ( fileperms( $vault ) & 0077 ) ) {
		$fail();
	}
	$live = $parent . DIRECTORY_SEPARATOR . $slug;
	$slot = $vault . DIRECTORY_SEPARATOR . hash( 'sha256', $root . $kind . '/' . $slug );
	$copy = $slot . DIRECTORY_SEPARATOR . 'checkpoint';
	$old  = $slot . DIRECTORY_SEPARATOR . 'displaced';
	$scan = static function ( $directory, $destination = '' ) use ( $path, $fail, $fs ) {
		$directory = $path( $directory );
		$entries   = array();
		$bytes     = 0;
		$iterator  = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $directory, FilesystemIterator::SKIP_DOTS ),
			RecursiveIteratorIterator::SELF_FIRST
		);
		foreach ( $iterator as $item ) {
			$name = $path( $item->getPathname() );
			$key  = wp_normalize_path( substr( $name, strlen( $directory ) + 1 ) );
			if ( isset( $entries[ $key ] ) || ! preg_match( '//u', $key ) || count( $entries ) >= 20000 || ( ! $item->isFile() && ! $item->isDir() ) || ( $item->isFile() && stat( $name )['nlink'] > 1 ) ) {
				$fail();
			}
			$bytes += $item->getSize();
			if ( $bytes > 268435456 ) {
				$fail();
			}
			$entries[ $key ] = $item->isDir() ? 'dir' : hash_file( 'sha256', $name );
			if ( ! $entries[ $key ] ) {
				$fail();
			}
			if ( $destination ) {
				$target = $destination . DIRECTORY_SEPARATOR . $key;
				if ( $item->isDir() ? ! $fs->mkdir( $target, 0700 ) : ! $fs->copy( $name, $target ) ) {
					$fail();
				}
				if ( '/' === DIRECTORY_SEPARATOR && ! $fs->chmod( $target, $item->getPerms() & 0777 ) ) {
					$fail();
				}
			}
		}
		ksort( $entries );
		$json = wp_json_encode( $entries );
		if ( ! $json || ! $entries ) {
			$fail();
		}
		return hash( 'sha256', $json );
	};
	$log  = static function ( $event ) use ( $wpdb, $kind, $slug ) {
		$wpdb->insert(
			$wpdb->prefix . 'dusk_doctor',
			array(
				'stamp'  => time(),
				'kind'   => $event,
				'origin' => $kind . '-' . $slug,
				'metric' => 0,
			)
		);
	};
	if ( 'checkpoint' === $action ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$path( $live );
		if ( 'plugin' === $kind ? ! get_plugins( '/' . $slug ) : ! wp_get_theme( $slug )->exists() ) {
			$fail();
		}
		if ( file_exists( $slot ) || ! $fs->mkdir( $slot, 0700 ) || ! $fs->mkdir( $copy, 0700 ) ) {
			$fail();
		}
		$hash = $scan( $live, $copy );
		if ( '/' === DIRECTORY_SEPARATOR && ! $fs->chmod( $copy, fileperms( $live ) & 0777 ) ) {
			$fail();
		}
		if ( $hash !== $scan( $copy ) || $hash !== $scan( $live ) ) {
			$fail();
		}
		$log( 'checkpoint' );
		WP_CLI::line( $hash );
		return;
	}
	if ( 'CONFIRM' !== $confirm || ! preg_match( '/^[a-f0-9]{64}$/D', $digest ) || ! is_dir( $path( $slot ) ) || ! hash_equals( $digest, $scan( $copy ) ) ) {
		$fail();
	}
	// A second invocation can finish an interrupted move while the live path is absent.
	if ( is_link( $live ) || is_link( $old ) ) {
		$fail();
	}
	if ( file_exists( $live ) ) {
		if ( file_exists( $old ) || ! is_dir( $path( $live ) ) ) {
			$fail();
		}
		$scan( $live );
		if ( ! $fs->move( $live, $old ) ) {
			$fail();
		}
	} elseif ( ! is_dir( $path( $old ) ) ) {
		$fail();
	}
	if ( ! $fs->move( $copy, $live ) ) {
		if ( ! file_exists( $live ) ) {
			$fs->move( $old, $live );
		}
		$fail();
	}
	if ( ! hash_equals( $digest, $scan( $live ) ) ) {
		$fail();
	}
	wp_clean_plugins_cache( false );
	wp_clean_themes_cache( false );
	$log( 'rollback' );
	WP_CLI::success( __( 'Checkpoint restored. Verify the site and review the displaced package in private storage.', 'dusk-doctor' ) );
} )( $args ?? array() );
