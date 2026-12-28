<?php
/**
 * Version one layout grammar and server renderer.
 *
 * @package DuskBuilder
 */

namespace DuskBuilder;

defined( 'ABSPATH' ) || exit;

/**
 * Constrained declarations only. No selectors, URLs, functions or positioning.
 *
 * @param mixed $css Optional inline declarations.
 */
function styles_allowed( $css ): bool {
	if ( ! is_string( $css ) || strlen( $css ) > 256 ) {
		return false;
	}
	foreach ( explode( ';', $css ) as $part ) {
		$part = trim( $part );
		if ( '' !== $part && ! preg_match( '/^(?:(?:background-color|color) *: *#[a-fA-F0-9]{6}|border-radius *: *[0-9]{1,2}px|font-weight *: *[1-9]00|letter-spacing *: *[0-9]px)$/D', $part ) ) {
			return false;
		}
	}
	return ! str_contains( $css, chr( 0 ) );
}

/**
 * A closed, flat preorder stream. Only groups may introduce a new level.
 *
 * @param mixed $doc Layout document.
 */
function valid( $doc ): bool {
	if ( ! is_array( $doc ) || 3 !== count( $doc ) || 1 !== ( $doc['version'] ?? null ) || ! is_string( $doc['accent'] ?? null ) || ! preg_match( '/^#[a-f0-9]{6}$/iD', $doc['accent'] ) || ! is_array( $doc['rows'] ?? null ) || ! array_is_list( $doc['rows'] ) || count( $doc['rows'] ) > 3000 ) {
		return false;
	}
	$limit = 0;
	$seen  = array();
	$cost  = 0;
	foreach ( $doc['rows'] as $row ) {
		if ( ! is_array( $row ) || ( 12 + (int) array_key_exists( 'css', $row ) + (int) array_key_exists( 'opts', $row ) ) !== count( $row ) ) {
			return false;
		}
		if ( array_key_exists( 'opts', $row ) && ! options_valid( $row['opts'] ) ) {
			return false;
		}
		if ( array_key_exists( 'css', $row ) && ! styles_allowed( $row['css'] ) ) {
			return false;
		}
		foreach ( array( 'id', 'type', 'text', 'extra', 'align', 'tone', 'show' ) as $key ) {
			if ( ! is_string( $row[ $key ] ?? null ) || strlen( $row[ $key ] ) > 8192 ) {
				return false;
			}
		}
		foreach ( array( 'depth', 'size', 'tablet', 'phone', 'space' ) as $key ) {
			if ( ! is_int( $row[ $key ] ?? null ) || $row[ $key ] < 0 || $row[ $key ] > 128 ) {
				return false;
			}
		}
		if ( ! preg_match( '/^[a-zA-Z0-9_-]{1,48}$/D', $row['id'] ) || isset( $seen[ $row['id'] ] ) || $row['depth'] > min( 8, $limit ) || min( $row['size'], $row['tablet'], $row['phone'] ) < 10 ) {
			return false;
		}
		$seen[ $row['id'] ] = true;
		$cost              += match ( $row['type'] ) {
			'component'=>50, 'posts', 'products', 'nav', 'search', 'contact', 'modal', 'results', 'gallery', 'body', 'price', 'stock', 'productimage', 'rating', 'sku', 'buy', 'featured', 'author', 'categories', 'tags', 'breadcrumb', 'excerpt' => 10,
			'image', 'video', 'audio' => 1,
			default => 0,
		};
		if ( $cost > 200 ) {
			return false;
		}
		if ( ! in_array( $row['type'], array( 'stack', 'grid', 'heading', 'text', 'quote', 'button', 'image', 'list', 'details', 'popup', 'rule', 'title', 'site', 'posts', 'products', 'search', 'video', 'audio', 'progress', 'code', 'date', 'nav', 'contact', 'field', 'rich', 'author', 'excerpt', 'featured', 'body', 'results', 'modal', 'price', 'stock', 'productimage', 'rating', 'sku', 'buy', 'cartlink', 'accordion', 'testimonial', 'notice', 'table', 'breadcrumb', 'tags', 'categories', 'gallery', 'component' ), true ) || ! in_array( $row['align'], array( 'start', 'center', 'end' ), true ) || ! in_array( $row['tone'], array( 'plain', 'ink', 'tint', 'accent', 'aurora' ), true ) || ! in_array( $row['show'], array( 'all', 'wide', 'small' ), true ) ) {
			return false;
		}
		if ( 'contact' === $row['type'] && ( count( questions( $row ) ) > 6 || strlen( $row['extra'] ) > 512 ) ) {
			return false;
		}
		if ( 'field' === $row['type'] && ! preg_match( '/^[a-z][a-z0-9_]{0,62}$/D', $row['extra'] ) ) {
			return false;
		}
		if ( 'button' === $row['type'] && ! preg_match( '~^(?:https://[^\s\\\\]+|/(?![/\\\\])[^\s\\\\]*|#[\w-]+)$~iD', $row['extra'] ) ) {
			return false;
		}
		$limit = $row['depth'] + ( in_array( $row['type'], array( 'stack', 'grid' ), true ) ? 1 : 0 );
	}
	return true;
}

