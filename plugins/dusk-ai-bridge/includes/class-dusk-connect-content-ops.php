<?php
/** Keep the existing page template during content updates.
 *
 * @package Dusk_AI_Bridge
 */

defined( 'ABSPATH' ) || exit;
class Dusk_Connect_Content_Ops {
	public static function keep_page_template( array $postarr ) {
		return $postarr + array( 'page_template' => '' );
	}
}
