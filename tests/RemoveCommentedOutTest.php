<?php

use PHPUnit\Framework\Attributes\DataProvider;
use WP_CLI\Tests\TestCase;

/**
 * Removing a config must leave commented-out copies of it, and the lines after them, untouched.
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
			'multi-line block comment'     => array(
				'constant',
				'WP_DEBUG',
				"<?php\n/*\ndefine( 'WP_DEBUG', false );\n*/\ndefine( 'WP_DEBUG', true );\n",
				"<?php\n/*\ndefine( 'WP_DEBUG', false );\n*/\n",
			),
			'variable in a block comment'  => array(
				'variable',
				'table_prefix',
				"<?php\n/*\n\$table_prefix = 'old_';\n*/\n\$table_prefix = 'wp_';\n",
				"<?php\n/*\n\$table_prefix = 'old_';\n*/\n",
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

	public function testRemoveDoesNotSavePartialRemovalOnRegexError(): void {
		$source = "<?php\ndefine( 'WP_DEBUG', true );\ndefine( 'WP_DEBUG', " . str_repeat( '1 + ', 2000 ) . "1 );\n";
		file_put_contents( self::$test_config_path, $source );

		$backtrack_limit = (string) ini_get( 'pcre.backtrack_limit' );
		ini_set( 'pcre.backtrack_limit', '1000' ); // phpcs:ignore WordPress.PHP.IniSet.Risky

		try {
			$config_transformer = new WPConfigTransformer( self::$test_config_path );
			$config_transformer->remove( 'constant', 'WP_DEBUG' );
			$removed = true;
		} catch ( Exception $e ) {
			$removed = false;
		} finally {
			ini_set( 'pcre.backtrack_limit', $backtrack_limit ); // phpcs:ignore WordPress.PHP.IniSet.Risky
		}

		if ( $removed ) {
			// The pattern did not hit the limit here: then both definitions must be gone.
			$this->assertFalse( ( new WPConfigTransformer( self::$test_config_path ) )->exists( 'constant', 'WP_DEBUG' ) );
		} else {
			$this->assertSame( $source, file_get_contents( self::$test_config_path ) );
		}
	}
}
