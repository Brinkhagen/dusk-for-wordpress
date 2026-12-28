<?php
/**
 * OAuth client registration, consent, and credential exchange.
 *
 * @package Dusk_AI_Bridge
 */

namespace Dusk\Connect;

defined( 'ABSPATH' ) || exit;

final class AuthorizationServer {
	private const CLIENTS = 'dusk_connect_oauth_clients';

	public static function register(): void {
		add_action( 'admin_post_dusk_connect_authorize', array( self::class, 'consent' ) );
		add_action( 'admin_post_nopriv_dusk_connect_authorize', array( self::class, 'consent' ) );
	}

	public static function clients(): array {
		return (array) get_option( self::CLIENTS, array() );
	}

	public static function add_client( string $name, string $redirect ): bool {
		$parsed = wp_parse_url( $redirect );
		if ( '' === $name || strlen( $redirect ) > 600 || ! is_array( $parsed ) || empty( $parsed['host'] )
			|| isset( $parsed['user'] ) || isset( $parsed['pass'] ) || isset( $parsed['fragment'] )
			|| preg_match( '/[\x00-\x20\x7f\\\\]/', $redirect ) ) {
			return false;
		}
		$loopback = in_array( $parsed['host'], array( '127.0.0.1', '[::1]' ), true );
		if ( 'https' !== ( $parsed['scheme'] ?? '' ) && ! ( $loopback && 'http' === ( $parsed['scheme'] ?? '' ) ) ) {
			return false;
		}
		$clients = self::clients();
		if ( count( $clients ) >= 100 ) {
			return false;
		}
		$id             = 'dusk-' . wp_generate_uuid4();
		$clients[ $id ] = array(
			'name'     => $name,
			'redirect' => $redirect,
		);
		return update_option( self::CLIENTS, $clients, false );
	}

	public static function authority(): array {
		return array(
			'issuer'                                     => untrailingslashit( home_url() ),
			'authorization_endpoint'                     => add_query_arg( 'action', 'dusk_connect_authorize', admin_url( 'admin-post.php' ) ),
			'token_endpoint'                             => LocalPlugin::url( 'oauth/token' ),
			'revocation_endpoint'                        => LocalPlugin::url( 'oauth/revoke' ),
			'response_types_supported'                   => array( 'code' ),
			'grant_types_supported'                      => array( 'authorization_code', 'refresh_token' ),
			'token_endpoint_auth_methods_supported'      => array( 'none' ),
			'revocation_endpoint_auth_methods_supported' => array( 'none' ),
			'code_challenge_methods_supported'           => array( 'S256' ),
			'scopes_supported'                           => LocalAuth::SCOPES,
		);
	}

	public static function resource(): array {
		return array(
			'resource'                 => LocalPlugin::url( 'mcp' ),
			'authorization_servers'    => array( self::authority()['issuer'] ),
			'bearer_methods_supported' => array( 'header' ),
			'scopes_supported'         => LocalAuth::SCOPES,
		);
	}

