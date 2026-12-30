<?php
/**
 * Local-only message delivery. No content in titles, excerpts or public APIs.
 *
 * @package DuskBuilder
 */

namespace DuskBuilder;

defined( 'ABSPATH' ) || exit;

const INBOX_TYPE = 'dusk_form_entry';

add_action(
	'init',
	static function () {
		register_post_type(
			INBOX_TYPE,
			array(
				'public'           => false,
				'show_ui'          => false,
				'show_in_rest'     => false,
				'can_export'       => false,
				'delete_with_user' => false,
				'supports'         => false,
				'capabilities'     => array_fill_keys( array( 'read_post', 'edit_post', 'delete_post', 'edit_posts', 'read_private_posts', 'create_posts' ), 'manage_options' ),
			)
		);
		if ( get_option( 'dusk_builder_inbox_active' ) && ! wp_next_scheduled( 'dusk_builder_expire_messages' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'dusk_builder_expire_messages' );
		}
	}
);

/**
 * Write only the validated visible fields. Roll back incomplete records.
 *
 * @param string $address Sender email.
 * @param string $body Plain text response.
 * @param array  $file Validated private attachment.
 */
function save_message( string $address, string $body, array $file = array() ): bool {
	$id = wp_insert_post(
		array(
			'post_type'      => INBOX_TYPE,
			'post_status'    => 'private',
			'post_author'    => 0,
			'post_title'     => 'DUSK',
			'comment_status' => 'closed',
			'ping_status'    => 'closed',
		)
	);
	if ( ! $id ) {
		return false;
	}
	if ( ! add_post_meta( $id, '_dusk_sender', wp_slash( $address ), true ) || ! add_post_meta( $id, '_dusk_body', wp_slash( $body ), true ) ) {
		wp_delete_post( $id, true );
		return false;
	}
	if ( $file && ( ! add_option( 'dusk_private_file_' . $id, $file['data'], '', false ) || ! add_post_meta( $id, '_dusk_ext', $file['ext'], true ) ) ) {
		wp_delete_post( $id, true );
		return false;
	}
	update_option( 'dusk_builder_inbox_active', 1, true );
	if ( ! wp_next_scheduled( 'dusk_builder_expire_messages' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'dusk_builder_expire_messages' );
	}
	return true;
}

/** Remove expired records in bounded batches. */
function expire_messages(): void {
	$ids = get_posts(
		array(
			'post_type'      => INBOX_TYPE,
			'post_status'    => 'private',
			'fields'         => 'ids',
			'posts_per_page' => 100,
			'date_query'     => array(
				array(
					'column'    => 'post_date_gmt',
					'before'    => gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS ),
					'inclusive' => true,
				),
			),
		)
	);
	foreach ( $ids as $id ) {
		wp_delete_post( $id, true );
	}
}
add_action( 'dusk_builder_expire_messages', __NAMESPACE__ . '\expire_messages' );

add_action(
	'admin_menu',
	static function () {
		$title = __( 'Form inbox', 'dusk-builder' );
		add_submenu_page( 'dusk-builder', $title, $title, 'manage_options', 'dusk-inbox', __NAMESPACE__ . '\inbox_screen' );
	},
	20
);

