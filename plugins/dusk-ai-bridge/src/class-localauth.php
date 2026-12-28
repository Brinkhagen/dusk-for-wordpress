<?php
/**
 * Authentication and scope resolution for remote WordPress requests.
 *
 * @package Dusk_AI_Bridge
 */

namespace Dusk\Connect;

defined( 'ABSPATH' ) || exit;

final class LocalAuth {
	public const SCOPES = array( 'read', 'write', 'publish', 'media', 'restore' );

	private static ?array $password = null;
	private static ?array $context  = null;

	public static function remember_password( \WP_User $user, array $item ): void {
		self::$password = array(
			'id'   => (int) $user->ID,
			'uuid' => (string) ( $item['uuid'] ?? '' ),
		);
	}

	public static function context(): ?array {
		return self::$context;
	}

	public static function disabled(): bool {
		return ( defined( 'DUSK_CONNECT_DISABLE_REMOTE' ) && DUSK_CONNECT_DISABLE_REMOTE )
			|| (bool) get_option( 'dusk_connect_remote_disabled', false );
	}

	public static function authorize( \WP_REST_Request $request ): true|\WP_Error {
		if ( ! is_ssl() ) {
			return LocalPlugin::error( 'https_required', __( 'DUSK AI Bridge requires HTTPS.', 'dusk-ai-bridge' ), 403 );
		}
		if ( self::disabled() ) {
			return LocalPlugin::error( 'remote_disabled', __( 'Remote access is paused by the site owner.', 'dusk-ai-bridge' ), 403 );
		}

		$authorization = $request->get_header( 'authorization' );
		if ( is_string( $authorization ) && preg_match( '/^Bearer ([A-Za-z0-9_-]{43})$/iD', $authorization, $matches ) ) {
			$row = CredentialStore::find( $matches[1] );
			if ( $row && (int) $row['access_expires'] > time() && get_userdata( (int) $row['user_id'] ) ) {
				wp_set_current_user( (int) $row['user_id'] );
				self::$context = array(
					'id'     => $row['id'],
					'client' => $row['kind'],
					'scopes' => explode( ' ', $row['scopes'] ),
				);
				if ( time() - (int) $row['last_used'] > 60 ) {
					CredentialStore::note_use( $row['id'] );
				}
				return true;
			}
		} elseif ( self::$password && get_current_user_id() === self::$password['id'] ) {
			$approved = get_option( 'dusk_connect_application_passwords', array() );
			$entry    = $approved[ self::$password['uuid'] ] ?? null;
			if ( is_array( $entry ) && (int) $entry['user_id'] === self::$password['id'] ) {
				self::$context = array(
					'id'     => self::$password['uuid'],
					'client' => 'application-password',
					'scopes' => $entry['scopes'],
				);
				return true;
			}
		}
		return LocalPlugin::error( 'authentication_required', __( 'Connect an authorized DUSK AI Bridge credential.', 'dusk-ai-bridge' ), 401 );
	}

	public static function has( string $scope ): bool {
		return in_array( $scope, self::$context['scopes'] ?? array(), true );
	}

	public static function scopes( mixed $input ): array {
		$requested = is_array( $input ) ? $input : explode( ' ', (string) $input );
		return array_values( array_intersect( self::SCOPES, array_filter( $requested, 'is_string' ) ) );
	}
}
