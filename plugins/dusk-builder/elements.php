<?php
/**
 * Optional element properties and data projections.
 *
 * @package DuskBuilder
 */

namespace DuskBuilder;

defined( 'ABSPATH' ) || exit;

/**
 * Reject malformed image coordinates and unbounded captions.
 *
 * @param mixed $pins Points in image percentages.
 */
function pins_valid( $pins ): bool {
	if ( ! is_array( $pins ) || ! array_is_list( $pins ) || count( $pins ) > 12 ) {
		return false;
	}
	foreach ( $pins as $pin ) {
		if ( ! is_array( $pin ) || 3 !== count( $pin ) || ! is_string( $pin['note'] ?? null ) || ! fits_input( $pin['note'], 240 ) ) {
			return false;
		}
		foreach ( array( 'x', 'y' ) as $axis ) {
			if ( ! is_int( $pin[ $axis ] ?? null ) || $pin[ $axis ] < 0 || $pin[ $axis ] > 100 ) {
				return false;
			}
		}
	}
	return true;
}

/**
 * Reject undefined settings and malformed field definitions.
 *
 * @param mixed $opts Element options.
 */
function options_valid( $opts ): bool {
	if ( ! is_array( $opts ) ) {
		return false;
	}
	if ( ! empty( $opts['inbox'] ) && ! empty( $opts['webhook'] ) ) {
		return false;
	}
	foreach ( $opts as $key => $v ) {
		$ok = match ( $key ) {
			'tabletSpace', 'phoneSpace'=>is_int( $v ) && $v >= 0 && $v <= 128,
			'duration'=>is_int( $v ) && $v >= 100 && $v <= 2000, 'delay'=>is_int( $v ) && $v >= 0 && $v <= 3000, 'motion'=>in_array( $v, array( 'none', 'rise', 'fade', 'lift', 'zoom', 'reveal' ), true ),
			'trigger'=>in_array( $v, array( 'click', 'delay', 'scroll', 'exit' ), true ),
			'revisionKey'=>is_string( $v ) && ( '' === $v || preg_match( '/^[a-f0-9]{64}$/D', $v ) ),
			'attachment'=>'off' === $v || ( true === ( $opts['inbox'] ?? false ) && in_array( $v, array( 'optional', 'required' ), true ) ),
			'webhook'=>is_string( $v ) && ( '' === $v || preg_match( '/^[a-z][a-z0-9_-]{0,63}$/D', $v ) ),
			'pins'=>pins_valid( $v ),
			'onlyFeatured', 'onlyAvailable', 'cyclePosts', 'filterCategories', 'inbox', 'steps', 'once', 'global'=>is_bool( $v ),
			'columns', 'tabletColumns', 'phoneColumns'=>is_int( $v ) && $v >= 1 && $v <= 6,
			'sort'=>in_array( $v, array( 'newest', 'oldest', 'title' ), true ),
			'querySource'=>in_array( $v, array( 'post', 'page' ), true ),
			'querySearch', 'queryTag'=>is_string( $v ) && fits_input( $v, 100 ),
			'queryOffset'=>is_int( $v ) && $v >= 0 && $v <= 500,
			'queryAuthor'=>is_int( $v ) && $v >= 0 && $v <= 2147483647,
			'cardFields'=>is_array( $v ) && array_is_list( $v ) && count( $v ) <= 10 && in_array( 'title', $v, true ) && count( array_filter( $v, 'is_string' ) ) === count( $v ) && count( array_unique( $v ) ) === count( $v ) && ! array_diff( $v, array( 'title', 'image', 'excerpt', 'author', 'date', 'categories', 'price', 'stock', 'purchase', 'sku', 'rating', 'tags' ) ),
			'limit'=>is_int( $v ) && $v >= 1 && $v <= 24,
			'checkout'=>in_array( $v, array( 'default', 'split', 'stack' ), true ), 'fields'=>fields_valid( $v ),
			'name'=>is_string( $v ) && strlen( $v ) <= 128,
			default=>false,
		};
		if ( ! $ok ) {
			return false;
		}
	}
	return true;
}

/**
 * Whitelist field shapes before building markup or processing input.
 *
 * @param mixed $fields Field descriptors.
 */
function fields_valid( $fields ): bool {
	if ( ! is_array( $fields ) || ! array_is_list( $fields ) || count( $fields ) > 12 ) {
		return false;
	}
	foreach ( $fields as $index => $field ) {
		if ( is_array( $field ) && array_key_exists( 'when', $field ) ) {
			$rule = $field['when'];
			if ( ! is_array( $rule ) || 3 !== count( $rule ) || ! is_int( $rule['source'] ?? null ) || $rule['source'] < 0 || $rule['source'] >= $index || ! in_array( $rule['op'] ?? null, array( 'filled', 'empty', 'equals', 'differs' ), true ) || ! is_string( $rule['value'] ?? null ) || strlen( $rule['value'] ) > 600 ) {
				return false;
			}
			unset( $field['when'] );
		}
		if ( ! is_array( $field ) || count( $field ) !== 4 || ! is_bool( $field['required'] ?? null ) || ! is_string( $field['label'] ?? null ) || ! trim( $field['label'] ) || strlen( $field['label'] ) > 150 || ! is_string( $field['choices'] ?? null ) || strlen( $field['choices'] ) > 512 || ! in_array( $field['kind'] ?? null, array( 'text', 'number', 'date', 'tel', 'email', 'checkbox', 'select', 'textarea' ), true ) ) {
			return false;
		}
		if ( 'select' === $field['kind'] && ! trim( $field['choices'], " \r\n\t," ) ) {
			return false;
		}
	}
	return true;
}

