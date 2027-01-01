<?php
/**
 * Local HTTP transport assertion for webhook.mjs, never packaged.
 *
 * @package DuskBuilder
 */

if ( ! defined( 'ABSPATH' ) || ! defined( 'DUSK_BUILDER_LAB' ) || ! DUSK_BUILDER_LAB || 'yes' !== getenv( 'DUSK_HOOK_TEST' ) || '127.0.0.1' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	return;
}
add_filter(
	'dusk_builder_form_webhooks',
	static function () {
		return array(
			'studio' => array(
				'url'    => 'https://receiver.invalid/v1',
				'secret' => wp_salt(),
			),
			'bad'    => array(
				'url'    => 'http://receiver.invalid/',
				'secret' => wp_salt(),
			),
			'weak'   => array(
				'url'    => 'https://receiver.invalid/',
				'secret' => 'weak',
			),
		);
	}
);
add_filter(
	'pre_http_request',
	static function ( $response, $args, $url ) {
		if ( 'https://receiver.invalid/v1' !== $url ) {
			return $response;
		}
		$headers   = $args['headers'];
		$data      = json_decode( $args['body'], true );
		$signature = 'sha256=' . hash_hmac( 'sha256', $headers['X-Dusk-Time'] . '.' . $args['body'], wp_salt() );
		if ( ! hash_equals( $signature, $headers['X-Dusk-Signature'] ) || ! $args['reject_unsafe_urls'] || 0 !== $args['redirection'] || 5 !== $args['timeout'] || 1 !== $data['version'] || 'writer@example.invalid' !== $data['data']['reply'] || empty( $data['event'] ) || 'application/json' !== $headers['Content-Type'] ) {
			return new WP_Error( 'contract' );
		}
		$status = match ( $data['data']['message'] ) {
			'Moonlight shore' => 202,
			'Redirect' => 302,
			default => 500,
		};
		return array( 'response' => array( 'code' => $status ) );
	},
	10,
	3
);
