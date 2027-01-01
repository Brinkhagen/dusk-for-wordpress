<?php
/**
 * Connect the admin screen, authenticated operations and cron lifecycle.
 *
 * @package Dusk_Backup
 */

namespace Dusk\Backup;

/** Connect the admin screen, authenticated operations and cron lifecycle. */
final class Plugin {
	/**
	 * Open the configured private vault.
	 *
	 * @return Vault
	 */
	public static function vault(): Vault {
		global $wpdb;
		Vault::check( ! is_multisite() || ( is_main_site() && is_main_network() && 1 === (int) get_networks( array( 'count' => true ) ) ), 'network' );
		$path     = self::directory();
		$password = (string) getenv( 'DUSK_BACKUP_PASSWORD' );
		if ( ! defined( 'DUSK_BACKUP_DIR' ) ) {
			$key = $path . '/archive.secret';
			Vault::check( ! is_link( $path ) && ! is_link( $key ) && is_file( $key ) && 0 === ( fileperms( $key ) & 0077 ), 'vault' );
			$password = self::driver()->get_contents( $key );
			Vault::check( is_string( $password ) && preg_match( '/^[a-f0-9]{64}$/D', $password ), 'key' );
		}
		return new Vault( ABSPATH, $path, new Database( $wpdb ), $password );
	}

	/**
	 * Use the WordPress direct filesystem API for the host-local setup.
	 *
	 * @return object
	 */
	private static function driver(): object {
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
		return new \WP_Filesystem_Direct( null );
	}

	/**
	 * Resolve explicit settings or the single-site private sibling path.
	 *
	 * @return string
	 */
	private static function directory(): string {
		if ( defined( 'DUSK_BACKUP_DIR' ) || defined( 'DUSK_BACKUP_PUBLIC_ROOT' ) ) {
			Vault::check( defined( 'DUSK_BACKUP_DIR' ) && defined( 'DUSK_BACKUP_PUBLIC_ROOT' ), 'vault' );
			return DUSK_BACKUP_DIR;
		}
		$root   = realpath( ABSPATH );
		$parent = dirname( $root );
		$web    = (string) getenv( 'DOCUMENT_ROOT' );
		Vault::check( ! is_multisite() && '/' === DIRECTORY_SEPARATOR && '/' !== $parent && ! getenv( 'DUSK_BACKUP_PASSWORD' ), 'vault' );
		Vault::check( ( 'cli' === PHP_SAPI && '' === $web ) || ( '' !== $web && realpath( $web ) === $root ), 'vault' );
		$device = stat( $root )['dev'];
		Vault::check( 0 === ( fileperms( $parent ) & 0022 ) && stat( $parent )['dev'] === $device, 'vault' );
		return $parent . '/.dusk-backup-' . substr( hash( 'sha256', $root ), 0, 20 );
	}

	/**
	 * Check site scope and required privileges.
	 *
	 * @return bool
	 */
	public static function allowed(): bool {
		if ( is_multisite() && ( ! is_main_site() || ! is_main_network() || ! is_super_admin() || ! current_user_can( 'manage_network_options' ) ) ) {
			return false;
		}
		return current_user_can( 'manage_options' ) && current_user_can( 'install_plugins' )
			&& current_user_can( 'edit_users' ) && wp_is_file_mod_allowed( 'dusk_backup' )
			&& apply_filters( 'dusk_backup_allow_operator', true, get_current_user_id() );
	}

	/**
	 * Run a saved backup profile and optionally notify the administrator.
	 *
	 * @param string $id Profile key.
	 * @return void
	 */
	public static function tick( string $id = '' ): void {
		$plan = Schedules::profiles()[ $id ] ?? array();
		if ( ( $plan['interval'] ?? 'off' ) === 'off' ) {
			return;
		}
		try {
			Schedules::arm( $plan );
			if ( 'database' !== $plan['mode'] ) {
				$plan['kind'] = 'scheduled';
				self::vault()->worker( 'queue', $plan );
				self::reschedule( true );
				return;
			}
			$result  = self::vault()->run( 'scheduled', $plan );
			$message = __( 'Verified ZIP', 'dusk-backup' ) . ' • SHA-256 ' . $result['sha256'];
		} catch ( \Throwable $e ) {
			$message = __( 'Backup failed. Check DUSK Backup in WordPress.', 'dusk-backup' );
		}
		if ( ! empty( $plan['mail'] ) ) {
			wp_mail( get_option( 'admin_email' ), 'DUSK Backup', $message );
		}
	}

