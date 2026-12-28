<?php
/**
 * MCP request handling for the Streamable HTTP transport.
 *
 * @package Dusk_AI_Bridge
 */

namespace Dusk\Connect;

defined( 'ABSPATH' ) || exit;

/** Serves the authenticated JSON-RPC endpoint for external MCP clients. */
final class StreamableMcp {
	private const MODERN = '2026-07-28';
	private const LEGACY = array( '2025-11-25', '2025-06-18', '2025-03-26' );

	public static function handle( \WP_REST_Request $request ): \WP_REST_Response {
		if ( 'POST' !== $request->get_method() ) {
			$response = new \WP_REST_Response( null, 405 );
			$response->header( 'Allow', 'POST' );
			return $response;
		}
		$accept = $request->get_header( 'accept' );
		if ( $accept && ! str_contains( $accept, 'application/json' ) && ! str_contains( $accept, '*/*' ) ) {
			return self::fault( null, -32600, 'This endpoint returns application/json.', 406 );
		}

		$message = LocalRoutes::json_object( $request );
		$id      = $message['id'] ?? null;
		$method  = $message['method'] ?? '';
		$params  = $message['params'] ?? array();
		if ( null === $message || '2.0' !== ( $message['jsonrpc'] ?? '' )
			|| ! is_string( $method ) || '' === $method || ! is_array( $params )
			|| ( null !== $id && ! is_int( $id ) && ! is_string( $id ) ) ) {
			return self::fault( null, -32600, 'Invalid JSON-RPC request.', 400 );
		}
		if ( ! array_key_exists( 'id', $message ) ) {
			return str_starts_with( $method, 'notifications/' )
				? new \WP_REST_Response( null, 202 )
				: self::fault( null, -32600, 'A request ID is required.', 400 );
		}
		if ( null === $id ) {
			return self::fault( null, -32600, 'A valid request ID is required.', 400 );
		}

		$version = $request->get_header( 'mcp-protocol-version' );
		$modern  = self::MODERN === $version;
		if ( $version && ! $modern && ! in_array( $version, self::LEGACY, true ) ) {
			return self::fault(
				$id,
				-32022,
				'Unsupported protocol version.',
				400,
				array(
					'supported' => array_merge( array( self::MODERN ), self::LEGACY ),
					'requested' => $version,
				)
			);
		}
		if ( ( $modern || isset( $params['_meta']['io.modelcontextprotocol/protocolVersion'] ) ) && ! self::metadata_matches( $request, $method, $params, $version ) ) {
			return self::fault( $id, -32020, 'MCP headers are missing or do not match the request metadata.', 400 );
		}

		$result = match ( $method ) {
			'server/discover'          => $modern ? self::discovery() : LocalPlugin::error( 'rpc_method', 'Unknown JSON-RPC method.', 404 ),
			'initialize'               => self::initialize( $params ),
			'ping'                     => (object) array(),
			'tools/list'               => self::tools(),
			'tools/call'               => self::call( $params ),
			'resources/list'           => array(
				'resources' => array(
					array(
						'uri'      => 'dusk-ai-bridge://site/capabilities',
						'name'     => 'Site capabilities',
						'mimeType' => 'application/json',
					),
				),
			),
			'resources/templates/list' => array( 'resourceTemplates' => array() ),
			'resources/read'           => self::resource( $params ),
			'prompts/list'             => array(
				'prompts' => array(
					array(
						'name'        => 'edit_wordpress_page',
						'description' => 'Inspect a page and edit it through its native builder.',
					),
				),
			),
			'prompts/get'              => self::prompt( $params ),
			default                    => LocalPlugin::error( 'rpc_method', 'Unknown JSON-RPC method.', 404 ),
		};
		if ( is_wp_error( $result ) ) {
			$code = 'dusk_connect_rpc_method' === $result->get_error_code() ? -32601 : -32602;
			return self::fault( $id, $code, $result->get_error_message(), $modern && -32601 === $code ? 404 : 200 );
		}
		if ( $modern ) {
			$result = array( 'resultType' => 'complete' ) + (array) $result;
		}
		return new \WP_REST_Response(
			array(
				'jsonrpc' => '2.0',
				'id'      => $id,
				'result'  => $result,
			),
			200
		);
	}

	private static function discovery(): array {
		return array(
			'supportedVersions' => array( self::MODERN ),
			'capabilities'      => array(
				'tools'     => (object) array(),
				'resources' => (object) array(),
				'prompts'   => (object) array(),
			),
			'_meta'             => array(
				'io.modelcontextprotocol/serverInfo' => array(
					'name'    => 'dusk-ai-bridge',
					'title'   => 'DUSK AI Bridge',
					'version' => DUSK_CONNECT_FORK_VERSION,
				),
			),
			'instructions'      => 'Read the document and its revision first. Use native page-builder operations and include the revision when editing.',
		);
	}

