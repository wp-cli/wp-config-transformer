<?php

use PHPUnit\Framework\Attributes\DataProvider;
use WP_CLI\Tests\TestCase;

class AddRemoveTest extends TestCase {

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

		self::$test_config_path = __DIR__ . '/wp-config-test-add.php';
		copy( __DIR__ . '/fixtures/wp-config-example.php', self::$test_config_path );
		self::$config_transformer = new WPConfigTransformer( self::$test_config_path );
	}

	public static function tear_down_after_class(): void {
		unlink( self::$test_config_path );
	}

	public function testAddRawConstants(): void {
		foreach ( self::$raw_data as $d => $data ) {
			$name = "TEST_CONST_ADD_RAW_{$d}";
			$this->assertTrue( self::$config_transformer->add( 'constant', $name, $data, array( 'raw' => true ) ), $name );
			$this->assertTrue( self::$config_transformer->exists( 'constant', $name ), $name );
		}
	}

	public function testAddStringConstants(): void {
		foreach ( self::$string_data as $d => $data ) {
			$name = "TEST_CONST_ADD_STRING_{$d}";
			$this->assertTrue( self::$config_transformer->add( 'constant', $name, $data ), $name );
			$this->assertTrue( self::$config_transformer->exists( 'constant', $name ), $name );
		}
	}

	public function testAddRawVariables(): void {
		foreach ( self::$raw_data as $d => $data ) {
			$name = "test_var_add_raw_{$d}";
			$this->assertTrue( self::$config_transformer->add( 'variable', $name, $data, array( 'raw' => true ) ), "\${$name}" );
			$this->assertTrue( self::$config_transformer->exists( 'variable', $name ), "\${$name}" );
		}
	}

	public function testAddStringVariables(): void {
		foreach ( self::$string_data as $d => $data ) {
			$name = "test_var_add_string_{$d}";
			$this->assertTrue( self::$config_transformer->add( 'variable', $name, $data ), "\${$name}" );
			$this->assertTrue( self::$config_transformer->exists( 'variable', $name ), "\${$name}" );
		}
	}

	public function testConstantNoAddIfExists(): void {
		$name = 'TEST_CONST_ADD_EXISTS';
		$this->assertTrue( self::$config_transformer->add( 'constant', $name, 'foo' ), $name );
		$this->assertTrue( self::$config_transformer->exists( 'constant', $name ), $name );
		$this->assertFalse( self::$config_transformer->add( 'constant', $name, 'bar' ), $name );
	}

	public function testVariableNoAddIfExists(): void {
		$name = 'test_var_add_exists';
		$this->assertTrue( self::$config_transformer->add( 'variable', $name, 'foo' ), "\${$name}" );
		$this->assertTrue( self::$config_transformer->exists( 'variable', $name ), "\${$name}" );
		$this->assertFalse( self::$config_transformer->add( 'variable', $name, 'bar' ), "\${$name}" );
	}

	public function testConfigValues(): void {
		require_once self::$test_config_path;

		foreach ( self::$raw_data as $d => $data ) {
			// Convert string to a real value.
			eval( "\$data = $data;" ); // phpcs:ignore Squiz.PHP.Eval.Discouraged
			// Raw Constants
			$name = "TEST_CONST_ADD_RAW_{$d}";
			$this->assertTrue( defined( $name ), $name );
			$this->assertEquals( $data, constant( $name ), $name );
			// Raw Variables
			$name = "test_var_add_raw_{$d}";
			$this->assertTrue( ( isset( ${$name} ) || is_null( ${$name} ) ), "\${$name}" );
			$this->assertEquals( $data, ${$name}, "\${$name}" );
		}

		foreach ( self::$string_data as $s => $string_value ) {
			// String Constants
			$name = "TEST_CONST_ADD_STRING_{$s}";
			$this->assertTrue( defined( $name ), $name );
			$this->assertEquals( $string_value, constant( $name ), $name );
			// String Variables
			$name = "test_var_add_string_{$s}";
			$this->assertTrue( ( isset( ${$name} ) || is_null( ${$name} ) ), "\${$name}" );
			$this->assertEquals( $string_value, ${$name}, "\${$name}" );
		}

		$this->assertTrue( defined( 'TEST_CONST_ADD_EXISTS' ), 'TEST_CONST_ADD_EXISTS' );
		$this->assertEquals( 'foo', constant( 'TEST_CONST_ADD_EXISTS' ), 'TEST_CONST_ADD_EXISTS' );

		$defined_vars = get_defined_vars();
		$this->assertArrayHasKey( 'test_var_add_exists', $defined_vars, '$test_var_add_exists' );
		$this->assertEquals( 'foo', $defined_vars['test_var_add_exists'], '$test_var_add_exists' );
	}

	public function testRemoveRawConstants(): void {
		foreach ( self::$raw_data as $d => $data ) {
			$name = "TEST_CONST_ADD_RAW_{$d}";
			$this->assertTrue( self::$config_transformer->exists( 'constant', $name ), $name );
			$this->assertTrue( self::$config_transformer->remove( 'constant', $name ), $name );
			$this->assertFalse( self::$config_transformer->exists( 'constant', $name ), $name );
		}
	}

	public function testRemoveStringConstants(): void {
		foreach ( self::$string_data as $d => $data ) {
			$name = "TEST_CONST_ADD_STRING_{$d}";
			$this->assertTrue( self::$config_transformer->exists( 'constant', $name ), $name );
			$this->assertTrue( self::$config_transformer->remove( 'constant', $name ), $name );
			$this->assertFalse( self::$config_transformer->exists( 'constant', $name ), $name );
		}
	}

	public function testRemoveRawVariables(): void {
		foreach ( self::$raw_data as $d => $data ) {
			$name = "test_var_add_raw_{$d}";
			$this->assertTrue( self::$config_transformer->exists( 'variable', $name ), "\${$name}" );
			$this->assertTrue( self::$config_transformer->remove( 'variable', $name ), "\${$name}" );
			$this->assertFalse( self::$config_transformer->exists( 'variable', $name ), "\${$name}" );
		}
	}

	public function testRemoveStringVariables(): void {
		foreach ( self::$string_data as $d => $data ) {
			$name = "test_var_add_string_{$d}";
			$this->assertTrue( self::$config_transformer->exists( 'variable', $name ), "\${$name}" );
			$this->assertTrue( self::$config_transformer->remove( 'variable', $name ), "\${$name}" );
			$this->assertFalse( self::$config_transformer->exists( 'variable', $name ), "\${$name}" );
		}
	}

	public function testRemoveConstantWithConcatenation(): void {
		// Set up the initial state by defining a constant with concatenation
		$name  = 'TEST_USER_PATH';
		$value = "'/var/www/' . get_current_user()";
		$this->assertTrue( self::$config_transformer->add( 'constant', $name, $value, array( 'raw' => true ) ), "Adding constant {$name}" );

		// Define another constant to check if it remains untouched
		$second_name  = 'TEST_THIS_AND';
		$second_value = "md5('that')";
		$this->assertTrue( self::$config_transformer->add( 'constant', $second_name, $second_value, array( 'raw' => true ) ), "Adding constant {$second_name}" );

		// Remove the first constant and check the result
		$this->assertTrue( self::$config_transformer->remove( 'constant', $name ), "Removing constant {$name}" );
		$this->assertFalse( self::$config_transformer->exists( 'constant', $name ), "Check {$name} does not exist" );

		// Ensure the second constant is still present after the removal
		$this->assertTrue( self::$config_transformer->exists( 'constant', $second_name ), "Check {$second_name} still exists" );
	}

	public function testAddConstantNoPlacementAnchor(): void {
		$this->expectException( Exception::class );
		$this->expectExceptionMessage( 'Unable to locate placement anchor.' );
		self::$config_transformer->add( 'constant', 'TEST_CONST_ADD_NO_ANCHOR', 'foo', array( 'anchor' => 'nothingtoseehere' ) );
	}

	public function testAddVariableNoPlacementAnchor(): void {
		$this->expectException( Exception::class );
		$this->expectExceptionMessage( 'Unable to locate placement anchor.' );
		self::$config_transformer->add( 'variable', 'test_var_add_no_anchor', 'foo', array( 'anchor' => 'nothingtoseehere' ) );
	}

	/**
	 * @dataProvider invalidNameProvider
	 */
	#[DataProvider( 'invalidNameProvider' )] // phpcs:ignore PHPCompatibility.Attributes.NewAttributes.PHPUnitAttributeFound
	public function testAddConstantInvalidName( string $name ): void {
		$this->expectException( Exception::class );
		$this->expectExceptionMessage( 'Config name must be a valid PHP identifier.' );
		self::$config_transformer->add( 'constant', $name, 'foo' );
	}

	/**
	 * @dataProvider invalidNameProvider
	 */
	#[DataProvider( 'invalidNameProvider' )] // phpcs:ignore PHPCompatibility.Attributes.NewAttributes.PHPUnitAttributeFound
	public function testAddVariableInvalidName( string $name ): void {
		$this->expectException( Exception::class );
		$this->expectExceptionMessage( 'Config name must be a valid PHP identifier.' );
		self::$config_transformer->add( 'variable', $name, 'foo' );
	}

	/**
	 * @dataProvider invalidNameProvider
	 */
	#[DataProvider( 'invalidNameProvider' )] // phpcs:ignore PHPCompatibility.Attributes.NewAttributes.PHPUnitAttributeFound
	public function testUpdateInvalidName( string $name ): void {
		$this->expectException( Exception::class );
		$this->expectExceptionMessage( 'Config name must be a valid PHP identifier.' );
		self::$config_transformer->update( 'constant', $name, 'foo' );
	}

	/**
	 * @dataProvider nonStringProvider
	 *
	 * @param mixed $name Non-string config name.
	 */
	#[DataProvider( 'nonStringProvider' )] // phpcs:ignore PHPCompatibility.Attributes.NewAttributes.PHPUnitAttributeFound
	public function testAddConstantNonStringName( $name ): void {
		$this->expectException( Exception::class );
		$this->expectExceptionMessage( 'Config name must be a valid PHP identifier.' );
		// @phpstan-ignore argument.type (intentionally passing a non-string to test rejection)
		self::$config_transformer->add( 'constant', $name, 'foo' );
	}

	public function testInvalidNameLeavesFileUnchanged(): void {
		$before  = file_get_contents( self::$test_config_path );
		$message = '';
		try {
			self::$config_transformer->add( 'constant', "TEST', 'foo' ); //", 'foo' );
		} catch ( Exception $e ) {
			$message = $e->getMessage();
		}
		$this->assertSame( 'Config name must be a valid PHP identifier.', $message );
		$this->assertSame( $before, file_get_contents( self::$test_config_path ) );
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
	public static function invalidNameProvider() {
		return array(
			array( '' ),
			array( '1TEST' ),
			array( 'TEST-NAME' ),
			array( 'TEST NAME' ),
			array( "TEST'NAME" ),
			array( 'TEST"NAME' ),
			array( "TEST\nNAME" ),
			array( "TEST_NAME\n" ),
			array( 'TEST_NAME;' ),
		);
	}

	/**
	 * @dataProvider nonStringProvider
	 *
	 * @param mixed $value Non-string config value.
	 */
	#[DataProvider( 'nonStringProvider' )] // phpcs:ignore PHPCompatibility.Attributes.NewAttributes.PHPUnitAttributeFound
	public function testAddConstantNonString( $value ): void {
		$this->expectException( Exception::class );
		$this->expectExceptionMessage( 'Config value must be a string.' );
		// @phpstan-ignore argument.type (intentionally passing a non-string to test rejection)
		self::$config_transformer->add( 'constant', 'TEST_CONST_ADD_NON_STRING', $value );
	}

	/**
	 * @dataProvider nonStringProvider
	 *
	 * @param mixed $value Non-string config value.
	 */
	#[DataProvider( 'nonStringProvider' )] // phpcs:ignore PHPCompatibility.Attributes.NewAttributes.PHPUnitAttributeFound
	public function testAddVariableNonString( $value ): void {
		$this->expectException( Exception::class );
		$this->expectExceptionMessage( 'Config value must be a string.' );
		// @phpstan-ignore argument.type (intentionally passing a non-string to test rejection)
		self::$config_transformer->add( 'variable', 'test_var_add_non_string', $value );
	}

	public function testAddConstantEmptyStringRaw(): void {
		$this->expectException( Exception::class );
		$this->expectExceptionMessage( 'Raw value for empty string not supported.' );
		self::$config_transformer->add( 'constant', 'TEST_CONST_ADD_EMPTY_STRING_RAW', '', array( 'raw' => true ) );
	}

	public function testAddVariableEmptyStringRaw(): void {
		$this->expectException( Exception::class );
		$this->expectExceptionMessage( 'Raw value for empty string not supported.' );
		self::$config_transformer->add( 'variable', 'test_var_add_empty_string_raw', '', array( 'raw' => true ) );
	}

	public function testAddConstantWhitespaceStringRaw(): void {
		$this->expectException( Exception::class );
		$this->expectExceptionMessage( 'Raw value for empty string not supported.' );
		self::$config_transformer->add( 'constant', 'TEST_CONST_ADD_WHITESPACE_STRING_RAW', '   ', array( 'raw' => true ) );
	}

	public function testAddVariableWhitespaceStringRaw(): void {
		$this->expectException( Exception::class );
		$this->expectExceptionMessage( 'Raw value for empty string not supported.' );
		self::$config_transformer->add( 'variable', 'test_var_add_whitespace_string_raw', '   ', array( 'raw' => true ) );
	}
}
