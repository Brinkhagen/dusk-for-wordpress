<?php
/**
 * Clone the original WooCommerce Checkout Block on a disposable shop.
 *
 * @package DuskBuilder
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'http://127.0.0.1:8920' !== home_url() || ! WP_HTTP_BLOCK_EXTERNAL || ! getenv( 'DUSK_BLOCK_LAB' ) ) {
	exit( 1 );
}
$original = wc_get_page_id( 'checkout' );
$layout   = get_option( 'dusk_builder_' . $original )['live'] ?? null;
$checkout = get_page_by_path( 'checkout' );
if ( ! $checkout || ! has_block( 'woocommerce/checkout', $checkout ) || ! $layout || ! DuskBuilder\compatible_store_page( $layout, $original ) ) {
	WP_CLI::error( 'Native checkout block and a configured classic DUSK checkout are required.' );
}
$copy_id = wp_insert_post(
	array(
		'post_type'    => 'page',
		'post_content' => wp_slash( $checkout->post_content ),
		'post_title'   => 'Lab Block Checkout',
		'post_status'  => 'publish',
	)
);
if ( ! $copy_id ) {
	WP_CLI::error( 'Block fixture creation failed' );
}
$sample = new WC_Product_Simple();
$sample->set_name( 'Studio Block Notebook' );
$sample->set_regular_price( '10' );
$sample->set_virtual( true );
$sample->set_status( 'publish' );
$sample->save();
update_option( 'dusk_builder_' . $copy_id, array( 'live' => $layout ), false );
WP_CLI::log(
	wp_json_encode(
		array(
			'id'      => $copy_id,
			'product' => $sample->get_id(),
		)
	)
);
