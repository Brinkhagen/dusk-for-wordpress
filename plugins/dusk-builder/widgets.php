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

/**
 * Parse a bounded set of menu groups using the shared destination policy.
 *
 * @param string $raw Group, title and target per line.
 */
function menu_groups( string $raw ): ?array {
	$groups = array();
	$count  = 0;
	foreach ( explode( "\n", $raw ) as $line ) {
		if ( '' === trim( $line ) ) {
			continue;
		}
		list($group, $entry) = array_pad( explode( '|', $line, 2 ), 2, '' );
		$group               = trim( $group );
		$link                = destinations( $entry, false );
		if ( ! $link || '' === $group || strlen( $group ) > 160 || ++$count > 12 ) {
			return null;
		}
		$groups[ $group ][] = $link[0];
	}
	return $groups;
}

/**
 * Compile local Lottie solid layers to an inert drawing list.
 * Discard names and metadata. No expression engine or asset loader.
 *
 * @param string $raw Inline animation.
 */
function solid_animation( string $raw ): ?array {
	$doc = json_decode( $raw, true, 16 );
	if ( ! is_array( $doc ) || ! empty( $doc['assets'] ) || ! empty( $doc['ddd'] ) || ! is_array( $doc['layers'] ?? null ) || ! array_is_list( $doc['layers'] ) || ! $doc['layers'] || count( $doc['layers'] ) > 16 ) {
		return null;
	}
	foreach ( array( 'w', 'h', 'fr', 'ip', 'op' ) as $key ) {
		if ( ! is_numeric( $doc[ $key ] ?? null ) || is_string( $doc[ $key ] ) || abs( $doc[ $key ] ) > 10000 ) {
			return null;
		}
	}
	if ( min( $doc['w'], $doc['h'], $doc['fr'] ) < 1 || max( $doc['w'], $doc['h'] ) > 1024 || $doc['fr'] > 60 || $doc['op'] <= $doc['ip'] || $doc['op'] - $doc['ip'] > 30 * $doc['fr'] ) {
		return null;
	}
	$out = array_intersect_key( $doc, array_flip( array( 'w', 'h', 'fr', 'ip', 'op' ) ) );
	$out['layers'] = array();
	foreach ( array_reverse( $doc['layers'] ) as $layer ) {
		if ( 1 !== ( $layer['ty'] ?? null ) || ! is_array( $layer['ks'] ?? null ) || ! is_string( $layer['sc'] ?? null ) || ! preg_match( '/^#[0-9a-f]{6}$/iD', $layer['sc'] ) || array_intersect( array_keys( $layer ), array( 'parent', 'masksProperties', 'ef', 'tt' ) ) || ! empty( $layer['ddd'] ) || ! empty( $layer['hd'] ) ) {
			return null;
		}
		foreach ( array( 'sw', 'sh', 'ip', 'op' ) as $key ) {
			if ( ! is_numeric( $layer[ $key ] ?? null ) || is_string( $layer[ $key ] ) || abs( $layer[ $key ] ) > 10000 ) {
				return null;
			}
		}
		if ( min( $layer['sw'], $layer['sh'] ) <= 0 || $layer['op'] <= $layer['ip'] ) {
			return null;
		}
		$item = array_intersect_key( $layer, array_flip( array( 'sc', 'sw', 'sh', 'ip', 'op' ) ) );
		foreach ( array( 'p' => array( 0, 0 ), 'a' => array( 0, 0 ), 's' => array( 100, 100 ), 'r' => array( 0 ), 'o' => array( 100 ) ) as $property => $default ) {
			$track = $layer['ks'][ $property ] ?? array( 'k' => $default );
			if ( ! is_array( $track ) || isset( $track['x'] ) || ! isset( $track['k'] ) || ! in_array( $track['a'] ?? 0, array( 0, 1 ), true ) ) {
				return null;
			}
			$frames = empty( $track['a'] ) ? array( array( 't' => 0, 's' => (array) $track['k'] ) ) : $track['k'];
			if ( ! is_array( $frames ) || ! array_is_list( $frames ) || ! $frames || count( $frames ) > 60 ) {
				return null;
			}
			$last = -10001;
			foreach ( $frames as $frame ) {
				$t = $frame['t'] ?? null;
				$v = $frame['s'] ?? null;
				if ( ! is_numeric( $t ) || is_string( $t ) || abs( $t ) > 10000 || $t <= $last || ! is_array( $v ) || ! array_is_list( $v ) || count( $v ) < count( $default ) || count( $v ) > 3 ) {
					return null;
				}
				foreach ( $v as $number ) {
					if ( ! is_numeric( $number ) || is_string( $number ) || abs( $number ) > 10000 ) {
						return null;
					}
				}
				$item[ $property ][] = array( $t, $v, ! empty( $frame['h'] ) );
				$last = $t;
			}
		}
		$out['layers'][] = $item;
	}
	return $out;
}

