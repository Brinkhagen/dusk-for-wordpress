<?php
/**
 * Optional element properties and data projections.
 *
 * @package DuskBuilder
 */

namespace DuskBuilder;

defined( 'ABSPATH' ) || exit;

/**
 * Reject undefined settings and malformed field definitions.
 *
 * @param mixed $opts Element options.
 */
function options_valid( $opts ): bool {
	if ( ! is_array( $opts ) ) {
		return false;
	}
	foreach ( $opts as $key => $v ) {
		$ok = match ( $key ) {
			'tabletSpace', 'phoneSpace'=>is_int( $v ) && $v >= 0 && $v <= 128,
			'motion'=>in_array( $v, array( 'none', 'rise', 'fade', 'lift' ), true ),
			'trigger'=>in_array( $v, array( 'click', 'delay', 'scroll' ), true ),
			'once', 'global'=>is_bool( $v ),
			'fields'=>fields_valid( $v ),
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
	foreach ( $fields as $field ) {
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
	$attr = ' name="answer_' . $index . '"' . ( $field['required'] ? ' required' : '' );
	$kind = $field['kind'];
	$html = '<label>' . esc_html( $field['label'] ) . ( $field['required'] ? ' *' : '' );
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
 * Mirror required, select and input constraints on the server.
 *
 * @param array  $field Descriptor.
 * @param string $value Answer.
 */
function answer_valid( array $field, string $value ): bool {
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
	return match ( $kind ) {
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
	wp_enqueue_script( 'dusk-builder-interactions', plugins_url( 'interactions.js', __FILE__ ), array(), VERSION, true );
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
