<?php
/**
 * Scoped operations shared by REST and MCP transports.
 *
 * @package Dusk_AI_Bridge
 */

namespace Dusk\Connect;

defined( 'ABSPATH' ) || exit;

/** Dispatches registered builder and WordPress operations through the same scope policy. */
final class Catalog {
	private static ?array $operations = null;
	private static bool $executing    = false;

	public static function is_executing(): bool {
		return self::$executing;
	}

	public static function text( int $maximum, bool $required = false ): array {
		return array(
			'type'      => 'string',
			'maxLength' => $maximum,
			'required'  => $required,
		);
	}

	public static function integer( int $minimum, int $maximum, bool $required = false ): array {
		return array(
			'type'     => 'integer',
			'minimum'  => $minimum,
			'maximum'  => $maximum,
			'required' => $required,
		);
	}

	public static function operation( string $description, string $scope, array $args, callable $execute ): array {
		return array(
			'description' => $description,
			'scope'       => $scope,
			'args'        => $args,
			'execute'     => $execute,
		);
	}

	public static function all(): array {
		if ( null !== self::$operations ) {
			return self::$operations;
		}

		$id               = self::integer( 1, PHP_INT_MAX, true );
		$optional         = self::integer( 1, PHP_INT_MAX );
		$status           = array(
			'type' => 'string',
			'enum' => array( 'draft', 'pending', 'publish', 'private' ),
		);
		$type             = array(
			'type' => 'string',
			'enum' => LocalContent::TYPES,
		);
		$base             = array(
			'id'       => $optional,
			'title'    => self::text( 200, true ),
			'status'   => $status,
			'revision' => self::text( 64 ),
		);
		self::$operations = array(
			'site.info'                  => self::operation(
				__( 'Read WordPress versions and available page builders.', 'dusk-ai-bridge' ),
				'read',
				array(),
				array( SiteOperations::class, 'info' )
			),
			'themes.list'                => self::operation(
				__( 'List installed themes and identify the active theme.', 'dusk-ai-bridge' ),
				'read',
				array(),
				array( SiteOperations::class, 'themes' )
			),
			'content.list'               => self::operation(
				__( 'Find pages and posts accessible to the current account.', 'dusk-ai-bridge' ),
				'read',
				array(
					'type'   => $type,
					'search' => self::text( 120 ),
					'page'   => self::integer( 1, 200 ),
					'limit'  => self::integer( 1, 50 ),
				),
				array( LocalContent::class, 'list' )
			),
			'content.read'               => self::operation( __( 'Read a page or post and its current revision digest.', 'dusk-ai-bridge' ), 'read', array( 'id' => $id ), array( LocalContent::class, 'read' ) ),
			'content.save'               => self::operation(
				__( 'Save an ordinary post or page. Provide its revision digest when updating it.', 'dusk-ai-bridge' ),
				'write',
				$base + array(
					'type'    => $type,
					'content' => self::text( 1000000, true ),
				),
				array( LocalContent::class, 'save' )
			),
			'elementor.read'             => self::operation( __( 'Read the native Elementor tree for an editable document.', 'dusk-ai-bridge' ), 'read', array( 'id' => $id ), array( Legacy::class, 'read_elementor' ) ),
			'elementor.restore_revision' => self::operation(
				__( 'Restore a saved Elementor layout from a WordPress revision.', 'dusk-ai-bridge' ),
				'restore',
				array(
					'id'          => $id,
					'revision_id' => $id,
					'revision'    => self::text( 64, true ),
				),
				array( Legacy::class, 'restore_elementor_revision' )
			),
			'elementor.kit'              => self::operation( __( 'Read the active Elementor kit colors, typography and breakpoints.', 'dusk-ai-bridge' ), 'read', array(), array( ElementTree::class, 'kit' ) ),
			'elementor.edit_tree'        => self::operation(
				__( 'Insert, move, duplicate, remove or update a native Elementor element.', 'dusk-ai-bridge' ),
				'write',
				array(
					'id'         => $id,
					'revision'   => self::text( 64, true ),
					'action'     => array(
						'type'     => 'string',
						'required' => true,
						'enum'     => array( 'insert', 'move', 'duplicate', 'remove', 'update_settings' ),
					),
					'element_id' => self::text( 64 ),
					'parent_id'  => self::text( 64 ),
					'position'   => self::integer( 0, 1000 ),
					'element'    => array(
						'type'                 => 'object',
						'additionalProperties' => true,
					),
					'settings'   => array(
						'type'                 => 'object',
						'additionalProperties' => true,
					),
				),
				array( ElementTree::class, 'edit' )
			),
			'wpbakery.discover'          => self::operation( __( 'List registered WPBakery elements, or inspect a specific tag.', 'dusk-ai-bridge' ), 'read', array( 'tag' => self::text( 100 ) ), array( NativeBakery::class, 'discover' ) ),
			'wpbakery.read'              => self::operation( __( 'Read an editable document’s native WPBakery shortcodes.', 'dusk-ai-bridge' ), 'read', array( 'id' => $id ), array( NativeBakery::class, 'read' ) ),
			'wpbakery.save'              => self::operation(
				__( 'Save native rows, columns and supported WPBakery elements.', 'dusk-ai-bridge' ),
				'write',
				$base + array(
					'rows' => array(
						'type'     => 'array',
						'minItems' => 1,
						'maxItems' => 150,
						'items'    => array(
							'type'                 => 'object',
							'additionalProperties' => true,
						),
						'required' => true,
					),
				),
				array( NativeBakery::class, 'save' )
			),
			'snapshots.list'             => self::operation( __( 'List recovery snapshots for an editable document.', 'dusk-ai-bridge' ), 'read', array( 'id' => $id ), array( LocalSnapshots::class, 'list' ) ),
			'snapshots.restore'          => self::operation(
				__( 'Restore a verified snapshot for a document. This replaces its current contents.', 'dusk-ai-bridge' ),
				'restore',
				array(
					'id'          => $id,
					'snapshot_id' => self::text( 36, true ),
					'revision'    => self::text( 64, true ),
				),
				array( LocalSnapshots::class, 'restore' )
			),
			'media.upload'               => self::operation(
				__( 'Upload a JPEG, PNG, GIF, WebP or AVIF image through WordPress.', 'dusk-ai-bridge' ),
				'media',
				array(
					'name'   => self::text( 160, true ),
					'base64' => self::text( 4194304, true ),
					'alt'    => self::text( 240 ),
				),
				array( SiteOperations::class, 'image' )
			),
			'svg.sanitize'               => self::operation(
				__( 'Inspect and clean SVG markup using the bundled sanitizer. This does not publish it.', 'dusk-ai-bridge' ),
				'read',
				array( 'markup' => self::text( 524288, true ) ),
				array( SiteOperations::class, 'svg' )
			),
		) + Legacy::operations();
		return self::$operations;
	}