	/**
	 * Replace the watchdog after committing a batch.
	 *
	 * @param bool $pending Whether another batch needs to run.
	 */
	private static function reschedule( bool $pending ): void {
		delete_option( 'dusk_backup_attempts' );
		wp_clear_scheduled_hook( 'dusk_backup_step' );
		if ( $pending ) {
			Vault::check( true === wp_schedule_single_event( time() + 5, 'dusk_backup_step' ), 'schedule' );
		}
	}

	/**
	 * Notify the originating schedule only after verified publication.
	 *
	 * @param array $item Verified archive metadata.
	 */
	private static function completed( array $item ): void {
		if ( ! isset( $item['id'] ) ) {
			return;
		}
		do_action( 'dusk_backup_completed', $item['kind'], $item );
		if ( 'scheduled' === $item['kind'] ) {
			$plan = Schedules::profiles()[ $item['profile'] ] ?? array();
			if ( ! empty( $plan['mail'] ) ) {
				wp_mail( get_option( 'admin_email' ), 'DUSK Backup', __( 'Verified ZIP', 'dusk-backup' ) . ' • SHA-256 ' . $item['sha256'] );
			}
		}
	}

	/**
	 * Advance one batch and leave a watchdog event for hard process exits.
	 *
	 * @return void
	 */
	public static function advance(): void {
		$attempts = (int) get_option( 'dusk_backup_attempts', 0 );
		if ( $attempts >= 3 ) {
			return;
		}
		update_option( 'dusk_backup_attempts', $attempts + 1, false );
		wp_schedule_single_event( time() + 300, 'dusk_backup_step' );
		try {
			$item = self::vault()->worker( 'step' );
			self::reschedule( isset( $item['state'] ) );
			self::completed( $item );
		} catch ( \Throwable $failure ) {
			// A later event retries the last committed checkpoint up to three times.
			do_action( 'dusk_backup_worker_error', $attempts + 1 );
		}
	}

