<?php
/**
 * Local contact forms. Deliver only to the configured site administrator.
 *
 * @package DuskBuilder
 */

namespace DuskBuilder;

defined( 'ABSPATH' ) || exit;

/**
 * Label-only schema. No user-defined field keys or destination.
 *
 * @param array $row Form element.
 */
function questions( array $row ): array {
	return array_values( array_filter( array_map( 'trim', explode( "\n", $row['extra'] ) ), 'strlen' ) );
}

/**
 * Accessible contact form with optional custom fields.
 *
 * @param array $row Validated form.
 * @param int   $page Page ID.
 */
function contact( array $row, int $page ): string {
	$id    = $row['id'];
	$mode  = $row['opts']['attachment'] ?? 'off';
	$html  = '<form class="db-contact"' . ( 'off' !== $mode ? ' enctype="multipart/form-data"' : '' ) . ' action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" method="post"><fieldset><legend>' . esc_html( $row['text'] ) . '</legend>';
	$html .= '<input type="hidden" name="action" value="dusk_builder_contact"><input type="hidden" name="source" value="' . $page . '"><input type="hidden" name="element" value="' . esc_attr( $id ) . '">';
	$html .= '<input type="hidden" name="_dusk_token" value="' . esc_attr( wp_create_nonce( 'dusk_builder_contact_' . $page . '_' . $id ) ) . '">';
	$html .= '<label hidden>' . esc_html__( 'Leave this field empty', 'dusk-builder' ) . '<input type="text" name="website_check" tabindex="-1" autocomplete="off"></label>';
	$html .= '<label>' . esc_html__( 'Email address', 'dusk-builder' ) . '<input type="email" name="reply" maxlength="254" required autocomplete="email"></label>';
	if ( isset( $row['opts']['fields'] ) ) {
		foreach ( $row['opts']['fields'] as $index => $field ) {
			$html .= field_markup( $field, $index );
		}
	} else {
		foreach ( questions( $row ) as $index => $question ) {
			$html .= '<label>' . esc_html( $question ) . '<input type="text" maxlength="150" name="answer_' . $index . '"></label>';
		}
	}
	if ( 'off' !== $mode ) {
		$html .= '<label>' . esc_html__( 'Attachment (JPEG, PNG or PDF, up to 1 MiB)', 'dusk-builder' ) . ( 'required' === $mode ? ' *' : '' ) . '<input type="file" name="dusk_file" accept=".jpg,.jpeg,.png,.pdf"' . ( 'required' === $mode ? ' required' : '' ) . '></label>';
	}
	$html .= '<label>' . esc_html__( 'Message', 'dusk-builder' ) . '<textarea name="message" maxlength="2000" required></textarea></label>';
	if ( ! empty( $row['opts']['steps'] ) ) {
		interactions();
		$html .= '<div hidden data-db-steps><output aria-live="polite"></output> <button type="button">' . esc_html__( 'Previous step', 'dusk-builder' ) . '</button> <button type="button">' . esc_html__( 'Next step', 'dusk-builder' ) . '</button></div>';
	}
	if ( ! empty( $row['opts']['inbox'] ) ) {
		$html .= '<p>' . esc_html__( 'This site stores your answers locally for 30 days.', 'dusk-builder' ) . '</p>';
	} elseif ( ! empty( $row['opts']['webhook'] ) ) {
		$html .= '<p>' . esc_html__( 'Your answers will be forwarded to an external service.', 'dusk-builder' ) . '</p>';
	}
	return $html . '<p>' . esc_html__( 'Your answers are sent to the site operator for processing.', 'dusk-builder' ) . '</p><button type="submit">' . esc_html__( 'Send message', 'dusk-builder' ) . '</button></fieldset></form>';
}

/**
 * Validate the public source again before handing a plain text body to WordPress.
 *
 * @param array  $input Unslashed request.
 * @param string $address Direct client address.
 * @param array  $files Uploaded files.
 */
