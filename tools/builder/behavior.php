<?php
/**
 * Disposable WordPress fixture. Run via wp eval-file on a fresh lab site only.
 *
 * @package DuskBuilder
 */

defined( 'ABSPATH' ) || exit;
if ( ! defined( 'DUSK_BUILDER_LAB' ) || true !== DUSK_BUILDER_LAB ) {
	throw new RuntimeException( 'Disposable lab required' );
}

require_once ABSPATH . 'wp-admin/includes/taxonomy.php';
if ( taxonomy_exists( 'product_cat' ) || term_exists( 'LabPortfolio', 'category' ) ) {
	throw new RuntimeException( 'Fresh lab without WooCommerce required' );
}
$checks = array();
$check  = static function ( $ok, $name ) use ( &$checks ) {
	if ( ! $ok ) {
		throw new RuntimeException( esc_html( $name ) );
	}
	$checks[] = $name;
};
$row    = static function ( $kind, $extra = '', $options = array() ) {
	return array(
		'id'     => wp_unique_id( 'row-' ),
		'type'   => $kind,
		'text'   => $kind,
		'extra'  => $extra,
		'depth'  => 0,
		'size'   => 16,
		'tablet' => 16,
		'phone'  => 16,
		'space'  => 8,
		'tone'   => 'plain',
		'align'  => 'start',
		'show'   => 'all',
		'opts'   => $options,
	);
};
$layout = static fn( $rows ) => array(
	'version' => 1,
	'accent'  => '#123456',
	'rows'    => $rows,
);
foreach ( array(
	array( 'megamenu', 'A|B|javascript:alert(1)' ),
	array( 'megamenu', 'A|B|//invalid.test' ),
	array( 'megamenu', str_repeat( "A|B|/c\n", 13 ) ),
	array( 'playlist', str_repeat( "1|title\n", 21 ) ),
	array( 'playlist', '-1|invalid' ),
	array( 'categoryimage', '1e3' ),
	array( 'maplink', str_repeat( 'x', 513 ) ),
	array( 'paylink', 'https://buy.stripe.com.evil.test/pay' ),
	array( 'paylink', 'https://buy.stripe.com/@evil.test' ),
	array( 'paylink', 'https://www.paypal.com/ncp/payment/TEST?redirect=x' ),
) as $i => $bad ) {
	$check( ! DuskBuilder\valid( $layout( array( $row( ...$bad ) ) ) ), 'reject-' . $i );
}
// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Generated local editor data.
$samples = json_decode( file_get_contents( DUSK_BUILDER_ROWS ), true, 16, JSON_THROW_ON_ERROR );
if ( count( $samples ) !== 90 || count( array_unique( array_column( $samples, 'type' ) ) ) !== 90 ) {
	throw new RuntimeException( 'Expected 90 editor defaults' );
}
foreach ( $samples as $sample ) {
	$single = $layout( array( $sample ) );
	$check( DuskBuilder\valid( $single ), 'schema-' . $sample['type'] );
	$sample['opts'] = array( 'phoneSpace' => 129 );
	$check( ! DuskBuilder\valid( $layout( array( $sample ) ) ), 'bounds-' . $sample['type'] );
}
$category     = wp_create_category( 'LabPortfolio' );
$sample_posts = array();
foreach ( array( 'Bravo', 'Alpha', 'Hidden', 'Draft' ) as $sample_title ) {
	$sample_posts[ $sample_title ] = wp_insert_post(
		array(
			'post_title'    => $sample_title,
			'post_status'   => 'Draft' === $sample_title ? 'draft' : 'publish',
			'post_password' => 'Hidden' === $sample_title ? 'fixture' : '',
			'post_category' => array( $category ),
		)
	);
}
wp_set_post_categories( $sample_posts['Bravo'], array( wp_create_category( 'Coast' ) ), true );
wp_set_post_categories( $sample_posts['Hidden'], array( wp_create_category( 'Secret' ) ), true );
$page_id = $sample_posts['Alpha'];
$media   = static function ( $mime, $file, $sample_parent ) {
	$id = wp_insert_attachment(
		array(
			'post_title'     => $file,
			'post_mime_type' => $mime,
			'post_status'    => 'inherit',
		),
		$file,
		$sample_parent
	);
	update_post_meta( $id, '_wp_attached_file', $file );
	return $id;
};
$a       = $media( 'video/mp4', 'a.mp4', $page_id );
$b       = $media( 'video/mp4', 'b.mp4', $page_id );
$c       = $media( 'video/mp4', 'private.mp4', $sample_posts['Hidden'] );
$d       = $media( 'image/jpeg', 'cover.jpg', $page_id );
$check( '' === DuskBuilder\leaf( $row( 'sharelinks' ), $sample_posts['Hidden'] ), 'protected-share' );
$check( '' === DuskBuilder\leaf( $row( 'playlist', "$c|secret" ), $page_id ), 'protected-media' );
$check( '' === DuskBuilder\leaf( $row( 'categoryimage', '9999' ), $page_id ), 'absent-category' );
register_taxonomy( 'product_cat', 'post', array( 'public' => true ) );
$sample_term = wp_insert_term( 'LabCat', 'product_cat' );
update_term_meta( $sample_term['term_id'], 'thumbnail_id', $d );
$check( '' === DuskBuilder\leaf( $row( 'readmore' ), $sample_posts['Draft'] ), 'draft-read-more' );
$check( str_contains( DuskBuilder\leaf( $row( 'readmore' ), $page_id ), '#more-' . $page_id ), 'more-fragment' );
$check( '' === DuskBuilder\leaf( $row( 'body' ), $sample_posts['Hidden'] ), 'protected-body' );
$check( '' === DuskBuilder\leaf( $row( 'component', (string) $page_id ), $page_id ), 'self-component' );
$check( ! DuskBuilder\compatible_store_page( $layout( array( $row( 'cart' ) ) ), $page_id ), 'no-store-slot' );
$check( ! DuskBuilder\valid( $layout( array( $row( 'modal', '', array( 'trigger' => 'unknown' ) ) ) ) ), 'bad-trigger' );
$broken_source = static function () {
	throw new RuntimeException( 'Local provider unavailable' );
};
add_filter( 'dusk_builder_public_sources', $broken_source );
$check( array() === DuskBuilder\public_sources( 'shortcode', $page_id ), 'manifest-exception' );
remove_filter( 'dusk_builder_public_sources', $broken_source );
add_shortcode( 'lab_failure', $broken_source );
add_shortcode( 'lab_message', static fn() => 'Ready' );
$adapter = static fn() => array(
	'broken' => '[lab_failure]',
	'hello'  => '[lab_message]',
	'chain'  => '[lab_message][lab_message]',
);
add_filter( 'dusk_builder_public_sources', $adapter );
$check( '' === DuskBuilder\native_source( 'shortcode', 'broken', $page_id ), 'provider-exception' );
$check( '' === DuskBuilder\native_source( 'shortcode', 'chain', $page_id ), 'multiple-codes' );
$check( 'Ready' === DuskBuilder\native_source( 'shortcode', 'hello', $page_id ), 'source-recovery' );
remove_filter( 'dusk_builder_public_sources', $adapter );
$check( '' === DuskBuilder\native_source( 'shortcode', 'hello', $page_id ), 'source-revocation' );
$rows = array(
	$row( 'playlist', "$a | First\n$c|secret\n$d|wrong\n$b|Second" ),
	$row( 'megamenu', "A|One|/one\nB|Two|/two\nA|Three|/three" ),
	$row( 'readmore', '<script>bad()</script>' ),
	$row( 'sharelinks' ),
	$row( 'maplink', 'A & B' ),
	$row( 'paylink', 'https://buy.stripe.com/test_fixture' ),
	$row( 'paylink', 'https://www.paypal.com/ncp/payment/TEST' ),
	$row( 'categoryimage', (string) $sample_term['term_id'] ),
	$row(
		'portfolio',
		'labportfolio',
		array(
			'sort'             => 'title',
			'filterCategories' => true,
			'cyclePosts'       => true,
		)
	),
	$row( 'tabs', "Start|one\nEnd|two" ),
	$row( 'slides', "One|first\nTwo|second" ),
	$row( 'countdown', '2030-01-01 00:01' ),
	$row( 'modal', 'Exit', array( 'trigger' => 'exit' ) ),
	$row( 'modal', 'Scroll', array( 'trigger' => 'scroll' ) ),
	$row( 'reading' ),
	$row( 'contents' ),
	$row( 'heading' ),
	$row( 'pricing', "Standard|10\nExtra|20" ),
	$row( 'table', "Item|11\nNext|22" ),
	$row( 'accordion', 'Title|Detail' ),
	$row( 'progress', '140' ),
	$row( 'stars', '99' ),
	$row( 'spacer', '9999' ),
	array_merge( $row( 'rich' ), array( 'text' => '<strong>Allowed</strong><script>bad()</script>' ) ),
	$row( 'anchor', 'Lab One' ),
	$row(
		'posts',
		'labportfolio',
		array(
			'sort'  => 'title',
			'limit' => 1,
		)
	),
	$row( 'gallery', "$d,$c" ),
	$row( 'counter', '125' ),
);
$doc  = $layout( $rows );
$check( DuskBuilder\valid( $doc ), 'valid-layout' );
echo wp_json_encode(
	array(
		'wp'     => get_bloginfo( 'version' ),
		'php'    => PHP_VERSION,
		'checks' => $checks,
		'html'   => DuskBuilder\render_layout( $doc, $page_id ),
	)
);
