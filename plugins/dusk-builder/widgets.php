<?php
/**
 * Local interactive content and native WooCommerce page boundaries.
 *
 * @package DuskBuilder
 */

namespace DuskBuilder;

defined( 'ABSPATH' ) || exit;

const NATIVE_SLOTS = array( 'cart', 'checkout', 'myaccount' );

/** Load once, on demand. */
function interactions(): void {
	wp_enqueue_script( 'dusk-builder-interactions', plugins_url( 'interactions.js', __FILE__ ), array(), VERSION, true );
}

/**
 * Test a rule only against previously active inputs.
 *
 * @param array $rule Validated predicate.
 * @param array $answers Earlier responses.
 */
function condition_met( array $rule, array $answers ): bool {
	if ( ! isset( $answers[ $rule['source'] ] ) ) {
		return false;
	}
	$value = trim( $answers[ $rule['source'] ] );
	return match ( $rule['op'] ) {
		'filled'=>'' !== $value, 'empty'=>'' === $value, 'equals'=>trim( $rule['value'] ) === $value, 'differs'=>trim( $rule['value'] ) !== $value, default=>false,
	};
}

/**
 * Reject store layouts without a single matching, always visible native slot.
 *
 * @param array $layout Validated layout.
 * @param int   $page Target page ID.
 */
function compatible_store_page( array $layout, int $page ): bool {
	$slot = '';
	if ( function_exists( 'wc_get_page_id' ) ) {
		foreach ( NATIVE_SLOTS as $type ) {
			if ( wc_get_page_id( $type ) === $page ) {
				$slot = $type;
				break;
			}
		}
	}
	$requested = array_intersect( array_column( $layout['rows'], 'type' ), NATIVE_SLOTS );
	if ( ! $slot ) {
		return ! $requested;
	}
	if ( array( $slot ) !== array_values( $requested ) ) {
		return false;
	}
	foreach ( $layout['rows'] as $row ) {
		if ( $row['type'] === $slot ) {
			return 0 === $row['depth'] && 'all' === $row['show'];
		}
	}
	return false;
}

/**
 * Wrap native content only on the WooCommerce page configured for this slot.
 * Preserve the original page if the layout would hide or duplicate checkout.
 *
 * @param array  $layout Validated layout.
 * @param int    $page Main page ID.
 * @param string $original Already filtered WordPress content.
 */
function apply_page( array $layout, int $page, string $original ): string {
	if ( ! compatible_store_page( $layout, $page ) ) {
		return $original;
	}
	if ( ! array_intersect( array_column( $layout['rows'], 'type' ), NATIVE_SLOTS ) ) {
		return render_layout( $layout, $page );
	}
	if ( '' === trim( $original ) ) {
		return $original;
	}
	return render_layout( $layout, $page, $original );
}

/**
 * Paired titles and descriptions, with progressive enhancement.
 *
 * @param array $row Layout element.
 */
function collection_markup( array $row ): string {
	$kind    = $row['type'];
	$label   = esc_html( $row['text'] );
	$buttons = '';
	$items   = '';
	$id      = wp_unique_id( 'db-set-' );
	$entries = array_slice( explode( "\n", $row['extra'] ), 0, 20 );
	foreach ( $entries as $i => $entry ) {
		list($name, $detail) = array_pad( explode( '|', $entry, 2 ), 2, '' );
		$title               = esc_html( $name );
		$body                = esc_html( $detail );
		if ( 'carousel' === $kind ) {
			$image = leaf(
				array(
					'type'  => 'image',
					'text'  => $detail,
					'extra' => $name,
				),
				0
			);
			if ( ! $image ) {
				continue;
			}
			$items .= '<figure>' . $image . '<figcaption>' . $body . '</figcaption></figure>';
			continue;
		}
		if ( 'pricing' === $kind ) {
			$items .= '<div><strong>' . $title . '</strong> <span>' . $body . '</span></div>';
			continue;
		}
		$key      = esc_attr( $id . $i );
		$buttons .= '<button type="button" id="' . $key . '-control" aria-controls="' . $key . '">' . $title . '</button>';
		$items   .= '<section id="' . $key . '"><h4>' . $title . '</h4><p>' . nl2br( $body ) . '</p></section>';
	}
	if ( 'pricing' === $kind ) {
		return '<h3>' . $label . '</h3><div class="db-prices">' . $items . '</div>';
	}
	if ( '' === $items ) {
		return '';
	}
	interactions();
	$controls = 'tabs' === $kind ? '<div hidden data-db-tabs aria-label="' . esc_attr( $row['text'] ) . '">' . $buttons . '</div>' : '<div hidden data-db-slides><button type="button">' . esc_html__( 'Previous slide', 'dusk-builder' ) . '</button><output aria-live="polite"></output><button type="button">' . esc_html__( 'Next slide', 'dusk-builder' ) . '</button></div>';
	return '<h3>' . $label . '</h3>' . $controls . '<div class="db-panels">' . $items . '</div>';
}

/**
 * Simple widgets with constrained numeric or textual input.
 *
 * @param array $row Validated element.
 */
