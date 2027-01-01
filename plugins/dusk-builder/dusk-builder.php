<?php
/**
 * Plugin Name: DUSK Builder
 * Plugin URI: https://duskcms.org/
 * Description: Compose responsive page layouts with a visual editor and local revisions.
 * Version: 1.0.0-alpha.4
 * Author: BRINKHAGEN
 * Author URI: https://duskcms.org/
 * Requires at least: 6.8
 * Requires PHP: 8.2
 * License: GPL-2.0-or-later
 * Text Domain: dusk-builder
 * Domain Path: /languages
 *
 * @package DuskBuilder
 */

namespace DuskBuilder;

defined( 'ABSPATH' ) || exit;
const VERSION = '1.0.0-alpha.4';
const REPO    = 'https://github.com/Brinkhagen/dusk-for-wordpress';
require_once __DIR__ . '/widgets.php';
require_once __DIR__ . '/document.php';
require_once __DIR__ . '/repository.php';
require_once __DIR__ . '/workspace.php';
require_once __DIR__ . '/elements.php';
require_once __DIR__ . '/sections.php';
require_once __DIR__ . '/contact.php';
require_once __DIR__ . '/inbox.php';
register_deactivation_hook(
	__FILE__,
	static function () {
		wp_clear_scheduled_hook( 'dusk_builder_expire_messages' );
	}
);

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	static function ( $links ) {
		$links[] = '<a href="' . esc_url( REPO ) . '">GitHub</a>';
		if ( current_user_can( 'edit_pages' ) && allowed( 'edit' ) ) {
			array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=dusk-builder' ) ) . '">' . esc_html__( 'Open builder', 'dusk-builder' ) . '</a>' );
		}
		return $links;
	}
);
add_action(
	'admin_menu',
	static function () {
		if ( ! allowed( 'edit' ) ) {
			return;
		}
		$hook = add_menu_page( 'DUSK Builder', 'DUSK Builder', 'edit_pages', 'dusk-builder', __NAMESPACE__ . '\screen', plugins_url( 'menu.svg', __FILE__ ) );
		add_action( 'load-' . $hook, __NAMESPACE__ . '\assets' );
	}
);

/** Resolve the selected page without allowing access to other post types. */
function target(): int {
 // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only selection.
	$id = isset( $_GET['layout'] ) ? absint( $_GET['layout'] ) : 0;
	return editable( $id ) ? $id : 0;
}

/** Limit scripts to the editor. */
function assets(): void {
	wp_enqueue_style( 'dusk-builder', plugins_url( 'editor.css', __FILE__ ), array(), VERSION );
	$id = target();
	if ( ! $id ) {
		return;
	}
	if ( current_user_can( 'upload_files' ) ) {
		wp_enqueue_media();
	}
	wp_enqueue_script( 'dusk-builder', plugins_url( 'editor.js', __FILE__ ), array( 'wp-element', 'wp-i18n', 'wp-api-fetch' ), VERSION, true );
	wp_set_script_translations( 'dusk-builder', 'dusk-builder', __DIR__ . '/languages' );
	wp_add_inline_script(
		'dusk-builder',
		'window.duskConfig=' . wp_json_encode(
			array(
				'id'          => $id,
				'sources'     => array(
					'sidebar'   => array_keys( public_sources( 'sidebar', $id ) ),
					'shortcode' => array_keys( public_sources( 'shortcode', $id ) ),
				),
				'webhooks'    => array_keys( form_destinations( $id ) ),
				'fieldKeys'   => field_keys( $id ),
				'tokens'      => array_diff_key(
					policy(),
					array(
						'roles'  => true,
						'denied' => true,
					)
				),
				'policy'      => current_user_can( 'manage_options' ) ? policy() : null,
				'roles'       => current_user_can( 'manage_options' ) ? array_map( 'translate_user_role', wp_roles()->get_names() ) : array(),
				'canSave'     => allowed( 'save' ),
				'permissions' => array(
					'library'  => allowed( 'library' ),
					'versions' => allowed( 'versions' ),
					'detach'   => allowed( 'detach' ),
					'copy'     => allowed( 'copy' ),
				),
				'sections'    => allowed( 'sections' ) && current_user_can( 'edit_theme_options' ) && current_user_can( 'publish_pages' ) && allowed( 'publish' ) ? array(
					'header'  => section_info( 'header' ),
					'footer'  => section_info( 'footer' ),
					'single'  => section_info( 'single' ),
					'archive' => section_info( 'archive' ),
					'search'  => section_info( 'search' ),
					'error'   => section_info( 'error' ),
					'product' => section_info( 'product' ),
				) : null,
				'title'       => get_the_title( $id ),
				'home'        => admin_url( 'admin.php?page=dusk-builder' ),
				'logo'        => plugins_url( 'logo.svg', __FILE__ ),
				'publish'     => current_user_can( 'publish_pages' ) && allowed( 'publish' ),
				'publicPage'  => 'publish' === get_post_status( $id ),
				'view'        => get_permalink( $id ),
				'site'        => get_bloginfo( 'name' ),
			),
			JSON_HEX_TAG | JSON_HEX_AMP
		) . ';',
		'before'
	);
}