	/**
	 * Handle authorized dashboard operations.
	 *
	 * @param \WP_REST_Request $request Current REST request.
	 * @return mixed
	 */
	public static function request( \WP_REST_Request $request ): mixed {
		global $wpdb;
		$previous = $wpdb->suppress_errors();
		try {
			$setup = 'POST' === $request->get_method() && 'setup' === $request['action'];
			if ( ! defined( 'DUSK_BACKUP_DIR' ) ) {
				$path = self::directory();
				if ( ! file_exists( $path ) && ! is_link( $path ) ) {
					if ( 'GET' === $request->get_method() && self::driver()->is_writable( dirname( $path ) ) ) {
						return array( 'setup' => $path );
					}
					Vault::check( $setup && $path === $request['confirm'] && self::driver()->mkdir( $path, 0700 ), 'vault' );
					Vault::check( 0 === ( fileperms( $path ) & 0077 ) && self::driver()->put_contents( $path . '/archive.secret', bin2hex( random_bytes( 32 ) ), 0600 ), 'write' );
				} else {
					Vault::check( ! $setup, 'vault' );
				}
			} else {
				Vault::check( ! $setup, 'vault' );
			}
			$vault = self::vault();
			if ( ! $setup && $request->get_method() === 'POST' ) {
				$action = $request['action'];
				if ( 'account' === $action ) {
					Vault::check( is_ssl() && ! self::staging(), 'remote' );
					return $vault->account( $request->get_params() );
				}
				if ( 'uploaded' === $action ) {
					return array( 'offset' => $vault->uploaded( get_current_user_id(), (int) $request['size'] ) );
				}
				$args = array(
					'mode'     => $request['mode'] ?? 'full',
					'id'       => (string) $request['id'],
					'parent'   => (string) $request['parent'],
					'task'     => (string) $request['task'],
					'resume'   => true === $request['resume'],
					'keep'     => absint( $request['keep'] ),
					'hours'    => max( 1, absint( $request['hours'] ) ),
					'mail'     => (bool) $request['mail'],
					'interval' => $request['interval'] ?? 'off',
				);
				foreach ( array( 'tables', 'exclude' ) as $field ) {
					$args[ $field ] = array_values( array_filter( array_map( 'trim', explode( "\n", (string) $request[ $field ] ) ), 'strlen' ) );
				}
				Vault::check( in_array( $args['mode'], array( 'files', 'database', 'full' ), true ), 'mode' );
				if ( 'compare' === $action ) {
					$args['offset'] = $request['offset'] ?? 0;
					return $vault->run( 'compare', $args );
				}
				if ( 'download' === $action ) {
					$id = $args['id'];
					Vault::check( in_array( $id, array_column( $vault->status()['items'], 'id' ), true ), 'invalid' );
					$token = bin2hex( random_bytes( 20 ) );
					$key   = 'dusk_backup_link_' . get_current_user_id() . '_' . $token;
					Vault::check( set_transient( $key, $id, 120 ), 'write' );
					return array(
						'url' => add_query_arg(
							array(
								'action'   => 'dusk_backup_download',
								'ticket'   => $token,
								'_wpnonce' => wp_create_nonce( 'dusk_backup_download' ),
							),
							admin_url( 'admin-post.php' )
						),
					);
				}
				if ( 'dispatch' === $action ) {
					$vault->dispatch( (string) $request['alias'], (string) $request['operation'], $args['id'] );
				} elseif ( in_array( $action, array( 'plan', 'remove_plan' ), true ) ) {
					$args['profile'] = (string) $request['profile'];
					$args['name']    = sanitize_text_field( (string) $request['name'] );
					$args['at']      = (string) $request['at'];
					$args['weekday'] = (int) ( $request['weekday'] ?? 1 );
					if ( 'remove_plan' === $action ) {
						Vault::check( $request['confirm'] === $args['profile'], 'invalid' );
					}
					unset( $args['resume'], $args['parent'], $args['id'] );
					$saved = Schedules::save( $args, 'remove_plan' === $action );
				} elseif ( in_array( $action, array( 'queue', 'step', 'cancel' ), true ) ) {
					$item = $vault->worker( $action, $args );
					self::reschedule( isset( $item['state'] ) );
					self::completed( $item );
				} else {
					Vault::check( in_array( $action, array( 'create', 'verify', 'delete', 'restore' ), true ), 'mode' );
					if ( in_array( $action, array( 'restore', 'delete' ), true ) ) {
						Vault::check( $request['confirm'] === $args['id'] && '' !== $args['id'], 'invalid' );
					}
					$item = $vault->run( $action, $args );
					do_action( 'dusk_backup_completed', $action, $item );
				}
			}
			$profiles = Schedules::profiles();
			return $vault->status() + array(
				'managed'  => defined( 'DUSK_BACKUP_DIR' ) ? '' : self::directory(),
				'network'  => is_multisite(),
				'stage'    => self::staging(),
				'attempts' => (int) get_option( 'dusk_backup_attempts', 0 ),
				'next'     => Schedules::earliest( $profiles ),
				'profiles' => array_values( $profiles ),
				'timezone' => wp_timezone_string(),
				'saved'    => $saved ?? null,
				'plan'     => get_option( 'dusk_backup_plan', array() ),
				'php'      => PHP_VERSION,
				'wp'       => get_bloginfo( 'version' ),
			);
		} catch ( \Throwable $e ) {
			$code = in_array( $e->getMessage(), array( 'remote', 'interrupted', 'network', 'sodium', 'zip', 'vault', 'key', 'invalid', 'space', 'busy', 'write', 'schema', 'serialized', 'origin', 'rollback', 'path', 'schedule', 'database', 'mode' ), true )
				? $e->getMessage() : 'error';
			return new \WP_Error( 'dusk_backup_' . $code, 'DUSK Backup', array( 'status' => 409 ) );
		} finally {
			$wpdb->suppress_errors( $previous );
		}
	}

	/**
	 * Consume a user-bound ticket and stream a verified archive.
	 *
	 * @return void
	 */
	public static function download(): void {
		check_admin_referer( 'dusk_backup_download' );
		$token = isset( $_GET['ticket'] ) ? sanitize_key( wp_unslash( $_GET['ticket'] ) ) : '';
		$key   = 'dusk_backup_link_' . get_current_user_id() . '_' . $token;
		$id    = get_transient( $key );
		if ( ! self::allowed() || ! is_string( $id ) || ! preg_match( '/^[0-9]{14}-[a-f0-9]{12}$/D', $id ) || ! delete_transient( $key ) ) {
			wp_die( esc_html__( 'Download expired or unavailable.', 'dusk-backup' ), '', array( 'response' => 403 ) );
		}
		try {
			$item   = self::vault()->run( 'verify', array( 'id' => $id ) );
			$stream = new \SplFileObject( self::directory() . DIRECTORY_SEPARATOR . $id . '.zip', 'rb' );
			nocache_headers();
			header( 'Content-Type: application/zip' );
			header( 'Content-Disposition: attachment; filename="dusk-' . $id . '.zip"' );
			header( 'Content-Length: ' . $item['size'] );
			header( 'X-Content-Type-Options: nosniff' );
			header( 'Referrer-Policy: no-referrer' );
			$stream->fpassthru();
			exit;
		} catch ( \Throwable $failure ) {
			wp_die( esc_html__( 'Archive verification failed.', 'dusk-backup' ), '', array( 'response' => 409 ) );
		}
	}