	private static function metadata_matches( \WP_REST_Request $request, string $method, array $params, ?string $version ): bool {
		$meta = $params['_meta'] ?? array();
		if ( self::MODERN !== $version || ! is_array( $meta ) || ( $meta['io.modelcontextprotocol/protocolVersion'] ?? '' ) !== $version
			|| $method !== $request->get_header( 'mcp-method' ) ) {
			return false;
		}
		$key = match ( $method ) {
			'tools/call', 'prompts/get' => 'name',
			'resources/read'            => 'uri',
			default                     => '',
		};
		if ( '' === $key ) {
			return true;
		}
		$header = $request->get_header( 'mcp-name' );
		if ( is_string( $header ) && preg_match( '/^=\?base64\?([A-Za-z0-9+\/=]+)\?=$/D', $header, $match ) ) {
			$header = base64_decode( $match[1], true );
		}
		return is_string( $header ) && ( $params[ $key ] ?? null ) === $header;
	}

	private static function initialize( array $params ): array|\WP_Error {
		if ( ! is_string( $params['protocolVersion'] ?? null ) ) {
			return LocalPlugin::error( 'rpc_parameters', 'An MCP protocol version is required.', 400 );
		}
		return array(
			'protocolVersion' => in_array( $params['protocolVersion'], self::LEGACY, true ) ? $params['protocolVersion'] : self::LEGACY[0],
			'serverInfo'      => array(
				'name'    => 'dusk-ai-bridge',
				'title'   => 'DUSK AI Bridge',
				'version' => DUSK_CONNECT_FORK_VERSION,
			),
			'capabilities'    => array(
				'tools'     => (object) array(),
				'resources' => (object) array(),
				'prompts'   => (object) array(),
			),
		);
	}

	private static function tools(): array {
		$tools = array();
		foreach ( Catalog::all() as $name => $op ) {
			if ( ! LocalAuth::has( $op['scope'] ) ) {
				continue;
			}
			$tools[] = array(
				'name'         => $name,
				'description'  => $op['description'],
				'inputSchema'  => Catalog::schema( $op['args'] ),
				'outputSchema' => array( 'type' => 'object' ),
				'annotations'  => array(
					'readOnlyHint'    => 'read' === $op['scope'],
					'destructiveHint' => in_array( $op['scope'], array( 'write', 'restore' ), true ),
					'idempotentHint'  => 'read' === $op['scope'],
					'openWorldHint'   => false,
				),
			);
		}
		return array( 'tools' => $tools );
	}

	private static function call( array $params ): array|\WP_Error {
		$name = $params['name'] ?? '';
		$args = $params['arguments'] ?? array();
		if ( ! is_string( $name ) || ! isset( Catalog::all()[ $name ] ) || ! is_array( $args ) || ( $args && array_is_list( $args ) ) ) {
			return LocalPlugin::error( 'rpc_parameters', 'Provide a known tool and valid arguments.', 400 );
		}
		$result = Catalog::execute( $name, $args );
		if ( is_wp_error( $result ) ) {
			$data   = array(
				'code'    => $result->get_error_code(),
				'message' => $result->get_error_message(),
			);
			$backup = $result->get_error_data()['snapshot_id'] ?? '';
			if ( $backup ) {
				$data['snapshot_id'] = $backup;
			}
			return array(
				'isError' => true,
				'content' => array(
					array(
						'type' => 'text',
						'text' => (string) wp_json_encode( $data ),
					),
				),
			);
		}
		$data = is_array( $result ) && ! array_is_list( $result ) ? $result : array( 'result' => $result );
		return array(
			'structuredContent' => (object) $data,
			'content'           => array(
				array(
					'type' => 'text',
					'text' => (string) wp_json_encode( $data ),
				),
			),
		);
	}

	private static function resource( array $params ): array|\WP_Error {
		if ( 'dusk-ai-bridge://site/capabilities' !== ( $params['uri'] ?? '' ) ) {
			return LocalPlugin::error( 'rpc_resource', 'Unknown resource.', 404 );
		}
		$info = Catalog::execute( 'site.info', array() );
		return is_wp_error( $info ) ? $info : array(
			'contents' => array(
				array(
					'uri'      => $params['uri'],
					'mimeType' => 'application/json',
					'text'     => (string) wp_json_encode( $info ),
				),
			),
		);
	}

	private static function prompt( array $params ): array|\WP_Error {
		if ( 'edit_wordpress_page' !== ( $params['name'] ?? '' ) ) {
			return LocalPlugin::error( 'rpc_prompt', 'Unknown prompt.', 404 );
		}
		return array(
			'messages' => array(
				array(
					'role'    => 'user',
					'content' => array(
						'type' => 'text',
						'text' => 'Read the requested document and its revision. Inspect its builder schema before writing and send the revision with the edit. Preserve existing content and verify the resulting document after saving.',
					),
				),
			),
		);
	}

	private static function fault( int|string|null $id, int $code, string $message, int $status = 200, array $data = array() ): \WP_REST_Response {
		$error = array(
			'code'    => $code,
			'message' => $message,
		);
		if ( $data ) {
			$error['data'] = $data;
		}
		return new \WP_REST_Response(
			array(
				'jsonrpc' => '2.0',
				'id'      => $id,
				'error'   => $error,
			),
			$status
		);
	}
}
