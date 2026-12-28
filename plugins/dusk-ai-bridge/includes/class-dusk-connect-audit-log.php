<?php
/**
 * Local audit log for scoped remote operations.
 *
 * The operation catalog records server-selected metadata, the WordPress user,
 * the outcome, and the time. This data is available in the activity view.
 *
 * Rows are retained up to the configured limit. Uninstall removes the table.
 *
 * @package Dusk_AI_Bridge
 */

defined( 'ABSPATH' ) || exit;

class Dusk_Connect_Audit_Log {

	const TABLE = 'dusk_connect_audit_log';
	// 1.1: re-checks once on sites that recorded 1.0 without the table being there (#1624).
	const SCHEMA_VERSION = '1.1';
	const OPTION_VERSION = 'dusk_connect_audit_log_schema';

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public static function table_name() {
		global $wpdb;
		return $wpdb->prefix . self::TABLE;
	}

	/**
	 * Create / upgrade the audit table. Safe to call on every load — dbDelta
	 * is idempotent. Cheap check via wp_options short-circuits when current.
	 */
	public static function maybe_install(): bool {
		if ( get_option( self::OPTION_VERSION ) === self::SCHEMA_VERSION ) {
			return true;
		}
		// A create the server refused is tried again, but at most hourly: this runs on every request.
		if ( get_transient( self::OPTION_VERSION . '_retry' ) ) {
			return false;
		}

		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table_name();
		$charset = $wpdb->get_charset_collate();

		// id, user_id, operation, command, params, dry_run, result, created_at.
		$sql = "CREATE TABLE {$table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			operation VARCHAR(64) NOT NULL,
			command TEXT NOT NULL,
			params_json LONGTEXT NULL,
			dry_run_json LONGTEXT NULL,
			result_summary TEXT NULL,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			KEY idx_user_created (user_id, created_at),
			KEY idx_operation (operation),
			KEY idx_created (created_at)
		) {$charset};";

