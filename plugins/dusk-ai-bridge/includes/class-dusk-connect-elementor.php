<?php
/**
 * Discover Elementor schemas and save supported native page layouts.
 *
 * @package Dusk_AI_Bridge
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Uses the installed Elementor document and revision APIs for native layouts. */
class Dusk_Connect_Elementor {

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		// Routes are exposed only through the scoped local operation catalog.
	}

	/**
	 * Restore a saved native revision under the same lock as layout updates.
	 *
	 * @param int    $id The Elementor document ID.
	 * @param int    $revision_id The WordPress revision to restore.
	 * @param string $digest The last observed document digest.
	 * @return array|WP_Error The restored document and its pre-restore snapshot, or an error.
	 */
	public function restore_revision( int $id, int $revision_id, string $digest ): array|WP_Error {
		$available = $this->elementor_check();
		if ( is_wp_error( $available ) ) {
			return $available;
		}
		$post = \Dusk\Connect\LocalContent::post( $id, 'edit_post' );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$permission = \Dusk\Connect\LocalContent::publication( $post->post_type, $post->post_status, $post );
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		$revision = wp_get_post_revision( $revision_id );
		if ( ! $revision || $revision->post_parent !== $id || wp_is_post_autosave( $revision ) ) {
			return \Dusk\Connect\LocalPlugin::error( 'revision_not_found', __( 'No saved revision matches this document.', 'dusk-ai-bridge' ), 404 );
		}
		$elements = get_post_meta( $revision_id, '_elementor_data', true );
		if ( ! is_string( $elements ) || strlen( $elements ) > 4 * MB_IN_BYTES || self::elements_meta_is_empty( $elements ) ) {
			return \Dusk\Connect\LocalPlugin::error( 'no_elementor_data', __( 'This revision has no readable Elementor layout.', 'dusk-ai-bridge' ), 422 );
		}

		return \Dusk\Connect\LocalSnapshots::write(
			$id,
			$digest,
			static function () use ( $id, $revision_id, $elements ): array|WP_Error {
				$current = \Dusk\Connect\LocalContent::post( $id, 'edit_post' );
				if ( is_wp_error( $current ) ) {
					return $current;
				}
				if ( 'builder' !== get_post_meta( $id, '_elementor_edit_mode', true )
					|| \Dusk\Connect\LocalContent::other_builder( $id, $current->post_content )
					|| self::elementor_refuses_edit( $id ) ) {
					return self::save_refused( __( 'Nothing on the post was changed.', 'dusk-ai-bridge' ) );
				}
				$permission = \Dusk\Connect\LocalContent::publication( $current->post_type, $current->post_status, $current );
				if ( is_wp_error( $permission ) ) {
					return $permission;
				}
				$locked = self::post_lock_conflict( $id );
				if ( is_wp_error( $locked ) ) {
					return $locked;
				}
				// Core may save a new revision before Elementor reads the original revision's metadata.
				$keep   = static fn ( $limit, WP_Post $post ) => $id === $post->ID ? -1 : $limit;
				$filter = "wp_{$current->post_type}_revisions_to_keep";
				add_filter( $filter, $keep, PHP_INT_MAX, 2 );
				try {
					$restored = wp_restore_post_revision( $revision_id );
				} finally {
					remove_filter( $filter, $keep, PHP_INT_MAX );
				}
				if ( $restored !== $id ) {
					return \Dusk\Connect\LocalPlugin::error( 'restore_failed', __( 'WordPress refused the restore.', 'dusk-ai-bridge' ), 500 );
				}
				// Elementor's native revision callback also restores the associated layout metadata.
				delete_post_meta( $id, '_elementor_css' );
				delete_post_meta( $id, '_elementor_element_cache' );
				$updated = get_post( $id );
				if ( ! $updated || get_post_meta( $id, '_elementor_data', true ) !== $elements ) {
					return \Dusk\Connect\LocalPlugin::error( 'restore_incomplete', __( 'WordPress altered some backup data. Check the document before making further changes.', 'dusk-ai-bridge' ), 409 );
				}
				return array(
					'id'                   => $id,
					'restored_revision_id' => $revision_id,
					'revision'             => \Dusk\Connect\LocalSnapshots::digest( $updated ),
				);
			}
		);
	}

	public function register_routes( callable $register ) {
		$ns = 'dusk-ai-bridge/v1';

		$register(
			$ns,
			'/elementor/widgets',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'list_widgets' ),
				'permission_callback' => array( $this, 'can_edit_posts' ),
				'args'                => array(),
			)
		);

		$register(
			$ns,
			'/elementor/schema',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_schema' ),
				'permission_callback' => array( $this, 'can_edit_posts' ),
				'args'                => array(
					'slug'   => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_key',
					),
					'names'  => array(
						'type'              => 'string',
						'required'          => false,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'prefix' => array(
						'type'              => 'string',
						'required'          => false,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		$register(
			$ns,
			'/elementor/style-schema',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_style_schema' ),
				'permission_callback' => array( $this, 'can_edit_posts' ),
				'args'                => array(
					'names'  => array(
						'type'              => 'string',
						'required'          => false,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'prefix' => array(
						'type'              => 'string',
						'required'          => false,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		$register(
			$ns,
			'/elementor/save-page',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'save_page' ),
				'permission_callback' => array( $this, 'can_save_page' ),
				'args'                => array(
					'id'            => array(
						'type'              => 'integer',
						'required'          => false,
						'sanitize_callback' => 'absint',
					),
					'title'         => array(
						'type'              => 'string',
						'required'          => false,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'post_type'     => array(
						'type'              => 'string',
						'default'           => 'page',
						'sanitize_callback' => 'sanitize_key',
					),
					'status'        => array(
						'type'              => 'string',
						'required'          => false,
						'sanitize_callback' => 'sanitize_key',
					),
					'template_type' => array(
						'type'              => 'string',
						'required'          => false,
						'sanitize_callback' => 'sanitize_key',
					),
					'page_template' => array(
						'type'              => 'string',
						'required'          => false,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'data'          => array(
						'type'     => 'array',
						'required' => true,
					),
					'dry_run'       => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);
	}

	// ------------------------------------------------------------------
	// Permission callbacks
	// ------------------------------------------------------------------

	public function can_edit_posts() {
		return current_user_can( 'edit_posts' ) ? true : $this->missing_capability_error( 'edit_posts' );
	}

	/**
	 * save-page checks the post it writes, not only edit_posts (WordPress.org review 11-17, #1624): edit_post on an
	 * existing post, and the publish capability when the request sets a published status; on a new post, the post type's
	 * create capability, and publish since a new page publishes by default. save_page() checks the same again.
	 */
	public function can_save_page( $request ) {
		$base = $this->can_edit_posts();
		if ( true !== $base ) {
			return $base;
		}
		$id     = (int) $request->get_param( 'id' );
		$status = (string) $request->get_param( 'status' );
		if ( $id ) {
			$post = get_post( $id );
			return $post ? $this->check_post_caps( $post->post_type, 'update', $id, '' !== $status ? $status : null ) : self::post_not_found( $id );
		}
		$post_type = (string) $request->get_param( 'post_type' );
		return $this->check_post_caps( '' !== $post_type ? $post_type : 'page', 'create', null, '' !== $status ? $status : 'publish' );
	}

	private static function post_not_found( $id ) {
		/* translators: %d: post ID */
		return new WP_Error( 'not_found', sprintf( __( 'Post #%d does not exist on this site.', 'dusk-ai-bridge' ), (int) $id ), Dusk_Connect_Error_Contract::data( 'not_found', false, array( 'status' => 404 ) ) );
	}

	/**
	 * Build a WP_Error naming the missing capability, instead of returning a
	 * bare `false` (WordPress's generic "Sorry, you are not allowed to do
	 * that" 403/401 tells the AI nothing it can act on).
	 */
	private function missing_capability_error( $capability ) {
		return new WP_Error(
			'dusk_connect_missing_capability',
			sprintf(
				/* translators: %s: WordPress capability name, e.g. edit_posts */
				__( 'This action requires the WordPress capability "%s", which the connected account does not have. Administrators have it by default — reconnect with an account that has this capability for full access.', 'dusk-ai-bridge' ),
				$capability
			),
			Dusk_Connect_Error_Contract::data(
				'capability_role',
				false,
				array(
					'status'     => rest_authorization_required_code(),
					'capability' => $capability,
				)
			)
		);
	}

	/**
	 * Per-post-type capability check.
	 *
	 * Each write route's permission_callback runs it, and the handler runs it
	 * again: `documents->create()`, `wp_insert_post`, and `wp_update_post` do
	 * not enforce caps on their own. Without this guard a Contributor could
	 * create a published `page` despite lacking `edit_pages` / `publish_pages`.
	 *
	 * @param string      $post_type  Slug.
	 * @param string      $action     'create' | 'update'.
	 * @param int|null    $post_id    Required for update.
	 * @param string|null $new_status Status the request is moving toward; 'publish' triggers the publish-cap check.
	 * @return true|WP_Error
	 */
	private function check_post_caps( $post_type, $action, $post_id = null, $new_status = null ) {
		$pt_obj = get_post_type_object( $post_type );
		if ( ! $pt_obj ) {
			return new WP_Error(
				'invalid_post_type',
				sprintf(
				/* translators: %s: post type slug */
					__( 'Unknown post type: %s', 'dusk-ai-bridge' ),
					$post_type
				),
				Dusk_Connect_Error_Contract::data( 'invalid_input', false, array( 'status' => 400 ) )
			);
		}
		if ( 'create' === $action ) {
			if ( ! current_user_can( $pt_obj->cap->create_posts ) ) {
				return new WP_Error(
					'forbidden',
					sprintf(
					/* translators: %s: post type label */
						__( 'You do not have permission to create %s.', 'dusk-ai-bridge' ),
						$pt_obj->labels->name
					),
					Dusk_Connect_Error_Contract::data( 'capability_role', false, array( 'status' => 403 ) )
				);
			}
		} elseif ( ! current_user_can( 'edit_post', $post_id ) ) {
				return new WP_Error(
					'forbidden',
					sprintf(
					/* translators: %d: post ID */
						__( 'You do not have permission to edit post #%d.', 'dusk-ai-bridge' ),
						$post_id
					),
					Dusk_Connect_Error_Contract::data( 'capability_cpt_mapping', false, array( 'status' => 403 ) )
				);
		}
		if ( in_array( $new_status, array( 'publish', 'private', 'future' ), true ) && ! current_user_can( $pt_obj->cap->publish_posts ) ) {
			return new WP_Error(
				'forbidden_publish',
				sprintf(
				/* translators: %s: post type label */
					__( 'You do not have permission to publish %s.', 'dusk-ai-bridge' ),
					$pt_obj->labels->name
				),
				Dusk_Connect_Error_Contract::data( 'capability_role', false, array( 'status' => 403 ) )
			);
		}
		return true;
	}

	// ------------------------------------------------------------------
	// Helpers
	// ------------------------------------------------------------------

	/**
	 * Run $fn; on exception push a warning onto $warnings. Returns $fn's value or null on failure.
	 * Used so the response always tells the AI WHICH non-fatal sub-step failed instead of swallowing it.
	 */
	/**
	 * Document::save with fatal containment. Elementor's save pipeline compiles
	 * atomic CSS inline (after_save hook); malformed v4 props (e.g. a bare number
	 * where a {$$type:"number"} transformable is required) throw a PHP Error there,
	 * AFTER the post row exists — without cleanup every failed save orphans a
	 * broken page. $created_id > 0 means this request created the post and it
	 * should be removed on failure.
	 */
	/**
	 * Pure decision: given what was asked and what is stored on the post and
	 * on its newest autosave/revision, is the save real? Empty stored data for
	 * a non-empty request is the #95 wrong-success; an empty autosave beside
	 * good post data is what makes the editor open blank.
	 */
	public static function saved_elements_verdict( array $requested, $post_meta, $autosave_meta ) {
		if ( empty( $requested ) ) {
			return 'ok';
		}
		$post_empty     = self::elements_meta_is_empty( $post_meta );
		$autosave_empty = null !== $autosave_meta && self::elements_meta_is_empty( $autosave_meta );
		if ( $post_empty ) {
			return 'post_empty';
		}
		return $autosave_empty ? 'autosave_empty' : 'ok';
	}

	public static function elements_meta_is_empty( $meta ) {
		if ( is_array( $meta ) ) {
			return empty( $meta );
		}
		$raw = trim( (string) $meta );
		if ( '' === $raw ) {
			return true;
		}
		$decoded = json_decode( $raw, true );
		return is_array( $decoded ) ? empty( $decoded ) : false;
	}

	/**
	 * Re-read after Document::save; repair the two known shapes, then refuse
	 * to report success on anything still empty.
	 */
	private function verify_saved_elements( $id, array $data, array &$warnings ) {
		$post_meta = get_post_meta( $id, '_elementor_data', true );
		$autosave  = function_exists( 'wp_get_post_autosave' ) ? wp_get_post_autosave( $id ) : false;
		$auto_meta = $autosave ? get_post_meta( $autosave->ID, '_elementor_data', true ) : null;
		$verdict   = self::saved_elements_verdict( $data, $post_meta, $auto_meta );

		if ( 'post_empty' === $verdict ) {
			// Write the structure the request carried straight onto the post;
			// Elementor expects the JSON text with slashes preserved.
			update_post_meta( $id, '_elementor_data', wp_slash( wp_json_encode( $data ) ) );
			$post_meta  = get_post_meta( $id, '_elementor_data', true );
			$warnings[] = array(
				'code'    => 'elementor_data_repaired',
				'message' => __( 'Elementor saved empty element data; the page structure was written directly.', 'dusk-ai-bridge' ),
				'context' => "post_id={$id}",
			);
			$verdict    = self::saved_elements_verdict( $data, $post_meta, $auto_meta );
		}
		if ( 'autosave_empty' === $verdict && $autosave ) {
			wp_delete_post_revision( $autosave->ID );
			$warnings[] = array(
				'code'    => 'elementor_empty_autosave_removed',
				'message' => __( 'An empty Elementor autosave was removed so the editor loads the saved page instead of a blank one.', 'dusk-ai-bridge' ),
				'context' => "autosave_id={$autosave->ID}",
			);
			$verdict    = 'ok';
		}
		if ( 'ok' !== $verdict ) {
			return new WP_Error(
				'elementor_data_empty',
				__( 'Elementor reported the save but the page has no element data afterwards, even after writing it directly. The page was not saved as requested; check the Elementor version and the site error log before retrying.', 'dusk-ai-bridge' ),
				Dusk_Connect_Error_Contract::data(
					'wp_core',
					false,
					array(
						'status'  => 500,
						'post_id' => (int) $id,
					)
				)
			);
		}
		return true;
	}

	private function save_document( $document, array $data, int $created_id ) {
		try {
			$saved = $document->save( array( 'elements' => $data ) );
			// Document::save() returns false, having saved nothing, when Elementor won't let the current user edit the post.
			if ( false === $saved ) {
				if ( $created_id > 0 ) {
					wp_delete_post( $created_id, true );
				}
				return self::save_refused( $created_id > 0 ? __( 'The post it created has been deleted.', 'dusk-ai-bridge' ) : __( 'The existing post kept its previous layout.', 'dusk-ai-bridge' ) );
			}
			return $saved;
		} catch ( \Throwable ) {
			if ( $created_id > 0 ) {
				wp_delete_post( $created_id, true );
			}
			return new WP_Error(
				'elementor_save_fatal',
				__( 'WordPress or a builder could not complete the operation.', 'dusk-ai-bridge' ),
				Dusk_Connect_Error_Contract::data( 'invalid_input', false, array( 'status' => 400 ) )
			);
		}
	}

	/**
	 * Elementor's own edit check, the one Document::save() runs (Role Manager, post type, trash). An update asks it
	 * before writing anything, so a refusal leaves the title, status and document type as they were.
	 */
	private static function elementor_refuses_edit( $post_id ) {
		return ! \Elementor\User::is_current_user_can_edit( $post_id );
	}

	/**
	 * Validate the result of the installed Elementor document factory.
	 *
	 * @param mixed $result Factory result. Elementor can return a WordPress error for unsupported document types.
	 * @return \Elementor\Core\Base\Document|WP_Error The usable document, or a request error.
	 */
	private static function created_document( mixed $result ): \Elementor\Core\Base\Document|WP_Error {
		if ( $result instanceof WP_Error || $result instanceof \Elementor\Core\Base\Document ) {
			return $result;
		}
		return new WP_Error( 'document_create_failed', __( 'Could not initialize Elementor document.', 'dusk-ai-bridge' ), Dusk_Connect_Error_Contract::data( 'wp_core', false, array( 'status' => 500 ) ) );
	}

	private static function save_refused( $outcome ) {
		return new WP_Error(
			'elementor_save_refused',
			sprintf(
				/* translators: %s: what happened to the post. */
				__( 'Elementor refused to save this layout for the connected user, so it was not saved. Elementor does this when the user\'s role is excluded under Elementor > Role Manager, when Elementor is not enabled for this post type (Elementor > Settings), or when the post is in the trash. %s', 'dusk-ai-bridge' ),
				$outcome
			),
			Dusk_Connect_Error_Contract::data( 'capability_role', false, array( 'status' => 403 ) )
		);
	}

	private function try_step( array &$warnings, callable $callback, string $code, string $context = '' ) {
		try {
			return $callback();
		} catch ( \Throwable ) {
			$warnings[] = array(
				'code'    => $code,
				'message' => __( 'WordPress or a builder could not complete the operation.', 'dusk-ai-bridge' ),
				'context' => $context,
			);
			return null;
		}
	}

	private static function invalid_elements( array $errors ) {
		$lines = array();
		foreach ( array_slice( $errors, 0, 5 ) as $error ) {
			$lines[] = $error['path'] . ( null !== $error['id'] ? ' (id ' . $error['id'] . ')' : '' ) . ': ' . $error['message'];
		}
		/* translators: 1: number of problems, 2: the first few, one per line */
		$message = sprintf( __( 'Nothing was saved: %1$d problem(s) in data. Fix them and send the whole call again (dry_run: true checks without saving).%2$s', 'dusk-ai-bridge' ), count( $errors ), "\n- " . implode( "\n- ", $lines ) );
		return new WP_Error(
			'invalid_elements',
			$message,
			Dusk_Connect_Error_Contract::data(
				'invalid_input',
				false,
				array(
					'status' => 400,
					'errors' => $errors,
				)
			)
		);
	}

	private function elementor_check() {
		if ( ! class_exists( '\Elementor\Plugin' ) ) {
			return new WP_Error( 'elementor_inactive', __( 'Elementor is not active on this site.', 'dusk-ai-bridge' ), Dusk_Connect_Error_Contract::data( 'not_supported', false, array( 'status' => 404 ) ) );
		}
		return true;
	}

	// ------------------------------------------------------------------
	// GET /elementor/widgets
	// ------------------------------------------------------------------

	public function list_widgets() {
		$check = $this->elementor_check();
		if ( is_wp_error( $check ) ) {
			return $check;
		}

		$out = array();

		foreach ( \Elementor\Plugin::$instance->widgets_manager->get_widget_types() as $slug => $widget ) {
			$out[] = array(
				'slug'       => $slug,
				'title'      => $widget->get_title(),
				'categories' => $widget->get_categories(),
				'is_pro'     => 0 === strpos( get_class( $widget ), 'ElementorPro\\' ),
				'kind'       => 'widget',
				'atomic'     => $this->is_atomic( $widget ),
			);
		}

		foreach ( \Elementor\Plugin::$instance->elements_manager->get_element_types() as $slug => $element ) {
			$atomic = $this->is_atomic( $element );
			if ( ! $atomic && ! in_array( $slug, array( 'container', 'section', 'column' ), true ) ) {
				continue;
			}
			$out[] = array(
				'slug'       => $slug,
				'title'      => $element->get_title(),
				'categories' => $atomic ? array( 'v4-elements', 'structural' ) : array( 'structural' ),
				'is_pro'     => false,
				'kind'       => 'element',
				'atomic'     => $atomic,
			);
		}

		return rest_ensure_response(
			array(
				'elementor_version' => defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : null,
				'count'             => count( $out ),
				'items'             => $out,
			)
		);
	}

	// ------------------------------------------------------------------
	// GET /elementor/schema
	// ------------------------------------------------------------------

	public function get_schema( $request ) {
		$check = $this->elementor_check();
		if ( is_wp_error( $check ) ) {
			return $check;
		}

		$slug    = (string) $request->get_param( 'slug' );
		$element = '' !== $slug ? \Elementor\Plugin::$instance->widgets_manager->get_widget_types( $slug ) : null;
		$kind    = 'widget';
		if ( '' !== $slug && ! $element instanceof \Elementor\Element_Base ) {
			$element = \Elementor\Plugin::$instance->elements_manager->get_element_types( $slug );
			$kind    = 'element';
		}
		if ( ! $element instanceof \Elementor\Element_Base ) {
			/* translators: %s: widget or element slug. */
			return new WP_Error( 'unknown_slug', sprintf( __( 'No widget or element registered for slug "%s".', 'dusk-ai-bridge' ), $slug ), Dusk_Connect_Error_Contract::data( 'not_found', false, array( 'status' => 404 ) ) );
		}

		$ui_only_types = array( 'section', 'tab', 'heading', 'notice', 'raw_html', 'deprecated_notice', 'alert' );

		$names_param  = (string) $request->get_param( 'names' );
		$prefix_param = (string) $request->get_param( 'prefix' );

		$names = '' !== $names_param ? array_filter( array_map( 'trim', explode( ',', $names_param ) ) ) : array();
		$mode  = ! empty( $names ) ? 'targeted' : ( '' !== $prefix_param ? 'prefix' : 'discovery' );

		$atomic_schema = array( get_class( $element ), 'get_props_schema' );
		if ( is_callable( $atomic_schema ) ) {
			$props = $this->serialize_prop_schema( $atomic_schema(), $mode, $names, $prefix_param );
			return rest_ensure_response(
				array(
					'slug'              => $slug,
					'kind'              => $kind,
					'title'             => $element->get_title(),
					'is_pro'            => 0 === strpos( get_class( $element ), 'ElementorPro\\' ),
					'atomic'            => true,
					'elementor_version' => defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : null,
					'mode'              => $mode,
					'count'             => count( $props ),
					'props'             => $props,
					'note'              => 'Atomic (v4) element. Settings values are transformable: {"$$type":"<type>","value":...} where <type> is each prop\'s type key. Visual styling does NOT go in settings — it goes in the element\'s `styles` local classes (see /elementor/style-schema for valid style props) referenced from the `classes` setting. See the elementor skill.',
				)
			);
		}

		$controls = array();
		foreach ( $element->get_controls() as $control ) {
			if ( empty( $control['name'] ) || empty( $control['type'] ) ) {
				continue;
			}
			if ( in_array( $control['type'], $ui_only_types, true ) ) {
				continue;
			}
			if ( 'targeted' === $mode && ! in_array( $control['name'], $names, true ) ) {
				continue;
			}
			if ( 'prefix' === $mode && 0 !== strpos( $control['name'], $prefix_param ) ) {
				continue;
			}

			$entry = array(
				'name' => $control['name'],
				'type' => $control['type'],
			);

			if ( 'discovery' !== $mode ) {
				if ( isset( $control['default'] ) && '' !== $control['default'] && array() !== $control['default'] ) {
					$entry['default'] = $control['default'];
				}
				if ( ! empty( $control['responsive'] ) ) {
					$entry['responsive'] = true;
				}
				if ( ! empty( $control['condition'] ) ) {
					$entry['condition'] = $control['condition'];
				}
				if ( ! empty( $control['conditions'] ) ) {
					$entry['conditions'] = $control['conditions'];
				}
				if ( ! empty( $control['options'] ) && is_array( $control['options'] ) ) {
					$entry['options'] = array_values(
						array_filter( array_keys( $control['options'] ), static fn ( int|string $option ): bool => '' !== (string) $option )
					);
				}
				if ( ! empty( $control['groupPrefix'] ) ) {
					$entry['group_prefix'] = $control['groupPrefix'];
				} elseif ( ! empty( $control['group_prefix'] ) ) {
					$entry['group_prefix'] = $control['group_prefix'];
				}
			}

			$controls[] = $entry;
		}

		return rest_ensure_response(
			array(
				'slug'              => $slug,
				'kind'              => $kind,
				'title'             => $element->get_title(),
				'is_pro'            => 0 === strpos( get_class( $element ), 'ElementorPro\\' ),
				'elementor_version' => defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : null,
				'mode'              => $mode,
				'count'             => count( $controls ),
				'controls'          => $controls,
				'note'              => 'Returns atomic controls registered on the widget/element. Group-control sub-fields (typography_*, background_overlay_*, border_*, box_shadow_*, text_shadow_*) are NOT included — they are platform-level conventions; see the elementor skill for the activator pattern and field names.',
			)
		);
	}

	// ------------------------------------------------------------------
	// GET /elementor/style-schema
	// ------------------------------------------------------------------

	public function get_style_schema( $request ) {
		$check = $this->elementor_check();
		if ( is_wp_error( $check ) ) {
			return $check;
		}

		if ( ! class_exists( '\Elementor\Modules\AtomicWidgets\Styles\Style_Schema' ) ) {
			return new WP_Error( 'atomic_unavailable', __( 'This Elementor version has no atomic style schema (requires Elementor 4.x).', 'dusk-ai-bridge' ), Dusk_Connect_Error_Contract::data( 'not_supported', false, array( 'status' => 404 ) ) );
		}

		$names_param  = (string) $request->get_param( 'names' );
		$prefix_param = (string) $request->get_param( 'prefix' );
		$names        = '' !== $names_param ? array_filter( array_map( 'trim', explode( ',', $names_param ) ) ) : array();
		$mode         = ! empty( $names ) ? 'targeted' : ( '' !== $prefix_param ? 'prefix' : 'discovery' );

		$props = $this->serialize_prop_schema( \Elementor\Modules\AtomicWidgets\Styles\Style_Schema::get(), $mode, $names, $prefix_param );

		return rest_ensure_response(
			array(
				'elementor_version' => defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : null,
				'mode'              => $mode,
				'count'             => count( $props ),
				'props'             => $props,
				'note'              => 'Props allowed inside a style variant\'s `props` (local element styles and global classes). Values are transformable: {"$$type":"<type>","value":...}. Variants carry meta {breakpoint: desktop|tablet|mobile|..., state: null|hover|focus|active}.',
			)
		);
	}

	// ------------------------------------------------------------------
	// Atomic (v4) prop schema serialization
	// ------------------------------------------------------------------

	private function is_atomic( $element ) {
		return method_exists( $element, 'get_props_schema' );
	}

	private function serialize_prop_schema( array $schema, $mode, array $names, $prefix ) {
		$out = array();

		foreach ( $schema as $name => $prop ) {
			if ( 'targeted' === $mode && ! in_array( $name, $names, true ) ) {
				continue;
			}
			if ( 'prefix' === $mode && 0 !== strpos( $name, $prefix ) ) {
				continue;
			}

			$entry = array(
				'name' => $name,
				'type' => $prop::get_key(),
			);

			// Unions wrap the real prop types (e.g. string|dynamic); surface the members.
			if ( method_exists( $prop, 'get_prop_types' ) ) {
				$members        = $prop->get_prop_types();
				$entry['types'] = array_keys( $members );
				$primary        = reset( $members );
				if ( $primary ) {
					$prop = $primary;
				}
			}

			if ( 'discovery' !== $mode ) {
				$serialized = $prop->jsonSerialize();
				if ( isset( $serialized['kind'] ) ) {
					$entry['kind'] = $serialized['kind'];
				}
				if ( isset( $serialized['default'] ) ) {
					$entry['default'] = $serialized['default'];
				}
				$settings = isset( $serialized['settings'] ) ? (array) $serialized['settings'] : array();
				if ( ! empty( $settings['enum'] ) ) {
					$entry['options'] = array_values( $settings['enum'] );
				}
				if ( ! empty( $settings['required'] ) ) {
					$entry['required'] = true;
				}
				$meta = isset( $serialized['meta'] ) ? (array) $serialized['meta'] : array();
				if ( ! empty( $meta['description'] ) ) {
					$entry['description'] = $meta['description'];
				}
				if ( method_exists( $prop, 'get_shape' ) ) {
					$shape = array();
					foreach ( $prop->get_shape() as $key => $sub ) {
						$shape[ $key ] = $sub::get_key();
					}
					$entry['shape'] = $shape;
				}
			}

			$out[] = $entry;
		}

		return $out;
	}

	// ------------------------------------------------------------------
	// POST /elementor/save-page
	// ------------------------------------------------------------------

	/**
	 * Another user has this post open in the editor (#1488): refuse rather than overwrite their unsaved work.
	 * Core's post lock names who holds it; Elementor's own MCP guard (where present) also sees unsaved editor changes.
	 */
	private static function post_lock_conflict( $post_id ) {
		if ( ! function_exists( 'wp_check_post_lock' ) ) {
			require_once ABSPATH . 'wp-admin/includes/post.php';
		}
		$holder = wp_check_post_lock( $post_id );
		if ( $holder ) {
			$user = get_userdata( $holder );
			$name = $user && ! empty( $user->display_name ) ? $user->display_name : __( 'Another user', 'dusk-ai-bridge' );
			/* translators: %s: the display name of the user editing the post. */
			$message = sprintf( __( '%s is editing this page in WordPress right now. Nothing was saved, so their unsaved changes are safe. Try again once they have saved their changes or left the editor.', 'dusk-ai-bridge' ), $name );
			return new WP_Error(
				'post_locked',
				$message,
				Dusk_Connect_Error_Contract::data(
					'wp_core',
					true,
					array(
						'status'    => 409,
						'locked_by' => (int) $holder,
					)
				)
			);
		}
		$guard = apply_filters( 'elementor/mcp/pre_execute_guard', null, array( 'post_id' => $post_id ) );
		if ( is_wp_error( $guard ) ) {
			$message = __( 'Someone has unsaved changes to this page open in the Elementor editor. Nothing was saved. Try again once they have saved or discarded their changes.', 'dusk-ai-bridge' );
			return new WP_Error(
				'post_locked',
				$message,
				Dusk_Connect_Error_Contract::data(
					'wp_core',
					true,
					array(
						'status'          => 409,
						'elementor_guard' => $guard->get_error_code(),
					)
				)
			);
		}
		return null;
	}

	/**
	 * Before save-page overwrites a published page (#1489): keep it as a WordPress revision with its Elementor data and
	 * page settings, as Elementor's History > Revisions does, so the WordPress editor can restore them.
	 * Returns the revision id, or null (with a warning when revisions are off).
	 */
	private static function snapshot_published_page( $post, array &$warnings ) {
		// A page with no Elementor layout yet has none to put back; core's revisions keep its content.
		if ( 'publish' !== $post->post_status || self::elements_meta_is_empty( get_post_meta( $post->ID, '_elementor_data', true ) ) ) {
			return null;
		}
		// Elementor copies its meta onto a new revision of a page built with it; the snapshot copies it as well, either way.
		$revision_id = Dusk_Connect_Revision_Guard::snapshot( $post, array( '_elementor_data', '_elementor_page_settings', '_wp_page_template' ) );
		if ( ! $revision_id ) {
			$warnings[] = array(
				'code'    => 'undo_unavailable',
				'message' => __( 'WordPress did not store a revision of the previous layout.', 'dusk-ai-bridge' ),
				'context' => 'post_id=' . (int) $post->ID,
			);
		}
		return $revision_id;
	}

	/** An error after the snapshot still hands back the way to undo what was written before it (#1489). */
	private static function with_undo_id( $error, $undo_id ) {
		// A revision limit of 1 can already have pruned the copy by the time the save fails.
		if ( $undo_id && get_post( $undo_id ) ) {
			$data = $error->get_error_data();
			$error->add_data( array_merge( is_array( $data ) ? $data : array(), array( 'undo_revision_id' => (int) $undo_id ) ) );
		}
		return $error;
	}

	public function save_page( $request ) {
		$check = $this->elementor_check();
		if ( is_wp_error( $check ) ) {
			return $check;
		}

		$id            = $request->get_param( 'id' );
		$title         = $request->get_param( 'title' );
		$post_type     = $request->get_param( 'post_type' );
		$status        = $request->get_param( 'status' );
		$template_type = $request->get_param( 'template_type' );
		$page_template = $request->get_param( 'page_template' );
		$data          = $request->get_param( 'data' );

		if ( ! is_array( $data ) ) {
			return new WP_Error( 'invalid_data', __( 'The `data` parameter must be an array of root Elementor elements.', 'dusk-ai-bridge' ), Dusk_Connect_Error_Contract::data( 'invalid_input', false, array( 'status' => 400 ) ) );
		}

		$code_post = Dusk_Connect_Code_Snippet::code_post_write_error( $post_type, (int) $id );
		if ( $code_post ) {
			return $code_post;
		}

		// Checked before anything is written: a bad tree used to surface as a fatal after the post existed.
		$invalid = Dusk_Connect_Elementor_Validator::validate( $data, $template_type ? $template_type : ( $id ? (string) get_post_meta( $id, '_elementor_template_type', true ) : '' ) );
		if ( $invalid ) {
			return self::invalid_elements( $invalid );
		}
		if ( $request->get_param( 'dry_run' ) ) {
			return rest_ensure_response(
				array(
					'dry_run' => true,
					'valid'   => true,
					'errors'  => array(),
					'message' => __( 'The elements are valid. Nothing was saved. Only the elements and your permissions were checked: the post itself and a new page\'s title are checked when you send the call without dry_run.', 'dusk-ai-bridge' ),
				)
			);
		}

		$warnings = array();
		$document = null;
		$undo_id  = null;
		// Defaults belong to creates; an update keeps the post's status and document type unless the caller sets them.
		if ( ! $id ) {
			$status        = $status ? $status : 'publish';
			$template_type = $template_type ? $template_type : 'wp-page';
		} elseif ( ! $template_type ) {
			$template_type = (string) get_post_meta( $id, '_elementor_template_type', true );
			$template_type = $template_type ? $template_type : 'wp-page';
		}

		if ( $id ) {
			$post = get_post( $id );
			if ( ! $post ) {
				return new WP_Error( 'not_found', __( 'Post not found.', 'dusk-ai-bridge' ), Dusk_Connect_Error_Contract::data( 'not_found', false, array( 'status' => 404 ) ) );
			}
			$cap_check = $this->check_post_caps( $post->post_type, 'update', $id, $status );
			if ( is_wp_error( $cap_check ) ) {
				return $cap_check;
			}
			$locked = self::post_lock_conflict( (int) $id );
			if ( $locked ) {
				return $locked;
			}
			if ( self::elementor_refuses_edit( (int) $id ) ) {
				return self::save_refused( __( 'Nothing on the post was changed.', 'dusk-ai-bridge' ) );
			}
			$undo_id = self::snapshot_published_page( $post, $warnings );
			$update  = array( 'ID' => $id );
			if ( $title ) {
				$update['post_title'] = $title;
			}
			if ( $status ) {
				$update['post_status'] = $status;
			}
			if ( count( $update ) > 1 ) {
				wp_update_post( Dusk_Connect_Content_Ops::keep_page_template( $update ) );
			}
			// Ensure mode is set in case caller is upgrading a non-Elementor post.
			update_post_meta( $id, '_elementor_edit_mode', 'builder' );
			update_post_meta( $id, '_elementor_template_type', $template_type );
			$document = \Elementor\Plugin::$instance->documents->get( $id, false );
		} else {
			if ( ! $title ) {
				return new WP_Error( 'missing_title', __( 'A `title` is required when creating a new page.', 'dusk-ai-bridge' ), Dusk_Connect_Error_Contract::data( 'invalid_input', false, array( 'status' => 400 ) ) );
			}
			$cap_check = $this->check_post_caps( $post_type, 'create', null, $status );
			if ( is_wp_error( $cap_check ) ) {
				return $cap_check;
			}
			// Elementor's documents->create() picks the right Document subclass for $template_type AND
			// sets up the post type + meta envelope in one call. Cleaner than wp_insert_post + meta.
			$document = self::created_document(
				\Elementor\Plugin::$instance->documents->create(
					$template_type,
					array(
						'post_title'  => $title,
						'post_status' => $status,
						'post_type'   => $post_type,
					)
				)
			);
			if ( is_wp_error( $document ) ) {
				return $document;
			}
			$id = $document->get_main_id();
		}

		if ( ! $document ) {
			return self::with_undo_id( new WP_Error( 'document_init_failed', __( 'Could not initialize Elementor document.', 'dusk-ai-bridge' ), Dusk_Connect_Error_Contract::data( 'not_supported', false, array( 'status' => 500 ) ) ), $undo_id );
		}

		// Document::save handles _elementor_data write, version stamp,
		// _elementor_element_cache invalidation, and CSS regen.
		$saved = $this->save_document( $document, $data, empty( $request['id'] ) ? $id : 0 );
		if ( is_wp_error( $saved ) ) {
			return self::with_undo_id( $saved, $undo_id );
		}
		// Elementor 4.2 can answer success while the document's data lands
		// empty (and an empty autosave/revision then wins in the editor).
		$verified = $this->verify_saved_elements( $id, $data, $warnings );
		if ( is_wp_error( $verified ) ) {
			return self::with_undo_id( $verified, $undo_id );
		}

		// Direct meta write, not Document::save(['settings'=>...]) — save_settings()
		// replaces _elementor_page_settings wholesale, wiping existing page settings on update.
		if ( $page_template ) {
			update_post_meta( $id, '_wp_page_template', $page_template );
			$known = array_unique(
				array_merge(
					array( 'default', 'elementor_header_footer', 'elementor_canvas' ),
					array_keys( wp_get_theme()->get_page_templates( get_post( $id ) ) )
				)
			);
			if ( ! in_array( $page_template, $known, true ) ) {
				$warnings[] = array(
					'code'    => 'unknown_page_template',
					/* translators: %s: page template file name. */
					'message' => sprintf( __( 'Page template "%s" is not registered by the active theme or Elementor; WordPress will render the default template instead.', 'dusk-ai-bridge' ), $page_template ),
					'context' => 'known: ' . implode( ', ', $known ),
				);
			}
		}

		// Explicit per-post CSS regen — Document::save sometimes loses the CSS
		// write in PHP-WASM environments. Cheap belt-and-suspenders that won't hurt elsewhere.
		$this->try_step(
			$warnings,
			function () use ( $id ) {
				\Elementor\Core\Files\CSS\Post::create( $id )->update();
			},
			'css_regen_failed',
			"post_id={$id}"
		);

		$response = array(
			'id'       => $id,
			'view_url' => get_permalink( $id ),
			'edit_url' => admin_url( 'post.php?post=' . $id . '&action=elementor' ),
			'warnings' => $warnings,
		);
		// A low revision limit can prune the copy as soon as the save's own revision lands.
		if ( ! empty( $undo_id ) && get_post( $undo_id ) ) {
			$response['undo_revision_id'] = $undo_id;
		} elseif ( ! empty( $undo_id ) ) {
			$response['warnings'][] = array(
				'code'    => 'undo_unavailable',
				'message' => __( 'The site revision limit removed the previous WordPress layout revision.', 'dusk-ai-bridge' ),
				'context' => 'post_id=' . (int) $id,
			);
		}
		return rest_ensure_response( $response );
	}
}
