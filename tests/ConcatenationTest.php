<?php

use WP_CLI\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class ConcatenationTest extends TestCase {

	/**
	 * @var string
	 */
	protected static $config_path;
	/**
	 * @var WPConfigTransformer
	 */
	protected static $config_transformer;

	public static function set_up_before_class(): void {
		self::$config_path = __DIR__ . '/wp-config-test-concat.php';
		copy( __DIR__ . '/fixtures/wp-config-concat.php', self::$config_path );
		self::$config_transformer = new WPConfigTransformer( self::$config_path );
	}

	public static function tear_down_after_class(): void {
		unlink( self::$config_path );
	}

	/**
	 * @return array<string, array{string, string}>
	 */
	public static function existsProvider() {
		return array(
			'concatenation variable itself'           => array( 'variable', 'do_redirect' ),
			'variable after concatenation'            => array( 'variable', 'table_prefix' ),
			'constant after concatenation variable'   => array( 'constant', 'DB_NAME' ),
			'constant with multiline string value'    => array( 'constant', 'CUSTOM_CSS' ),
			'variable after multiline string value'   => array( 'variable', 'after_multiline' ),
			'multiline concatenation variable'        => array( 'variable', 'long_url' ),
			'constant with multiline raw value'       => array( 'constant', 'ALLOWED_HOSTS' ),
			'variable after multiline raw define'     => array( 'variable', 'after_array_define' ),
			'backslash-newline in quoted string'      => array( 'variable', 'backslash_newline' ),
			'variable after backslash-newline string' => array( 'variable', 'after_backslash_newline' ),
		);
	}

	/**
	 * @dataProvider existsProvider
	 */
	#[DataProvider( 'existsProvider' )] // phpcs:ignore PHPCompatibility.Attributes.NewAttributes.PHPUnitAttributeFound
	public function testExists( string $type, string $name ): void {
		$label = ( 'variable' === $type ) ? "\${$name}" : $name;
		$this->assertTrue( self::$config_transformer->exists( $type, $name ), "{$label} should be found" );
	}

	/**
	 * @return array<string, array{string, string, string}>
	 */
	public static function getValueProvider() {
		return array(
			'concatenation expression'     => array( 'variable', 'do_redirect', "'https://example.com' . \$_SERVER['REQUEST_URI']" ),
			'simple variable after concat' => array( 'variable', 'table_prefix', "'wp_'" ),
			'simple constant'              => array( 'constant', 'DB_NAME', "'test_db'" ),
			'multiline string constant'    => array( 'constant', 'CUSTOM_CSS', "'body {\n  color: red;\n}'" ),
			'multiline concat variable'    => array( 'variable', 'long_url', "'https://example.com'\n  . '/path'" ),
			'multiline raw constant'       => array( 'constant', 'ALLOWED_HOSTS', "array(\n  'example.com',\n)" ),
			'backslash-newline variable'   => array( 'variable', 'backslash_newline', "'line1\\\nline2'" ),
		);
	}

	/**
	 * @dataProvider getValueProvider
	 */
	#[DataProvider( 'getValueProvider' )] // phpcs:ignore PHPCompatibility.Attributes.NewAttributes.PHPUnitAttributeFound
	public function testGetValue( string $type, string $name, string $expected ): void {
		// Normalize line endings — get_value() does not normalize, so on
		// Windows the returned value will contain \r\n from the fixture file.
		$value = self::$config_transformer->get_value( $type, $name );
		$this->assertNotNull( $value );
		$actual = str_replace( "\r\n", "\n", $value );
		$this->assertSame( $expected, $actual );
	}

	public function testUpdateMultilineEntry(): void {
		self::$config_transformer->update( 'constant', 'CUSTOM_CSS', 'replaced' );
		$this->assertSame( "'replaced'", self::$config_transformer->get_value( 'constant', 'CUSTOM_CSS' ) );
		$this->assertTrue( self::$config_transformer->exists( 'variable', 'after_multiline' ), '$after_multiline should still exist after update' );
	}
}
