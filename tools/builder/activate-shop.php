<?php
/**
 * Activate WooCommerce on a fresh isolated site before any products exist.
 *
 * @package DuskBuilder
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || '127.0.0.1' !== wp_parse_url( home_url(), PHP_URL_HOST ) || is_multisite() ) {
	exit( 1 );
}
require_once ABSPATH . 'wp-admin/includes/plugin.php';
global $wpdb;
$attribute_table = $wpdb->prefix . 'woocommerce_attribute_taxonomies';
$table_exists    = static function () use ( $wpdb, $attribute_table ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Verify actual schema before and after the activation hook.
	return $attribute_table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $attribute_table ) ) );
};
if ( get_option( 'woocommerce_db_version' ) || $table_exists() || is_plugin_active( 'woocommerce/woocommerce.php' ) ) {
	WP_CLI::error( 'Requires a fresh single-site installation.' );
}
// The WooCommerce admin attribute registrar runs before its installer.
// Return the known empty list for the missing table during bootstrap only.
$initial_attributes = static function ( $previous ) use ( $table_exists ) {
	return $table_exists() ? $previous : array();
};
add_filter( 'pre_transient_wc_attribute_taxonomies', $initial_attributes );
try {
	$activation_result = activate_plugin( 'woocommerce/woocommerce.php' );
} finally {
	remove_filter( 'pre_transient_wc_attribute_taxonomies', $initial_attributes );
}
if ( is_wp_error( $activation_result ) || ! $table_exists() ) {
	WP_CLI::error( 'WooCommerce activation or schema check failed.' );
}
WC_Cache_Helper::invalidate_cache_group( 'woocommerce-attributes' );
if ( array() !== wc_get_attribute_taxonomies() || $wpdb->last_error ) {
	WP_CLI::error( 'Failed to read the new attribute table.' );
}
WP_CLI::success( 'WooCommerce activated and initial attribute table verified.' );
