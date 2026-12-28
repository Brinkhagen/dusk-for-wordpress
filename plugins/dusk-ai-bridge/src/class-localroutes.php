<?php
/**
 * WordPress REST routes and their request guards.
 *
 * @package Dusk_AI_Bridge
 */

namespace Dusk\Connect;

defined( 'ABSPATH' ) || exit;

/** Enforces the HTTP request contract before invoking the operation catalog. */
final class LocalRoutes {
	public static function register(): void {
		$guard = array( self::class, 'protected_access' );
		foreach ( array(
			'/health'                             => array( 'GET', array( self::class, 'health' ), '__return_true' ),
			'/operations'                         => array( 'GET', array( self::class, 'operations' ), $guard ),
			'/operations/(?P<operation>[a-z._]+)' => array( 'POST', array( self::class, 'execute' ), $guard ),
			'/mcp'                                => array( 'GET, POST, DELETE', array( StreamableMcp::class, 'handle' ), $guard ),
			'/oauth/metadata'                     => array( 'GET', array( AuthorizationServer::class, 'authority' ), '__return_true' ),
			'/oauth/resource'                     => array( 'GET', array( AuthorizationServer::class, 'resource' ), '__return_true' ),
			'/oauth/token'                        => array( 'POST', array( AuthorizationServer::class, 'token' ), array( self::class, 'oauth_access' ) ),
			'/oauth/revoke'                       => array( 'POST', array( AuthorizationServer::class, 'revoke' ), array( self::class, 'oauth_access' ) ),
		) as $path => $route ) {
			register_rest_route(
				LocalPlugin::REST,
				$path,
				array(
					'methods'             => $route[0],
					'callback'            => $route[1],
					'permission_callback' => $route[2],
				)
			);
		}
	}

	public static function health(): array {
		return array(
			'reachable'      => true,
			'https'          => is_ssl(),
			'remote_enabled' => ! LocalAuth::disabled(),
		);
	}

	public static function operations(): array {
		$visible = array();
		foreach ( Catalog::all() as $name => $operation ) {
			if ( LocalAuth::has( $operation['scope'] ) ) {
				$visible[ $name ] = array(
					'description' => $operation['description'],
					'scope'       => $operation['scope'],
					'arguments'   => Catalog::schema( $operation['args'] ),
				);
			}
		}
		return array( 'operations' => (object) $visible );
	}

	public static function execute( \WP_REST_Request $request ): mixed {
		$params = self::json_object( $request );
		if ( null === $params ) {
			return LocalPlugin::error( 'invalid_arguments', __( 'Send the arguments as a JSON object.', 'dusk-ai-bridge' ), 400 );
		}
		return Catalog::execute( $request->get_url_params()['operation'], $params );
	}

	/**
	 * Decode the exact request body and distinguish an empty object from a JSON array.
	 *
	 * @param \WP_REST_Request $request The authenticated operation request.
	 * @return array|null The object fields, or null for a malformed or non-object body.
	 */
	public static function json_object( \WP_REST_Request $request ): ?array {
		$body = ltrim( (string) $request->get_body(), " \t\r\n" );
		if ( ! $request->is_json_content_type() || ! str_starts_with( $body, '{' ) ) {
			return null;
		}
		$value = json_decode( $body, true, 64 );
		return is_array( $value ) ? $value : null;
	}

	public static function protected_access( \WP_REST_Request $request ): true|\WP_Error {
		$checked = self::check_request( $request, 5 * MB_IN_BYTES );
		return is_wp_error( $checked ) ? $checked : LocalAuth::authorize( $request );
	}

	public static function oauth_access( \WP_REST_Request $request ): true|\WP_Error {
		$checked = self::check_request( $request, 8192 );
		if ( is_wp_error( $checked ) ) {
			return $checked;
		}
		if ( ! is_ssl() || LocalAuth::disabled() ) {
			return LocalPlugin::error( 'oauth_unavailable', __( 'Remote authorization is unavailable.', 'dusk-ai-bridge' ), 403 );
		}
		$ip   = sanitize_text_field( wp_unslash( (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ) ) );
		$key  = 'dusk_connect_rate_' . substr( hash( 'sha256', $ip . gmdate( 'YmdHi' ) ), 0, 40 );
		$hits = (int) get_transient( $key );
		if ( $hits >= 120 ) {
			return LocalPlugin::error( 'try_later', __( 'Too many authorization requests. Try again in a minute.', 'dusk-ai-bridge' ), 429 );
		}
		set_transient( $key, $hits + 1, MINUTE_IN_SECONDS );
		return true;
	}

	private static function check_request( \WP_REST_Request $request, int $max ): true|\WP_Error {
		if ( strlen( (string) $request->get_body() ) > $max ) {
			return LocalPlugin::error( 'body_too_large', __( 'The request exceeds the supported size.', 'dusk-ai-bridge' ), 413 );
		}
		$origin = $request->get_header( 'origin' );
		$home   = wp_parse_url( home_url() );
		$host   = $home['scheme'] . '://' . $home['host'] . ( isset( $home['port'] ) ? ':' . $home['port'] : '' );
		if ( $origin && $host !== $origin ) {
			return LocalPlugin::error( 'origin_forbidden', __( 'The request origin is not allowed.', 'dusk-ai-bridge' ), 403 );
		}
		return true;
	}

	public static function headers( \WP_REST_Response $response, \WP_REST_Server $server, \WP_REST_Request $request ): \WP_REST_Response {
		if ( str_starts_with( $request->get_route(), '/' . LocalPlugin::REST . '/' ) ) {
			$response->header( 'Cache-Control', 'private, no-store' );
			$response->header( 'X-Content-Type-Options', 'nosniff' );
			if ( 401 === $response->get_status() ) {
				$response->header( 'WWW-Authenticate', 'Bearer resource_metadata="' . esc_url_raw( LocalPlugin::url( 'oauth/resource' ) ) . '", scope="read"' );
			}
		}
		return $response;
	}

	public static function empty_response( bool $served, \WP_HTTP_Response $response, \WP_REST_Request $request ): bool {
		// JSON-RPC notifications are acknowledged without a response body.
		return $served || ( '/' . LocalPlugin::REST . '/mcp' === $request->get_route() && 202 === $response->get_status() );
	}
}
