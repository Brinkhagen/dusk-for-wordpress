<?php
/**
 * Structured error data for native builder operations.
 *
 * @package DUSK AI Bridge
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds stable metadata to a builder operation error.
 */
class Dusk_Connect_Error_Contract {

	/**
	 * Build a WP_Error data array carrying the structured contract fields.
	 *
	 * @param string $cause    Stable operation failure identifier.
	 * @param bool   $retry_ok Whether retrying the same call unchanged can succeed.
	 * @param array  $extra    Existing data fields (status, capability, ...). Kept as-is.
	 * @return array
	 */
	public static function data( $cause, $retry_ok, array $extra = array() ) {
		return array_merge(
			$extra,
			array(
				'cause'         => $cause,
				'retry_ok'      => (bool) $retry_ok,
				'user_is_admin' => is_user_logged_in() && current_user_can( 'manage_options' ),
			)
		);
	}
}
