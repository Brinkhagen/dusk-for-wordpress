<?php
/**
 * Provision synthetic WooCommerce pages on a disposable shop.
 *
 * @package DuskBuilder
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || '127.0.0.1' !== wp_parse_url( home_url(), PHP_URL_HOST ) || ! class_exists( 'WC_Product_Simple' ) ) {
	exit( 1 );
}
wp_set_current_user( get_user_by( 'login', 'studio' )->ID );
$sample = new WC_Product_Simple();
$sample->set_name( 'Orion Notebook' );
$sample->set_regular_price( '0' );
$sample->set_virtual( true );
$sample->set_status( 'publish' );
$sample->save();
$shop = array( 'product' => $sample->get_id() );
foreach ( DuskBuilder\NATIVE_SLOTS as $kind ) {
	$code    = 'myaccount' === $kind ? 'my_account' : $kind;
	$page_id = wp_insert_post(
		array(
			'post_type'    => 'page',
			'post_title'   => ucfirst( $kind ),
			'post_content' => '[woocommerce_' . $code . ']',
			'post_status'  => 'publish',
		)
	);
	update_option( 'woocommerce_' . $kind . '_page_id', $page_id );
	$shop[ $kind ] = $page_id;
	$row           = array(
		'id'     => 'primary',
		'type'   => $kind,
		'text'   => '',
		'extra'  => '',
		'align'  => 'start',
		'tone'   => 'plain',
		'size'   => 18,
		'phone'  => 16,
		'tablet' => 17,
		'show'   => 'all',
		'depth'  => 0,
		'space'  => 10,
	);
	if ( 'checkout' === $kind ) {
		$row['opts'] = array( 'checkout' => 'split' );
	}
	$layout  = array(
		'accent'  => '#5943cb',
		'version' => 1,
		'rows'    => array(
			array_replace(
				$row,
				array(
					'type' => 'heading',
					'id'   => 'heading',
					'text' => 'Atelier Nord',
					'tone' => 'tint',
					'size' => 42,
				)
			),
			$row,
		),
	);
	$request = new WP_REST_Request( 'POST', '/dusk-builder/v1/pages/' . $page_id );
	$request->set_header( 'Content-Type', 'application/json' );
	$request->set_body(
		wp_json_encode(
			array(
				'doc' => $layout,
				'op'  => 'publish',
				'rev' => 0,
			)
		)
	);
	if ( 200 !== rest_do_request( $request )->get_status() ) {
		WP_CLI::error( 'Shop assignment' );
	}
	if ( 1 !== substr_count( DuskBuilder\apply_page( $layout, $page_id, 'native-marker' ), 'native-marker' ) ) {
		WP_CLI::error( 'Slot missing' );
	}
	$layout['rows'][] = $row;
	if ( 'native-marker' !== DuskBuilder\apply_page( $layout, $page_id, 'native-marker' ) ) {
		WP_CLI::error( 'Duplicate slot failed to fall back' );
	}
}
$variable = new WC_Product_Variable();
$variable->set_name( 'Orion Editions' );
$variable->set_status( 'publish' );
$variable->set_description( 'Edition details' );
$attribute = new WC_Product_Attribute();
$attribute->set_name( 'Edition' );
$attribute->set_options( array( 'A', 'B' ) );
$attribute->set_visible( true );
$attribute->set_variation( true );
$variable->set_attributes( array( $attribute ) );
$variable->save();
foreach ( array( 'A', 'B' ) as $edition ) {
	$variant = new WC_Product_Variation();
	$variant->set_parent_id( $variable->get_id() );
	$variant->set_attributes( array( 'edition' => $edition ) );
	$variant->set_regular_price( '15' );
	$variant->set_status( 'publish' );
	$variant->save();
}
WC_Product_Variable::sync( $variable );
$shop['variable'] = $variable->get_id();
$template_id      = wp_insert_post(
	array(
		'post_type'   => 'page',
		'post_title'  => 'Product template',
		'post_status' => 'publish',
	)
);
$layout['rows']   = array();
foreach ( array( 'title', 'price', 'buy', 'producttabs' ) as $widget ) {
	$layout['rows'][] = array_replace(
		$row,
		array(
			'type' => $widget,
			'id'   => 'store_' . $widget,
		)
	);
}
foreach ( array(
	'pages/' . $template_id => array(
		'op'  => 'publish',
		'doc' => $layout,
		'rev' => 0,
	),
	'sections/product'      => array(
		'scope' => 'product',
		'page'  => $template_id,
		'rev'   => 1,
	),
) as $fixture_path => $payload ) {
	$request = new WP_REST_Request( 'POST', '/dusk-builder/v1/' . $fixture_path );
	$request->set_header( 'Content-Type', 'application/json' );
	$request->set_body( wp_json_encode( $payload ) );
	if ( 200 !== rest_do_request( $request )->get_status() ) {
		WP_CLI::error( 'Product route failed' );
	}
}
WP_CLI::log( wp_json_encode( $shop ) );