/**
 * Render one form field with an explicit label.
 *
 * @param array $field Descriptor.
 * @param int   $index Position.
 */
function field_markup( array $field, int $index ): string {
	$attr  = ' name="answer_' . $index . '"' . ( $field['required'] ? ( isset( $field['when'] ) ? ' data-db-required' : ' required' ) : '' );
	$kind  = $field['kind'];
	$attrs = '';
	if ( isset( $field['when'] ) ) {
		interactions();
		$attrs = ' data-db-when="' . esc_attr( wp_json_encode( $field['when'] ) ) . '"';
	}
	$html = '<label' . $attrs . '>' . esc_html( $field['label'] ) . ( $field['required'] ? ' *' : '' );
	if ( 'select' === $kind ) {
		$html .= '<select' . $attr . '><option value=""></option>';
		foreach ( explode( ',', $field['choices'] ) as $choice ) {
			$html .= '<option>' . esc_html( trim( $choice ) ) . '</option>';
		}
		$html .= '</select>';
	} elseif ( 'textarea' === $kind ) {
		$html .= '<textarea maxlength="150"' . $attr . '></textarea>';
	} else {
		$html .= '<input type="' . esc_attr( $kind ) . '" maxlength="150"' . $attr . '>';
	}
	return $html . '</label>';
}

/**
 * Count UTF-16 units as used by HTML maxlength after newline normalization.
 *
 * @param string $raw Submitted text.
 * @param int    $max Browser limit.
 */
function fits_input( string $raw, int $max ): bool {
	if ( strlen( $raw ) > 4 * $max || str_contains( $raw, chr( 0 ) ) ) {
		return false;
	}
	$text  = str_replace( "\r\n", "\n", $raw );
	$units = preg_match_all( '/./us', $text );
	return false !== $units && $units + preg_match_all( '/[\x{10000}-\x{10FFFF}]/u', $text ) <= $max;
}

/**
 * Mirror required, select and input constraints on the server.
 *
 * @param array  $field Descriptor.
 * @param string $value Answer.
 */
function answer_valid( array $field, string $value ): bool {
	if ( 'select' !== $field['kind'] && ! fits_input( $value, 150 ) ) {
		return false;
	}
	if ( '' === trim( $value ) ) {
		return ! $field['required'];
	}
	if ( strlen( $value ) > 600 ) {
		return false;
	}
	return match ( $field['kind'] ) {
		'number'=>is_numeric( $value ) && is_finite( (float) $value ),
		'email'=> (bool) is_email( $value ),
		'checkbox'=>'on' === $value,
		'date'=>preg_match( '/^\d{4}-\d{2}-\d{2}$/D', $value ) && checkdate( (int) substr( $value, 5, 2 ), (int) substr( $value, 8, 2 ), (int) substr( $value, 0, 4 ) ),
		'select'=>in_array( $value, array_map( 'trim', explode( ',', $field['choices'] ) ), true ),
		default=>true,
	};
}

/**
 * Optional WooCommerce projections. Product forms stay with WooCommerce.
 *
 * @param string $kind Product widget.
 * @param int    $id Source product.
 */