		// Mark the schema installed only after confirming the table exists.
		$suppress = $wpdb->suppress_errors( true );
		try {
			dbDelta( $sql );
			$exists = self::table_exists();
		} finally {
			$wpdb->suppress_errors( $suppress );
		}
		if ( ! $exists ) {
			set_transient( self::OPTION_VERSION . '_retry', 1, HOUR_IN_SECONDS );
			return false;
		}
		update_option( self::OPTION_VERSION, self::SCHEMA_VERSION );
		return true;
	}

	/**
	 * Whether the table can be used: its schema is recorded as installed. The option is autoloaded, so this costs no
	 * query. A site cloned or migrated without its custom tables still carries the flag; the first query that finds the
	 * table gone clears it (run()), and from then on nothing touches the table until it exists again.
	 */
	public static function ready() {
		return get_option( self::OPTION_VERSION ) === self::SCHEMA_VERSION;
	}

	/** Case-insensitive: a server with lower_case_table_names lists a mixed-case prefix in lower case. */
	private static function table_exists() {
		global $wpdb;
		$table = self::table_name();
		return 0 === strcasecmp( (string) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ), $table );
	}

	/**
	 * Every query on the table goes through here (#1624). Skipped, returning $fallback, while the table isn't ready.
	 * Database errors are never printed (WP_DEBUG shows them in the page or inside REST JSON). When the query failed
	 * because the table is gone, the flag is cleared and the table created again; if that works the query runs once
	 * more, so the entry isn't lost.
	 *
	 * @param callable $query    function ( wpdb $wpdb ) that runs one query and returns its result.
	 * @param mixed    $fallback what the caller gets when the table can't be used.
	 */
	private static function run( $query, $fallback ) {
		if ( ! self::ready() ) {
			return $fallback;
		}
		global $wpdb;
		$suppress = $wpdb->suppress_errors( true );
		// Restored even when a query throws (strict mysqli reporting), so wpdb errors aren't left hidden for the request.
		try {
			$wpdb->last_error = '';
			$result           = $query( $wpdb );
			if ( self::query_failed( $wpdb ) && ! self::table_exists() ) {
				delete_option( self::OPTION_VERSION );
				delete_transient( self::OPTION_VERSION . '_retry' );
				$installed        = self::maybe_install();
				$wpdb->last_error = '';
				$result           = $installed ? $query( $wpdb ) : $fallback;
			}
		} finally {
			$wpdb->suppress_errors( $suppress );
		}
		return $result;
	}

	/**
	 * Check the database error left by the query callback before any further query runs.
	 *
	 * @param wpdb $database The connection used by the audit callback.
	 * @return bool Whether WordPress recorded a query error.
	 */
	private static function query_failed( wpdb $database ): bool {
		return '' !== $database->last_error;
	}

	/**
	 * Record an operation outcome without replacing the operation result on an audit storage failure.
	 *
	 * @param array $args operation, command, params, dry_run, result_summary
	 */
	public static function log_execution( $args ) {
		$table = self::table_name();
		$row   = array(
			'user_id'        => get_current_user_id(),
			'operation'      => substr( (string) ( $args['operation'] ?? 'unknown' ), 0, 64 ),
			'command'        => (string) ( $args['command'] ?? '' ),
			'params_json'    => isset( $args['params'] ) ? wp_json_encode( $args['params'] ) : null,
			'dry_run_json'   => isset( $args['dry_run'] ) ? wp_json_encode( $args['dry_run'] ) : null,
			// Cut by character, not byte: a cut inside a multibyte character is invalid UTF-8, which wpdb refuses to insert,
			// and the whole row would be lost (a failed run's error now lands here, #756).
			'result_summary' => isset( $args['result_summary'] ) ? mb_substr( (string) $args['result_summary'], 0, 500 ) : null,
		);

		$inserted = self::run(
			function ( $wpdb ) use ( $table, $row ) {
				return $wpdb->insert( $table, $row, array( '%d', '%s', '%s', '%s', '%s', '%s' ) );
			},
			false
		);

		$logged = false !== $inserted;
		if ( $logged ) {
			self::trim_to_max_rows();
		}
		// Keep records within this installation.
		return $logged;
	}

	/**
	 * Lazy prune: keep at most N rows, where N is filterable. Two cheap queries
	 * per insert — destructive ops are rare so the overhead is negligible.
	 * Return early when under the cap (OFFSET past the end returns NULL).
	 */
	private static function trim_to_max_rows() {
		$max = (int) apply_filters( 'dusk_connect_audit_log_max_rows', 1000 );
		if ( $max <= 0 ) {
			return;
		}

		$table  = self::table_name();
		$cutoff = self::run(
			function ( $wpdb ) use ( $table, $max ) {
				return $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i ORDER BY id DESC LIMIT 1 OFFSET %d', $table, $max - 1 ) );
			},
			null
		);
		if ( ! $cutoff ) {
			return;
		}
		self::run(
			function ( $wpdb ) use ( $table, $cutoff ) {
				return $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id < %d', $table, $cutoff ) );
			},
			false
		);
	}

	public static function get_recent( $limit = 50, $offset = 0 ) {
		$limit  = max( 1, min( 200, (int) $limit ) );
		$offset = max( 0, (int) $offset );
		$table  = self::table_name();
		$rows   = self::run(
			function ( $wpdb ) use ( $table, $limit, $offset ) {
				return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT %d OFFSET %d', $table, $limit, $offset ) );
			},
			array()
		);
		return is_array( $rows ) ? $rows : array();
	}

	public static function get_by_id( $id ) {
		$id    = (int) $id;
		$table = self::table_name();
		return self::run(
			function ( $wpdb ) use ( $table, $id ) {
				return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $id ) );
			},
			null
		);
	}

	public static function count() {
		$table = self::table_name();
		return (int) self::run(
			function ( $wpdb ) use ( $table ) {
				return $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
			},
			0
		);
	}
}
