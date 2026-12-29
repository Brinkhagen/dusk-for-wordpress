<?php
/**
 * Local opt-in MU fixture for sources.mjs.
 *
 * @package DuskBuilder
 */

if ( ! defined( 'ABSPATH' ) || 'yes' !== getenv( 'DUSK_SOURCE_LAB' ) || '127.0.0.1' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	return;
}
add_action(
	'widgets_init',
	static function () {
		register_sidebar(
			array(
				'id'   => 'lab-zone',
				'name' => 'Studio',
			)
		);
		wp_register_sidebar_widget(
			'lab-note',
			'Test note',
			static function () {
				echo '<p>Studio opening hours</p>';
			}
		);
	}
);
add_filter(
	'sidebars_widgets',
	static function ( $areas ) {
		$areas['lab-zone'] = array( 'lab-note' );
		return $areas;
	}
);
add_shortcode(
	'lab_card',
	static function ( $attributes ) {
		return '<p>' . esc_html( $attributes['name'] ) . '</p>';
	}
);
add_filter(
	'dusk_builder_public_sources',
	static function ( $sources, $kind ) {
		return 'sidebar' === $kind ? array( 'hours' => 'lab-zone' ) : array(
			'card'    => '[lab_card name="Night studio"]',
			'invalid' => '[missing_unregistered]',
		);
	},
	10,
	2
);
