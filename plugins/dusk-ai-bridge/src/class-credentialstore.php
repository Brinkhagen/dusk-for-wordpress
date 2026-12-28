<?php
/**
 * Installation and persistence for connection credentials and recovery snapshots.
 *
 * @package Dusk_AI_Bridge
 */

namespace Dusk\Connect;

defined( 'ABSPATH' ) || exit;

/** Stores and rotates hashed credentials and single-use OAuth grants. */
final class CredentialStore {
	public const SCHEMA = 1;

	public static function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'dusk_connect_' . $name;
	}

	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$credentials = self::table( 'credentials' );
		$grants      = self::table( 'code_grants' );
		$snapshots   = self::table( 'snapshots' );
		$charset     = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE $credentials (
			id char(36) NOT NULL,
			user_id bigint unsigned NOT NULL,
			label varchar(120) NOT NULL,
			kind varchar(20) NOT NULL,
			scopes varchar(120) NOT NULL,
			client_id varchar(64) NOT NULL DEFAULT '',
			access_digest char(64) NOT NULL,
			refresh_digest char(64) DEFAULT NULL,
			access_expires bigint unsigned NOT NULL,
			refresh_expires bigint unsigned NOT NULL DEFAULT 0,
			created_at bigint unsigned NOT NULL,
			last_used bigint unsigned NOT NULL DEFAULT 0,
			revoked bigint unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY access_digest (access_digest),
			UNIQUE KEY refresh_digest (refresh_digest),
			KEY user_id (user_id)
		) $charset;"
		);
		dbDelta(
			"CREATE TABLE $grants (
			digest char(64) NOT NULL,
			payload text NOT NULL,
			expires bigint unsigned NOT NULL,
			PRIMARY KEY  (digest),
			KEY expires (expires)
		) $charset;"
		);
		dbDelta(
			"CREATE TABLE $snapshots (
			id char(36) NOT NULL,
			post_id bigint unsigned NOT NULL,
			payload longtext NOT NULL,
			digest char(64) NOT NULL,
			created_at bigint unsigned NOT NULL,
			PRIMARY KEY  (id),
			KEY post_created (post_id,created_at)
		) $charset;"
		);

		foreach ( array( $credentials, $grants, $snapshots ) as $table ) {
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) {
				return;
			}
		}
		update_option( 'dusk_connect_schema_version', self::SCHEMA, false );
	}

	public static function secret(): string {
		return rtrim( strtr( base64_encode( random_bytes( 32 ) ), '+/', '-_' ), '=' );
	}

	public static function digest( string $secret ): string {
		return hash( 'sha256', $secret );
	}

	public static function create(
		int $user,
		string $label,
		string $kind,
		array $scopes,
		int $lifetime,
		string $client = ''
	): array|\WP_Error {
		global $wpdb;
		$id      = wp_generate_uuid4();
		$now     = time();
		$access  = self::secret();
		$refresh = 'oauth' === $kind ? self::secret() : null;
		$ok      = $wpdb->insert(
			self::table( 'credentials' ),
			array(
				'id'              => $id,
				'user_id'         => $user,
				'label'           => $label,
				'kind'            => $kind,
				'scopes'          => implode( ' ', $scopes ),
				'client_id'       => $client,
				'access_digest'   => self::digest( $access ),
				'refresh_digest'  => $refresh ? self::digest( $refresh ) : null,
				'access_expires'  => $now + $lifetime,
				'refresh_expires' => $refresh ? $now + 30 * DAY_IN_SECONDS : 0,
				'created_at'      => $now,
			)
		);
		if ( 1 !== $ok ) {
			return LocalPlugin::error( 'storage_unavailable', __( 'Credential storage is unavailable.', 'dusk-ai-bridge' ), 503 );
		}
		return array(
			'id'            => $id,
			'access_token'  => $access,
			'refresh_token' => $refresh,
			'expires_in'    => $lifetime,
		);
	}

	public static function find( string $value, string $kind = 'access' ): ?array {
		global $wpdb;
		$table = self::table( 'credentials' );
		$field = 'refresh' === $kind ? 'refresh_digest' : 'access_digest';
		return $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM %i WHERE %i = %s AND revoked = 0', $table, $field, self::digest( $value ) ),
			ARRAY_A
		);
	}

	public static function renew( array $row, string $previous ): ?array {
		global $wpdb;
		$access  = self::secret();
		$refresh = self::secret();
		$now     = time();
		$updated = $wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET access_digest = %s, refresh_digest = %s, access_expires = %d WHERE id = %s AND refresh_digest = %s AND refresh_expires > %d AND revoked = 0',
				self::table( 'credentials' ),
				self::digest( $access ),
				self::digest( $refresh ),
				$now + HOUR_IN_SECONDS,
				$row['id'],
				self::digest( $previous ),
				$now
			)
		);
		return 1 === $updated
			? array(
				'access_token'  => $access,
				'refresh_token' => $refresh,
				'expires_in'    => HOUR_IN_SECONDS,
			)
			: null;
	}

	public static function list_connections(): array {
		global $wpdb;
		return $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, user_id, label, kind, scopes, access_expires, refresh_expires, last_used FROM %i WHERE revoked = 0 ORDER BY created_at DESC LIMIT 200',
				self::table( 'credentials' )
			),
			ARRAY_A
		) ?? array();
	}

	public static function revoke( ?string $id = null ): void {
		global $wpdb;
		$table = self::table( 'credentials' );
		if ( null === $id ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET revoked = %d WHERE revoked = 0', $table, time() ) );
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE expires > 0', self::table( 'code_grants' ) ) );
			return;
		}
		$wpdb->update(
			$table,
			array( 'revoked' => time() ),
			array(
				'id'      => $id,
				'revoked' => 0,
			)
		);
	}

	public static function note_use( string $id ): void {
		global $wpdb;
		$wpdb->update( self::table( 'credentials' ), array( 'last_used' => time() ), array( 'id' => $id ) );
	}

	public static function grant( array $payload ): ?string {
		global $wpdb;
		$table = self::table( 'code_grants' );
		$code  = self::secret();
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE expires < %d LIMIT 100', $table, time() ) );
		$ok = $wpdb->insert(
			$table,
			array(
				'digest'  => self::digest( $code ),
				'payload' => wp_json_encode( $payload ),
				'expires' => time() + 300,
			)
		);
		return 1 === $ok ? $code : null;
	}

	public static function code( string $code ): ?array {
		global $wpdb;
		$payload = $wpdb->get_var(
			$wpdb->prepare( 'SELECT payload FROM %i WHERE digest = %s AND expires > %d', self::table( 'code_grants' ), self::digest( $code ), time() )
		);
		$decoded = is_string( $payload ) ? json_decode( $payload, true, 16 ) : null;
		return is_array( $decoded ) ? $decoded : null;
	}

	public static function redeem( string $code ): bool {
		global $wpdb;
		return 1 === $wpdb->query(
			$wpdb->prepare( 'DELETE FROM %i WHERE digest = %s AND expires > %d', self::table( 'code_grants' ), self::digest( $code ), time() )
		);
	}
}
