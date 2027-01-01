<?php
/**
 * WP-CLI eval-file test. Only use disposable local installations.
 *
 * @package DuskBuilder
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || '127.0.0.1' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit( 1 );
}
/**
 * Fail the integration run on a broken invariant.
 *
 * @param bool   $ok Assertion result.
 * @param string $name Scenario.
 */
function dusk_check_result( $ok, $name ) {
	if ( ! $ok ) {
		WP_CLI::error( $name );
	}
	WP_CLI::log( $name );
}
$user = get_user_by( 'login', 'studio' );
wp_set_current_user( $user->ID );
$page_id       = wp_insert_post(
	array(
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => 'Builder fixture',
		'post_content' => 'Original studio',
	)
);
$fixture_route = '/dusk-builder/v1/pages/' . $page_id;
$send          = static function ( $op, $rev, $doc ) use ( $fixture_route ) {
	$request = new WP_REST_Request( 'POST', $fixture_route );
	$request->set_header( 'Content-Type', 'application/json' );
	$request->set_body(
		wp_json_encode(
			array(
				'op'  => $op,
				'rev' => $rev,
				'doc' => $doc,
			)
		)
	);
	return rest_do_request( $request );
};
$doc           = array(
	'version' => 1,
	'accent'  => '#633acd',
	'rows'    => array(
		array(
			'id'     => 'a',
			'type'   => 'text',
			'depth'  => 0,
			'size'   => 18,
			'tablet' => 16,
			'phone'  => 14,
			'align'  => 'start',
			'tone'   => 'plain',
			'show'   => 'all',
			'space'  => 8,
			'text'   => '<script>invalid()</script> [dusk_layout id="1"]',
			'extra'  => '',
		),
	),
);
dusk_check_result( 200 === $send( 'draft', 0, $doc )->get_status(), 'draft' );
dusk_check_result( 409 === $send( 'publish', 0, $doc )->get_status(), 'stale' );
dusk_check_result( 200 === $send( 'publish', 1, $doc )->get_status(), 'publish' );
$markup = do_shortcode( '[dusk_layout id="' . $page_id . '"]' );
dusk_check_result( str_contains( $markup, '&lt;script&gt;' ) && ! str_contains( $markup, '<script>' ), 'escaped' );
$doc['rows'][0]['text'] = 'Second version';
dusk_check_result( 200 === $send( 'publish', 2, $doc )->get_status(), 'republish' );
$state = rest_do_request( $fixture_route )->get_data();
dusk_check_result( 1 === count( $state['history'] ), 'revision' );
dusk_check_result( 200 === $send( 'publish', 3, $state['history'][0]['doc'] )->get_status(), 'restore' );
$subscriber = wp_create_user( 'reader' . wp_rand(), wp_generate_password( 30 ) );
wp_set_current_user( $subscriber );
dusk_check_result( 403 === rest_do_request( $fixture_route )->get_status(), 'subscriber denied' );
dusk_check_result( 403 === $send( 'draft', 4, $doc )->get_status(), 'subscriber write denied' );
wp_set_current_user( $user->ID );
$doc['rows'][0]['type']  = 'contact';
$doc['rows'][0]['extra'] = 'Project';
dusk_check_result( 200 === $send( 'publish', 4, $doc )->get_status(), 'contact published' );
add_filter(
	'pre_wp_mail',
	static function ( $skip, $args ) {
		dusk_check_result( get_option( 'admin_email' ) === $args['to'] && str_contains( $args['message'], 'Project - Studio' ), 'local mail capture' );
		return true;
	},
	10,
	2
);
$form    = array(
	'source'   => (string) $page_id,
	'element'  => 'a',
	'message'  => 'Example',
	'reply'    => 'test@example.org',
	'answer_0' => 'Studio',
);
$address = wp_generate_uuid4();
dusk_check_result( 403 === DuskBuilder\deliver( $form, $address ), 'missing nonce' );
$form['_dusk_token'] = wp_create_nonce( 'dusk_builder_contact_' . $page_id . '_a' );
foreach ( array(
	array( 'answer_0' => str_repeat( 'a', 151 ) ),
	array( 'message' => str_repeat( '🌙', 1001 ) ),
	array( 'message' => array( 'nested' ) ),
	array( 'answer_0' => chr( 0 ) ),
) as $invalid_input ) {
	dusk_check_result( 400 === DuskBuilder\deliver( array_replace( $form, $invalid_input ), $address ), 'invalid form shape or length' );
}
dusk_check_result( 400 === DuskBuilder\deliver( array_replace( $form, array( 'reply' => 'invalid' ) ), $address ), 'invalid email' );
for ( $i = 0;$i < 3;$i++ ) {
	dusk_check_result( 200 === DuskBuilder\deliver( $form, $address ), 'test submission' );
}
dusk_check_result( 429 === DuskBuilder\deliver( $form, $address ), 'rate limited' );
$doc['rows'][0]['opts'] = array(
	'fields' => array(
		array(
			'label'    => 'Project',
			'kind'     => 'select',
			'choices'  => 'Studio,Shop',
			'required' => true,
		),
		array(
			'label'    => 'Quantity',
			'kind'     => 'number',
			'choices'  => '',
			'required' => true,
			'when'     => array(
				'source' => 0,
				'op'     => 'equals',
				'value'  => 'Shop',
			),
		),
		array(
			'label'    => 'Brand',
			'kind'     => 'text',
			'choices'  => '',
			'required' => true,
			'when'     => array(
				'source' => 1,
				'op'     => 'filled',
				'value'  => '',
			),
		),
	),
);
dusk_check_result( 200 === $send( 'publish', 5, $doc )->get_status(), 'conditional form' );
$address  = wp_generate_uuid4();
$provider = array(
	'api'     => 1,
	'enabled' => true,
	'submit'  => static function ( $entry ) {
		return array( 'Studio' ) === $entry['answers'];
	},
);
$adapter  = static function () use ( &$provider ) {
	return $provider;
};
add_filter( 'dusk_builder_forms_manifest', $adapter );
dusk_check_result( 400 === DuskBuilder\deliver( array_replace( $form, array( 'answer_0' => 'Shop' ) ), $address ), 'missing visible required value' );
dusk_check_result(
	400 === DuskBuilder\deliver(
		array_replace(
			$form,
			array(
				'answer_0' => 'Shop',
				'answer_1' => '3',
			)
		),
		$address
	),
	'missing nested required value'
);
dusk_check_result(
	200 === DuskBuilder\deliver(
		array_replace(
			$form,
			array(
				'answer_1' => 'injected',
				'answer_2' => 'hidden',
			)
		),
		$address
	),
	'provider receives visible answers only'
);
$provider['api'] = 2;
dusk_check_result( 503 === DuskBuilder\deliver( $form, $address ), 'incompatible provider' );
$provider['api']    = 1;
$provider['submit'] = static function () {
	throw new RuntimeException( 'fixture' );
};
dusk_check_result( 503 === DuskBuilder\deliver( $form, $address ), 'provider exception' );
remove_filter( 'dusk_builder_forms_manifest', $adapter );
update_post_meta( $page_id, 'subtitle', '<b>Studio</b>' );
$field = array(
	'type'  => 'field',
	'text'  => '',
	'extra' => 'subtitle',
);
dusk_check_result( '' === DuskBuilder\leaf( $field, $page_id ), 'field default deny' );
add_filter( 'dusk_builder_public_fields', static fn()=>array( 'subtitle' ) );
dusk_check_result( '&lt;b&gt;Studio&lt;/b&gt;' === DuskBuilder\leaf( $field, $page_id ), 'field grant' );
wp_update_post(
	array(
		'ID'            => $page_id,
		'post_password' => 'test',
	)
);
dusk_check_result( '' === do_shortcode( '[dusk_layout id="' . $page_id . '"]' ), 'protected page hidden' );
wp_delete_post( $page_id, true );
dusk_check_result( false === get_option( 'dusk_builder_' . $page_id ), 'page cleanup' );
WP_CLI::log( $GLOBALS['wpdb']->db_version() . ' multisite=' . (int) is_multisite() );
