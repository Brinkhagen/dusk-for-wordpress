<?php
/**
 * WP-CLI eval-file on disposable loopback sites only.
 *
 * @package DuskBuilder
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || '127.0.0.1' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit( 1 );
}
$admin_id = get_user_by( 'login', 'studio' )->ID;
wp_set_current_user( $admin_id );
$verify     = static function ( $actual, $expected, $label ) {
	if ( $actual !== $expected ) {
		WP_CLI::error( $label . ' ' . wp_json_encode( $actual ) );
	}
	WP_CLI::log( $label );
};
$call       = static function ( $route, $data ) {
	$request = new WP_REST_Request( 'POST', '/dusk-builder/v1/' . $route );
	$request->set_header( 'Content-Type', 'application/json' );
	$request->set_body( wp_json_encode( $data ) );
	return rest_do_request( $request );
};
$fixture_id = wp_insert_post(
	array(
		'post_type'   => 'page',
		'post_status' => 'publish',
		'post_title'  => 'Builder sample',
	)
);
$field      = array(
	'type'  => 'field',
	'text'  => '',
	'extra' => 'project',
);
update_post_meta( $fixture_id, 'project', '<Demo>' );
$manifest = array(
	'api'         => 2,
	'enabled'     => true,
	'public_meta' => array( 'project', '_private', 'invalid/key', 'project' ),
);
$adapter  = static function ( $old, $page, $version ) use ( &$manifest, $fixture_id ) {
	if ( $fixture_id !== $page || 1 !== $version ) {
		return $old;
	}
	if ( null === $manifest ) {
		throw new RuntimeException( 'Unavailable' );
	}
	return $manifest;
};
add_filter( 'dusk_builder_fields_manifest', $adapter, 10, 3 );
$verify( DuskBuilder\leaf( $field, $fixture_id ), '', 'incompatible fields provider' );
$manifest['api'] = 1;
$verify( DuskBuilder\field_keys( $fixture_id ), array( 'project' ), 'filtered field list' );
$verify( DuskBuilder\field_keys( $fixture_id + 1 ), array(), 'object isolation' );
$verify( DuskBuilder\leaf( $field, $fixture_id ), '&lt;Demo&gt;', 'public field' );
$manifest['enabled'] = false;
$verify( DuskBuilder\leaf( $field, $fixture_id ), '', 'revoked field' );
$manifest = null;
$verify( DuskBuilder\leaf( $field, $fixture_id ), '', 'provider exception' );
remove_filter( 'dusk_builder_fields_manifest', $adapter );
$verify( DuskBuilder\leaf( $field, $fixture_id ), '', 'absent fields provider' );
$base_row    = array(
	'id'     => 'first',
	'type'   => 'heading',
	'depth'  => 0,
	'size'   => 32,
	'tablet' => 22,
	'phone'  => 16,
	'align'  => 'start',
	'tone'   => 'accent',
	'space'  => 20,
	'show'   => 'all',
	'text'   => 'Design sample',
	'extra'  => '',
	'opts'   => array(
		'global'      => true,
		'tabletSpace' => 12,
		'phoneSpace'  => 6,
		'motion'      => 'rise',
	),
);
$fixture_doc = array(
	'version' => 1,
	'accent'  => '#987654',
	'rows'    => array( $base_row ),
);
$old_policy  = DuskBuilder\policy();
$editor_id   = wp_insert_user(
	array(
		'user_login' => 'testedit' . wp_rand(),
		'user_pass'  => wp_generate_password( 30 ),
		'role'       => 'editor',
	)
);
$rules       = array_replace(
	$old_policy,
	array(
		'color' => '#158998',
		'roles' => array( 'editor' => 'draft' ),
	)
);
$verify( $call( 'policy', $rules )->get_status(), 200, 'policy update' );
$verify( $call( 'policy', $rules )->get_status(), 409, 'stale policy' );
$verify(
	$call(
		'pages/' . $fixture_id,
		array(
			'op'  => 'publish',
			'doc' => $fixture_doc,
			'rev' => 0,
		)
	)->get_status(),
	200,
	'publish styled sample'
);
$linked = DuskBuilder\leaf(
	array(
		'type'  => 'component',
		'text'  => '',
		'extra' => (string) $fixture_id,
	),
	0
);
foreach ( array( '--pad-t:12px', '--pad-p:6px', '#158998', 'db-rise', 'Design sample' ) as $token ) {
	$verify( str_contains( $linked, $token ), true, 'linked output ' . $token );
}
$library_item = $call(
	'library',
	array(
		'action' => 'store',
		'name'   => 'Private sample',
		'doc'    => $fixture_doc,
	)
)->get_data();
$uuid         = end( $library_item )['id'];
wp_set_current_user( $editor_id );
$verify(
	$call(
		'library',
		array(
			'action' => 'read',
			'id'     => $uuid,
		)
	)->get_status(),
	404,
	'template isolation'
);
$verify(
	$call(
		'pages/' . $fixture_id,
		array(
			'op'  => 'publish',
			'doc' => $fixture_doc,
			'rev' => 1,
		)
	)->get_status(),
	403,
	'draft-only publish denied'
);
$verify( $call( 'policy', $rules )->get_status(), 403, 'settings permission' );
$verify(
	$call(
		'pages/' . $fixture_id,
		array(
			'op'  => 'draft',
			'doc' => $fixture_doc,
			'rev' => 1,
		)
	)->get_status(),
	200,
	'draft-only edit allowed'
);
wp_set_current_user( $admin_id );
$verify(
	$call(
		'library',
		array(
			'action' => 'remove',
			'id'     => $uuid,
		)
	)->get_status(),
	200,
	'template removal'
);
$verify( $call( 'policy', array_replace( DuskBuilder\policy(), array( 'roles' => array( 'editor' => 'off' ) ) ) )->get_status(), 200, 'disable editor' );
wp_set_current_user( $editor_id );
$verify( rest_do_request( '/dusk-builder/v1/pages/' . $fixture_id )->get_status(), 403, 'role blocked' );
wp_set_current_user( $admin_id );
update_option( 'dusk_builder_policy', $old_policy, false );
$verify( rest_do_request( '/dusk-builder/v1/components/' . $fixture_id )->get_status(), 200, 'component snapshot' );
$verify(
	$call(
		'sections/header',
		array(
			'scope'   => 'all',
			'page'    => $fixture_id,
			'rev'     => 1,
			'filters' => array( 'include' => '1, BAD' ),
		)
	)->get_status(),
	400,
	'malformed conditions'
);
wp_update_post(
	array(
		'ID'          => $fixture_id,
		'post_status' => 'private',
	)
);
$verify(
	DuskBuilder\leaf(
		array(
			'type'  => 'component',
			'text'  => '',
			'extra' => (string) $fixture_id,
		),
		0
	),
	'',
	'private component hidden'
);
$verify( rest_do_request( '/dusk-builder/v1/components/' . $fixture_id )->get_status(), 404, 'private snapshot blocked' );
wp_delete_post( $fixture_id, true );
if ( class_exists( 'WC_Product_Simple' ) ) {
	$fixture_product = new WC_Product_Simple();
	$fixture_product->set_name( 'Test table' );
	$fixture_product->set_regular_price( '79' );
	$fixture_product->set_sku( 'DB' . wp_rand() );
	$fixture_product->set_status( 'publish' );
	$fixture_product->save();
	$product_id = $fixture_product->get_id();
	$verify( str_contains( DuskBuilder\commerce( 'price', $product_id ), '79' ), true, 'WooCommerce price' );
	$verify( DuskBuilder\commerce( 'sku', $product_id ), $fixture_product->get_sku(), 'product SKU' );
	$verify( str_contains( DuskBuilder\commerce( 'buy', $product_id ), 'add-to-cart' ), true, 'native add URL' );
	$verify( str_contains( DuskBuilder\commerce( 'cartlink', 0 ), 'href=' ), true, 'cart destination' );
	$fixture_product->set_status( 'draft' );
	$fixture_product->save();
	$verify( DuskBuilder\commerce( 'price', $product_id ), '', 'draft product excluded' );
	$fixture_product->delete( true );
}
WP_CLI::log( 'workspace passed' );