/**
 * Bounded, public-only data sources.
 *
 * @param string $type Source type.
 * @param string $filter Category slug.
 */
function listing( string $type, string $filter ): string {
	$query = array(
		'post_status'         => 'publish',
		'has_password'        => false,
		'posts_per_page'      => 6,
		'ignore_sticky_posts' => true,
		'no_found_rows'       => true,
	);
	if ( 'products' === $type ) {
		if ( ! function_exists( 'wc_get_products' ) ) {
			return '';
		}
		$items = wc_get_products(
			array(
				'limit'      => 6,
				'status'     => 'publish',
				'visibility' => 'visible',
				'category'   => $filter ? array( sanitize_title( $filter ) ) : array(),
			)
		);
	} else {
		$query['post_type'] = 'nav' === $type ? 'page' : 'post';
		if ( 'posts' === $type && $filter ) {
			$query['category_name'] = sanitize_title( $filter );
		}
		$items = get_posts( $query );
	}
	$html = '<ul>';
	foreach ( $items as $item ) {
		$id = 'products' === $type ? $item->get_id() : $item->ID;
		if ( ! is_post_publicly_viewable( $id ) || get_post_field( 'post_password', $id ) ) {
			continue;
		}
		$html .= '<li><a href="' . esc_url( get_permalink( $id ) ) . '">' . esc_html( get_the_title( $id ) ) . '</a></li>';
	}
	return $html . '</ul>';
}

/**
 * Render a leaf. Never process shortcodes or user HTML.
 *
 * @param array $row Validated element.
 * @param int   $page Page ID.
 */