/**
 * Empty configuration is allowed during insertion.
 *
 * @param array $row Layout element.
 */
function extension_valid( array $row ): bool {
	$raw = $row['extra'];
	if ( '' === $raw ) {
		return true;
	}
	switch ( $row['type'] ) {
		case 'sidebar':
		case 'shortcode':
			return (bool) preg_match( '/^[a-z][a-z0-9_-]{0,63}$/D', $raw );
		case 'megamenu':
			return null !== menu_groups( $raw );
		case 'paylink':
			return (bool) preg_match( '~^https://(?:buy\.stripe\.com/[a-zA-Z0-9_-]+|www\.paypal\.com/ncp/payment/[A-Z0-9]+)$~D', $raw );
		case 'categoryimage':
			return (bool) preg_match( '/^[1-9][0-9]{0,17}$/D', $raw );
		case 'lottie':
			return null !== solid_animation( $raw );
		case 'googlemap':
			return strlen( $raw ) <= 4096 && (bool) preg_match( '~^https://www\.google\.com/maps/embed\?pb=![a-zA-Z0-9!.,%+_:-]+$~D', $raw );
		case 'fbpage':
			return (bool) preg_match( '~^https://www\.facebook\.com/[a-zA-Z0-9.]{1,100}/?$~D', $raw ) && ! preg_match( '~/(?:\.|\.\.)/?$~D', $raw );
		case 'fbpost':
		case 'fbvideo':
			$segment = 'fbpost' === $row['type'] ? 'posts' : 'videos';
			return (bool) preg_match( '~^https://www\.facebook\.com/[a-zA-Z0-9][a-zA-Z0-9.]{0,99}/' . $segment . '/[a-zA-Z0-9]{1,160}/?$~D', $raw );
		case 'fbshare':
			return false;
		case 'maplink':
			return strlen( $raw ) <= 512;
		case 'playlist':
			$lines = explode( "\n", trim( $raw ) );
			if ( count( $lines ) > 20 ) {
				return false;
			}
			foreach ( $lines as $line ) {
				if ( ! preg_match( '/^[1-9][0-9]{0,17}(?: *\|[^\r\n]*)?$/D', trim( $line ) ) ) {
					return false;
				}
			}
			return true;
		default:
			return true;
	}
}

/**
 * Local disclosures, media, post projections and explicit outbound links.
 *
 * @param array $row Layout element.
 * @param int   $page Current post.
 */