/** Administrator-only inbox with paginated messages. */
function inbox_screen(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination.
	$page    = max( 1, absint( $_GET['paged'] ?? 1 ) );
	$entries = new \WP_Query(
		array(
			'post_type'      => INBOX_TYPE,
			'post_status'    => 'private',
			'posts_per_page' => 20,
			'paged'          => $page,
			'orderby'        => 'ID',
			'order'          => 'DESC',
			'date_query'     => array(
				array(
					'column' => 'post_date_gmt',
					'after'  => gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS ),
				),
			),
		)
	);
	echo '<div class="wrap"><h1>' . esc_html__( 'Form inbox', 'dusk-builder' ) . '</h1>';
	if ( ! $entries->posts ) {
		echo '<p>' . esc_html__( 'No messages.', 'dusk-builder' ) . '</p>';
	}
	foreach ( $entries->posts as $entry ) {
		$id   = $entry->ID;
		$read = get_post_meta( $id, '_dusk_read', true );
		echo '<div class="card"><details><summary>' . esc_html( get_the_date( 'Y-m-d H:i', $id ) . ' · ' . get_post_meta( $id, '_dusk_sender', true ) ) . '</summary><p dir="auto">' . nl2br( esc_html( get_post_meta( $id, '_dusk_body', true ) ) ) . '</p></details>';
		echo '<form action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" method="post"><input type="hidden" name="action" value="dusk_inbox"><input type="hidden" name="entry" value="' . (int) $id . '">';
		wp_nonce_field( 'dusk_inbox_' . $id );
		if ( get_post_meta( $id, '_dusk_ext', true ) ) {
			echo '<button class="button" name="task" value="download">' . esc_html__( 'Download attachment', 'dusk-builder' ) . '</button>';
		}
		echo '<button class="button" name="task" value="' . ( $read ? 'unread' : 'read' ) . '">' . ( $read ? esc_html__( 'Mark unread', 'dusk-builder' ) : esc_html__( 'Mark read', 'dusk-builder' ) ) . '</button>';
		echo '<details><summary>' . esc_html__( 'Delete', 'dusk-builder' ) . '</summary><button class="button" name="task" value="delete">' . esc_html__( 'Delete permanently', 'dusk-builder' ) . '</button></details></form></div>';
	}
	echo wp_kses_post(
		(string) paginate_links(
			array(
				'total'   => $entries->max_num_pages,
				'current' => $page,
				'base'    => admin_url( 'admin.php?page=dusk-inbox&paged=%#%' ),
			)
		)
	);
	echo '</div>';
}

add_action(
	'admin_post_dusk_inbox',
	static function () {
		$id = absint( $_POST['entry'] ?? 0 );
		check_admin_referer( 'dusk_inbox_' . $id );
		if ( ! current_user_can( 'manage_options' ) || ! $id || INBOX_TYPE !== get_post_type( $id ) ) {
			wp_die( '', '', array( 'response' => 403 ) );
		}
		$task = sanitize_key( wp_unslash( $_POST['task'] ?? '' ) );
		if ( 'download' === $task ) {
			download_inbox_file( $id );
		}
		if ( 'delete' === $task ) {
			wp_delete_post( $id, true );
		} elseif ( in_array( $task, array( 'read', 'unread' ), true ) ) {
			update_post_meta( $id, '_dusk_read', 'read' === $task ? '1' : '0' );
		}
		$return = wp_get_referer();
		wp_safe_redirect( $return ? $return : admin_url( 'admin.php?page=dusk-inbox' ) );
		exit;
	}
);

/**
 * Return IDs for WordPress privacy operations.
 *
 * @param string $email Verified sender.
 * @param int    $page Result page.
 */
function sender_entries( string $email, int $page ): array {
	if ( ! is_email( $email ) ) {
		return array();
	}
	return get_posts(
		array(
			'post_type'      => INBOX_TYPE,
			'post_status'    => 'private',
			'fields'         => 'ids',
			'posts_per_page' => 50,
			'paged'          => max( 1, $page ),
			'orderby'        => 'ID',
			'order'          => 'ASC',
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Bounded WordPress privacy request for an exact sender.
			'meta_query'     => array(
				array(
					'key'   => '_dusk_sender',
					'value' => $email,
				),
			),
		)
	);
}

add_filter(
	'wp_privacy_personal_data_exporters',
	static function ( $providers ) {
		$providers['dusk-inbox'] = array(
			'exporter_friendly_name' => __( 'Form inbox', 'dusk-builder' ),
			'callback'               => static function ( $email, $page = 1 ) {
				$items = array();
				foreach ( sender_entries( $email, $page ) as $id ) {
					$items[] = array(
						'group_id'    => 'dusk-inbox',
						'group_label' => __( 'Form inbox', 'dusk-builder' ),
						'item_id'     => 'entry-' . $id,
						'data'        => array(
							array(
								'name'  => __( 'Message', 'dusk-builder' ),
								'value' => esc_html( get_post_meta( $id, '_dusk_body', true ) ),
							),
						),
					);
				}
				return array(
					'data' => $items,
					'done' => count( $items ) < 50,
				);
			},
		);
		return $providers;
	}
);