function leaf( array $row, int $page ): string {
	$label = esc_html( $row['text'] );
	$extra = esc_html( $row['extra'] );
	switch ( $row['type'] ) {
		case 'component':
			$source = absint( $row['extra'] );
			if ( ! $source || $source === $page || ! public_source( $source ) ) {
				return '';
			}
			$layout = get_option( 'dusk_builder_' . $source )['live'] ?? null;
			if ( ! $layout || ! valid( $layout ) || count( $layout['rows'] ) > 150 || array_intersect( array_column( $layout['rows'], 'type' ), array( 'component', 'contact', 'results' ) ) ) {
				return '';
			}
			return render_layout( $layout, $source );
		case 'modal':
			return modal_markup( $row );
		case 'price':
		case 'stock':
		case 'productimage':
		case 'rating':
		case 'sku':
		case 'buy':
		case 'cartlink':
			return commerce( $row['type'], absint( $row['extra'] ) ? absint( $row['extra'] ) : $page );
		case 'author':
			return esc_html( get_the_author_meta( 'display_name', (int) get_post_field( 'post_author', $page ) ) );
		case 'excerpt':
			return esc_html( get_post_field( 'post_excerpt', $page, 'raw' ) );
		case 'body':
			if ( 'publish' !== get_post_status( $page ) || '' !== get_post_field( 'post_password', $page ) ) {
				return '';
			}
			return wpautop( esc_html( wp_strip_all_tags( strip_shortcodes( get_post_field( 'post_content', $page, 'raw' ) ) ) ) );
		case 'featured':
			return get_the_post_thumbnail( $page, 'large' );
		case 'results':
			return is_singular() ? '' : results();
		case 'tags':
			$tags = get_the_tag_list( '', ' · ', '', $page );
			return is_string( $tags ) ? wp_kses_post( $tags ) : '';
		case 'categories':
			return wp_kses_post( get_the_category_list( ' · ', '', $page ) );
		case 'breadcrumb':
			return '<nav><a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html( get_bloginfo( 'name' ) ) . '</a> / ' . esc_html( get_the_title( $page ) ) . '</nav>';
		case 'testimonial':
			return '<figure><blockquote>' . $label . '</blockquote><figcaption>' . $extra . '</figcaption></figure>';
		case 'notice':
			return '<aside><strong>' . $label . '</strong><p>' . $extra . '</p></aside>';
		case 'accordion':
		case 'table':
			$table = 'table' === $row['type'];
			$out   = $table ? '<table><caption>' . $label . '</caption><tbody>' : '<h3>' . $label . '</h3>';
			foreach ( array_slice( explode( "\n", $row['extra'] ), 0, 30 ) as $line ) {
				list($first, $second) = array_pad( explode( '|', $line, 2 ), 2, '' );
				$out                 .= $table ? '<tr><th scope="row">' . esc_html( $first ) . '</th><td>' . esc_html( $second ) . '</td></tr>' : '<details><summary>' . esc_html( $first ) . '</summary>' . esc_html( $second ) . '</details>';
			}
			return $out . ( $table ? '</tbody></table>' : '' );
		case 'gallery':
			$out = '<div class="db-gallery">';
			foreach ( array_slice( explode( ',', $row['extra'] ), 0, 10 ) as $media ) {
				$out .= leaf(
					array(
						'type'  => 'image',
						'text'  => '',
						'extra' => $media,
					),
					$page
				);
			}
			return $out . '</div>';
		case 'rich':
			return '<p>' . wp_kses(
				$row['text'],
				array(
					'b'      => array(),
					'strong' => array(),
					'i'      => array(),
					'em'     => array(),
					'u'      => array(),
					's'      => array(),
					'br'     => array(),
					'mark'   => array(),
				)
			) . '</p>';
		case 'contact':
			return contact( $row, $page );
		case 'field':
			if ( ! in_array( $row['extra'], field_keys( $page ), true ) ) {
				return '';
			}
			$value = get_post_meta( $page, $row['extra'], true );
			return is_scalar( $value ) ? esc_html( (string) $value ) : '';
		case 'heading':
			return '<h2>' . $label . '</h2>';
		case 'title':
			return '<h2>' . esc_html( get_the_title( $page ) ) . '</h2>';
		case 'site':
			return esc_html( get_bloginfo( 'name' ) );
		case 'date':
			return esc_html( get_the_date( '', $page ) );
		case 'quote':
			return '<blockquote>' . $label . '</blockquote>';
		case 'button':
			return '<a class="db-link" href="' . esc_url( $row['extra'], array( 'https' ) ) . '">' . $label . '</a>';
		case 'details':
			return '<details><summary>' . $label . '</summary><p>' . nl2br( $extra ) . '</p></details>';
		case 'popup':
			$target = wp_unique_id( 'db-pop-' );
			return '<button type="button" popovertarget="' . esc_attr( $target ) . '">' . $label . '</button><div popover id="' . esc_attr( $target ) . '">' . nl2br( $extra ) . '</div>';
		case 'rule':
			return '<hr>';
		case 'list':
			return '<ul><li>' . str_replace( "\n", '</li><li>', $label ) . '</li></ul>';
		case 'search':
			return get_search_form( array( 'echo' => false ) );
		case 'nav':
			return '<nav aria-label="' . esc_attr( $row['text'] ) . '">' . listing( 'nav', '' ) . '</nav>';
		case 'products':
		case 'posts':
			return listing( $row['type'], $row['extra'] );
		case 'progress':
			return '<label>' . $label . ' <progress max="100" value="' . min( 100, absint( $extra ) ) . '"></progress></label>';
		case 'code':
			return '<pre><code>' . $label . '</code></pre>';
		case 'audio':
		case 'video':
		case 'image':
			$id = absint( $row['extra'] );
			if ( ! $id || 'attachment' !== get_post_type( $id ) || 'publish' !== get_post_status( $id ) || ! wp_attachment_is( $row['type'], $id ) || ( wp_get_post_parent_id( $id ) && get_post_field( 'post_password', wp_get_post_parent_id( $id ) ) ) ) {
				return '';
			}
			if ( 'image' === $row['type'] ) {
				return wp_get_attachment_image( $id, 'large', false, array( 'alt' => $row['text'] ) );
			}
			$url = esc_url( wp_get_attachment_url( $id ) );
			return 'audio' === $row['type'] ? '<audio controls preload="none" src="' . $url . '"></audio>' : '<video controls preload="metadata" src="' . $url . '"></video>';
		default:
			return '<p>' . nl2br( $label ) . '</p>';
	}
}

/**
 * Server preview and public pages use the same style and markup rules.
 *
 * @param array $doc Layout document.
 * @param int   $page Page ID.
 */