	public static function well_known(): void {
		// Read-only protocol discovery can run without a WordPress session or nonce.
		$path          = wp_parse_url( esc_url_raw( wp_unslash( (string) ( $_SERVER['REQUEST_URI'] ?? '' ) ) ), PHP_URL_PATH ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$base          = rtrim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
		$resource_path = wp_parse_url( LocalPlugin::url( 'mcp' ), PHP_URL_PATH );
		if ( '/.well-known/oauth-authorization-server' . $base === $path ) {
			wp_send_json( self::authority() );
		}
		if ( '/.well-known/oauth-protected-resource' . $resource_path === $path ) {
			wp_send_json( self::resource() );
		}
	}

	public static function consent(): void {
		nocache_headers();
		header( "Content-Security-Policy: frame-ancestors 'none'" );
		header( 'Referrer-Policy: no-referrer' );
		if ( ! is_ssl() || LocalAuth::disabled() ) {
			wp_die( esc_html__( 'Remote authorization is unavailable.', 'dusk-ai-bridge' ), '', array( 'response' => 403 ) );
		}
		if ( ! is_user_logged_in() ) {
			$uri = sanitize_text_field( wp_unslash( (string) ( $_SERVER['REQUEST_URI'] ?? '' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			wp_safe_redirect( wp_login_url( $uri ) );
			exit;
		}

		$is_post = 'post' === sanitize_key( wp_unslash( (string) ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) );
		if ( $is_post ) {
			check_admin_referer( 'dusk_connect_oauth_consent' );
		}
		$fields = array();
		foreach ( array( 'response_type', 'client_id', 'redirect_uri', 'code_challenge', 'code_challenge_method', 'state', 'scope', 'resource' ) as $key ) {
			// Verification above protects consent, while GET only renders the prompt.
			$value          = $is_post ? wp_unslash( $_POST[ $key ] ?? '' ) : wp_unslash( $_GET[ $key ] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$fields[ $key ] = is_string( $value ) ? $value : '';
		}

		$client    = self::clients()[ $fields['client_id'] ] ?? null;
		$scope     = '' === $fields['scope'] ? 'read' : $fields['scope'];
		$scopes    = LocalAuth::scopes( $scope );
		$requested = array_values( array_unique( explode( ' ', $scope ) ) );
		$resource  = LocalPlugin::url( 'mcp' );
		if ( ! $client || $client['redirect'] !== $fields['redirect_uri']
			|| 'code' !== $fields['response_type'] || 'S256' !== $fields['code_challenge_method']
			|| ! preg_match( '/^[A-Za-z0-9_-]{43}$/D', $fields['code_challenge'] )
			|| strlen( $fields['state'] ) > 512 || count( $requested ) !== count( $scopes )
			|| ( '' !== $fields['resource'] && $resource !== $fields['resource'] )
			|| ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'The OAuth request, redirect address or requested access is invalid.', 'dusk-ai-bridge' ), '', array( 'response' => 400 ) );
		}

		if ( $is_post ) {
			$approved = isset( $_POST['decision'] ) && is_string( $_POST['decision'] ) && 'allow' === sanitize_key( wp_unslash( $_POST['decision'] ) );
			$payload  = array(
				'user_id'   => get_current_user_id(),
				'client_id' => $fields['client_id'],
				'redirect'  => $client['redirect'],
				'challenge' => $fields['code_challenge'],
				'resource'  => $resource,
				'scopes'    => $scopes,
			);
			$code     = $approved ? CredentialStore::grant( $payload ) : null;
			$args     = $code ? array( 'code' => $code ) : array( 'error' => $approved ? 'server_error' : 'access_denied' );
			if ( '' !== $fields['state'] ) {
				$args['state'] = rawurlencode( $fields['state'] );
			}
			// The full destination was matched exactly against an administrator-registered redirect URI.
			wp_redirect( add_query_arg( $args, $client['redirect'] ), 303, 'DUSK AI Bridge' ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
			exit;
		}

		$form = '<img src="' . esc_url( DUSK_CONNECT_PLUGIN_URL . 'assets/logo.svg' ) . '" width="48" height="48" alt="DUSK AI Bridge"><h1>' . esc_html__( 'Authorize access to WordPress', 'dusk-ai-bridge' ) . '</h1>'
			. '<p><strong>' . esc_html( $client['name'] ) . '</strong></p>'
			. '<p>' . esc_html( implode( ', ', $scopes ) ) . '</p>'
			. '<form method="post" action="' . esc_url( self::authority()['authorization_endpoint'] ) . '">'
			. wp_nonce_field( 'dusk_connect_oauth_consent', '_wpnonce', false, false );
		foreach ( $fields as $key => $value ) {
			$form .= '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '">';
		}
		$form .= '<button class="button button-primary" name="decision" value="allow">' . esc_html__( 'Authorize', 'dusk-ai-bridge' ) . '</button> '
			. '<button class="button" name="decision" value="deny">' . esc_html__( 'Deny', 'dusk-ai-bridge' ) . '</button></form>';
		wp_die( $form, esc_html__( 'DUSK AI Bridge authorization', 'dusk-ai-bridge' ), array( 'response' => 200 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- form values are individually escaped.
	}

	public static function token( \WP_REST_Request $request ): \WP_REST_Response {
		$params = $request->get_body_params();
		$type   = $params['grant_type'] ?? '';
		$id     = $params['client_id'] ?? '';
		$client = is_string( $id ) ? ( self::clients()[ $id ] ?? null ) : null;
		if ( ! $client ) {
			return new \WP_REST_Response( array( 'error' => 'invalid_client' ), 400 );
		}
		if ( isset( $params['resource'] ) && LocalPlugin::url( 'mcp' ) !== $params['resource'] ) {
			return new \WP_REST_Response( array( 'error' => 'invalid_target' ), 400 );
		}

		if ( 'authorization_code' === $type ) {
			return self::exchange( $params, $client );
		}
		if ( 'refresh_token' === $type ) {
			$refresh = $params['refresh_token'] ?? '';
			$row     = self::secret_valid( $refresh ) ? CredentialStore::find( $refresh, 'refresh' ) : null;
			if ( $row && 'oauth' === $row['kind'] && $id === $row['client_id'] && get_userdata( (int) $row['user_id'] ) ) {
				$tokens = CredentialStore::renew( $row, $refresh );
				if ( $tokens ) {
					return self::token_response( $tokens, $row['scopes'] );
				}
			}
			return new \WP_REST_Response( array( 'error' => 'invalid_grant' ), 400 );
		}
		return new \WP_REST_Response( array( 'error' => 'unsupported_grant_type' ), 400 );
	}

	private static function exchange( array $params, array $client ): \WP_REST_Response {
		$code     = $params['code'] ?? '';
		$verifier = $params['code_verifier'] ?? '';
		$stored   = self::secret_valid( $code ) ? CredentialStore::code( $code ) : null;
		if ( ! is_string( $verifier ) || ! preg_match( '/^[A-Za-z0-9._~-]{43,128}$/D', $verifier ) ) {
			return new \WP_REST_Response( array( 'error' => 'invalid_grant' ), 400 );
		}
		$challenge = rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' );
		if ( ! $stored || $stored['client_id'] !== $params['client_id']
			|| ( $params['redirect_uri'] ?? '' ) !== $stored['redirect']
			|| $client['redirect'] !== $stored['redirect']
			|| LocalPlugin::url( 'mcp' ) !== $stored['resource']
			|| ! hash_equals( $stored['challenge'], $challenge ) || ! get_userdata( (int) $stored['user_id'] )
			|| ! CredentialStore::redeem( $code ) ) {
			return new \WP_REST_Response( array( 'error' => 'invalid_grant' ), 400 );
		}
		$tokens = CredentialStore::create( (int) $stored['user_id'], $client['name'], 'oauth', $stored['scopes'], HOUR_IN_SECONDS, $stored['client_id'] );
		return is_wp_error( $tokens )
			? new \WP_REST_Response( array( 'error' => 'server_error' ), 503 )
			: self::token_response( $tokens, implode( ' ', $stored['scopes'] ) );
	}

	public static function revoke( \WP_REST_Request $request ): \WP_REST_Response {
		$params = $request->get_body_params();
		$token  = $params['token'] ?? '';
		$row    = self::secret_valid( $token ) ? CredentialStore::find( $token ) ?? CredentialStore::find( $token, 'refresh' ) : null;
		if ( $row && 'oauth' === $row['kind'] && ( $params['client_id'] ?? '' ) === $row['client_id'] ) {
			CredentialStore::revoke( $row['id'] );
		}
		return new \WP_REST_Response( (object) array(), 200 );
	}

	private static function secret_valid( mixed $value ): bool {
		return is_string( $value ) && (bool) preg_match( '/^[A-Za-z0-9_-]{43}$/D', $value );
	}

	private static function token_response( array $tokens, string $scopes ): \WP_REST_Response {
		unset( $tokens['id'] );
		return new \WP_REST_Response(
			$tokens + array(
				'token_type' => 'Bearer',
				'scope'      => $scopes,
			),
			200
		);
	}
}
