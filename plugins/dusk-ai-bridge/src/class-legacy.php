<?php
/**
 * Adapters that expose selected inherited builders through the scoped catalog.
 *
 * @package Dusk_AI_Bridge
 */

namespace Dusk\Connect;

defined( 'ABSPATH' ) || exit;

/** Adapts the selected inherited WordPress builder handlers to local scopes and revisions. */
final class Legacy {
	private static ?array $definitions = null;

	public static function save_tree( array $input ): mixed {
		$operations = self::operations();
		return ( $operations['elementor.save_page']['execute'] )( $input );
	}
	public static function load( string $name ): void {
		require_once DUSK_CONNECT_PLUGIN_DIR . 'includes/class-dusk-connect-' . $name . '.php';
	}

	public static function operations(): array {
		if ( null !== self::$definitions ) {
			return self::$definitions;
		}
		foreach ( array( 'error-contract', 'content-ops', 'code-snippet', 'revision-guard', 'elementor-validator', 'elementor', 'beaver', 'bricks', 'breakdance' ) as $module ) {
			self::load( $module );
		}
		$selected   = array(
			'/elementor/widgets'      => __( 'Discover registered Elementor widgets and elements.', 'dusk-ai-bridge' ),
			'/elementor/schema'       => __( 'Read a native Elementor widget or element schema.', 'dusk-ai-bridge' ),
			'/elementor/style-schema' => __( 'Read Elementor atomic style schema when enabled.', 'dusk-ai-bridge' ),
			'/elementor/save-page'    => __( 'Save native Elementor layout elements using Elementor’s document API.', 'dusk-ai-bridge' ),
			'/beaver/modules'         => __( 'Discover registered Beaver Builder modules.', 'dusk-ai-bridge' ),
			'/beaver/schema'          => __( 'Read a Beaver Builder module schema.', 'dusk-ai-bridge' ),
			'/bricks/elements'        => __( 'Discover registered Bricks elements.', 'dusk-ai-bridge' ),
			'/breakdance/elements'    => __( 'Discover registered Breakdance elements.', 'dusk-ai-bridge' ),
			'/breakdance/get-page'    => __( 'Read the native Breakdance tree for an editable document.', 'dusk-ai-bridge' ),
		);
		$operations = array();
		$collect    = static function ( string $ns, string $path, array $route ) use ( &$operations, $selected ): void {
			if ( ! isset( $selected[ $path ] ) ) {
				return;
			}
			$write = 'POST' === $route['methods'];
			$args  = $route['args'] ?? array();
			if ( $write ) {
				unset( $args['post_type'], $args['template_type'] );
				$args['revision']         = Catalog::text( 64 );
				$args['status']['enum']   = array( 'draft', 'pending', 'publish', 'private' );
				$args['data']['items']    = array(
					'type'                 => 'object',
					'additionalProperties' => true,
				);
				$args['data']['maxItems'] = 250;
			}
			$name = str_replace( array( '/', '-' ), array( '.', '_' ), ltrim( $path, '/' ) );
			if ( isset( $args['id'] ) ) {
				$args['id']['minimum'] = 1;
			}
			$operations[ $name ] = Catalog::operation(
				$selected[ $path ],
				$write ? 'write' : 'read',
				$args,
				static function ( array $input ) use ( $route, $write ): mixed {
					$request = new \WP_REST_Request( $route['methods'] );
					if ( $write ) {
						$request->set_body_params( $input );
					} else {
						$request->set_query_params( $input );
					}
					if ( $write ) {
						return self::save_elementor( $request, $route, $input );
					}
					$allowed = ( $route['permission_callback'] )( $request );
					return true === $allowed ? self::unwrap( ( $route['callback'] )( $request ) ) : $allowed;
				}
			);
		};

		\Dusk_Connect_Elementor::instance()->register_routes( $collect );
		\Dusk_Connect_Beaver::instance()->register_routes( $collect );
		\Dusk_Connect_Bricks::instance()->register_routes( $collect );
		\Dusk_Connect_Breakdance::instance()->register_routes( $collect );
		self::$definitions = $operations;
		return $operations;
	}

	public static function read_elementor( array $args ): array|\WP_Error {
		$post = LocalContent::post( $args['id'], 'edit_post' );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$data = get_post_meta( $post->ID, '_elementor_data', true );
		return LocalContent::summary( $post ) + array( 'elements' => is_string( $data ) ? ( json_decode( $data, true ) ?? array() ) : array() );
	}