add_filter(
	'wp_privacy_personal_data_erasers',
	static function ( $providers ) {
		$providers['dusk-inbox'] = array(
			'eraser_friendly_name' => __( 'Form inbox', 'dusk-builder' ),
			'callback'             => static function ( $email ) {
				$ids = sender_entries( $email, 1 );
				$removed = 0;
				foreach ( $ids as $id ) {
					if ( wp_delete_post( $id, true ) ) {
						++$removed;
					}
				}
				return array(
					'items_removed'  => $removed > 0,
					'items_retained' => $removed < count( $ids ),
					'messages'       => array(),
					'done'           => count( $ids ) < 50 || ! $removed,
				);
			},
		);
		return $providers;
	}
);

/**
 * Validate the actual PHP multipart upload, independent of client MIME headers.
 *
 * @param array  $files PHP files.
 * @param string $mode Field policy.
 * @return array|false
 */
function inbox_attachment( array $files, string $mode ) {
	if ( ! $files ) {
		return 'required' === $mode ? false : array();
	}
	if ( 'off' === $mode || array( 'dusk_file' ) !== array_keys( $files ) || ! is_array( $files['dusk_file'] ) ) {
		return false;
	}
	$file = $files['dusk_file'];
	if ( UPLOAD_ERR_NO_FILE === ( $file['error'] ?? null ) && 'optional' === $mode ) {
		return array();
	}
	$path = $file['tmp_name'] ?? null;
	if ( UPLOAD_ERR_OK !== ( $file['error'] ?? null ) || ! is_string( $path ) || ! is_uploaded_file( $path ) || ! is_string( $file['name'] ?? null ) || ! function_exists( 'finfo_open' ) ) {
		return false;
	}
	$size = filesize( $path );
	if ( ! $size || $size > 1048576 ) {
		return false;
	}
	$ext   = strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) );
	$types = array(
		'jpg'  => 'image/jpeg',
		'jpeg' => 'image/jpeg',
		'png'  => 'image/png',
		'pdf'  => 'application/pdf',
	);
	if ( ! isset( $types[ $ext ] ) || ( new \finfo( FILEINFO_MIME_TYPE ) )->file( $path ) !== $types[ $ext ] ) {
		return false;
	}
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Verified local PHP upload, bounded read.
	$data = file_get_contents( $path, false, null, 0, 1048577 );
	if ( false === $data || strlen( $data ) !== $size ) {
		return false;
	}
	if ( 'pdf' === $ext ) {
		if ( ! str_starts_with( $data, '%PDF-' ) || ! str_ends_with( rtrim( $data ), '%%EOF' ) ) {
			return false;
		}
	} else {
		$dimensions = wp_getimagesize( $path );
		if ( ! $dimensions || $dimensions[0] * $dimensions[1] > 25000000 || $dimensions['mime'] !== $types[ $ext ] ) {
			return false;
		}
	}
	return array(
		'ext'  => $ext,
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Store binary uploads in a non-autoloaded text option.
		'data' => base64_encode( $data ),
	);
}

/**
 * Called only by the authenticated nonce-checked inbox action.
 *
 * @param int $id Private message.
 */
function download_inbox_file( int $id ): void {
	$ext = get_post_meta( $id, '_dusk_ext', true );
	if ( 'private' !== get_post_status( $id ) || ! in_array( $ext, array( 'pdf', 'png', 'jpeg', 'jpg' ), true ) || (int) get_post_time( 'U', true, $id ) <= time() - 30 * DAY_IN_SECONDS ) {
		wp_die( '', '', array( 'response' => 404 ) );
	}
	// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Recover attachment bytes for authenticated download only.
	$bytes = base64_decode( get_option( 'dusk_private_file_' . $id, '' ), true );
	if ( ! $bytes ) {
		wp_die( '', '', array( 'response' => 404 ) );
	}
	nocache_headers();
	header( 'Content-Type: application/octet-stream' );
	header( 'X-Content-Type-Options: nosniff' );
	header( 'Content-Disposition: attachment; filename="dusk-' . $id . '.' . $ext . '"' );
	header( 'Content-Length: ' . strlen( $bytes ) );
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Exact binary stream with forced attachment headers.
	echo $bytes;
	exit;
}

add_action(
	'before_delete_post',
	static function ( $id, $entry ) {
		if ( INBOX_TYPE === $entry->post_type ) {
			delete_option( 'dusk_private_file_' . $id );
		}
	},
	10,
	2
);
