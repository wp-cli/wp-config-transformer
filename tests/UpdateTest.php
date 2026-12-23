<?php

use WP_CLI\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class UpdateTest extends TestCase {

	/**
	 * @var string
	 */
	protected static $test_config_path;
	/**
	 * @var WPConfigTransformer
	 */
	protected static $config_transformer;
	/**
	 * @var array<int, string>
	 */
	protected static $raw_data = array();
	/**
	 * @var array<int, string>
	 */
	protected static $string_data = array();

	/**
	 * Returns the contents of a fixture file.
	 *
	 * @param string $file Fixture file name, relative to the fixtures directory.
	 * @return string
	 */
	private static function get_fixture_contents( $file ) {
		$contents = file_get_contents( __DIR__ . '/fixtures/' . $file );
		self::assertIsString( $contents, "Could not read fixture file {$file}." );
		return $contents;
	}

	public static function set_up_before_class(): void {
		self::$raw_data    = explode( PHP_EOL, self::get_fixture_contents( 'raw-data.txt' ) );
		self::$string_data = explode( PHP_EOL, self::get_fixture_contents( 'string-data.txt' ) );

		if ( version_compare( PHP_VERSION, '7.0', '>=' ) ) {
			self::$raw_data = array_merge( self::$raw_data, explode( PHP_EOL, self::get_fixture_contents( 'raw-data-extra.txt' ) ) );
		}

		self::$test_config_path = __DIR__ . '/wp-config-test-update.php';
		file_put_contents( self::$test_config_path, '<?php' . PHP_EOL . PHP_EOL );
		self::$config_transformer = new WPConfigTransformer( self::$test_config_path );
	}

	public static function tear_down_after_class(): void {
		unlink( self::$test_config_path );
	}

	public function testRawConstants(): void {
		foreach ( self::$raw_data as $d => $data ) {
			$name = "TEST_CONST_UPDATE_RAW_{$d}";
			$this->assertFalse( self::$config_transformer->exists( 'constant', $name ), $name );
			$this->assertTrue(
				self::$config_transformer->add(
					'constant',
					$name,
					'oldvalue',
					array(
						'anchor'    => '<?php',
						'placement' => 'after',
					)
				),
				$name
			);
			$this->assertTrue( self::$config_transformer->exists( 'constant', $name ), $name );
			$this->assertTrue( self::$config_transformer->update( 'constant', $name, $data, array( 'raw' => true ) ), $name );
		}
	}

	public function testStringConstants(): void {
		foreach ( self::$string_data as $d => $data ) {
			$name = "TEST_CONST_UPDATE_STRING_{$d}";
			$this->assertFalse( self::$config_transformer->exists( 'constant', $name ), $name );
			$this->assertTrue(
				self::$config_transformer->add(
					'constant',
					$name,
					'oldvalue',
					array(
						'anchor'    => '<?php',
						'placement' => 'after',
					)
				),
				$name
			);
			$this->assertTrue( self::$config_transformer->exists( 'constant', $name ), $name );
			$this->assertTrue( self::$config_transformer->update( 'constant', $name, $data ), $name );
		}
	}

	public function testRawVariables(): void {
		foreach ( self::$raw_data as $d => $data ) {
			$name = "test_var_update_raw_{$d}";
			$this->assertFalse( self::$config_transformer->exists( 'variable', $name ), "\${$name}" );
			$this->assertTrue(
				self::$config_transformer->add(
					'variable',
					$name,
					'oldvalue',
					array(
						'anchor'    => '<?php',
						'placement' => 'after',
					)
				),
				"\${$name}"
			);
			$this->assertTrue( self::$config_transformer->exists( 'variable', $name ), "\${$name}" );
			$this->assertTrue( self::$config_transformer->update( 'variable', $name, $data, array( 'raw' => true ) ), "\${$name}" );
		}
	}

	public function testStringVariables(): void {
		foreach ( self::$string_data as $d => $data ) {
			$name = "test_var_update_string_{$d}";
			$this->assertFalse( self::$config_transformer->exists( 'variable', $name ), "\${$name}" );
			$this->assertTrue(
				self::$config_transformer->add(
					'variable',
					$name,
					'oldvalue',
					array(
						'anchor'    => '<?php',
						'placement' => 'after',
					)
				),
				"\${$name}"
			);
			$this->assertTrue( self::$config_transformer->exists( 'variable', $name ), "\${$name}" );
			$this->assertTrue( self::$config_transformer->update( 'variable', $name, $data ), "\${$name}" );
		}
	}

	public function testConstantAddIfMissing(): void {
		$name = 'TEST_CONST_UPDATE_ADD_MISSING';
		$this->assertFalse( self::$config_transformer->exists( 'constant', $name ), $name );
		$this->assertTrue(
			self::$config_transformer->update(
				'constant',
				$name,
				'foo',
				array(
					'anchor'    => '<?php',
					'placement' => 'after',
				)
			),
			$name
		);
		$this->assertTrue( self::$config_transformer->exists( 'constant', $name ), $name );
	}

	public function testVariableAddIfMissing(): void {
		$name = 'test_var_update_add_missing';
		$this->assertFalse( self::$config_transformer->exists( 'variable', $name ), "\${$name}" );
		$this->assertTrue(
			self::$config_transformer->update(
				'variable',
				$name,
				'bar',
				array(
					'anchor'    => '<?php',
					'placement' => 'after',
				)
			),
			"\${$name}"
		);
		$this->assertTrue( self::$config_transformer->exists( 'variable', $name ), "\${$name}" );
	}

	public function testConstantNoAddIfMissing(): void {
		$name = 'TEST_CONST_UPDATE_NO_ADD_MISSING';
		$this->assertFalse( self::$config_transformer->exists( 'constant', $name ), $name );
		$this->assertFalse(
			self::$config_transformer->update(
				'constant',
				$name,
				'foo',
				array(
					'anchor'    => '<?php',
					'placement' => 'after',
					'add'       => false,
				)
			),
			$name
		);
		$this->assertFalse( self::$config_transformer->exists( 'constant', $name ), $name );
	}

	/**
	 * @dataProvider constantValueEscapedCorrectlyProvider
	 */
	#[DataProvider( 'constantValueEscapedCorrectlyProvider' )] // phpcs:ignore PHPCompatibility.Attributes.NewAttributes.PHPUnitAttributeFound
	public function testConstantValueEscapedCorrectly( string $value ): void {
		$name = 'TEST_CONST_VALUE_ESCAPED';
		self::$config_transformer->update(
			'constant',
			$name,
			'foo',
			array(
				'anchor'    => '<?php',
				'placement' => 'after',
				'add'       => true,
			)
		);
		$this->assertTrue( self::$config_transformer->exists( 'constant', $name ), $name );
		$this->assertTrue( self::$config_transformer->update( 'constant', $name, $value ), $name );
		$this->assertSame( var_export( $value, true ), self::$config_transformer->get_value( 'constant', $name ) );
	}

	/**
	 * Values of types other than string, to check that they are rejected.
	 *
	 * @return array<string, array{mixed}>
	 */
	public static function nonStringProvider() {
		return array(
			'null'    => array( null ),
			'boolean' => array( true ),
			'integer' => array( 123 ),
			'array'   => array( array( 'foo' ) ),
		);
	}

	/**
	 * @return array<int, array{string}>
	 */
	public static function constantValueEscapedCorrectlyProvider() {
		return array(
			array( '$12345abcde' ),
			array( 'abc$12345de' ),
			array( '$abcde12345' ),
			array( '123$abcde45' ),
			array( '\\\\12345abcde' ),
		);
	}

	public function testConstantUpdateStringContainingClosingStatementChars(): void {
		$name = 'TEST_CONST_UPDATE_STRING_CONTAINING_CLOSING_STATEMENT_CHARS';
		$this->assertTrue(
			self::$config_transformer->update(
				'constant',
				$name,
				'foo);bar',
				array(
					'anchor'    => '<?php',
					'placement' => 'after',
					'add'       => true,
				)
			),
			$name
		);
		$this->assertTrue( self::$config_transformer->exists( 'constant', $name ), $name );
		$this->assertTrue( self::$config_transformer->update( 'constant', $name, 'baz' ), $name );
		$this->assertSame( "'baz'", self::$config_transformer->get_value( 'constant', $name ), $name );
	}

	public function testVariableUpdateStringContainingClosingStatementChars(): void {
		$name = 'test_var_update_string_containing_closing_statement_chars';
		$this->assertTrue(
			self::$config_transformer->update(
				'variable',
				$name,
				'foo);bar',
				array(
					'anchor'    => '<?php',
					'placement' => 'after',
					'add'       => true,
				)
			),
			"\${$name}"
		);
		$this->assertTrue( self::$config_transformer->exists( 'variable', $name ), "\${$name}" );
		$this->assertTrue( self::$config_transformer->update( 'variable', $name, 'baz' ), "\${$name}" );
		$this->assertSame( "'baz'", self::$config_transformer->get_value( 'variable', $name ), "\${$name}" );
	}

	public function testVariableNoAddIfMissing(): void {
		$name = 'test_var_update_no_add_missing';
		$this->assertFalse( self::$config_transformer->exists( 'variable', $name ), "\${$name}" );
		$this->assertFalse(
			self::$config_transformer->update(
				'variable',
				$name,
				'bar',
				array(
					'anchor'    => '<?php',
					'placement' => 'after',
					'add'       => false,
				)
			),
			"\${$name}"
		);
		$this->assertFalse( self::$config_transformer->exists( 'variable', $name ), "\${$name}" );
	}

	/**
	 * @dataProvider nonStringProvider
	 *
	 * @param mixed $value Non-string config value.
	 */
	#[DataProvider( 'nonStringProvider' )] // phpcs:ignore PHPCompatibility.Attributes.NewAttributes.PHPUnitAttributeFound
	public function testConstantNonString( $value ): void {
		$this->expectException( Exception::class );
		$this->expectExceptionMessage( 'Config value must be a string.' );
		$name = 'TEST_CONST_UPDATE_NON_STRING_' . strtolower( gettype( $value ) );
		$this->assertTrue(
			self::$config_transformer->add(
				'constant',
				$name,
				'foo',
				array(
					'anchor'    => '<?php',
					'placement' => 'after',
				)
			),
			$name
		);
		// @phpstan-ignore argument.type (intentionally passing a non-string to test rejection)
		self::$config_transformer->update( 'constant', $name, $value );
	}

	/**
	 * @dataProvider nonStringProvider
	 *
	 * @param mixed $value Non-string config value.
	 */
	#[DataProvider( 'nonStringProvider' )] // phpcs:ignore PHPCompatibility.Attributes.NewAttributes.PHPUnitAttributeFound
	public function testVariableNonString( $value ): void {
		$this->expectException( Exception::class );
		$this->expectExceptionMessage( 'Config value must be a string.' );
		$name = 'test_var_update_non_string_' . strtolower( gettype( $value ) );
		$this->assertTrue(
			self::$config_transformer->add(
				'variable',
				$name,
				'bar',
				array(
					'anchor'    => '<?php',
					'placement' => 'after',
				)
			),
			"\${$name}"
		);
		// @phpstan-ignore argument.type (intentionally passing a non-string to test rejection)
		self::$config_transformer->update( 'variable', $name, $value );
	}

	public function testConstantEmptyStringRaw(): void {
		$this->expectException( Exception::class );
		$this->expectExceptionMessage( 'Raw value for empty string not supported.' );
		$name = 'TEST_CONST_UPDATE_EMPTY_STRING_RAW';
		$this->assertTrue(
			self::$config_transformer->add(
				'constant',
				$name,
				'foo',
				array(
					'anchor'    => '<?php',
					'placement' => 'after',
				)
			),
			$name
		);
		self::$config_transformer->update( 'constant', $name, '', array( 'raw' => true ) );
	}

	public function testVariableEmptyStringRaw(): void {
		$this->expectException( Exception::class );
		$this->expectExceptionMessage( 'Raw value for empty string not supported.' );
		$name = 'test_var_update_empty_string_raw';
		$this->assertTrue(
			self::$config_transformer->add(
				'variable',
				$name,
				'bar',
				array(
					'anchor'    => '<?php',
					'placement' => 'after',
				)
			),
			"\${$name}"
		);
		self::$config_transformer->update( 'variable', $name, '', array( 'raw' => true ) );
	}

	public function testConstantWhitespaceStringRaw(): void {
		$this->expectException( Exception::class );
		$this->expectExceptionMessage( 'Raw value for empty string not supported.' );
		$name = 'TEST_CONST_UPDATE_WHITESPACE_STRING_RAW';
		$this->assertTrue(
			self::$config_transformer->add(
				'constant',
				$name,
				'foo',
				array(
					'anchor'    => '<?php',
					'placement' => 'after',
				)
			),
			$name
		);
		self::$config_transformer->update( 'constant', $name, '   ', array( 'raw' => true ) );
	}

	public function testVariableWhitespaceStringRaw(): void {
		$this->expectException( Exception::class );
		$this->expectExceptionMessage( 'Raw value for empty string not supported.' );
		$name = 'test_var_update_whitespace_string_raw';
		$this->assertTrue(
			self::$config_transformer->add(
				'variable',
				$name,
				'bar',
				array(
					'anchor'    => '<?php',
					'placement' => 'after',
				)
			),
			"\${$name}"
		);
		self::$config_transformer->update( 'variable', $name, '   ', array( 'raw' => true ) );
	}

	public function testConfigValues(): void {
		require_once self::$test_config_path;

		foreach ( self::$raw_data as $d => $data ) {
			// Convert string to a real value.
			eval( "\$data = $data;" ); // phpcs:ignore Squiz.PHP.Eval.Discouraged
			// Raw Constants
			$name = "TEST_CONST_UPDATE_RAW_{$d}";
			$this->assertTrue( defined( $name ), $name );
			$this->assertNotSame( 'oldvalue', constant( $name ), $name );
			$this->assertEquals( $data, constant( $name ), $name );
			// Raw Variables
			$name = "test_var_update_raw_{$d}";
			$this->assertTrue( ( isset( ${$name} ) || is_null( ${$name} ) ), "\${$name}" );
			$this->assertNotSame( 'oldvalue', ${$name}, "\${$name}" );
			$this->assertEquals( $data, ${$name}, "\${$name}" );
		}

		foreach ( self::$string_data as $s => $string_value ) {
			// String Constants
			$name = "TEST_CONST_UPDATE_STRING_{$s}";
			$this->assertTrue( defined( $name ), $name );
			$this->assertNotSame( 'oldvalue', constant( $name ), $name );
			$this->assertEquals( $string_value, constant( $name ), $name );
			// String Variables
			$name = "test_var_update_string_{$s}";
			$this->assertTrue( ( isset( ${$name} ) || is_null( ${$name} ) ), "\${$name}" );
			$this->assertNotSame( 'oldvalue', ${$name}, "\${$name}" );
			$this->assertEquals( $string_value, ${$name}, "\${$name}" );
		}

		$this->assertTrue( defined( 'TEST_CONST_UPDATE_ADD_MISSING' ), 'TEST_CONST_UPDATE_ADD_MISSING' );
		$this->assertEquals( 'foo', constant( 'TEST_CONST_UPDATE_ADD_MISSING' ), 'TEST_CONST_UPDATE_ADD_MISSING' );

		$defined_vars = get_defined_vars();
		$this->assertArrayHasKey( 'test_var_update_add_missing', $defined_vars, '$test_var_update_add_missing' );
		$this->assertEquals( 'bar', $defined_vars['test_var_update_add_missing'], '$test_var_update_add_missing' );

		$this->assertFalse( defined( 'TEST_CONST_UPDATE_NO_ADD_MISSING' ), 'TEST_CONST_UPDATE_NO_ADD_MISSING' );
		$this->assertFalse( isset( $test_var_update_no_add_missing ), '$test_var_update_no_add_missing' );
	}

	public function testAddConstantWithoutAnchor(): void {
		$name = 'TEST_CONST_ADD_EXISTS_NO_ANCHOR';
		$this->assertTrue( self::$config_transformer->add( 'constant', $name, 'foo', array( 'anchor' => WPConfigTransformer::ANCHOR_EOF ) ), $name );
		$this->assertTrue( self::$config_transformer->exists( 'constant', $name ), $name );
		$this->assertFalse( self::$config_transformer->add( 'constant', $name, 'bar' ), $name );

		$config_data = file( self::$test_config_path );
		$this->assertIsArray( $config_data );
		$last_line = end( $config_data );
		$this->assertIsString( $last_line );
		$this->assertStringContainsString( $name, $last_line );
	}
}