	/**
	 * Restore the native revision of an existing Elementor document.
	 *
	 * @param array $args Validated document ID, revision ID and optimistic lock digest.
	 * @return array|\WP_Error The restored document and recovery snapshot, or an error.
	 */
	public static function restore_elementor_revision( array $args ): array|\WP_Error {
		self::load( 'elementor' );
		return \Dusk_Connect_Elementor::instance()->restore_revision( $args['id'], $args['revision_id'], $args['revision'] );
	}

	private static function unwrap( mixed $result ): mixed {
		return $result instanceof \WP_REST_Response ? $result->get_data() : $result;
	}

	private static function save_elementor( \WP_REST_Request $request, array $route, array $input ): mixed {
		$id   = $input['id'] ?? 0;
		$post = $id ? LocalContent::post( $id, 'edit_post' ) : null;
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		if ( $post && ( LocalContent::other_builder( $id, $post->post_content ) || 'true' === get_post_meta( $id, '_wpb_vc_js_status', true ) ) ) {
			return LocalPlugin::error( 'builder_conflict', __( 'This document belongs to another page builder.', 'dusk-ai-bridge' ), 409 );
		}
		$type   = $post ? $post->post_type : 'page';
		$status = $input['status'] ?? ( $post ? $post->post_status : 'draft' );
		$check  = LocalContent::publication( $type, $status, $post );
		if ( is_wp_error( $check ) ) {
			return $check;
		}
		$request->set_param( 'post_type', $type );
		if ( ! $post || isset( $input['status'] ) ) {
			$request->set_param( 'status', $status );
		}

		$count = 0;
		if ( ! self::safe_elements( $input['data'], 0, $count ) ) {
			return LocalPlugin::error( 'elementor_unsafe', __( 'The layout contains an unsupported widget, markup or setting.', 'dusk-ai-bridge' ), 422 );
		}
		$allowed = ( $route['permission_callback'] )( $request );
		if ( true !== $allowed ) {
			return $allowed;
		}
		if ( ! empty( $input['dry_run'] ) ) {
			return self::unwrap( ( $route['callback'] )( $request ) );
		}
		return LocalSnapshots::write(
			$id,
			$input['revision'] ?? '',
			static function () use ( $route, $request ): mixed {
				$result = self::unwrap( ( $route['callback'] )( $request ) );
				if ( is_array( $result ) && ! empty( $result['id'] ) ) {
					$result['revision'] = LocalSnapshots::digest( get_post( (int) $result['id'] ) );
				}
				return $result;
			}
		);
	}

	private static function safe_elements( array $elements, int $depth, int &$count ): bool {
		$widgets = array(
			'heading',
			'text-editor',
			'image',
			'button',
			'icon',
			'icon-list',
			'divider',
			'spacer',
			'image-box',
			'icon-box',
			'e-heading',
			'e-paragraph',
			'e-image',
			'e-button',
			'e-divider',
			'e-flexbox',
			'e-div-block',
			'e-grid',
		);
		foreach ( $elements as $item ) {
			if ( ! is_array( $item ) || $depth > 20 || ++$count > 1000 ) {
				return false;
			}
			$type = $item['elType'] ?? '';
			if ( ! in_array( $type, array( 'widget', 'container', 'section', 'column', 'e-flexbox', 'e-div-block', 'e-grid' ), true ) || ( 'widget' === $type && ! in_array( $item['widgetType'] ?? '', $widgets, true ) ) ) {
				return false;
			}
			$settings = $item;
			unset( $settings['elements'] );
			if ( ! self::safe_values( $settings, 0 ) || ! self::safe_elements( (array) ( $item['elements'] ?? array() ), $depth + 1, $count ) ) {
				return false;
			}
		}
		return true;
	}

	private static function safe_values( array $values, int $depth ): bool {
		if ( $depth > 16 ) {
			return false;
		}
		foreach ( $values as $key => $value ) {
			if ( preg_match( '/^(?:__dynamic__|custom_(?:css|js|code|html)|shortcode|code|html|javascript|javascript_code|custom_attributes)$/i', (string) $key ) ) {
				return false;
			}
			if ( is_array( $value ) && ! self::safe_values( $value, $depth + 1 ) ) {
				return false;
			}
			if ( is_string( $value ) && ( preg_match( '/(?:javascript\s*:|data\s*:\s*text\/html|<\?|\[[a-z][a-z0-9_:-]*(?=[\]\s\/]))/i', html_entity_decode( $value ) ) || ( str_contains( $value, '<' ) && wp_kses_post( $value ) !== $value ) ) ) {
				return false;
			}
		}
		return true;
	}
}