	/**
	 * Extra restrictions for an explicitly provisioned staging site.
	 *
	 * @return bool
	 */
	private static function staging(): bool {
		return defined( 'DUSK_BACKUP_STAGE' ) && true === DUSK_BACKUP_STAGE;
	}

	/**
	 * Keep staging requests behind server authentication and disable side effects.
	 *
	 * @return void
	 */
	private static function protect_stage(): void {
		if ( ! self::staging() ) {
			return;
		}
		if ( ! ( defined( 'WP_CLI' ) && WP_CLI ) && ( empty( $_SERVER['REMOTE_USER'] ) || ! is_ssl() ) ) {
			wp_die( esc_html__( 'Sign in through the staging server over HTTPS.', 'dusk-backup' ), '', array( 'response' => 403 ) );
		}
		add_filter( 'pre_option_blog_public', static fn() => '0' );
		add_filter(
			'wp_robots',
			static fn() => array(
				'noindex'  => true,
				'nofollow' => true,
			),
			PHP_INT_MAX
		);
		add_filter( 'pre_wp_mail', '__return_false', PHP_INT_MAX );
		add_filter( 'pre_http_request', static fn() => new \WP_Error( 'dusk_backup_stage' ), PHP_INT_MAX );
		add_action(
			'send_headers',
			static function () {
				header( 'X-Robots-Tag: noindex, nofollow' );
			}
		);
	}

	/**
	 * Clone a trusted full archive into a preconfigured isolated destination.
	 *
	 * @param Vault $vault Destination vault.
	 * @param array $options Shell options.
	 * @return array
	 */
	private static function clone_site( Vault $vault, array $options ): array {
		if ( is_multisite() ) {
			Vault::check( ! self::staging() && self::allowed(), 'network' );
		} else {
			Vault::check( self::staging() && 'staging' === wp_get_environment_type(), 'stage' );
		}
		Vault::check( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON, 'stage' );
		$pending = ! empty( $options['resume'] ) ? $vault->status()['recovery'] : null;
		if ( $pending ) {
			$item = $vault->run( 'verify', array( 'id' => $pending['id'] ) );
			Vault::check( self::staging() && 'full' === $pending['mode'] && ! empty( $item['origin'] ) && hash_equals( $vault->status()['import'], $item['sha256'] ), 'stage' );
		} else {
			$item = self::import_archive( $vault, $options );
		}
		Vault::check( 'full' === $item['mode'] && get_option( 'home' ) !== $item['origin']['home'] && empty( $item['stage'] ), 'stage' );
		$result = $vault->run(
			'restore',
			array(
				'id'     => $item['id'],
				'mode'   => 'full',
				'resume' => (bool) $pending,
			)
		);
		if ( self::staging() ) {
			update_option( 'dusk_backup_stage_source', $item['sha256'], false );
		}
		return $result;
	}

	/**
	 * Import a host-approved archive without applying it.
	 *
	 * @param Vault $vault Destination vault.
	 * @param array $options Shell options.
	 * @return array
	 */
	private static function import_archive( Vault $vault, array $options ): array {
		Vault::check( ! is_multisite() || self::allowed(), 'network' );
		$source = $options['archive'] ?? '';
		Vault::check( is_file( $source ) && ! is_link( $source ), 'path' );
		$file   = new \SplFileObject( $source, 'rb' );
		$size   = $file->getSize();
		$offset = ! empty( $options['resume'] ) ? $vault->uploaded( 1, $size ) : 0;
		Vault::check( 0 === $file->fseek( $offset ), 'read' );
		$part = array();
		while ( $offset < $size ) {
			$part   = $vault->receive( 1, $offset, $size, $file->fread( 1048576 ) );
			$offset = $part['offset'];
		}
		Vault::check( isset( $part['id'] ), 'invalid' );
		return $vault->run( 'verify', $part );
	}