function extension_markup( array $row, int $page ): string {
	$raw   = $row['extra'];
	$title = esc_html( $row['text'] );
	if ( ! extension_valid( $row ) ) {
		return '';
	}
	switch ( $row['type'] ) {
		case 'portfolio':
			return listing( 'portfolio', $raw, $row['opts'] ?? array() );
		case 'readmore':
			if ( preg_match( '/^post:([1-9][0-9]{0,17})$/D', $raw, $target ) ) {
				$page = (int) $target[1];
				if ( ! in_array( get_post_type( $page ), array( 'post', 'page' ), true ) || 'publish' !== get_post_status( $page ) || '' !== get_post_field( 'post_password', $page ) ) {
					return '';
				}
				return '<a class="db-link" href="' . esc_url( get_permalink( $page ) ) . '">' . $title . '</a>';
			}
			if ( '' !== trim( $raw ) ) {
				return '<details><summary>' . $title . '</summary><p>' . nl2br( esc_html( $raw ) ) . '</p></details>';
			}
			if ( ! $page || ! is_post_publicly_viewable( $page ) || get_post_field( 'post_password', $page ) ) {
				return '';
			}
			return '<a class="db-link" href="' . esc_url( get_permalink( $page ) . '#more-' . $page ) . '">' . $title . '</a>';
		case 'fbshare':
			if ( ! is_post_publicly_viewable( $page ) || '' !== get_post_field( 'post_password', $page ) ) {
				return '';
			}
			return '<a class="db-link" rel="noreferrer" href="' . esc_url( 'https://www.facebook.com/sharer/sharer.php?u=' . rawurlencode( get_permalink( $page ) ) ) . '">' . ( $title ?: esc_html__( 'Share on Facebook', 'dusk-builder' ) ) . '</a>';
		case 'sharelinks':
			if ( ! $page || ! is_post_publicly_viewable( $page ) || get_post_field( 'post_password', $page ) ) {
				return '';
			}
			$url = rawurlencode( get_permalink( $page ) );
			return '<nav class="db-destinations" aria-label="' . esc_attr( $row['text'] ) . '"><a class="db-link" rel="noreferrer" href="' . esc_url( 'https://www.linkedin.com/sharing/share-offsite/?url=' . $url ) . '">LinkedIn</a><a class="db-link" rel="noreferrer" href="' . esc_url( 'https://www.facebook.com/sharer/sharer.php?u=' . $url ) . '">Facebook</a><a class="db-link" href="mailto:?body=' . esc_attr( $url ) . '">' . esc_html__( 'Email', 'dusk-builder' ) . '</a><a class="db-link" rel="noopener noreferrer" href="https://wa.me/?text=' . esc_attr( $url ) . '">WhatsApp</a></nav>';
	}
	if ( '' === trim( $raw ) ) {
		return '';
	}
	switch ( $row['type'] ) {
		case 'lottie':
			$animation = solid_animation( $raw );
			if ( ! $animation ) {
				return '';
			}
			interactions();
			return '<div data-db-solid="' . esc_attr( wp_json_encode( $animation ) ) . '"><canvas role="img" aria-label="' . ( $title ?: esc_attr__( 'Animation', 'dusk-builder' ) ) . '" style="max-width:100%;height:auto" width="' . (int) $animation['w'] . '" height="' . (int) $animation['h'] . '"></canvas><button hidden type="button" class="db-link" data-play="' . esc_attr( __( 'Play animation', 'dusk-builder' ) ) . '" data-pause="' . esc_attr( __( 'Pause animation', 'dusk-builder' ) ) . '"></button></div>';
		case 'googlemap':
		case 'fbpage':
		case 'fbpost':
		case 'fbvideo':
			$map = 'googlemap' === $row['type'];
			$url = $raw;
			if ( ! $map ) {
				$path = array( 'fbpage' => 'page', 'fbpost' => 'post', 'fbvideo' => 'video' );
				$url  = 'https://www.facebook.com/plugins/' . $path[ $row['type'] ] . '.php?href=' . rawurlencode( $raw );
			}
			$load = $map ? __( 'Load Google Maps', 'dusk-builder' ) : __( 'Load Facebook content', 'dusk-builder' );
			interactions();
			return '<div><button type="button" class="db-link" data-db-embed="' . esc_url( $url ) . '" aria-expanded="false"><span>' . esc_html( $load ) . '</span><span hidden>' . esc_html__( 'Close external content', 'dusk-builder' ) . '</span></button><p>' . $title . '</p></div>';
		case 'paylink':
		case 'maplink':
			$url = 'maplink' === $row['type'] ? 'https://www.openstreetmap.org/search?query=' . rawurlencode( trim( $raw ) ) : $raw;
			return '<a class="db-link" rel="noreferrer" href="' . esc_url( $url ) . '">' . $title . '</a>';
		case 'categoryimage':
			if ( ! taxonomy_exists( 'product_cat' ) || ! term_exists( (int) $raw, 'product_cat' ) ) {
				return '';
			}
			$media = get_term_meta( (int) $raw, 'thumbnail_id', true );
			if ( ! is_numeric( $media ) ) {
				return '';
			}
			return leaf(
				array(
					'type'  => 'image',
					'text'  => $row['text'],
					'extra' => (string) $media,
				),
				$page
			);
		case 'megamenu':
			$html = '<nav aria-label="' . esc_attr( $row['text'] ) . '"><details><summary>' . $title . '</summary><div class="db-gallery">';
			foreach ( menu_groups( $raw ) as $name => $links ) {
				$html .= '<section><h3>' . esc_html( (string) $name ) . '</h3><ul>';
				foreach ( $links as $link ) {
					$html .= '<li><a href="' . esc_url( $link[1] ) . '">' . esc_html( $link[0] ) . '</a></li>';
				}
				$html .= '</ul></section>';
			}
			return $html . '</div></details></nav>';
		case 'playlist':
			$buttons = '';
			$items   = '';
			foreach ( explode( "\n", trim( $raw ) ) as $line ) {
				list($id, $caption) = array_map( 'trim', array_pad( explode( '|', $line, 2 ), 2, '' ) );
				$video              = leaf(
					array(
						'type'  => 'video',
						'text'  => $caption,
						'extra' => $id,
					),
					$page
				);
				if ( ! $video ) {
					continue;
				}
				$key      = esc_attr( wp_unique_id( 'db-video-' ) );
				$name     = esc_html( '' === $caption ? get_the_title( (int) $id ) : $caption );
				$name     = '' === $name ? esc_html( $id ) : $name;
				$buttons .= '<button type="button" id="' . $key . '-control" aria-controls="' . $key . '">' . $name . '</button>';
				$items   .= '<figure id="' . $key . '">' . str_replace( 'preload="metadata"', 'preload="none"', $video ) . '<figcaption>' . $name . '</figcaption></figure>';
			}
			if ( '' === $items ) {
				return '';
			}
			interactions();
			return '<h3>' . $title . '</h3><div hidden data-db-tabs data-db-playlist aria-label="' . esc_attr( $row['text'] ) . '">' . $buttons . '</div><div class="db-panels">' . $items . '</div>';
	}
	return '';
}

