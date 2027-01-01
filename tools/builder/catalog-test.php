<?php
/**
 * Local synthetic product query fixture.
 *
 * @package DuskBuilder
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'http://127.0.0.1:8920' !== home_url() || ! WP_HTTP_BLOCK_EXTERNAL ) {
	exit( 1 );
}
$group = wp_insert_term( 'Collection ' . wp_generate_uuid4(), 'product_cat' );
if ( is_wp_error( $group ) ) {
	WP_CLI::error( 'Category fixture' );
}
$tag = wp_insert_term( 'Series ' . $group['term_id'], 'product_tag', array( 'slug' => get_term( $group['term_id'] )->slug ) );
if ( is_wp_error( $tag ) ) {
	WP_CLI::error( 'Tag fixture' );
}
foreach ( array( 'Linen', 'Slate', 'Chalk', 'Hidden', 'Untagged' ) as $label ) {
	$item = new WC_Product_Simple();
	$item->set_name( $label );
	$item->set_status( 'publish' );
	$item->set_catalog_visibility( 'Hidden' === $label ? 'hidden' : 'visible' );
	$item->set_featured( 'Chalk' !== $label );
	$item->set_stock_status( 'Slate' === $label ? 'outofstock' : 'instock' );
	$item->set_regular_price( '42' );
	$item->set_short_description( 'Studio sample' );
	$item->set_category_ids( array( $group['term_id'] ) );
	$item->set_sku( 'sku-' . $label . '-' . $group['term_id'] );
	if ( 'Untagged' !== $label ) {
		$item->set_tag_ids( array( $tag['term_id'] ) );
	}
	$item->set_average_rating( '4.0' );
	$item->set_rating_counts( array( 4 => 1 ) );
	$item->save();
}
WP_CLI::log( get_term( $group['term_id'] )->slug );