function commerce( string $kind, int $id ): string {
	if ( ! function_exists( 'wc_get_product' ) ) {
		return '';
	}
	if ( 'cartlink' === $kind ) {
		return '<a href="' . esc_url( wc_get_cart_url() ) . '">' . esc_html__( 'View cart', 'dusk-builder' ) . '</a>';
	}
	if ( 'product' !== get_post_type( $id ) || 'publish' !== get_post_status( $id ) || '' !== get_post_field( 'post_password', $id ) ) {
		return '';
	}
	$item = wc_get_product( $id );
	if ( ! $item || ! $item->is_visible() ) {
		return '';
	}
	if ( in_array( $kind, array( 'buy', 'producttabs' ), true ) && is_singular( 'product' ) && get_queried_object_id() === $id && isset( $GLOBALS['product'] ) && $GLOBALS['product'] instanceof \WC_Product && $id === $GLOBALS['product']->get_id() ) {
		return native_product( $kind );
	}
	if ( in_array( $kind, array( 'related', 'upsells' ), true ) ) {
		$ids  = 'related' === $kind ? wc_get_related_products( $id, 6 ) : array_slice( $item->get_upsell_ids(), 0, 6 );
		$html = '';
		foreach ( $ids as $other ) {
			$product = wc_get_product( $other );
			if ( $product && $product->is_visible() && 'publish' === get_post_status( $other ) && '' === get_post_field( 'post_password', $other ) ) {
				$html .= '<li><a href="' . esc_url( get_permalink( $other ) ) . '">' . esc_html( $product->get_name() ) . '</a> ' . wp_kses_post( $product->get_price_html() ) . '</li>';
			}
		}
		return $html ? '<ul>' . $html . '</ul>' : '';
	}
	if ( 'attributes' === $kind ) {
		$html = '';
		foreach ( $item->get_attributes() as $attribute ) {
			if ( $attribute instanceof \WC_Product_Attribute && $attribute->get_visible() ) {
				$html .= '<dt>' . esc_html( wc_attribute_label( $attribute->get_name() ) ) . '</dt><dd>' . esc_html( $item->get_attribute( $attribute->get_name() ) ) . '</dd>';
			}
		}
		return $html ? '<dl>' . $html . '</dl>' : '';
	}
	return match ( $kind ) {
		'productexcerpt'=>wp_kses_post( $item->get_short_description() ),
		'price'=>wp_kses_post( $item->get_price_html() ),
		'stock'=>wp_kses_post( wc_get_stock_html( $item ) ),
		'productimage'=>wp_kses_post( $item->get_image() ),
		'rating'=>wp_kses_post( wc_get_rating_html( $item->get_average_rating(), $item->get_rating_count() ) ),
		'sku'=>esc_html( $item->get_sku() ),
		'buy'=>'<a class="db-link" href="' . esc_url( $item->add_to_cart_url() ) . '">' . esc_html( $item->add_to_cart_text() ) . '</a>',
		default=>'',
	};
}

/**
 * Build a bounded public results list without advancing the main loop.
 */
function results(): string {
	global $wp_query;
	$html = '<ul>';
	foreach ( array_slice( (array) $wp_query->posts, 0, 50 ) as $post ) {
		if ( $post instanceof \WP_Post && is_post_publicly_viewable( $post ) && '' === $post->post_password ) {
			$html .= '<li><a href="' . esc_url( get_permalink( $post ) ) . '">' . esc_html( get_the_title( $post ) ) . '</a></li>';
		}
	}
	return $html . '</ul>' . wp_kses_post( get_the_posts_pagination() );
}

/**
 * Modal, optionally opened after delay or scroll threshold.
 *
 * @param array $row Options and content.
 */
function modal_markup( array $row ): string {
	$id   = wp_unique_id( 'db-dialog-' );
	$opts = $row['opts'] ?? array();
	interactions();
	return '<button type="button" class="db-link" data-dusk-open="' . esc_attr( $id ) . '">' . esc_html( $row['text'] ) . '</button><dialog class="db-modal" id="' . esc_attr( $id ) . '" data-trigger="' . esc_attr( $opts['trigger'] ?? 'click' ) . '" data-once="' . esc_attr( ! empty( $opts['once'] ) ? $row['id'] : '' ) . '" aria-label="' . esc_attr( $row['text'] ) . '"><form method="dialog"><button autofocus>' . esc_html__( 'Close', 'dusk-builder' ) . '</button></form><h2>' . esc_html( $row['text'] ) . '</h2><p>' . nl2br( esc_html( $row['extra'] ) ) . '</p></dialog>';
}


/**
 * Discover local field names for this object only. No callbacks from documents.
 *
 * @param int $page Target post ID.
 */
function field_keys( int $page ): array {
	try {
		$keys = apply_filters( 'dusk_builder_public_fields', array(), $page );
		$keys = is_array( $keys ) ? $keys : array();
		$port = apply_filters( 'dusk_builder_fields_manifest', null, $page, 1 );
		if ( is_array( $port ) && 1 === ( $port['api'] ?? null ) && true === ( $port['enabled'] ?? null ) && is_array( $port['public_meta'] ?? null ) ) {
			$keys = array_merge( $keys, $port['public_meta'] );
		}
		$valid = array();
		foreach ( $keys as $key ) {
			if ( is_string( $key ) && preg_match( '/^[a-z][a-z0-9_]{0,62}$/D', $key ) && ! is_protected_meta( $key, 'post' ) ) {
				$valid[ $key ] = true;
			}
		}
		return array_keys( $valid );
	} catch ( \Throwable $error ) {
		return array();
	}
}

/**
 * Let WooCommerce render its own variable, grouped or simple purchase form.
 *
 * @param string $kind Validated widget name.
 */
function native_product( string $kind ): string {
	static $active = false;
	if ( $active ) {
		return '';
	}
	$active = true;
	ob_start();
	try {
		if ( 'producttabs' === $kind ) {
			// Block themes can omit this dependency when a standalone product route replaces the block template.
			wp_enqueue_script( 'wc-single-product' );
			woocommerce_output_product_data_tabs();
		} else {
			woocommerce_template_single_add_to_cart();
		}
			return (string) ob_get_contents();
	} finally {
		ob_end_clean();
		$active = false;
	}
}
