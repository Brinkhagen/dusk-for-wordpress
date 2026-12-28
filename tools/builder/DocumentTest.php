<?php
/**
 * Document validation scenarios.
 *
 * @package DuskBuilder
 */

use PHPUnit\Framework\TestCase;
use function DuskBuilder\valid;

define( 'ABSPATH', __DIR__ );
require_once __DIR__ . '/../../plugins/dusk-builder/elements.php';
require_once __DIR__ . '/../../plugins/dusk-builder/document.php';

/** Exercise the portable layout rules on the server. */
final class DocumentTest extends TestCase {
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
}
