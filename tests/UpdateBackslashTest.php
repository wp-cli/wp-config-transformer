<?php

use PHPUnit\Framework\Attributes\DataProvider;
use WP_CLI\Tests\TestCase;

/**
 * Updating an existing config must keep backslashes in the new value.
 */
class UpdateBackslashTest extends TestCase {

	/**
	 * @var string
	 */
	protected static $test_config_path;

	public static function set_up_before_class(): void {
		self::$test_config_path = __DIR__ . '/wp-config-test-update-backslash.php';
	}

	public static function tear_down_after_class(): void {
		if ( file_exists( self::$test_config_path ) ) {
			unlink( self::$test_config_path );
		}
	}

	/**
	 * @return array<string, array{string, string, string, string}>
	 */
	public static function updateBackslashProvider(): array {
		return array(
			'constant, trailing backslash'  => array( 'constant', 'TEST_PATH', "define( 'TEST_PATH', 'placeholder' );", 'C:\\dir\\' ),
			'constant, double backslash'    => array( 'constant', 'TEST_PATH', "define( 'TEST_PATH', 'placeholder' );", 'C:\\\\share' ),
			'constant, backslash and digit' => array( 'constant', 'TEST_PATH', "define( 'TEST_PATH', 'placeholder' );", 'a\\1b' ),
			'constant, backslash and $'     => array( 'constant', 'TEST_PATH', "define( 'TEST_PATH', 'placeholder' );", 'a\\$1b' ),
			'variable, trailing backslash'  => array( 'variable', 'table_prefix', "\$table_prefix = 'wp_';", 'wp_\\' ),
			'variable, double backslash'    => array( 'variable', 'table_prefix', "\$table_prefix = 'wp_';", 'wp_\\\\' ),
		);
	}

	/**
	 * @dataProvider updateBackslashProvider
	 */
	#[DataProvider( 'updateBackslashProvider' )] // phpcs:ignore PHPCompatibility.Attributes.NewAttributes.PHPUnitAttributeFound
	public function testUpdateKeepsBackslashes( string $type, string $name, string $statement, string $value ): void {
		file_put_contents( self::$test_config_path, "<?php\n{$statement}\n" );

		$config_transformer = new WPConfigTransformer( self::$test_config_path );
		$this->assertTrue( $config_transformer->update( $type, $name, $value ), 'The update should succeed.' );

		$contents = (string) file_get_contents( self::$test_config_path );
		$this->assertStringContainsString( var_export( $value, true ), $contents, 'The file should contain the exported value.' );

		$config_transformer = new WPConfigTransformer( self::$test_config_path );
		$literal            = $config_transformer->get_value( $type, $name );
		$this->assertSame( var_export( $value, true ), $literal, 'The stored literal should be the exported value.' );
		$this->assertSame( $value, eval( "return {$literal};" ), 'The stored literal should evaluate to the value.' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged
	}
}
