<?php
/**
 * Document validation scenarios.
 *
 * @package DuskBuilder
 */

use PHPUnit\Framework\TestCase;
use function DuskBuilder\valid;

define( 'ABSPATH', __DIR__ );
require_once __DIR__ . '/../../plugins/dusk-builder/widgets.php';
require_once __DIR__ . '/../../plugins/dusk-builder/elements.php';
require_once __DIR__ . '/../../plugins/dusk-builder/document.php';

/** Exercise the portable layout rules on the server. */
final class DocumentTest extends TestCase {
	/** Validate ordered dependencies and bounded animation controls. */
	public function test_rules(): void {
		$field  = array(
			'kind'     => 'text',
			'label'    => 'Name',
			'required' => true,
			'choices'  => '',
		);
		$when   = array(
			'source' => 0,
			'op'     => 'equals',
			'value'  => 'Shop',
		);
		$target = $field + array( 'when' => $when );
		self::assertTrue( DuskBuilder\fields_valid( array( $field, $target ) ) );
		self::assertFalse( DuskBuilder\fields_valid( array( $target ) ) );
		self::assertFalse( DuskBuilder\fields_valid( array( $field, $field + array( 'when' => array( 'source' => -1 ) ) ) ) );
		self::assertFalse( DuskBuilder\condition_met( $when, array() ) );
		self::assertTrue( DuskBuilder\condition_met( $when, array( 'Shop' ) ) );
		self::assertFalse( DuskBuilder\condition_met( $when, array( 'Site' ) ) );
		self::assertFalse( DuskBuilder\options_valid( array( 'delay' => -1 ) ) );
		self::assertFalse( DuskBuilder\options_valid( array( 'duration' => 3001 ) ) );
		self::assertTrue(
			DuskBuilder\options_valid(
				array(
					'motion' => 'reveal',
					'delay'  => 1200,
				)
			)
		);
	}
	private const ROW = array(
		'id'     => 'a',
		'type'   => 'text',
		'depth'  => 0,
		'size'   => 18,
		'tablet' => 16,
		'phone'  => 14,
		'align'  => 'start',
		'tone'   => 'plain',
		'show'   => 'all',
		'space'  => 8,
		'text'   => 'Example',
		'extra'  => '',
	);
	/**
	 * Build a document for this case.
	 *
	 * @param array $rows Fixture elements.
	 */
	private function doc( array $rows ): array {
		return array(
			'version' => 1,
			'accent'  => '#987654',
			'rows'    => $rows,
		);
	}
	/** Check structure constraints. */
	public function test_structure(): void {
		$row = self::ROW;
		self::assertTrue( valid( $this->doc( array( $row ) ) ) );
		self::assertFalse( valid( $this->doc( array( $row, $row ) ) ) );
		self::assertFalse( valid( $this->doc( array( array_replace( $row, array( 'depth' => 1 ) ) ) ) ) );
		self::assertFalse( valid( $this->doc( array( array_replace( $row, array( 'extra' => array() ) ) ) ) ) );
		self::assertFalse( valid( $this->doc( array( array_replace( $row, array( 'type' => 'unknown' ) ) ) ) ) );
		self::assertFalse( valid( $this->doc( array( array_replace( $row, array( 'text' => str_repeat( 'a', 8193 ) ) ) ) ) ) );
		self::assertFalse( valid( $this->doc( array( array_replace( $row, array( 'size' => '12' ) ) ) ) ) );
		self::assertFalse( valid( array_replace( $this->doc( array() ), array( 'version' => 2 ) ) ) );
		self::assertFalse( valid( array_replace( $this->doc( array() ), array( 'accent' => '#aaa;display:none' ) ) ) );
	}
	/** Check css constraints. */
	public function test_css(): void {
		foreach ( array( 'color:#ffaa11; border-radius: 7px', 'font-weight: 400;letter-spacing: 2px' ) as $value ) {
			self::assertTrue( valid( $this->doc( array( array_replace( self::ROW, array( 'css' => $value ) ) ) ) ) );
		}
		foreach ( array( 'background:url(https://example.invalid)', 'color:red', 'position:fixed', 'color:#abcd05!important', '</style>', null ) as $value ) {
			self::assertFalse( valid( $this->doc( array( array_replace( self::ROW, array( 'css' => $value ) ) ) ) ) );
		}
	}
	/** Check urls constraints. */
	public function test_urls(): void {
		foreach ( array( 'javascript:alert(1)', '//example.invalid', '/\\example.invalid', 'data:text/html,test', 'http://example.invalid' ) as $url ) {
			self::assertFalse(
				valid(
					$this->doc(
						array(
							array_replace(
								self::ROW,
								array(
									'type'  => 'button',
									'extra' => $url,
								)
							),
						)
					)
				)
			);
		}
		foreach ( array( '/about', '#gallery', 'https://example.invalid' ) as $url ) {
			self::assertTrue(
				valid(
					$this->doc(
						array(
							array_replace(
								self::ROW,
								array(
									'type'  => 'button',
									'extra' => $url,
								)
							),
						)
					)
				)
			);
		}
	}
	/** Check budget constraints. */
	public function test_budget(): void {
		$rows = array();
		for ( $i = 0;$i < 3000;$i++ ) {
			$rows[] = array_replace( self::ROW, array( 'id' => 'n' . $i ) );
		}
		self::assertTrue( valid( $this->doc( $rows ) ) );
		$rows[] = self::ROW;
		self::assertFalse( valid( $this->doc( $rows ) ) );
		self::assertFalse( valid( $this->doc( array_map( fn( $r )=>array_replace( $r, array( 'type' => 'posts' ) ), array_slice( $rows, 0, 21 ) ) ) ) );
	}