function deliver( array $input, string $address, array $files = array() ): int {
	foreach ( $input as $value ) {
		if ( ! is_string( $value ) || strlen( $value ) > 8000 ) {
			return 400;
		}
	}
	$page = absint( $input['source'] ?? 0 );
	$id   = $input['element'] ?? '';
	if ( ! wp_verify_nonce( $input['_dusk_token'] ?? '', 'dusk_builder_contact_' . $page . '_' . $id ) || ! public_source( $page ) || ! empty( $input['website_check'] ) ) {
		return 403;
	}
	$layout = get_option( 'dusk_builder_' . $page )['live'] ?? null;
	if ( ! $layout || ! valid( $layout ) ) {
		return 404;
	}
	foreach ( $layout['rows'] as $row ) {
		if ( 'contact' !== $row['type'] || $id !== $row['id'] ) {
			continue;
		}
		$reply   = $input['reply'] ?? '';
		$message = sanitize_textarea_field( $input['message'] ?? '' );
		if ( ! fits_input( $input['message'] ?? '', 2000 ) || ! is_email( $reply ) || strlen( $reply ) > 254 || '' === $message ) {
			return 400;
		}
		$body    = get_permalink( $page ) . "\n" . sanitize_text_field( $row['text'] ) . "\n" . $reply . "\n";
		$fields  = $row['opts']['fields'] ?? array_map(
			static fn( $label )=>array(
				'label'    => $label,
				'kind'     => 'text',
				'required' => false,
			),
			questions( $row )
		);
		$visible = array();
		foreach ( $fields as $index => $field ) {
			if ( isset( $field['when'] ) && ! condition_met( $field['when'], $visible ) ) {
				continue;
			}
			$label             = $field['label'];
			$value             = $input[ 'answer_' . $index ] ?? '';
			$visible[ $index ] = $value;
			if ( ! answer_valid( $field, $value ) ) {
				return 400;
			}
			$body .= sanitize_text_field( $label ) . ' - ' . sanitize_text_field( $value ) . "\n";
		}
		$bucket = 'dusk_builder_limit_' . wp_hash( $address );
		$count  = (int) get_transient( $bucket );
		if ( $count >= 3 ) {
			return 429;
		}
		$upload = inbox_attachment( $files, $row['opts']['attachment'] ?? 'off' );
		if ( false === $upload ) {
			return 400;
		}
		set_transient( $bucket, $count + 1, 10 * MINUTE_IN_SECONDS );
		if ( ! empty( $row['opts']['inbox'] ) ) {
			return save_message( $reply, $body . "\n" . $message, $upload ) ? 200 : 503;
		}
		try {
			if ( ! empty( $row['opts']['webhook'] ) ) {
				$target = form_destinations( $page )[ $row['opts']['webhook'] ] ?? null;
				if ( ! $target ) {
					return 503;
				}
				$answers = array();
				foreach ( $visible as $index => $answer ) {
					$answers[] = array(
						'index' => $index,
						'label' => sanitize_text_field( $fields[ $index ]['label'] ),
						'value' => sanitize_textarea_field( $answer ),
					);
				}
				return forward_message( $target, compact( 'page', 'id', 'reply', 'message', 'answers' ) ) ? 200 : 503;
			}
			$provider = apply_filters( 'dusk_builder_forms_manifest', null, $page, $id, 1 );
			if ( null !== $provider ) {
				if ( ! is_array( $provider ) || 1 !== ( $provider['api'] ?? null ) || true !== ( $provider['enabled'] ?? null ) || ! ( ( $provider['submit'] ?? null ) instanceof \Closure ) ) {
					return 503;
				}
				$receipt = $provider['submit'](
					array(
						'page'    => $page,
						'element' => $id,
						'reply'   => $reply,
						'message' => $message,
						'answers' => array_map( 'sanitize_textarea_field', $visible ),
					)
				);
				return true === $receipt ? 200 : 503;
			}
		} catch ( \Throwable $failure ) {
			return 503;
		}
		return wp_mail( get_option( 'admin_email' ), __( 'New website message', 'dusk-builder' ), $body . "\n" . $message ) ? 200 : 503;
	}
	return 404;
}

/** Front controller for signed, page-bound contact submissions. */
function submit_contact(): void {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Size guard only. No file read before the scoped nonce check in deliver().
	if ( 'POST' !== sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) || absint( wp_unslash( $_SERVER['CONTENT_LENGTH'] ?? 0 ) ) > ( empty( $_FILES ) ? 65536 : 1114112 ) ) {
		wp_die( esc_html__( 'Invalid request.', 'dusk-builder' ), '', array( 'response' => 400 ) );
	}
 // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validate the scoped nonce and each typed field in deliver().
	$status = deliver( wp_unslash( $_POST ), sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) ), $_FILES );
	wp_die(
		200 === $status ? esc_html__( 'Thank you. Your message was accepted.', 'dusk-builder' ) : esc_html__( 'Could not send your message. Check the fields or try again later.', 'dusk-builder' ),
		'',
		array(
			'response'  => absint( $status ),
			'back_link' => true,
		)
	);
}
add_action( 'admin_post_nopriv_dusk_builder_contact', __NAMESPACE__ . '\submit_contact' );
add_action( 'admin_post_dusk_builder_contact', __NAMESPACE__ . '\submit_contact' );

/**
 * Only trusted site code configures destinations and signing keys.
 *
 * @param int $page Source ID.
 */
function form_destinations( int $page ): array {
	try {
		$routes = apply_filters( 'dusk_builder_form_webhooks', array(), $page );
	} catch ( \Throwable $failure ) {
		return array();
	}
	$result = array();
	if ( ! is_array( $routes ) ) {
		return $result;
	}
	foreach ( array_slice( $routes, 0, 50, true ) as $alias => $route ) {
		if ( ! is_string( $alias ) || ! preg_match( '/^[a-z][a-z0-9_-]{0,63}$/D', $alias ) || ! is_array( $route ) || ! is_string( $route['secret'] ?? null ) || strlen( $route['secret'] ) < 32 ) {
			continue;
		}
		$url = $route['url'] ?? '';
		if ( ! is_string( $url ) || ! filter_var( $url, FILTER_VALIDATE_URL ) || 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) || null !== wp_parse_url( $url, PHP_URL_USER ) || null !== wp_parse_url( $url, PHP_URL_FRAGMENT ) ) {
			continue;
		}
		$result[ $alias ] = $route;
	}
	return $result;
}

/**
 * Send once, with bounded time and response size. Never follow redirects.
 *
 * @param array $route Trusted destination.
 * @param array $payload Validated visible data.
 */
function forward_message( array $route, array $payload ): bool {
	$event = wp_generate_uuid4();
	$time  = (string) time();
	$body  = wp_json_encode(
		array(
			'version' => 1,
			'event'   => $event,
			'data'    => $payload,
		)
	);
	if ( ! $body ) {
		return false;
	}
	$response = wp_safe_remote_post(
		$route['url'],
		array(
			'headers'             => array(
				'Content-Type'     => 'application/json',
				'X-Dusk-Time'      => $time,
				'X-Dusk-Signature' => 'sha256=' . hash_hmac( 'sha256', $time . '.' . $body, $route['secret'] ),
			),
			'body'                => $body,
			'timeout'             => 5,
			'redirection'         => 0,
			'limit_response_size' => 4096,
		)
	);
	$status   = (int) wp_remote_retrieve_response_code( $response );
	return $status >= 200 && $status < 300;
}
