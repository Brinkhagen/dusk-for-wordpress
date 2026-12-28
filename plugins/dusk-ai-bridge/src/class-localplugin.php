<?php
/**
 * WordPress hooks and request initialization for DUSK AI Bridge.
 *
 * @package Dusk_AI_Bridge
 */

namespace Dusk\Connect;

defined( 'ABSPATH' ) || exit;

final class LocalPlugin {
	public const REST = 'dusk-ai-bridge/v1';

	public static function register(): void {
		AuthorizationServer::register();
		LiveRefresh::register();
		add_action( 'init', array( self::class, 'init' ) );
		add_action( 'rest_api_init', array( LocalRoutes::class, 'register' ) );
		add_action( 'parse_request', array( AuthorizationServer::class, 'well_known' ) );
		add_action( 'application_password_did_authenticate', array( LocalAuth::class, 'remember_password' ), 10, 2 );
		add_filter( 'rest_post_dispatch', array( LocalRoutes::class, 'headers' ), 10, 3 );
		add_filter( 'rest_pre_serve_request', array( LocalRoutes::class, 'empty_response' ), 10, 3 );
		if ( is_admin() ) {
			Dashboard::register();
		}
	}

	public static function init(): void {
		if ( is_admin() && CredentialStore::SCHEMA !== (int) get_option( 'dusk_connect_schema_version' ) ) {
			CredentialStore::install();
		}
		Legacy::load( 'audit-log' );
		if ( is_admin() ) {
			\Dusk_Connect_Audit_Log::maybe_install();
		}
	}

	public static function error( string $code, string $message, int $status ): \WP_Error {
		return new \WP_Error( 'dusk_connect_' . $code, $message, array( 'status' => $status ) );
	}

	public static function url( string $route ): string {
		return rest_url( self::REST . '/' . ltrim( $route, '/' ) );
	}
}