	/**
	 * Register plugin hooks and commands.
	 *
	 * @param string $file Plugin entry file.
	 * @return void
	 */
	public static function boot( string $file ): void {
		// Local development builds can run before a community language pack exists.
		add_filter(
			'gettext_dusk-backup',
			static function ( $translated, $source ) {
				if ( $source !== $translated || ! str_starts_with( determine_locale(), 'de' ) ) {
					return $translated;
				}
				$messages = array(
					'Local backup and recovery for WordPress.' => 'Lokale Sicherung und Wiederherstellung für WordPress.',
					'Confirm this operation on the local site' => 'Diesen Vorgang auf der lokalen Website bestätigen',
					'Settings'                         => 'Einstellungen',
					'Verified ZIP'                     => 'Geprüfte ZIP-Datei',
					'Backup failed. Check DUSK Backup in WordPress.' => 'Sicherung fehlgeschlagen. Prüfe DUSK Backup in WordPress.',
					'DUSK Backup failed'               => 'DUSK Backup fehlgeschlagen',
					'Download expired or unavailable.' => 'Download abgelaufen oder nicht verfügbar.',
					'Archive verification failed.'     => 'Archivprüfung fehlgeschlagen.',
					'Sign in through the staging server over HTTPS.' => 'Melde dich über HTTPS am Staging-Server an.',
					'DUSK Backup status'               => 'Status von DUSK Backup',
					'Read the recovery point count and pending job flag.' => 'Anzahl der Wiederherstellungspunkte und Status ausstehender Aufträge lesen.',
					'Recovery storage unavailable.'    => 'Sicherungsspeicher nicht verfügbar.',
				);
				return $messages[ $source ] ?? $translated;
			},
			10,
			2
		);
		self::protect_stage();
		add_action(
			'wp_abilities_api_init',
			static function () {
				if ( ! function_exists( 'wp_register_ability' ) ) {
					return;
				}
				wp_register_ability(
					'dusk-backup/status',
					array(
						'label'               => __( 'DUSK Backup status', 'dusk-backup' ),
						'description'         => __( 'Read the recovery point count and pending job flag.', 'dusk-backup' ),
						'category'            => 'site',
						'permission_callback' => array( self::class, 'allowed' ),
						'execute_callback'    => static function () {
							try {
								$status = self::vault()->status();
								return array(
									'count'   => count( $status['items'] ),
									'pending' => $status['pending'],
								);
							} catch ( \Throwable $failure ) {
								return new \WP_Error( 'dusk_backup_unavailable', __( 'Recovery storage unavailable.', 'dusk-backup' ) );
							}
						},
						'output_schema'       => array(
							'type'       => 'object',
							'properties' => array(
								'count'   => array( 'type' => 'integer' ),
								'pending' => array( 'type' => 'boolean' ),
							),
						),
						'meta'                => array(
							'annotations' => array(
								'readonly'    => true,
								'destructive' => false,
								'idempotent'  => true,
							),
						),
					)
				);
			}
		);
		add_action( 'admin_post_dusk_backup_download', array( self::class, 'download' ) );
		$basename = plugin_basename( $file );
		add_filter(
			( is_multisite() ? 'network_admin_plugin_action_links_' : 'plugin_action_links_' ) . $basename,
			static function ( array $links ): array {
				if ( self::allowed() ) {
					array_unshift( $links, '<a href="' . esc_url( is_multisite() ? network_admin_url( 'admin.php?page=dusk-backup' ) : admin_url( 'admin.php?page=dusk-backup' ) ) . '">' . esc_html__( 'Settings', 'dusk-backup' ) . '</a>' );
				}
				return $links;
			}
		);
		add_filter(
			'plugin_row_meta',
			static function ( array $links, string $plugin_file ) use ( $basename ): array {
				if ( $plugin_file === $basename ) {
					$links[] = '<a href="' . esc_url( 'https://duskcms.org/' ) . '">DUSK CMS</a>';
					$links[] = '<a href="' . esc_url( 'https://github.com/Brinkhagen/dusk-for-wordpress' ) . '">GitHub</a>';
				}
				return $links;
			},
			10,
			2
		);
		add_action(
			'rest_api_init',
			static function () {
				register_rest_route(
					'dusk-backup/v1',
					'/transfer',
					array(
						'methods'             => 'POST',
						'permission_callback' => static fn() => ! is_multisite() && self::allowed(),
						'callback'            => static function ( $request ) {
							try {
								return self::vault()->receive( get_current_user_id(), (int) $request->get_header( 'X-Dusk-Offset' ), (int) $request->get_header( 'X-Dusk-Size' ), $request->get_body() );
							} catch ( \Throwable $error ) {
								$code = in_array( $error->getMessage(), array( 'invalid', 'key', 'write', 'origin', 'space', 'busy' ), true ) ? $error->getMessage() : 'invalid';
								return new \WP_Error( 'dusk_backup_' . $code, 'DUSK Backup', array( 'status' => 409 ) );
							}
						},
					)
				);
				register_rest_route(
					'dusk-backup/v1',
					'/vault',
					array(
						'methods'             => array( 'GET', 'POST' ),
						'callback'            => array( self::class, 'request' ),
						'permission_callback' => array( self::class, 'allowed' ),
					)
				);
			}
		);
		add_action(
			is_multisite() ? 'network_admin_menu' : 'admin_menu',
			static function () use ( $file ) {
				if ( ! self::allowed() ) {
					return;
				}
				$page = add_menu_page(
					'DUSK Backup',
					'DUSK Backup',
					'manage_options',
					'dusk-backup',
					static function () {
						echo '<div class="wrap" id="dusk-backup"></div>';
					},
					'dashicons-backup'
				);
				add_action(
					'load-' . $page,
					static function () use ( $file ) {
						$url = plugin_dir_url( $file ) . 'assets/';
						wp_enqueue_style( 'dusk-backup', $url . 'admin.css', array(), '1.0.0-dev' );
						wp_enqueue_script( 'dusk-backup', $url . 'admin.js', array( 'wp-i18n' ), '1.0.0-dev', true );
						wp_set_script_translations( 'dusk-backup', 'dusk-backup' );
						wp_localize_script(
							'dusk-backup',
							'duskBackup',
							array(
								'transfer' => rest_url( 'dusk-backup/v1/transfer' ),
								'endpoint' => rest_url( 'dusk-backup/v1/vault' ),
								'nonce'    => wp_create_nonce( 'wp_rest' ),
								'logo'     => $url . 'logo.svg',
								'lang'     => substr( determine_locale(), 0, 2 ),
								'locale'   => determine_locale(),
							)
						);
					}
				);
			}
		);
		add_action( 'dusk_backup_tick', array( self::class, 'tick' ) );
		add_action( 'dusk_backup_step', array( self::class, 'advance' ) );
		register_deactivation_hook(
			$file,
			static function () {
				wp_unschedule_hook( 'dusk_backup_tick' );
				wp_clear_scheduled_hook( 'dusk_backup_step' );
			}
		);
		register_activation_hook(
			$file,
			static function () {
				foreach ( Schedules::profiles() as $plan ) {
					Schedules::arm( $plan );
				}
			}
		);
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command(
				'dusk-backup',
				static function ( $args, $options ) {
					$action = $args[0] ?? 'status';
					if ( in_array( $action, array( 'restore', 'delete', 'stage', 'network-migrate', 'promote', 'promote-data' ), true ) && ( ! in_array( $action, array( 'promote', 'promote-data' ), true ) || empty( $options['preview'] ) ) ) {
						\WP_CLI::confirm( __( 'Confirm this operation on the local site', 'dusk-backup' ) . ' (' . $action . ')?', $options );
					}
					try {
						$vault  = self::vault();
						$result = match ( $action ) {
							'status' => $vault->status(),
							'import' => self::import_archive( $vault, $options ),
							'promote' => $vault->run(
								'restore',
								array(
									'mode'      => 'files',
									'promotion' => true,
								) + $options
							),
							is_multisite() ? 'network-migrate' : 'stage' => self::clone_site( $vault, $options ),
							'queue', 'step', 'cancel' => $vault->worker( $action, $options ),
							default => $vault->run( $action, $options ),
						};
						\WP_CLI::line( wp_json_encode( $result ) );
					} catch ( \Throwable $error ) {
						\WP_CLI::error( __( 'DUSK Backup failed', 'dusk-backup' ) . ': ' . $error->getMessage() );
					}
				}
			);
		}
	}
}
