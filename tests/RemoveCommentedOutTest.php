<?php

use PHPUnit\Framework\Attributes\DataProvider;
use WP_CLI\Tests\TestCase;

/**
 * Removing a config must leave commented-out copies of it, and the lines after them, untouched,
 * while still removing every live definition.
 *
 * See: https://github.com/wp-cli/wp-config-transformer/issues/73
 */
class RemoveCommentedOutTest extends TestCase {

	/**
	 * @var string
	 */
	protected static $test_config_path;

	public static function set_up_before_class(): void {
		self::$test_config_path = __DIR__ . '/wp-config-test-remove-commented-out.php';
	}

	public static function tear_down_after_class(): void {
		if ( file_exists( self::$test_config_path ) ) {
			unlink( self::$test_config_path );
		}
	}

	/**
	 * @return array<string, array{string, string, string, string}>
	 */
	public static function commentedOutProvider(): array {
		return array(
			'line comment above'           => array(
				'constant',
				'DISALLOW_FILE_EDIT',
				"<?php\n// define( 'DISALLOW_FILE_EDIT', false );\ndefine( 'DISALLOW_FILE_EDIT', true );\ndefine( 'FORCE_SSL_ADMIN', true );\n",
				"<?php\n// define( 'DISALLOW_FILE_EDIT', false );\ndefine( 'FORCE_SSL_ADMIN', true );\n",
			),
			'hash comment below'           => array(
				'constant',
				'DISALLOW_FILE_EDIT',
				"<?php\ndefine( 'DISALLOW_FILE_EDIT', true );\n# define( 'DISALLOW_FILE_EDIT', false );\ndefine( 'FORCE_SSL_ADMIN', true );\n",
				"<?php\n# define( 'DISALLOW_FILE_EDIT', false );\ndefine( 'FORCE_SSL_ADMIN', true );\n",
			),
			'comment after another config' => array(
				'constant',
				'WP_DEBUG',
				"<?php\ndefine( 'WP_DEBUG', true );\ndefine( 'WP_CACHE', true ); // define( 'WP_DEBUG', false );\ndefine( 'FORCE_SSL_ADMIN', true );\n",
				"<?php\ndefine( 'WP_CACHE', true ); // define( 'WP_DEBUG', false );\ndefine( 'FORCE_SSL_ADMIN', true );\n",
			),
			'block comment'                => array(
				'constant',
				'WP_DEBUG',
				"<?php\n/* define( 'WP_DEBUG', false ); */\ndefine( 'WP_DEBUG', true );\n",
				"<?php\n/* define( 'WP_DEBUG', false ); */\n",
			),
			'duplicate on the same line'   => array(
				'constant',
				'WP_DEBUG',
				"<?php\ndefine( 'WP_DEBUG', true ); define( 'WP_DEBUG', false );\ndefine( 'FORCE_SSL_ADMIN', true );\n",
				"<?php\ndefine( 'FORCE_SSL_ADMIN', true );\n",
			),
			'indented duplicate'           => array(
				'constant',
				'WP_DEBUG',
				"<?php\nif ( true ) {\n\tdefine( 'WP_DEBUG', true );\n\tdefine( 'WP_DEBUG', false );\n}\n",
				"<?php\nif ( true ) {\n\t}\n",
			),
			'after a block comment'        => array(
				'constant',
				'WP_DEBUG',
				"<?php\n/* Debugging. */ define( 'WP_DEBUG', true );\ndefine( 'FORCE_SSL_ADMIN', true );\n",
				"<?php\n/* Debugging. */ define( 'FORCE_SSL_ADMIN', true );\n",
			),
			'after an opening brace'       => array(
				'constant',
				'WP_DEBUG',
				"<?php\nif ( true ) { define( 'WP_DEBUG', true ); }\ndefine( 'WP_DEBUG', false );\n",
				"<?php\nif ( true ) { }\n",
			),
			'after a closing brace'        => array(
				'constant',
				'WP_DEBUG',
				"<?php\nif ( false ) {} define( 'WP_DEBUG', true );\ndefine( 'FORCE_SSL_ADMIN', true );\ndefine( 'WP_DEBUG', false );\n",
				"<?php\nif ( false ) {} define( 'FORCE_SSL_ADMIN', true );\n",
			),
		);
	}

	/**
	 * @dataProvider commentedOutProvider
	 */
	#[DataProvider( 'commentedOutProvider' )] // phpcs:ignore PHPCompatibility.Attributes.NewAttributes.PHPUnitAttributeFound
	public function testRemoveKeepsCommentedOutCopies( string $type, string $name, string $source, string $expected ): void {
		file_put_contents( self::$test_config_path, $source );

		$config_transformer = new WPConfigTransformer( self::$test_config_path );
		$this->assertTrue( $config_transformer->remove( $type, $name ) );
		$this->assertSame( $expected, file_get_contents( self::$test_config_path ) );
	}
}
