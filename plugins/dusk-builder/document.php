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
			if ( ! is_string( $row[ $key ] ?? null ) || strlen( $row[ $key ] ) > 8192 || str_contains( $row[ $key ], chr( 0 ) ) ) {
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
			'drawer', 'profilelinks', 'contactlinks', 'contents', 'reading', 'social', 'announcement', 'tabs', 'slides', 'pricing', 'sidebar', 'shortcode', 'flip', 'curve', 'markup', 'playlist', 'megamenu', 'portfolio', 'readmore', 'sharelinks', 'maplink', 'lottie', 'googlemap', 'fbpage', 'fbpost', 'fbvideo', 'fbshare', 'categoryimage', 'paylink', 'carousel', 'sitemap', 'postnav', 'archivetext', 'archiveheading', 'logo', 'countdown', 'counter', 'related', 'upsells', 'productexcerpt', 'producttabs', 'attributes'=>10, 'component'=>50, 'posts', 'products', 'nav', 'search', 'contact', 'modal', 'results', 'gallery', 'body', 'price', 'stock', 'productimage', 'rating', 'sku', 'buy', 'featured', 'author', 'categories', 'tags', 'breadcrumb', 'excerpt' => 10,
			'image', 'video', 'audio' => 1,
			default => 0,
		};
		if ( $cost > 200 ) {
			return false;
		}
		if ( ! in_array( $row['type'], array( 'stack', 'grid', 'heading', 'text', 'quote', 'button', 'image', 'list', 'details', 'popup', 'rule', 'title', 'site', 'posts', 'products', 'search', 'video', 'audio', 'progress', 'code', 'date', 'nav', 'contact', 'field', 'rich', 'author', 'excerpt', 'featured', 'body', 'results', 'modal', 'price', 'stock', 'productimage', 'rating', 'sku', 'buy', 'cartlink', 'accordion', 'testimonial', 'notice', 'table', 'breadcrumb', 'tags', 'categories', 'gallery', 'component', 'cart', 'checkout', 'myaccount', 'drawer', 'profilelinks', 'contactlinks', 'contents', 'reading', 'social', 'announcement', 'tabs', 'slides', 'pricing', 'sidebar', 'shortcode', 'flip', 'curve', 'markup', 'playlist', 'megamenu', 'portfolio', 'readmore', 'sharelinks', 'maplink', 'lottie', 'googlemap', 'fbpage', 'fbpost', 'fbvideo', 'fbshare', 'categoryimage', 'paylink', 'carousel', 'spacer', 'stars', 'counter', 'countdown', 'logo', 'archiveheading', 'archivetext', 'postnav', 'sitemap', 'anchor', 'iconbox', 'related', 'upsells', 'productexcerpt', 'producttabs', 'attributes' ), true ) || ! in_array( $row['align'], array( 'start', 'center', 'end' ), true ) || ! in_array( $row['tone'], array( 'plain', 'ink', 'tint', 'accent', 'aurora' ), true ) || ! in_array( $row['show'], array( 'all', 'wide', 'small' ), true ) ) {
			return false;
		}
		if ( in_array( $row['type'], array( 'drawer', 'profilelinks', 'contactlinks', 'social', 'announcement' ), true ) && null === destinations( $row['extra'], 'contactlinks' === $row['type'] ) ) {
			return false;
		}
		if ( ! extension_valid( $row ) ) {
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
 * @param array  $options Validated sorting and size.
 */
function listing( string $type, string $filter, array $options = array() ): string {
	$limit = $options['limit'] ?? 6;
	$sort  = $options['sort'] ?? 'newest';
	$order = 'newest' === $sort ? 'DESC' : 'ASC';
	$by    = 'title' === $sort ? 'title' : 'date';
	$query = array(
		'post_status'         => 'publish',
		'has_password'        => false,
		'posts_per_page'      => $limit,
		'offset'              => $options['queryOffset'] ?? 0,
		'order'               => $order,
		'orderby'             => $by,
		'ignore_sticky_posts' => true,
		'no_found_rows'       => true,
	);
	if ( 'products' === $type ) {
		if ( ! function_exists( 'wc_get_products' ) ) {
			return '';
		}
		$product_args = array(
			'limit'      => $limit,
			'offset'     => $options['queryOffset'] ?? 0,
			'order'      => $order,
			'orderby'    => $by,
			'status'     => 'publish',
			'visibility' => 'visible',
			'category'   => $filter ? array( sanitize_title( $filter ) ) : array(),
		);
		if ( ! empty( $options['queryTag'] ) ) {
			$tag = sanitize_title( $options['queryTag'] );
			if ( '' === $tag ) {
				return '';
			}
			$product_args['tag'] = array( $tag );
		}
		if ( ! empty( $options['onlyFeatured'] ) ) {
			$product_args['featured'] = true;
		}
		if ( ! empty( $options['onlyAvailable'] ) ) {
			$product_args['stock_status'] = 'instock';
		}
		$items = wc_get_products( $product_args );
	} else {
		$query['post_type'] = 'nav' === $type ? 'page' : 'post';
		if ( in_array( $type, array( 'posts', 'portfolio' ), true ) ) {
			$query['post_type'] = 'posts' === $type ? ( $options['querySource'] ?? 'post' ) : 'post';
			if ( ! empty( $options['querySearch'] ) ) {
				$query['s'] = sanitize_text_field( $options['querySearch'] );
			}
			if ( ! empty( $options['queryAuthor'] ) ) {
				$query['author'] = $options['queryAuthor'];
			}
			if ( 'post' === $query['post_type'] ) {
				if ( $filter ) {
					$query['category_name'] = sanitize_title( $filter );
				}
				if ( ! empty( $options['queryTag'] ) ) {
					$query['tag_slug__in'] = array( sanitize_title( $options['queryTag'] ) );
				}
			}
		}
		$items = get_posts( $query );
	}
	$categories = array();
	$html       = 'portfolio' === $type ? '<div class="db-gallery">' : '<ul>';
	foreach ( $items as $item ) {
		$id = 'products' === $type ? $item->get_id() : $item->ID;
		if ( 'products' === $type && ! $item->is_visible() ) {
			continue;
		}
		if ( ! is_post_publicly_viewable( $id ) || get_post_field( 'post_password', $id ) ) {
			continue;
		}
		if ( 'portfolio' === $type ) {
			$terms = array();
			if ( ! empty( $options['filterCategories'] ) ) {
				foreach ( get_the_category( $id ) as $category ) {
					$terms[]                          = $category->term_id;
					$categories[ $category->term_id ] = $category->name;
				}
			}
			$html .= '<article data-db-categories="' . esc_attr( implode( ' ', $terms ) ) . '">' . result_card( $id, $options['cardFields'] ?? array( 'image', 'title' ) ) . '</article>';
			continue;
		}
		if ( isset( $options['cardFields'] ) ) {
			$html .= '<li>' . result_card( $id, $options['cardFields'], 'products' === $type ? $item : null ) . '</li>';
			continue;
		}
		$html .= '<li><a href="' . esc_url( get_permalink( $id ) ) . '">' . esc_html( get_the_title( $id ) ) . '</a></li>';
	}
	if ( 'portfolio' !== $type ) {
		return $html . '</ul>';
	}
	$html .= '</div>';
	if ( ! $categories && empty( $options['cyclePosts'] ) ) {
		return $html;
	}
	interactions();
	$controls = '';
	if ( $categories ) {
		natcasesort( $categories );
		$controls = '<label>' . esc_html__( 'Category', 'dusk-builder' ) . ' <select><option value="">' . esc_html__( 'All categories', 'dusk-builder' ) . '</option>';
		foreach ( $categories as $key => $name ) {
			$controls .= '<option value="' . (int) $key . '">' . esc_html( $name ) . '</option>';
		}
		$controls .= '</select></label>';
	}
	if ( ! empty( $options['cyclePosts'] ) ) {
		$controls .= '<button type="button">' . esc_html__( 'Previous post', 'dusk-builder' ) . '</button><button type="button">' . esc_html__( 'Next post', 'dusk-builder' ) . '</button>';
	}
	return '<div hidden class="db-destinations" data-db-portfolio>' . $controls . '<output aria-live="polite"></output></div>' . $html;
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
		case 'sidebar':
		case 'shortcode':
			return native_source( $row['type'], $row['extra'], $page );
		case 'playlist':
		case 'megamenu':
		case 'portfolio':
		case 'readmore':
		case 'sharelinks':
		case 'maplink':
		case 'lottie':
		case 'googlemap':
		case 'fbpage':
		case 'fbpost':
		case 'fbvideo':
		case 'fbshare':
		case 'categoryimage':
		case 'paylink':
			return extension_markup( $row, $page );
		case 'markup':
			$tags      = array_fill_keys( array( 'p', 'br', 'b', 'i', 'em', 'strong', 'mark', 'small', 'ul', 'ol', 'li', 'blockquote', 'h2', 'h3', 'h4', 'code', 'pre', 'sub', 'sup', 'kbd' ), array() );
			$tags['a'] = array(
				'href'  => true,
				'title' => true,
			);
			return str_replace( '[', '&#91;', force_balance_tags( wp_kses( $row['text'], $tags, array( 'https', 'mailto', 'tel' ) ) ) );
		case 'curve':
			$path = esc_attr( wp_unique_id( 'db-curve-' ) );
			return '<svg viewBox="0 0 400 130" role="img" aria-label="' . esc_attr( $row['text'] ) . '"><path id="' . $path . '" d="M10 110 Q200 -45 390 110" fill="none"/><text fill="currentColor"><textPath href="#' . $path . '" startOffset="50%" text-anchor="middle">' . $label . '</textPath></text></svg>';
		case 'flip':
			return '<details><summary>' . $label . '</summary><div>' . nl2br( $extra ) . '</div></details>';
		case 'reading':
			interactions();
			return '<progress data-db-reading max="100" value="0" aria-label="' . esc_attr( $row['text'] ) . '"></progress>';
		case 'profilelinks':
		case 'drawer':
		case 'social':
		case 'contactlinks':
		case 'announcement':
			return link_group( $row );
		case 'cart':
		case 'checkout':
		case 'myaccount':
			return defined( 'REST_REQUEST' ) && REST_REQUEST ? '<p>' . esc_html__( 'Native WooCommerce content appears on the assigned store page.', 'dusk-builder' ) . '</p>' : '';
		case 'tabs':
		case 'slides':
		case 'pricing':
		case 'carousel':
			return collection_markup( $row );
		case 'spacer':
		case 'stars':
		case 'counter':
		case 'countdown':
		case 'logo':
		case 'archiveheading':
		case 'archivetext':
		case 'postnav':
		case 'sitemap':
		case 'anchor':
		case 'iconbox':
			return extra_widget( $row );
		case 'related':
		case 'upsells':
		case 'productexcerpt':
		case 'attributes':
			return commerce( $row['type'], absint( $row['extra'] ) ? absint( $row['extra'] ) : $page );
		case 'component':
			$source = absint( $row['extra'] );
			if ( ! $source || $source === $page || ! public_source( $source ) ) {
				return '';
			}
			$layout = component_layout( $source, $row['opts']['revisionKey'] ?? '' );
			return $layout ? render_layout( $layout, $source ) : '';
		case 'modal':
			return modal_markup( $row );
		case 'producttabs':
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
			return '<nav aria-label="' . esc_attr( $row['text'] ) . '">' . listing( 'nav', '', $row['opts'] ?? array() ) . '</nav>';
		case 'products':
		case 'posts':
			return listing( $row['type'], $row['extra'], $row['opts'] ?? array() );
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
				$photo = wp_get_attachment_image( $id, 'large', false, array( 'alt' => $row['text'] ) );
				if ( ! $photo || empty( $row['opts']['pins'] ) ) {
					return $photo;
				}
				$marks = '';
				foreach ( $row['opts']['pins'] as $index => $pin ) {
					if ( '' === trim( $pin['note'] ) ) {
						continue;
					}
					$key    = esc_attr( wp_unique_id( 'db-note-' ) );
					$marks .= '<button type="button" class="db-pin" style="left:clamp(16px,' . (int) $pin['x'] . '%,100% - 16px);top:clamp(16px,' . (int) $pin['y'] . '%,100% - 16px)" popovertarget="' . $key . '" aria-label="' . esc_attr( __( 'Image note', 'dusk-builder' ) ) . ' ' . ( $index + 1 ) . '">' . ( $index + 1 ) . '</button><span class="db-note" popover id="' . $key . '">' . nl2br( esc_html( $pin['note'] ) ) . '</span>';
				}
				return '<span class="db-annotated">' . $photo . $marks . '</span>';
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
 * @param array  $doc Layout document.
 * @param int    $page Page ID.
 * @param string $native Original WooCommerce page output.
 */
function render_layout( array $doc, int $page, string $native = '' ): string {
	$tokens = policy();
	$html   = '<style>[data-db-portfolio] label,[data-db-portfolio] select{max-width:100%}.db-annotated{display:inline-block;position:relative;max-width:100%}.db-annotated img{display:block;width:100%;height:auto}.db-pin{position:absolute;transform:translate(-50%,-50%);background:var(--db-brand);border:2px solid white;color:white;width:32px;height:32px;border-radius:50%;padding:0;cursor:pointer;box-shadow:0 1px 5px #0005}.db-note{max-width:min(28rem,80vw);padding:1rem;border:1px solid currentColor;border-radius:1rem;overflow-wrap:anywhere}.db-flip summary{cursor:pointer}.db-flip details>div{padding:1em;border:1px solid currentColor;border-radius:1em}.db-playlist video,.db-curve svg{width:100%;display:block}@media(prefers-reduced-motion:no-preference){@keyframes dbTurn{from{transform:perspective(600px) rotateY(90deg)}}.db-flip details[open]>div{animation:dbTurn .32s ease-out}}.db-page [hidden]{display:none!important}.db-page :is([data-db-tabs],[data-db-slides]){display:flex;flex-wrap:wrap;gap:.5rem;align-items:center;margin-block:1rem}.db-page :is([data-db-tabs],[data-db-slides]) button{padding:.65em 1em;border:1px solid currentColor;border-radius:2rem;color:inherit;background:transparent;cursor:pointer}.db-page [data-db-tabs] button[aria-selected=true]{background:var(--db-brand);color:white}.db-panels figure{margin:0}.db-prices>div{display:flex;justify-content:space-between;border-block-end:1px solid #9995;padding-block:.75rem}.db-symbol{font-size:2em}.db-destinations{display:flex;flex-wrap:wrap;gap:.65em;margin-block:.6em}.db-page :is(.db-drawer-panel,.db-profilelinks) .db-destinations{display:grid}.db-drawer-panel{margin:0;margin-inline-start:auto;border:0;padding:2rem;width:min(24rem,85vw);height:100dvh;max-height:100dvh;box-sizing:border-box}.db-drawer-panel::backdrop{background:#12142199}.db-reading progress{width:100%;accent-color:var(--db-brand)}.db-announcement,.db-reading{position:sticky;inset-block-start:0;z-index:2}.db-announcement.db-plain{background:Canvas;color:CanvasText}.db-gallery{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(150px,100%),1fr));gap:12px}.db-modal{max-width:min(90vw,540px);padding:2rem;border:0;border-radius:20px}.db-modal::backdrop{background:#12142199}.db-modal form{text-align:end}.db-page .db-item{--pad-t:initial;--pad-p:initial;padding:var(--pad)}@container(max-width:900px){.db-page .db-item{padding:var(--pad-t,var(--pad))}}@container(max-width:540px){.db-page .db-item{padding:var(--pad-p,var(--pad))}}@media(prefers-reduced-motion:no-preference){@keyframes duskRise{from{opacity:0;transform:translateY(16px)}}@keyframes duskFade{from{opacity:0}}@keyframes duskZoom{from{opacity:0;transform:scale(.88)}}.db-zoom{animation-name:duskZoom}.db-rise,.db-reveal.db-seen{animation-name:duskRise}.db-fade{animation-name:duskFade}.db-page :is(.db-zoom,.db-rise,.db-fade,.db-reveal.db-seen){animation-duration:var(--db-speed);animation-delay:var(--db-wait);animation-fill-mode:backwards;animation-timing-function:ease-out}.db-lift{transition:transform var(--db-speed) ease var(--db-wait)}.db-lift:hover,.db-lift:focus-within{transform:translateY(-4px)}}.db-contact :is(input,textarea){display:block;width:100%;margin-block:4px 12px;box-sizing:border-box}.db-contact fieldset{min-width:0}.db-page{container-type:inline-size;overflow-wrap:anywhere}.db-page .db-item{box-sizing:border-box;font-size:var(--db-size);min-width:0}.db-page :is(h2,p,blockquote){font-size:inherit;color:inherit;margin:0}.db-page h2{line-height:1.13}.db-page :is(img,video,audio){max-width:100%;height:auto}.db-grid{--db-cols:2;--db-tab-cols:2;--db-mob-cols:1;display:grid;grid-template-columns:repeat(var(--db-cols),minmax(0,1fr));gap:16px}@container(max-width:900px){.db-grid{grid-template-columns:repeat(var(--db-tab-cols),minmax(0,1fr))}}.db-ink{background:#171b29;color:#fff}.db-accent{background:var(--db-brand);color:white}.db-tint{background:#f1edff;color:#171b29}.db-page .db-link{display:inline-block;background:var(--db-brand);color:white;padding:.65em 1em;border-radius:.5em}.db-page .db-small{display:none}@container(max-width:900px){.db-page .db-item{font-size:var(--db-tablet)}}@container(max-width:540px){.db-page .db-item{font-size:var(--db-phone)}.db-grid{grid-template-columns:repeat(var(--db-mob-cols),minmax(0,1fr))}.db-page .db-wide{display:none}.db-page .db-small{display:block}.db-page .db-small.db-grid{display:grid}}@media(prefers-reduced-motion:no-preference){.db-link{transition:transform .2s}.db-link:hover{transform:translateY(-2px)}}.db-page .db-aurora{position:relative;isolation:isolate;color:#fff;background:radial-gradient(ellipse at 95% 100%,#5f39ac,transparent 58%),radial-gradient(ellipse at 68% 0%,#362664,transparent 54%),#100e20}.db-page .db-aurora:before{content:"";position:absolute;z-index:-1;pointer-events:none;inset-inline-end:4%;top:50%;width:35%;aspect-ratio:1;transform:translateY(-50%) rotate(-24deg);border-radius:50%;background:radial-gradient(ellipse at 27% 28%,#fcf2ff 0%,#d1b5ff 6%,#9355f8 20%,#5836cf 39%,#26155c 56%,#180f42 64%,#53359e 73%,#d9b8ff 78%,#9968ff 84%);box-shadow:inset -4px 2px 9px #f4cfff8c,0 0 42px #8552ff70}.db-page .db-aurora:after{content:"";position:absolute;pointer-events:none;z-index:-1;inset-inline-end:1%;width:41%;top:49%;aspect-ratio:2.9;border-radius:50%;border:1px solid #e1ccff;border-top-color:transparent;transform:translateY(-50%) rotate(-32deg);box-shadow:0 6px 6px -6px #b78fff}.db-page .db-aurora>.db-item{max-width:60%}.db-page .db-aurora .db-site{letter-spacing:.14em;text-transform:uppercase;font-weight:600}.db-page .db-aurora .db-link{background:#f5f0ff;color:#241442;border-radius:999px;font-weight:600;padding:.75em 1.3em}@container(max-width:610px){.db-page .db-aurora:before,.db-page .db-aurora:after{display:none}.db-page .db-aurora>.db-item{max-width:100%}}</style>';
	$html  .= '<div class="db-page" style="--db-brand:' . esc_attr( $doc['accent'] ) . '">';
	if ( '' !== $native ) {
		$html .= '<style>.db-checkout:is(.db-order-stack,.db-order-split) #customer_details>:is(.col-1,.col-2){float:none;width:100%}.db-checkout .woocommerce form .form-row input.input-text{box-sizing:border-box}.db-checkout #order_review{min-width:0}.db-checkout #place_order{background:var(--db-brand);color:white;border-radius:10px;padding:1em}.db-checkout .woocommerce-checkout-review-order-table{width:100%}@container(min-width:840px){.db-checkout.db-order-split form.checkout{display:grid;grid-template-columns:minmax(0,1.15fr) minmax(0,1fr);column-gap:4%;align-items:start;grid-template-rows:auto auto 1fr}.db-checkout.db-order-split form.checkout>*{grid-column:1/-1}.db-checkout.db-order-split form.checkout>#customer_details{grid-column:1;grid-row:2/5}.db-checkout.db-order-split form.checkout>#order_review_heading{grid-column:2;grid-row:2}.db-checkout.db-order-split form.checkout>#order_review{grid-column:2;grid-row:3;padding:1.25rem;border-radius:16px;background:#8881}.db-checkout.db-order-split form.checkout:before,.db-checkout.db-order-split form.checkout:after{display:none}}</style>';
	}
	$heading_map = heading_links( $doc['rows'] );
	$open        = 0;
	foreach ( $doc['rows'] as $row ) {
		$html .= str_repeat( '</div>', $open - $row['depth'] );
		$open  = $row['depth'];
		$style = sprintf( '--pad:%dpx;text-align:%s;--db-size:%dpx;--db-tablet:%dpx;--db-phone:%dpx', $row['space'], $row['align'], $row['size'], $row['tablet'], $row['phone'] );
		$opts  = $row['opts'] ?? array();
		if ( 'grid' === $row['type'] && isset( $opts['columns'] ) ) {
			$style .= ';--db-cols:' . $opts['columns'] . ';--db-tab-cols:' . ( $opts['tabletColumns'] ?? 2 ) . ';--db-mob-cols:' . ( $opts['phoneColumns'] ?? 1 );
		}
		if ( isset( $opts['tabletSpace'] ) || isset( $opts['phoneSpace'] ) ) {
			$style .= sprintf( ';--pad-t:%dpx;--pad-p:%dpx', $opts['tabletSpace'] ?? $row['space'], $opts['phoneSpace'] ?? $row['space'] );
		}
		if ( isset( $opts['motion'] ) && 'none' !== $opts['motion'] ) {
			$style .= ';--db-speed:' . ( $opts['duration'] ?? 450 ) . 'ms;--db-wait:' . ( $opts['delay'] ?? 0 ) . 'ms';
			if ( 'reveal' === $opts['motion'] ) {
				interactions();
			}
		}
		if ( ! empty( $opts['global'] ) ) {
			$style .= ';font-family:' . ( $tokens['font'] ?? 'inherit' ) . ';--db-brand:' . $tokens['color'] . ';border-radius:' . $tokens['radius'] . 'px;gap:' . $tokens['gap'] . 'px';
		}
		$html .= '<div class="db-item db-' . esc_attr( $row['type'] . ' db-' . $row['tone'] . ' db-' . $row['show'] . ( isset( $opts['checkout'] ) ? ' db-order-' . $opts['checkout'] : '' ) . ( isset( $opts['motion'] ) ? ' db-' . $opts['motion'] : '' ) ) . '" style="' . esc_attr( $style . ';' . ( $row['css'] ?? '' ) ) . '">';
		if ( in_array( $row['type'], array( 'stack', 'grid' ), true ) ) {
			++$open;
		} elseif ( 'contents' === $row['type'] ) {
			if ( $heading_map ) {
				$html .= '<nav aria-label="' . esc_attr( $row['text'] ) . '"><strong>' . esc_html( $row['text'] ) . '</strong><ol>';
				foreach ( $heading_map as $heading ) {
							$html .= '<li><a href="#' . esc_attr( $heading[0] ) . '">' . esc_html( $heading[1] ) . '</a></li>';
				}
				$html .= '</ol></nav>';
			}
			$html .= '</div>';
		} elseif ( isset( $heading_map[ $row['id'] ] ) ) {
			$html .= '<h2 tabindex="-1" id="' . esc_attr( $heading_map[ $row['id'] ][0] ) . '">' . esc_html( $row['text'] ) . '</h2></div>';
		} else {
			$html .= ( '' !== $native && in_array( $row['type'], NATIVE_SLOTS, true ) ? $native : leaf( $row, $page ) ) . '</div>';
		}
	}
	return $html . str_repeat( '</div>', $open + 1 );
}

/**
 * Build a bounded card from public fields, without running arbitrary post content.
 *
 * @param int         $id Public item.
 * @param array       $fields Validated order.
 * @param object|null $product Optional native product.
 */
function result_card( int $id, array $fields, $product = null ): string {
	$html = '';
	$url  = esc_url( get_permalink( $id ) );
	foreach ( $fields as $field ) {
		switch ( $field ) {
			case 'title':
				$html .= '<h3><a href="' . $url . '">' . esc_html( get_the_title( $id ) ) . '</a></h3>';
				break;
			case 'image':
				$html .= leaf(
					array(
						'type'  => 'image',
						'text'  => '',
						'extra' => (string) get_post_thumbnail_id( $id ),
					),
					$id
				);
				break;
			case 'excerpt':
				$excerpt = get_post_field( 'post_excerpt', $id, 'raw' );
				if ( '' === $excerpt && ! $product ) {
					$excerpt = get_post_field( 'post_content', $id, 'raw' );
				}
				$html .= '<p>' . esc_html( wp_trim_words( strip_shortcodes( $excerpt ), 32 ) ) . '</p>';
				break;
			case 'date':
				$html .= '<time datetime="' . esc_attr( get_the_date( 'c', $id ) ) . '">' . esc_html( get_the_date( '', $id ) ) . '</time>';
				break;
			case 'author':
				$html .= '<p>' . esc_html( get_the_author_meta( 'display_name', (int) get_post_field( 'post_author', $id ) ) ) . '</p>';
				break;
			case 'categories':
			case 'tags':
				$taxonomy = $product
					? ( 'tags' === $field ? 'product_tag' : 'product_cat' )
					: ( 'tags' === $field ? 'post_tag' : 'category' );
				$terms = get_the_terms( $id, $taxonomy );
				if ( $terms && ! is_wp_error( $terms ) ) {
					$html .= '<p>' . esc_html( implode( ', ', wp_list_pluck( $terms, 'name' ) ) ) . '</p>';
				}
				break;
			case 'sku':
				if ( $product && wc_product_sku_enabled() && '' !== $product->get_sku() ) {
					$html .= '<p class="sku">' . esc_html( $product->get_sku() ) . '</p>';
				}
				break;
			case 'rating':
				if ( $product && wc_review_ratings_enabled() ) {
					$html .= wp_kses_post( wc_get_rating_html( $product->get_average_rating(), $product->get_rating_count() ) );
				}
				break;
			case 'purchase':
				if ( $product ) {
					$target = esc_url( $product->add_to_cart_url() );
					if ( $target ) {
						$html .= '<a class="button" rel="nofollow" aria-label="' . esc_attr( wp_strip_all_tags( $product->add_to_cart_description() ) ) . '" href="' . $target . '">' . esc_html( $product->add_to_cart_text() ) . '</a>';
					}
				}
				break;
			case 'price':
				if ( $product ) {
					$html .= '<p>' . wp_kses_post( $product->get_price_html() ) . '</p>';
				}
				break;
			case 'stock':
				if ( $product ) {
					$html .= '<p>' . esc_html( $product->is_in_stock() ? __( 'In stock', 'dusk-builder' ) : __( 'Out of stock', 'dusk-builder' ) ) . '</p>';
				}
				break;
		}
	}
	return $html;
}