/** List only editable pages. */
function screen(): void {
	echo '<div id="dusk-root">';
	if ( ! target() ) {
		echo '<section class="db-list"><img width="48" alt="" src="' . esc_url( plugins_url( 'logo.svg', __FILE__ ) ) . '"><h1>DUSK Builder</h1><p><a href="https://duskcms.org/">DUSK</a> · <a href="' . esc_url( REPO ) . '">GitHub</a></p>';
		echo '<a class="db-primary" href="' . esc_url( admin_url( 'post-new.php?post_type=page' ) ) . '">' . esc_html__( 'New page', 'dusk-builder' ) . '</a><h2>' . esc_html__( 'Pages', 'dusk-builder' ) . '</h2>';
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination.
		$number = max( 1, absint( $_GET['paged'] ?? 1 ) );
		$pages  = new \WP_Query(
			array(
				'post_type'      => 'page',
				'post_status'    => array( 'draft', 'pending', 'publish', 'private', 'future' ),
				'perm'           => 'editable',
				'posts_per_page' => 25,
				'paged'          => $number,
				'orderby'        => 'modified',
			)
		);
		foreach ( $pages->posts as $item ) {
			if ( editable( $item->ID ) ) {
				echo '<a class="db-row" href="' . esc_url( add_query_arg( 'layout', $item->ID, admin_url( 'admin.php?page=dusk-builder' ) ) ) . '"><strong>' . esc_html( get_the_title( $item ) ? get_the_title( $item ) : __( 'Untitled', 'dusk-builder' ) ) . '</strong><span>' . esc_html( get_post_status_object( $item->post_status )->label . ' · ' . get_the_modified_date( '', $item ) ) . '</span></a>';
			}
		}
		echo wp_kses_post(
			paginate_links(
				array(
					'total'   => $pages->max_num_pages,
					'current' => $number,
				)
			)
		);
		echo '</section>';
	}
	echo '</div>';
}

add_filter(
	'the_content',
	static function ( $content ) {
		if ( is_admin() || is_feed() || ! is_singular( 'page' ) || ! in_the_loop() || ! is_main_query() || get_the_ID() !== get_queried_object_id() || post_password_required() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return $content;
		}
		$live = get_option( 'dusk_builder_' . get_the_ID(), array() )['live'] ?? null;
		return $live && valid( $live ) ? apply_page( $live, get_the_ID(), $content ) : $content;
	},
	99
);

add_action(
	'before_delete_post',
	static function ( $id ) {
		if ( 'page' === get_post_type( $id ) ) {
			delete_option( 'dusk_builder_' . $id );
			foreach ( array( 'header', 'footer', 'single', 'archive', 'search', 'error', 'product' ) as $slot ) {
				if ( section_info( $slot )['page'] === $id ) {
					delete_option( 'dusk_builder_section_' . $slot );
				}
			}
		}
	}
);

/** Advertise optional versioned WordPress extension points without loading providers. */
add_action(
	'init',
	static function () {
		do_action(
			'dusk_builder_ready',
			array(
				'api'             => 1,
				'schema'          => 1,
				'published'       => 'dusk_builder_published',
				'public_fields'   => 'dusk_builder_public_fields',
				'fields_manifest' => 'dusk_builder_fields_manifest',
				'forms_manifest'  => 'dusk_builder_forms_manifest',
				'providers'       => array( 'ai-bridge', 'backup', 'doctor', 'forms', 'fields', 'seo', 'media', 'hub' ),
			)
		);
	},
	20
);
