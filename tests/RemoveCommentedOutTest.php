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
			'line comment above'                       => array(
				'constant',
				'DISALLOW_FILE_EDIT',
				"<?php\n// define( 'DISALLOW_FILE_EDIT', false );\ndefine( 'DISALLOW_FILE_EDIT', true );\ndefine( 'FORCE_SSL_ADMIN', true );\n",
				"<?php\n// define( 'DISALLOW_FILE_EDIT', false );\ndefine( 'FORCE_SSL_ADMIN', true );\n",
			),
			'hash comment below'                       => array(
				'constant',
				'DISALLOW_FILE_EDIT',
				"<?php\ndefine( 'DISALLOW_FILE_EDIT', true );\n# define( 'DISALLOW_FILE_EDIT', false );\ndefine( 'FORCE_SSL_ADMIN', true );\n",
				"<?php\n# define( 'DISALLOW_FILE_EDIT', false );\ndefine( 'FORCE_SSL_ADMIN', true );\n",
			),
			'comment after another config'             => array(
				'constant',
				'WP_DEBUG',
				"<?php\ndefine( 'WP_DEBUG', true );\ndefine( 'WP_CACHE', true ); // define( 'WP_DEBUG', false );\ndefine( 'FORCE_SSL_ADMIN', true );\n",
				"<?php\ndefine( 'WP_CACHE', true ); // define( 'WP_DEBUG', false );\ndefine( 'FORCE_SSL_ADMIN', true );\n",
			),
			'line comment with opening brace'          => array(
				'constant',
				'WP_DEBUG',
				"<?php\n// { define( 'WP_DEBUG', false );\ndefine( 'FORCE_SSL_ADMIN', true );\ndefine( 'WP_DEBUG', true );\n",
				"<?php\n// { define( 'WP_DEBUG', false );\ndefine( 'FORCE_SSL_ADMIN', true );\n",
			),
			'hash comment with closing brace'          => array(
				'constant',
				'WP_DEBUG',
				"<?php\n# } define( 'WP_DEBUG', false );\ndefine( 'FORCE_SSL_ADMIN', true );\ndefine( 'WP_DEBUG', true );\n",
				"<?php\n# } define( 'WP_DEBUG', false );\ndefine( 'FORCE_SSL_ADMIN', true );\n",
			),
			'line comment with semicolon'              => array(
				'constant',
				'WP_DEBUG',
				"<?php\n// old; define( 'WP_DEBUG', false );\ndefine( 'FORCE_SSL_ADMIN', true );\ndefine( 'WP_DEBUG', true );\n",
				"<?php\n// old; define( 'WP_DEBUG', false );\ndefine( 'FORCE_SSL_ADMIN', true );\n",
			),
			'line comment with colon'                  => array(
				'constant',
				'WP_DEBUG',
				"<?php\n// Note: define( 'WP_DEBUG', false );\ndefine( 'FORCE_SSL_ADMIN', true );\ndefine( 'WP_DEBUG', true );\n",
				"<?php\n// Note: define( 'WP_DEBUG', false );\ndefine( 'FORCE_SSL_ADMIN', true );\n",
			),
			'unclosed define in line comment'          => array(
				'constant',
				'WP_DEBUG',
				"<?php\n// define( 'WP_DEBUG',\ndefine( 'WP_DEBUG', true );\ndefine( 'FORCE_SSL_ADMIN', true );\n",
				"<?php\n// define( 'WP_DEBUG',\ndefine( 'FORCE_SSL_ADMIN', true );\n",
			),
			'commented guard above live define'        => array(
				'constant',
				'WP_DEBUG',
				"<?php\n// defined( 'WP_DEBUG' ) or\ndefine( 'WP_DEBUG', true );\ndefine( 'FORCE_SSL_ADMIN', true );\n",
				"<?php\n// defined( 'WP_DEBUG' ) or\ndefine( 'FORCE_SSL_ADMIN', true );\n",
			),
			'block comment'                            => array(
				'constant',
				'WP_DEBUG',
				"<?php\n/* define( 'WP_DEBUG', false ); */\ndefine( 'WP_DEBUG', true );\n",
				"<?php\n/* define( 'WP_DEBUG', false ); */\n",
			),
			'multi-line block comment'                 => array(
				'constant',
				'WP_DEBUG',
				"<?php\n/*\ndefine( 'WP_DEBUG', false );\n*/\ndefine( 'WP_DEBUG', true );\n",
				"<?php\n/*\ndefine( 'WP_DEBUG', false );\n*/\n",
			),
			'docblock comment'                         => array(
				'constant',
				'WP_DEBUG',
				"<?php\n/**\ndefine( 'WP_DEBUG', false );\n*/\ndefine( 'WP_DEBUG', true );\n",
				"<?php\n/**\ndefine( 'WP_DEBUG', false );\n*/\n",
			),
			'copy inside a string literal'             => array(
				'constant',
				'WP_DEBUG',
				"<?php\n\$example = \"define( 'WP_DEBUG', false );\";\ndefine( 'WP_DEBUG', true );\n",
				"<?php\n\$example = \"define( 'WP_DEBUG', false );\";\n",
			),
			'duplicate on the same line'               => array(
				'constant',
				'WP_DEBUG',
				"<?php\ndefine( 'WP_DEBUG', true ); define( 'WP_DEBUG', false );\ndefine( 'FORCE_SSL_ADMIN', true );\n",
				"<?php\ndefine( 'FORCE_SSL_ADMIN', true );\n",
			),
			'duplicate after another config on line'   => array(
				'constant',
				'WP_DEBUG',
				"<?php\ndefine( 'WP_CACHE', true ); define( 'WP_DEBUG', true ); define( 'WP_DEBUG', false );\ndefine( 'FORCE_SSL_ADMIN', true );\n",
				"<?php\ndefine( 'WP_CACHE', true );\ndefine( 'FORCE_SSL_ADMIN', true );\n",
			),
			'indented duplicate'                       => array(
				'constant',
				'WP_DEBUG',
				"<?php\nif ( true ) {\n\tdefine( 'WP_DEBUG', true );\n\tdefine( 'WP_DEBUG', false );\n}\n",
				"<?php\nif ( true ) {\n}\n",
			),
			'after a block comment'                    => array(
				'constant',
				'WP_DEBUG',
				"<?php\n/* Debugging. */ define( 'WP_DEBUG', true );\ndefine( 'FORCE_SSL_ADMIN', true );\n",
				"<?php\n/* Debugging. */\ndefine( 'FORCE_SSL_ADMIN', true );\n",
			),
			'after an opening brace'                   => array(
				'constant',
				'WP_DEBUG',
				"<?php\nif ( true ) { define( 'WP_DEBUG', true ); }\ndefine( 'WP_DEBUG', false );\n",
				"<?php\nif ( true ) { }\n",
			),
			'after a closing brace'                    => array(
				'constant',
				'WP_DEBUG',
				"<?php\nif ( false ) {} define( 'WP_DEBUG', true );\ndefine( 'FORCE_SSL_ADMIN', true );\ndefine( 'WP_DEBUG', false );\n",
				"<?php\nif ( false ) {}\ndefine( 'FORCE_SSL_ADMIN', true );\n",
			),
			'after an alternative-syntax colon'        => array(
				'constant',
				'WP_DEBUG',
				"<?php\nif ( true ): define( 'WP_DEBUG', true ); endif;\ndefine( 'WP_DEBUG', false );\ndefine( 'FORCE_SSL_ADMIN', true );\n",
				"<?php\nif ( true ): endif;\ndefine( 'FORCE_SSL_ADMIN', true );\n",
			),
			'alternative-syntax else and switch'       => array(
				'constant',
				'WP_DEBUG',
				"<?php\nif ( false ):\nelse: define( 'WP_DEBUG', true );\nendif;\nswitch ( true ) { case true: define( 'WP_DEBUG', false ); break; default: define( 'WP_DEBUG', true ); }\ndefine( 'WP_DEBUG', false );\n",
				"<?php\nif ( false ):\nelse:\nendif;\nswitch ( true ) { case true: break; default: }\n",
			),
			'after a ternary colon'                    => array(
				'constant',
				'WP_DEBUG',
				"<?php\n\$x = true ? 1 : define( 'WP_DEBUG', false );\ndefine( 'WP_DEBUG', true );\n",
				"<?php\n\$x = true ? 1 : define( 'WP_DEBUG', false );\n",
			),
			'if without braces'                        => array(
				'constant',
				'WP_DEBUG',
				"<?php\nif ( true ) define( 'WP_DEBUG', false );\ndefine( 'WP_DEBUG', true );\ndefine( 'FORCE_SSL_ADMIN', true );\n",
				"<?php\nif ( true ) define( 'WP_DEBUG', false );\ndefine( 'FORCE_SSL_ADMIN', true );\n",
			),
			'in a match arm'                           => array(
				'constant',
				'WP_DEBUG',
				"<?php\n\$r = match ( true ) { define( 'WP_DEBUG', false ) => true };\ndefine( 'WP_DEBUG', true );\n",
				"<?php\n\$r = match ( true ) { define( 'WP_DEBUG', false ) => true };\n",
			),
			'with trailing expression'                 => array(
				'constant',
				'WP_DEBUG',
				"<?php\ndefine( 'WP_DEBUG', false ) or die();\ndefine( 'WP_DEBUG', true );\n",
				"<?php\ndefine( 'WP_DEBUG', false ) or die();\n",
			),
			'trailing comment on live define'          => array(
				'constant',
				'WP_DEBUG',
				"<?php\ndefine( 'WP_DEBUG', true ); // enable debug\ndefine( 'FORCE_SSL_ADMIN', true );\n",
				"<?php\ndefine( 'FORCE_SSL_ADMIN', true );\n",
			),
			'escaped quote and closing chars in value' => array(
				'constant',
				'WP_DEBUG',
				"<?php\ndefine( 'WP_DEBUG', 'it\\'s );' );\ndefine( 'FORCE_SSL_ADMIN', true );\n",
				"<?php\ndefine( 'FORCE_SSL_ADMIN', true );\n",
			),
			'multi-line define with inner comment'     => array(
				'constant',
				'WP_DEBUG',
				"<?php\ndefine(\n\t'WP_DEBUG',\n\ttrue // );\n);\ndefine( 'FORCE_SSL_ADMIN', true );\n",
				"<?php\ndefine( 'FORCE_SSL_ADMIN', true );\n",
			),
			'double-quoted name and third argument'    => array(
				'constant',
				'WP_DEBUG',
				"<?php\ndefine( \"WP_DEBUG\", true, false );\ndefine( 'FORCE_SSL_ADMIN', true );\n",
				"<?php\ndefine( 'FORCE_SSL_ADMIN', true );\n",
			),
			'uppercase keyword, case-sensitive name'   => array(
				'constant',
				'WP_DEBUG',
				"<?php\nDEFINE( 'WP_DEBUG', true );\ndefine( 'wp_debug', false );\n",
				"<?php\ndefine( 'wp_debug', false );\n",
			),
			'defined-or guarding a different constant' => array(
				'constant',
				'WP_DEBUG',
				"<?php\ndefined( 'WP_DEBUG' ) || define( 'WP_CACHE', true );\ndefine( 'WP_DEBUG', true );\n",
				"<?php\ndefined( 'WP_DEBUG' ) || define( 'WP_CACHE', true );\n",
			),
			'inside a function body'                   => array(
				'constant',
				'WP_DEBUG',
				"<?php\nfunction set_debug() {\n\tdefine( 'WP_DEBUG', true );\n}\n",
				"<?php\nfunction set_debug() {\n}\n",
			),
			'inside an immediately invoked closure'    => array(
				'constant',
				'WP_DEBUG',
				"<?php\n( static function () {\n\t\$debug = true;\n\tdefine( 'WP_DEBUG', \$debug );\n} )();\n",
				"<?php\n( static function () {\n\t\$debug = true;\n} )();\n",
			),
			'in a for header'                          => array(
				'constant',
				'WP_DEBUG',
				"<?php\nfor ( \$i = 0; define( 'WP_DEBUG', false ); \$i++ ) { break; }\ndefine( 'WP_DEBUG', true );\n",
				"<?php\nfor ( \$i = 0; define( 'WP_DEBUG', false ); \$i++ ) { break; }\n",
			),
			'concatenated constant name'               => array(
				'constant',
				'WP_DEBUG',
				"<?php\ndefine( 'WP_DEBUG' . '_LOG', true );\ndefine( 'WP_DEBUG', true );\n",
				"<?php\ndefine( 'WP_DEBUG' . '_LOG', true );\n",
			),
			'dynamic constant name'                    => array(
				'constant',
				'WP_DEBUG',
				"<?php\ndefine( \$name, true );\ndefine( 'WP_DEBUG', true );\n",
				"<?php\ndefine( \$name, true );\n",
			),
			'standalone defined check'                 => array(
				'constant',
				'WP_DEBUG',
				"<?php\ndefined( 'WP_DEBUG' );\ndefined( 'WP_DEBUG' ) or exit;\ndefine( 'WP_DEBUG', true );\n",
				"<?php\ndefined( 'WP_DEBUG' );\ndefined( 'WP_DEBUG' ) or exit;\n",
			),
			'duplicates separated by block comment'    => array(
				'constant',
				'WP_DEBUG',
				"<?php\ndefine( 'WP_DEBUG', true ); /* keep */ define( 'WP_DEBUG', false );\n",
				"<?php\n/* keep */\n",
			),
			'on the opening tag line'                  => array(
				'constant',
				'WP_DEBUG',
				"<?php define( 'WP_DEBUG', true );\ndefine( 'FORCE_SSL_ADMIN', true );\n",
				"<?php\ndefine( 'FORCE_SSL_ADMIN', true );\n",
			),
			'trailing comma in define'                 => array(
				'constant',
				'WP_DEBUG',
				"<?php\ndefine( 'WP_DEBUG', true, );\ndefine( 'FORCE_SSL_ADMIN', true );\n",
				"<?php\ndefine( 'FORCE_SSL_ADMIN', true );\n",
			),
			'inline HTML outside PHP tags'             => array(
				'constant',
				'WP_DEBUG',
				"<?php\ndefine( 'WP_DEBUG', true );\n?>\ndefine( 'WP_DEBUG', false );\n",
				"<?php\n?>\ndefine( 'WP_DEBUG', false );\n",
			),
			'ended by a close tag'                     => array(
				'constant',
				'WP_DEBUG',
				"<?php\ndefine( 'WP_DEBUG', true );\n?>\n<?php define( 'WP_DEBUG', false ) ?>\n",
				"<?php\n?>\n<?php ?>\n",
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

	public function testRemoveReturnsFalseWhenOnlyCommentedOut(): void {
		$source = "<?php\n// define( 'WP_DEBUG', false );\n/*\ndefine( 'WP_DEBUG', true );\n*/\ndefine( 'FORCE_SSL_ADMIN', true );\n";
		file_put_contents( self::$test_config_path, $source );

		$config_transformer = new WPConfigTransformer( self::$test_config_path );
		$this->assertFalse( $config_transformer->remove( 'constant', 'WP_DEBUG' ) );
		$this->assertSame( $source, file_get_contents( self::$test_config_path ) );
	}
}