function extra_widget( array $row ): string {
	$label = esc_html( $row['text'] );
	$extra = $row['extra'];
	switch ( $row['type'] ) {
		case 'spacer':
			return '<div aria-hidden="true" style="height:' . min( 500, absint( $extra ) ) . 'px"></div>';
		case 'stars':
			$score = min( 5, absint( $extra ) );
			return '<span>' . $label . ' <span aria-hidden="true">' . str_repeat( '★', $score ) . str_repeat( '☆', 5 - $score ) . '</span><span class="screen-reader-text">' . $score . '/5</span></span>';
		case 'counter':
			interactions();
			return '<strong data-db-count>' . min( 999999999, absint( $extra ) ) . '</strong> ' . $label;
		case 'countdown':
			$date = \DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $extra, wp_timezone() );
			if ( ! $date || $date->format( 'Y-m-d H:i' ) !== $extra ) {
				return $label;
			}
			interactions();
			return $label . ' <time datetime="' . esc_attr( $date->format( DATE_ATOM ) ) . '" data-db-until="' . $date->getTimestamp() . '">' . esc_html( wp_date( 'Y-m-d H:i', $date->getTimestamp() ) ) . '</time>';
		case 'logo':
			return get_custom_logo();
		case 'archiveheading':
			return '<h2>' . esc_html( wp_strip_all_tags( get_the_archive_title() ) ) . '</h2>';
		case 'archivetext':
			return wp_kses_post( get_the_archive_description() );
		case 'postnav':
			return is_singular( 'post' ) ? get_the_post_navigation() : '';
		case 'sitemap':
			return '<ul>' . wp_list_pages(
				array(
					'echo'        => false,
					'title_li'    => '',
					'number'      => 50,
					'post_status' => 'publish',
				)
			) . '</ul>';
		case 'anchor':
			return '<span id="db-anchor-' . esc_attr( sanitize_title( $extra ) ) . '"></span>';
		case 'iconbox':
			return '<div class="db-symbol" aria-hidden="true">' . esc_html( wp_html_excerpt( $extra, 4 ) ) . '</div><strong>' . $label . '</strong>';
		default:
			return '';
	}
}
/**
 * Return validated destinations for navigation and contact controls.
 *
 * @param string $raw User-authored line list.
 * @param bool   $contact Permit phone numbers and plain mail addresses.
 */
function destinations( string $raw, bool $contact ): ?array {
	$links = array();
	foreach ( explode( "\n", $raw ) as $line ) {
		if ( '' === trim( $line ) ) {
			continue;}
		list($label, $url) = array_map( 'trim', array_pad( explode( '|', $line, 2 ), 2, '' ) );
		if ( count( $links ) >= 12 || '' === $label || strlen( $label ) > 160 || strlen( $url ) > 1024 || preg_match( '/[\x00-\x20\\\\]/', $url ) ) {
			return null;
		}
		$allowed = preg_match( '~^/(?!/)|^#[a-zA-Z0-9_-]+$~D', $url ) || ( str_starts_with( $url, 'https://' ) && filter_var( $url, FILTER_VALIDATE_URL ) && ! preg_match( '~^https://[^/?#]*@~', $url ) );
		if ( $contact ) {
			$allowed = $allowed || preg_match( '/^tel:\+?[0-9-]{3,30}$/D', $url ) || ( str_starts_with( $url, 'mailto:' ) && ! str_contains( $url, '%' ) && is_email( substr( $url, 7 ) ) );
		}
		if ( ! $allowed ) {
			return null;
		}
		$links[] = array( $label, $url );
	}
	return $links;
}

/**
 * Navigation menus and link lists share the URL policy, with contact-only protocols.
 *
 * @param array $row Layout element.
 */
function link_group( array $row ): string {
	$kind  = $row['type'];
	$links = destinations( $row['extra'], 'contactlinks' === $kind );
	if ( ! $links ) {
		return '';
	}
	$label = esc_html( $row['text'] );
	$html  = '<nav class="db-destinations" aria-label="' . esc_attr( $row['text'] ) . '">';
	foreach ( $links as $link ) {
		$html .= '<a class="db-link" href="' . esc_url( $link[1], array( 'https', 'mailto', 'tel' ) ) . '">' . esc_html( $link[0] ) . '</a>';
	}
	$html .= '</nav>';
	if ( 'drawer' === $kind ) {
		interactions();
		$id = esc_attr( wp_unique_id( 'db-drawer-' ) );
		return '<button type="button" class="db-link" aria-haspopup="dialog" aria-controls="' . $id . '" data-dusk-open="' . $id . '">' . $label . '</button><dialog class="db-drawer-panel" id="' . $id . '" aria-label="' . esc_attr( $row['text'] ) . '"><form method="dialog"><button autofocus>' . esc_html__( 'Close', 'dusk-builder' ) . '</button></form><h2>' . $label . '</h2>' . $html . '</dialog>';
	}
	return '<strong>' . $label . '</strong>' . $html;
}

/**
 * Generate local fragment targets only for layouts with a contents navigation.
 *
 * @param array $rows Validated ordered elements.
 */
function heading_links( array $rows ): array {
	$items = array();
	if ( ! in_array( 'contents', array_column( $rows, 'type' ), true ) ) {
		return $items;
	}
	foreach ( $rows as $entry ) {
		if ( 'heading' === $entry['type'] && '' !== trim( $entry['text'] ) ) {
			$items[ $entry['id'] ] = array( wp_unique_id( 'db-heading-' ), $entry['text'] );
		}
	}
	return $items;
}