/**
 * Site-owned aliases. Never send shortcode parameters to the editor.
 *
 * @param string $kind Native source type.
 * @param int    $page Source page.
 */
function public_sources( string $kind, int $page ): array {
	try {
		$sources = apply_filters( 'dusk_builder_public_sources', array(), $kind, $page );
	} catch ( \Throwable $exception ) {
		return array();
	}
	$result = array();
	if ( ! is_array( $sources ) ) {
		return $result;
	}
	foreach ( array_slice( $sources, 0, 100, true ) as $alias => $source ) {
		if ( ! is_string( $alias ) || ! preg_match( '/^[a-z][a-z0-9_-]{0,63}$/D', $alias ) || ! is_string( $source ) || strlen( $source ) > 2048 ) {
			continue;
		}
		if ( 'sidebar' === $kind && is_registered_sidebar( $source ) && is_active_sidebar( $source ) ) {
			$result[ $alias ] = $source;
		}
		if ( 'shortcode' === $kind && preg_match( '/^\[([a-zA-Z][a-zA-Z0-9_-]*)(?:\s+[^\[\]]*)?\]$/D', $source, $matches ) && shortcode_exists( $matches[1] ) ) {
			$result[ $alias ] = $source;
		}
	}
	return $result;
}

/**
 * Resolve aliases at render time so removal takes effect immediately.
 *
 * @param string $kind Native source type.
 * @param string $alias Public key.
 * @param int    $page Source page.
 */
function native_source( string $kind, string $alias, int $page ): string {
	static $busy = false;
	if ( $busy || '' === $alias || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return '';
	}
	$busy  = true;
	$level = ob_get_level();
	try {
		$source = public_sources( $kind, $page )[ $alias ] ?? '';
		if ( '' === $source ) {
			return '';
		}
		ob_start();
		if ( 'sidebar' === $kind ) {
			dynamic_sidebar( $source );
			return (string) ob_get_clean();
		}
		$result = do_shortcode( $source );
		return (string) ob_get_clean() . $result;
	} catch ( \Throwable $exception ) {
		return '';
	} finally {
		while ( ob_get_level() > $level ) {
			if ( ! ob_end_clean() ) {
				break;
			}
		}
		$busy = false;
	}
}