	public static function schema( array $args ): array {
		$properties = array();
		$required   = array();
		foreach ( $args as $name => $spec ) {
			if ( ! empty( $spec['required'] ) ) {
				$required[] = $name;
			}
			unset( $spec['required'], $spec['sanitize_callback'], $spec['validate_callback'] );
			$properties[ $name ] = $spec;
		}
		return array(
			'type'                 => 'object',
			'properties'           => array() === $properties ? (object) array() : $properties,
			'required'             => $required,
			'additionalProperties' => false,
		);
	}

	public static function execute( string $name, array $input ): mixed {
		$operation = self::all()[ $name ] ?? null;
		if ( ! $operation ) {
			return LocalPlugin::error( 'operation_missing', __( 'This operation is unavailable.', 'dusk-ai-bridge' ), 404 );
		}
		if ( ! LocalAuth::has( $operation['scope'] ) || ! current_user_can( 'read' ) ) {
			$error = LocalPlugin::error( 'scope_required', __( 'The connection lacks permission for this operation.', 'dusk-ai-bridge' ), 403 );
			self::audit( $name, $input, $error, 'denied' );
			return $error;
		}

		$schema = self::schema( $operation['args'] );
		if ( ! $operation['args'] && $input ) {
			return LocalPlugin::error( 'invalid_input', __( 'This operation does not accept arguments.', 'dusk-ai-bridge' ), 400 );
		}
		if ( $operation['args'] ) {
			$valid = rest_validate_value_from_schema( $input, $schema, 'arguments' );
			if ( is_wp_error( $valid ) ) {
				return LocalPlugin::error( 'invalid_input', $valid->get_error_message(), 400 );
			}
		}

		foreach ( $operation['args'] as $key => $spec ) {
			if ( ! array_key_exists( $key, $input ) && array_key_exists( 'default', $spec ) ) {
				$input[ $key ] = $spec['default'];
			}
			if ( array_key_exists( $key, $input ) ) {
				$input[ $key ] = isset( $spec['sanitize_callback'] ) ? $spec['sanitize_callback']( $input[ $key ] ) : rest_sanitize_value_from_schema( $input[ $key ], $spec, $key );
				if ( is_wp_error( $input[ $key ] ) ) {
					return LocalPlugin::error( 'invalid_input', $input[ $key ]->get_error_message(), 400 );
				}
			}
		}

		self::$executing = true;
		try {
			$result = ( $operation['execute'] )( $input );
		} catch ( \Throwable $exception ) {
			$result = LocalPlugin::error( 'operation_failed', __( 'WordPress or a builder could not complete the operation.', 'dusk-ai-bridge' ), 500 );
		} finally {
			self::$executing = false;
		}
		if ( in_array( $operation['scope'], array( 'write', 'restore' ), true ) && is_array( $result ) && ! empty( $result['id'] ) ) {
			LiveRefresh::changed( (int) $result['id'] );
		}
		if ( 'read' !== $operation['scope'] || is_wp_error( $result ) ) {
			$denied = is_wp_error( $result ) && in_array( (int) ( $result->get_error_data()['status'] ?? 0 ), array( 401, 403 ), true );
			self::audit( $name, $input, $result, $denied ? 'denied' : 'authorized' );
		}
		return $result;
	}

	private static function audit( string $name, array $input, mixed $result, string $permission ): void {
		$context   = LocalAuth::context();
		$requested = $input['id'] ?? null;
		$resource  = is_array( $result ) ? ( $result['id'] ?? null ) : null;
		// Record only server-selected metadata. Never serialize requests, post content, tokens or exception messages.
		$params = array(
			'client'     => $context['client'] ?? 'unknown',
			'connection' => $context['id'] ?? '',
			'resource'   => (int) ( $resource ?? ( is_scalar( $requested ) ? $requested : 0 ) ),
			'permission' => $permission,
			'snapshot'   => is_array( $result ) ? ( $result['snapshot_id'] ?? '' ) : ( $result instanceof \WP_Error ? ( $result->get_error_data()['snapshot_id'] ?? '' ) : '' ),
		);
		\Dusk_Connect_Audit_Log::log_execution(
			array(
				'operation'      => $name,
				'command'        => '',
				'params'         => $params,
				'result_summary' => is_wp_error( $result ) ? sanitize_key( $result->get_error_code() ) : 'ok',
			)
		);
	}
}