	/** Ensure arbitrary scripts, unbounded sizes and invalid layouts are rejected. */
	public function test_options(): void {
		foreach ( array( array( 'motion' => 'script' ), array( 'trigger' => 'invalid' ), array( 'global' => 1 ), array( 'phoneSpace' => 129 ), array( 'fields' => array( array() ) ), array( 'color' => 'red' ) ) as $bad ) {
			self::assertFalse( valid( $this->doc( array( array_replace( self::ROW, array( 'opts' => $bad ) ) ) ) ) );
		}
		self::assertTrue(
			valid(
				$this->doc(
					array(
						array_replace(
							self::ROW,
							array(
								'opts' => array(
									'phoneSpace'  => 0,
									'tabletSpace' => 45,
									'motion'      => 'lift',
									'global'      => true,
								),
							)
						),
					)
				)
			)
		);
	}
	/** Check choice, date and numeric submission constraints. */
	public function test_fields(): void {
		$field = array(
			'kind'     => 'select',
			'label'    => 'Choice',
			'choices'  => 'A, B',
			'required' => true,
		);
		self::assertTrue( DuskBuilder\fields_valid( array( $field ) ) );
		self::assertFalse( DuskBuilder\fields_valid( array_fill( 0, 13, $field ) ) );
		self::assertTrue( DuskBuilder\answer_valid( $field, 'B' ) );
		self::assertFalse( DuskBuilder\answer_valid( $field, 'C' ) );
		self::assertFalse( DuskBuilder\answer_valid( $field, '' ) );
		$field['kind'] = 'date';
		self::assertFalse( DuskBuilder\answer_valid( $field, '2025-02-29' ) );
		self::assertTrue( DuskBuilder\answer_valid( $field, '2024-02-29' ) );
		$field['kind'] = 'number';
		self::assertFalse( DuskBuilder\answer_valid( $field, '1e9999' ) );
	}

	/** Restrict contact protocols and reject markup, schemeless hosts and header injection. */
	public function test_destinations(): void {
		foreach ( array( 'javascript:alert(1)', '//unsafe.invalid', '/\\unsafe.invalid', 'mailto:test@example.invalid%0aBcc:spam@example.invalid', 'data:text/html,hi', 'https://person@example.org' ) as $bad ) {
			self::assertNull( DuskBuilder\destinations( 'Example|' . $bad, true ) );
		}
		self::assertCount( 2, DuskBuilder\destinations( "One|/local\nTwo|#section", false ) );
		self::assertNull( DuskBuilder\destinations( 'Phone|tel:+123456', false ) );
		self::assertNotNull( DuskBuilder\destinations( 'Phone|tel:+123456', true ) );
		self::assertNull( DuskBuilder\destinations( str_repeat( "One|/page\n", 13 ), false ) );
	}
	/** Image annotation payload boundaries. */
	public function test_pins(): void {
		$point = array(
			'x'    => 100,
			'y'    => 0,
			'note' => 'Tide',
		);
		self::assertTrue( DuskBuilder\pins_valid( array_fill( 0, 12, $point ) ) );
		self::assertFalse( DuskBuilder\pins_valid( array_fill( 0, 13, $point ) ) );
		foreach ( array( array( 'x' => -1 ), array( 'y' => 101 ), array( 'x' => '50%' ), array( 'note' => array() ), array( 'note' => str_repeat( 'x', 241 ) ) ) as $bad ) {
			self::assertFalse( DuskBuilder\pins_valid( array( array_replace( $point, $bad ) ) ) );
		}
	}

	/** Query bounds and fixed card vocabulary are enforced on imports as well. */
	public function test_query_options(): void {
		self::assertTrue(
			DuskBuilder\options_valid(
				array(
					'cardFields'  => array( 'excerpt', 'title' ),
					'queryOffset' => 500,
				)
			)
		);
		foreach ( array(
			array( 'queryOffset' => 501 ),
			array( 'querySource' => 'attachment' ),
			array( 'queryAuthor' => -1 ),
			array( 'querySearch' => str_repeat( 'x', 101 ) ),
			array( 'cardFields' => array( 'excerpt' ) ),
			array( 'cardFields' => array( 'title', 'title' ) ),
			array( 'cardFields' => array( 'title', array() ) ),
			array( 'cardFields' => array( 'title', 'post_password' ) ),
			array( 'onlyFeatured' => 'yes' ),
		) as $invalid ) {
			self::assertFalse( DuskBuilder\options_valid( $invalid ) );
		}
	}

	/** Browser limits also apply to direct submissions. */
	public function test_input_limits(): void {
		$field = array(
			'kind'     => 'text',
			'required' => false,
		);
		foreach ( array( 'x', 'ä', '水', "\r\n" ) as $symbol ) {
			self::assertTrue( DuskBuilder\answer_valid( $field, str_repeat( $symbol, 150 ) ) );
			self::assertFalse( DuskBuilder\answer_valid( $field, str_repeat( $symbol, 151 ) ) );
		}
		self::assertTrue( DuskBuilder\fits_input( str_repeat( '🌙', 1000 ), 2000 ) );
		self::assertFalse( DuskBuilder\fits_input( str_repeat( '🌙', 1001 ), 2000 ) );
		self::assertFalse( DuskBuilder\fits_input( chr( 255 ), 150 ) );
		self::assertFalse( DuskBuilder\fits_input( chr( 0 ), 150 ) );
	}
}