function render_layout( array $doc, int $page ): string {
	$tokens = policy();
	$html   = '<style>.db-gallery{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(150px,100%),1fr));gap:12px}.db-modal{max-width:min(90vw,540px);padding:2rem;border:0;border-radius:20px}.db-modal::backdrop{background:#12142199}.db-modal form{text-align:end}.db-page .db-item{--pad-t:initial;--pad-p:initial;padding:var(--pad)}@container(max-width:900px){.db-page .db-item{padding:var(--pad-t,var(--pad))}}@container(max-width:540px){.db-page .db-item{padding:var(--pad-p,var(--pad))}}@media(prefers-reduced-motion:no-preference){@keyframes duskRise{from{opacity:0;transform:translateY(16px)}}@keyframes duskFade{from{opacity:0}}.db-rise{animation:duskRise .45s ease-out}.db-fade{animation:duskFade .45s ease-out}.db-lift{transition:transform .2s}.db-lift:hover,.db-lift:focus-within{transform:translateY(-4px)}}.db-contact :is(input,textarea){display:block;width:100%;margin-block:4px 12px;box-sizing:border-box}.db-contact fieldset{min-width:0}.db-page{container-type:inline-size;overflow-wrap:anywhere}.db-page .db-item{box-sizing:border-box;font-size:var(--db-size);min-width:0}.db-page :is(h2,p,blockquote){font-size:inherit;color:inherit;margin:0}.db-page h2{line-height:1.13}.db-page :is(img,video,audio){max-width:100%;height:auto}.db-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}.db-ink{background:#171b29;color:#fff}.db-accent{background:var(--db-brand);color:white}.db-tint{background:#f1edff;color:#171b29}.db-page .db-link{display:inline-block;background:var(--db-brand);color:white;padding:.65em 1em;border-radius:.5em}.db-page .db-small{display:none}@container(max-width:900px){.db-page .db-item{font-size:var(--db-tablet)}}@container(max-width:540px){.db-page .db-item{font-size:var(--db-phone)}.db-grid{grid-template-columns:1fr}.db-page .db-wide{display:none}.db-page .db-small{display:block}.db-page .db-small.db-grid{display:grid}}@media(prefers-reduced-motion:no-preference){.db-link{transition:transform .2s}.db-link:hover{transform:translateY(-2px)}}.db-page .db-aurora{position:relative;isolation:isolate;color:#fff;background:radial-gradient(ellipse at 95% 100%,#5f39ac,transparent 58%),radial-gradient(ellipse at 68% 0%,#362664,transparent 54%),#100e20}.db-page .db-aurora:before{content:"";position:absolute;z-index:-1;pointer-events:none;right:4%;top:50%;width:35%;aspect-ratio:1;transform:translateY(-50%) rotate(-24deg);border-radius:50%;background:radial-gradient(ellipse at 27% 28%,#fcf2ff 0%,#d1b5ff 6%,#9355f8 20%,#5836cf 39%,#26155c 56%,#180f42 64%,#53359e 73%,#d9b8ff 78%,#9968ff 84%);box-shadow:inset -4px 2px 9px #f4cfff8c,0 0 42px #8552ff70}.db-page .db-aurora:after{content:"";position:absolute;pointer-events:none;z-index:-1;right:1%;width:41%;top:49%;aspect-ratio:2.9;border-radius:50%;border:1px solid #e1ccff;border-top-color:transparent;transform:translateY(-50%) rotate(-32deg);box-shadow:0 6px 6px -6px #b78fff}.db-page .db-aurora>.db-item{max-width:60%}.db-page .db-aurora .db-site{letter-spacing:.14em;text-transform:uppercase;font-weight:600}.db-page .db-aurora .db-link{background:#f5f0ff;color:#241442;border-radius:999px;font-weight:600;padding:.75em 1.3em}@container(max-width:610px){.db-page .db-aurora:before,.db-page .db-aurora:after{display:none}.db-page .db-aurora>.db-item{max-width:100%}}</style>';
	$html  .= '<div class="db-page" style="--db-brand:' . esc_attr( $doc['accent'] ) . '">';
	$open   = 0;
	foreach ( $doc['rows'] as $row ) {
		$html .= str_repeat( '</div>', $open - $row['depth'] );
		$open  = $row['depth'];
		$style = sprintf( '--pad:%dpx;text-align:%s;--db-size:%dpx;--db-tablet:%dpx;--db-phone:%dpx', $row['space'], $row['align'], $row['size'], $row['tablet'], $row['phone'] );
		$opts  = $row['opts'] ?? array();
		if ( isset( $opts['tabletSpace'] ) || isset( $opts['phoneSpace'] ) ) {
			$style .= sprintf( ';--pad-t:%dpx;--pad-p:%dpx', $opts['tabletSpace'] ?? $row['space'], $opts['phoneSpace'] ?? $row['space'] );
		}
		if ( ! empty( $opts['global'] ) ) {
			$style .= ';--db-brand:' . $tokens['color'] . ';border-radius:' . $tokens['radius'] . 'px;gap:' . $tokens['gap'] . 'px';
		}
		$html .= '<div class="db-item db-' . esc_attr( $row['type'] . ' db-' . $row['tone'] . ' db-' . $row['show'] . ( isset( $opts['motion'] ) ? ' db-' . $opts['motion'] : '' ) ) . '" style="' . esc_attr( $style . ';' . ( $row['css'] ?? '' ) ) . '">';
		if ( in_array( $row['type'], array( 'stack', 'grid' ), true ) ) {
			++$open;
		} else {
			$html .= leaf( $row, $page ) . '</div>';
		}
	}
	return $html . str_repeat( '</div>', $open + 1 );
}
