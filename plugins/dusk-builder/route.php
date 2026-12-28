<?php
/**
 * Standalone route shell with WordPress head, body and footer hooks.
 *
 * @package DuskBuilder
 */

namespace DuskBuilder;

defined( 'ABSPATH' ) || exit;
$dusk_builder_route = route_layout();
if ( ! $dusk_builder_route ) {
	return;
}
if ( is_singular() ) {
	the_post();
}
?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head><meta charset="<?php bloginfo( 'charset' ); ?>"><meta name="viewport" content="width=device-width, initial-scale=1"><?php wp_head(); ?></head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<main id="dusk-main">
<?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaping occurs inside validated renderers.
echo render_layout( $dusk_builder_route['layout'], is_singular() ? get_queried_object_id() : $dusk_builder_route['page'] );
?>
</main>
<?php wp_footer(); ?>
</body></html>
