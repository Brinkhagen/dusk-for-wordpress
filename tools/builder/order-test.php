<?php
/**
 * Disposable order accounting and customer fixtures for WP-CLI.
 *
 * @package DuskBuilder
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'http://127.0.0.1:8920' !== home_url() || ! getenv( 'DUSK_TEST_PASS' ) || ! WP_HTTP_BLOCK_EXTERNAL ) {
	exit( 1 );
}
add_filter( 'pre_wp_mail', '__return_true' );
$login = 'fixture' . strtolower( wp_generate_password( 12, false ) );
$user  = wp_insert_user(
	array(
		'user_login' => $login,
		'user_pass'  => getenv( 'DUSK_TEST_PASS' ),
		'user_email' => $login . '@example.invalid',
		'role'       => 'customer',
	)
);
if ( is_wp_error( $user ) ) {
	WP_CLI::error( 'Customer creation' );
}
$product = new WC_Product_Simple();
$product->set_name( 'Studio Paper' );
$product->set_regular_price( '40' );
$product->set_status( 'publish' );
$product->save();
$coupon = new WC_Coupon();
$coupon->set_code( $login );
$coupon->set_discount_type( 'fixed_cart' );
$coupon->set_amount( 5 );
$coupon->set_product_ids( array( $product->get_id() ) );
$coupon->save();
$fixture_order = wc_create_order( array( 'customer_id' => $user ) );
$fixture_order->add_product( $product, 2 );
$shipping = new WC_Order_Item_Shipping();
$shipping->set_method_title( 'Studio delivery' );
$shipping->set_method_id( 'flat_rate' );
$shipping->set_total( '8' );
$fixture_order->add_item( $shipping );
$fixture_order->calculate_totals( false );
if ( 88.0 !== (float) $fixture_order->get_total() || 8.0 !== (float) $fixture_order->get_shipping_total() ) {
	WP_CLI::error( 'Shipping totals' );
}
$rate = array(
	array(
		'rate'     => '10',
		'compound' => 'no',
	),
);
if ( 8.0 !== (float) array_sum( WC_Tax::calc_tax( 80, $rate, false ) ) || 8.0 !== (float) array_sum( WC_Tax::calc_tax( 88, $rate, true ) ) ) {
	WP_CLI::error( 'Inclusive or exclusive tax' );
}
$fixture_order->update_status( 'processing' );
$refund = wc_create_refund(
	array(
		'order_id'       => $fixture_order->get_id(),
		'amount'         => 12,
		'refund_payment' => false,
	)
);
if ( is_wp_error( $refund ) || 76.0 !== (float) wc_get_order( $fixture_order->get_id() )->get_remaining_refund_amount() ) {
	WP_CLI::error( 'Offline partial refund' );
}
$account = wc_get_page_id( 'myaccount' );
WP_CLI::log(
	wp_json_encode(
		array(
			'login'    => $login,
			'cart'     => wc_get_cart_url(),
			'checkout' => wc_get_checkout_url(),
			'account'  => get_permalink( $account ),
			'orders'   => wc_get_endpoint_url( 'orders', '', get_permalink( $account ) ),
			'view'     => $fixture_order->get_view_order_url(),
			'product'  => $product->get_id(),
		)
	)
);
