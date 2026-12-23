<?php

use PHPUnit\Framework\Attributes\DataProvider;
use WP_CLI\Tests\TestCase;

/**
 * Tests that `parse_wp_config()` and `update()` share the tokenizer-based statement
 * matching used by `remove()`.
 *
 * See: https://github.com/wp-cli/wp-config-transformer/issues/80
 */
class TokenizerParseUpdateTest extends TestCase {

	/**
	 * @var string
	 */
	protected static $test_config_path;

	public static function set_up_before_class(): void {
		self::$test_config_path = __DIR__ . '/wp-config-test-tokenizer.php';
	}

	public static function tear_down_after_class(): void {
		if ( file_exists( self::$test_config_path ) ) {
			unlink( self::$test_config_path );
		}
	}

	/**
	 * @return array<string, array{string, string, string, string, string, array{raw?: bool, normalize?: bool}, string}>
	 */
	public static function parseAndUpdateProvider(): array {
		return array(
			'lone constant after opening brace'          => array(
				'constant',
				'WP_DEBUG',
				"<?php\nif ( true ) { define( 'WP_DEBUG', false ); }\n",
				'false',
				'true',
				array( 'raw' => true ),
				"<?php\nif ( true ) { define( 'WP_DEBUG', true ); }\n",
			),
			'lone constant after closing brace'          => array(
				'constant',
				'WP_DEBUG',
				"<?php\nif ( false ) {} define( 'WP_DEBUG', false );\n",
				'false',
				'true',
				array( 'raw' => true ),
				"<?php\nif ( false ) {} define( 'WP_DEBUG', true );\n",
			),
			'lone variable after opening brace'          => array(
				'variable',
				'table_prefix',
				"<?php\nif ( true ) { \$table_prefix = 'wp_'; }\n",
				"'wp_'",
				'custom_',
				array(),
				"<?php\nif ( true ) { \$table_prefix = 'custom_'; }\n",
			),
			'lone constant after alt-syntax colon'       => array(
				'constant',
				'WP_DEBUG',
				"<?php\nif ( true ): define( 'WP_DEBUG', false ); endif;\n",
				'false',
				'true',
				array( 'raw' => true ),
				"<?php\nif ( true ): define( 'WP_DEBUG', true ); endif;\n",
			),
			'lone variable in switch case'               => array(
				'variable',
				'table_prefix',
				"<?php\nswitch ( true ) { case true: \$table_prefix = 'wp_'; break; }\n",
				"'wp_'",
				'ms_',
				array(),
				"<?php\nswitch ( true ) { case true: \$table_prefix = 'ms_'; break; }\n",
			),
			'constant after inline block comment'        => array(
				'constant',
				'WP_DEBUG',
				"<?php\n/* Debugging. */ define( 'WP_DEBUG', false );\n",
				'false',
				'true',
				array( 'raw' => true ),
				"<?php\n/* Debugging. */ define( 'WP_DEBUG', true );\n",
			),
			'multiple constants on one line (first)'     => array(
				'constant',
				'WP_DEBUG',
				"<?php\ndefine( 'WP_DEBUG', false ); define( 'SCRIPT_DEBUG', false );\n",
				'false',
				'true',
				array( 'raw' => true ),
				"<?php\ndefine( 'WP_DEBUG', true ); define( 'SCRIPT_DEBUG', false );\n",
			),
			'multiple variables on one line (second)'    => array(
				'variable',
				'my_var',
				"<?php\n\$table_prefix = 'wp_'; \$my_var = 'foo';\n",
				"'foo'",
				'bar',
				array(),
				"<?php\n\$table_prefix = 'wp_'; \$my_var = 'bar';\n",
			),
			'identical copy in multi-line comment'       => array(
				'constant',
				'WP_DEBUG',
				"<?php\n/*\ndefine( 'WP_DEBUG', false );\n*/\ndefine( 'WP_DEBUG', false );\n",
				'false',
				'true',
				array( 'raw' => true ),
				"<?php\n/*\ndefine( 'WP_DEBUG', false );\n*/\ndefine( 'WP_DEBUG', true );\n",
			),
			'identical copy after semicolon in comment'  => array(
				'constant',
				'WP_DEBUG',
				"<?php\n// old; define( 'WP_DEBUG', false );\ndefine( 'WP_DEBUG', false );\n",
				'false',
				'true',
				array( 'raw' => true ),
				"<?php\n// old; define( 'WP_DEBUG', false );\ndefine( 'WP_DEBUG', true );\n",
			),
			'identical copy in string and inline HTML'   => array(
				'constant',
				'WP_DEBUG',
				"<?php\n\$doc = \"\ndefine( 'WP_DEBUG', false );\n\";\ndefine( 'WP_DEBUG', false );\n?>\ndefine( 'WP_DEBUG', false );\n",
				'false',
				'true',
				array( 'raw' => true ),
				"<?php\n\$doc = \"\ndefine( 'WP_DEBUG', false );\n\";\ndefine( 'WP_DEBUG', true );\n?>\ndefine( 'WP_DEBUG', false );\n",
			),
			'comment text matching inside string value'  => array(
				'constant',
				'NOTE',
				"<?php\n// example\ndefine( 'NOTE', 'see // example here' );\n",
				"'see // example here'",
				'updated',
				array(),
				"<?php\n// example\ndefine( 'NOTE', 'updated' );\n",
			),
			'comments around value containing old value' => array(
				'constant',
				'FOO',
				"<?php\ndefine( 'FOO', /* 'old' */ 'old' /* keep */ );\n",
				"'old'",
				'new',
				array(),
				"<?php\ndefine( 'FOO', /* 'old' */ 'new' /* keep */ );\n",
			),
			'multi-line variable with inner comment'     => array(
				'variable',
				'list',
				"<?php\n\$list = array(\n\t'a' => 1, // first\n);\n",
				"array(\n\t'a' => 1, // first\n)",
				'array()',
				array( 'raw' => true ),
				"<?php\n\$list = array();\n",
			),
			'multi-line define with inline comment'      => array(
				'constant',
				'WP_DEBUG',
				"<?php\ndefine(\n\t'WP_DEBUG',\n\tfalse // keep\n);\n",
				'false',
				'true',
				array( 'raw' => true ),
				"<?php\ndefine(\n\t'WP_DEBUG',\n\ttrue // keep\n);\n",
			),
			'non-boolean third argument with comma'      => array(
				'constant',
				'FOO',
				"<?php\ndefine( 'FOO', 'old', 'this comma, is fine' );\n",
				"'old'",
				'new',
				array(),
				"<?php\ndefine( 'FOO', 'new', 'this comma, is fine' );\n",
			),
			'parenthesized third argument'               => array(
				'constant',
				'FOO',
				"<?php\ndefine( 'FOO', 'old', ( 1 === 2 ) );\n",
				"'old'",
				'new',
				array(),
				"<?php\ndefine( 'FOO', 'new', ( 1 === 2 ) );\n",
			),
			'array value with third argument'            => array(
				'constant',
				'FOO',
				"<?php\ndefine( 'FOO', array( 'a', 'b' ), false );\n",
				"array( 'a', 'b' )",
				"array( 'c' )",
				array( 'raw' => true ),
				"<?php\ndefine( 'FOO', array( 'c' ), false );\n",
			),
			'trailing comma preserved on update'         => array(
				'constant',
				'FOO',
				"<?php\ndefine( 'FOO', 'old', );\n",
				"'old'",
				'new',
				array(),
				"<?php\ndefine( 'FOO', 'new', );\n",
			),
			'legacy braceless if constant'               => array(
				'constant',
				'ABSPATH',
				"<?php\nif ( ! defined( 'ABSPATH' ) )\n\tdefine( 'ABSPATH', dirname( __FILE__ ) . '/' );\n",
				"dirname( __FILE__ ) . '/'",
				"__DIR__ . '/'",
				array( 'raw' => true ),
				"<?php\nif ( ! defined( 'ABSPATH' ) )\n\tdefine( 'ABSPATH', __DIR__ . '/' );\n",
			),
			'braceless else if variable'                 => array(
				'variable',
				'table_prefix',
				"<?php\nif ( false ) \$other = 'a'; else if ( true ) \$table_prefix = 'wp_';\n",
				"'wp_'",
				'alt_',
				array(),
				"<?php\nif ( false ) \$other = 'a'; else if ( true ) \$table_prefix = 'alt_';\n",
			),
			'braceless else variable'                    => array(
				'variable',
				'table_prefix',
				"<?php\nif ( false ) \$other = 'a'; else \$table_prefix = 'wp_';\n",
				"'wp_'",
				'alt_',
				array(),
				"<?php\nif ( false ) \$other = 'a'; else \$table_prefix = 'alt_';\n",
			),
			'braceless do-while variable'                => array(
				'variable',
				'table_prefix',
				"<?php\ndo\n\t\$table_prefix = 'wp_';\nwhile ( false );\n",
				"'wp_'",
				'alt_',
				array(),
				"<?php\ndo\n\t\$table_prefix = 'alt_';\nwhile ( false );\n",
			),
			'braceless do-while constant'                => array(
				'constant',
				'WP_DEBUG',
				"<?php\ndo define( 'WP_DEBUG', false ); while ( false );\n",
				'false',
				'true',
				array( 'raw' => true ),
				"<?php\ndo define( 'WP_DEBUG', true ); while ( false );\n",
			),
			'class constant value (double colon)'        => array(
				'constant',
				'FOO',
				"<?php\ndefine( 'FOO', Foo::BAR );\n",
				'Foo::BAR',
				'Foo::BAZ',
				array( 'raw' => true ),
				"<?php\ndefine( 'FOO', Foo::BAZ );\n",
			),
			'variable skips local in function body'      => array(
				'variable',
				'table_prefix',
				"<?php\n\$table_prefix = 'wp_';\nfunction get_prefix() {\n\t\$table_prefix = 'local_';\n\treturn \$table_prefix;\n}\n",
				"'wp_'",
				'site_',
				array(),
				"<?php\n\$table_prefix = 'site_';\nfunction get_prefix() {\n\t\$table_prefix = 'local_';\n\treturn \$table_prefix;\n}\n",
			),
			'constant inside assigned closure'           => array(
				'constant',
				'WP_DEBUG',
				"<?php\n\$setup = function () {\n\t\$local = true;\n\tdefine( 'WP_DEBUG', false );\n};\n",
				'false',
				'true',
				array( 'raw' => true ),
				"<?php\n\$setup = function () {\n\t\$local = true;\n\tdefine( 'WP_DEBUG', true );\n};\n",
			),
			'identical duplicates update only the last'  => array(
				'constant',
				'WP_DEBUG',
				"<?php\ndefine( 'WP_DEBUG', false );\ndefine( 'WP_DEBUG', false );\n",
				'false',
				'true',
				array( 'raw' => true ),
				"<?php\ndefine( 'WP_DEBUG', false );\ndefine( 'WP_DEBUG', true );\n",
			),
			'differing variable duplicates update last'  => array(
				'variable',
				'table_prefix',
				"<?php\n\$table_prefix = 'first_';\n\$table_prefix = 'second_';\n",
				"'second_'",
				'third_',
				array(),
				"<?php\n\$table_prefix = 'first_';\n\$table_prefix = 'third_';\n",
			),
			'constant ended by close tag'                => array(
				'constant',
				'WP_DEBUG',
				"<?php define( 'WP_DEBUG', false ) ?>\n",
				'false',
				'true',
				array( 'raw' => true ),
				"<?php define( 'WP_DEBUG', true ) ?>\n",
			),
			'constant ended by close tag normalized'     => array(
				'constant',
				'WP_DEBUG',
				"<?php define( 'WP_DEBUG', false ) ?>\n",
				'false',
				'true',
				array(
					'raw'       => true,
					'normalize' => true,
				),
				"<?php define( 'WP_DEBUG', true ); ?>\n",
			),
			'variable ended by close tag'                => array(
				'variable',
				'table_prefix',
				"<?php \$table_prefix = 'wp_' ?>\n",
				"'wp_'",
				'new_',
				array(),
				"<?php \$table_prefix = 'new_' ?>\n",
			),
			'normalize preserves indentation'            => array(
				'constant',
				'WP_DEBUG',
				"<?php\nif ( true ) {\n\tdefine(   'WP_DEBUG' ,   false , false ); // keep\n}\n",
				'false',
				'true',
				array(
					'raw'       => true,
					'normalize' => true,
				),
				"<?php\nif ( true ) {\n\tdefine( 'WP_DEBUG', true ); // keep\n}\n",
			),
			'normalize after inline block comment'       => array(
				'constant',
				'WP_DEBUG',
				"<?php\n/* note */ define(  'WP_DEBUG',false );\n",
				'false',
				'true',
				array(
					'raw'       => true,
					'normalize' => true,
				),
				"<?php\n/* note */ define( 'WP_DEBUG', true );\n",
			),
		);
	}

	/**
	 * @dataProvider parseAndUpdateProvider
	 *
	 * @param array{raw?: bool, normalize?: bool} $options Update options.
	 */
	#[DataProvider( 'parseAndUpdateProvider' )] // phpcs:ignore PHPCompatibility.Attributes.NewAttributes.PHPUnitAttributeFound
	public function testParseAndUpdate( string $type, string $name, string $source, string $expected_value, string $new_value, array $options, string $expected_source ): void {
		file_put_contents( self::$test_config_path, $source );

		$config_transformer = new WPConfigTransformer( self::$test_config_path );
		$this->assertTrue( $config_transformer->exists( $type, $name ) );
		$this->assertSame( $expected_value, $config_transformer->get_value( $type, $name ) );
		$this->assertTrue( $config_transformer->update( $type, $name, $new_value, $options ) );
		$this->assertSame( $expected_source, file_get_contents( self::$test_config_path ) );
	}

	/**
	 * @return array<string, array{string, string, string, string}>
	 */
	public static function removeLoneInlineProvider(): array {
		return array(
			'lone constant after opening brace'    => array(
				'constant',
				'WP_DEBUG',
				"<?php\nif ( true ) { define( 'WP_DEBUG', true ); }\n",
				"<?php\nif ( true ) { }\n",
			),
			'lone constant after closing brace'    => array(
				'constant',
				'WP_DEBUG',
				"<?php\nif ( false ) {} define( 'WP_DEBUG', true );\n",
				"<?php\nif ( false ) {}\n",
			),
			'lone constant after alt-syntax colon' => array(
				'constant',
				'WP_DEBUG',
				"<?php\nif ( true ): define( 'WP_DEBUG', true ); endif;\n",
				"<?php\nif ( true ): endif;\n",
			),
			'lone variable after opening brace'    => array(
				'variable',
				'table_prefix',
				"<?php\nif ( true ) { \$table_prefix = 'wp_'; }\n",
				"<?php\nif ( true ) { }\n",
			),
			'lone constant ended by close tag'     => array(
				'constant',
				'WP_DEBUG',
				"<?php define( 'WP_DEBUG', true ) ?>\n",
				"<?php ?>\n",
			),
			'constant inside assigned closure'     => array(
				'constant',
				'WP_DEBUG',
				"<?php\n\$setup = function () {\n\tdefine( 'WP_DEBUG', true );\n};\n",
				"<?php\n\$setup = function () {\n};\n",
			),
			'nested duplicate inside define value' => array(
				'constant',
				'WP_DEBUG',
				"<?php\ndefine( 'WP_DEBUG', ( function () { define( 'WP_DEBUG', false ); return true; } )() );\ndefine( 'FORCE_SSL_ADMIN', true );\n",
				"<?php\ndefine( 'FORCE_SSL_ADMIN', true );\n",
			),
		);
	}

	/**
	 * @dataProvider removeLoneInlineProvider
	 */
	#[DataProvider( 'removeLoneInlineProvider' )] // phpcs:ignore PHPCompatibility.Attributes.NewAttributes.PHPUnitAttributeFound
	public function testRemoveLoneInlineDefinitions( string $type, string $name, string $source, string $expected ): void {
		file_put_contents( self::$test_config_path, $source );

		$config_transformer = new WPConfigTransformer( self::$test_config_path );
		$this->assertTrue( $config_transformer->remove( $type, $name ) );
		$this->assertFalse( $config_transformer->exists( $type, $name ) );
		$this->assertSame( $expected, file_get_contents( self::$test_config_path ) );
	}

	/**
	 * @return array<string, array{string, string, string}>
	 */
	public static function notFoundProvider(): array {
		return array(
			'local variable in function'         => array( 'variable', 'table_prefix', "<?php\nfunction f() {\n\t\$table_prefix = 'x_';\n}\n" ),
			'global variable inside function'    => array( 'variable', 'table_prefix', "<?php\nfunction f() {\n\tglobal \$table_prefix;\n\t\$table_prefix = 'x_';\n}\n" ),
			'local variable in IIFE'             => array( 'variable', 'debug', "<?php\n( static function () {\n\t\$debug = true;\n} )();\n" ),
			'class property'                     => array( 'variable', 'table_prefix', "<?php\nclass C {\n\tpublic \$table_prefix = 'x_';\n}\n" ),
			'variable in for header'             => array( 'variable', 'x', "<?php\nfor ( \$i = 0; \$x = 1; \$i++ ) {}\n" ),
			'variable in match arm'              => array( 'variable', 'x', "<?php\n\$r = match ( true ) { \$x = 1 => true };\n" ),
			'constant in ternary'                => array( 'constant', 'X', "<?php\n\$r = true ? 1 : define( 'X', 1 );\n" ),
			'constant with trailing expression'  => array( 'constant', 'X', "<?php\ndefine( 'X', 1 ) or die();\n" ),
			'constant in string literal'         => array( 'constant', 'X', "<?php\n\$s = \"\ndefine( 'X', 1 );\n\";\n" ),
			'constant in inline HTML'            => array( 'constant', 'X', "<?php\n?>\ndefine( 'X', 1 );\n" ),
			'constant with hyphen in name'       => array( 'constant', 'FOO-BAR', "<?php\ndefine( 'FOO-BAR', 1 );\n" ),
			'constant with empty name'           => array( 'constant', '', "<?php\ndefine( '', 1 );\n" ),
			'constant with binary-prefix string' => array( 'constant', 'FOO', "<?php\ndefine( b'FOO', 1 );\n" ),
			'define with named first argument'   => array( 'constant', 'X', "<?php\ndefine( constant_name: 'X', value: 'old' );\n" ),
			'define with named value argument'   => array( 'constant', 'X', "<?php\ndefine( 'X', value: 'old' );\n" ),
			'define with reordered named args'   => array( 'constant', 'X', "<?php\nif ( true ) { define( 'X', case_insensitive: false, value: 'old' ); }\n" ),
			'define with named third argument'   => array( 'constant', 'X', "<?php\ndefine( 'X', 'old', case_insensitive: false );\n" ),
			'define as label'                    => array( 'constant', 'X', "<?php\ndefine:\n" ),
			'define with empty value'            => array( 'constant', 'X', "<?php\ndefine( 'X', );\n" ),
			'unclosed define before close tag'   => array( 'constant', 'X', "<?php\ndefine( 'X', 1 ?>\n" ),
			'unterminated define at EOF'         => array( 'constant', 'X', "<?php\ndefine( 'X', 1 )" ),
			'unterminated variable at EOF'       => array( 'variable', 'x', "<?php\n\$x = 1" ),
			'variable with empty value'          => array( 'variable', 'x', "<?php\n\$x = ;\n" ),
			'variable empty before close tag'    => array( 'variable', 'x', "<?php\n\$x = ?>\n" ),
		);
	}

	/**
	 * @dataProvider notFoundProvider
	 */
	#[DataProvider( 'notFoundProvider' )] // phpcs:ignore PHPCompatibility.Attributes.NewAttributes.PHPUnitAttributeFound
	public function testNonConfigStatementsAreIgnored( string $type, string $name, string $source ): void {
		file_put_contents( self::$test_config_path, $source );

		$config_transformer = new WPConfigTransformer( self::$test_config_path );
		$this->assertFalse( $config_transformer->exists( $type, $name ) );
	}

	public function testRemoveLeavesLoneBracelessIfUntouched(): void {
		$source = "<?php\nif ( ! defined( 'ABSPATH' ) )\n\tdefine( 'ABSPATH', __DIR__ . '/' );\nrequire_once ABSPATH . 'wp-settings.php';\n";
		file_put_contents( self::$test_config_path, $source );

		$config_transformer = new WPConfigTransformer( self::$test_config_path );
		$this->assertTrue( $config_transformer->exists( 'constant', 'ABSPATH' ) );
		$this->assertFalse( $config_transformer->remove( 'constant', 'ABSPATH' ) );
		$this->assertSame( $source, file_get_contents( self::$test_config_path ) );
	}

	public function testRemoveLeavesLoneBracelessDoUntouched(): void {
		$source = "<?php\ndo\n\t\$table_prefix = 'wp_';\nwhile ( false );\n";
		file_put_contents( self::$test_config_path, $source );

		$config_transformer = new WPConfigTransformer( self::$test_config_path );
		$this->assertTrue( $config_transformer->exists( 'variable', 'table_prefix' ) );
		$this->assertFalse( $config_transformer->remove( 'variable', 'table_prefix' ) );
		$this->assertSame( $source, file_get_contents( self::$test_config_path ) );
	}

	public function testRemoveVariableLeavesExistsFalseWhenLocalRemains(): void {
		$source = "<?php\n\$table_prefix = 'wp_';\nfunction f() {\n\t\$table_prefix = 'local_';\n}\n";
		file_put_contents( self::$test_config_path, $source );

		$config_transformer = new WPConfigTransformer( self::$test_config_path );
		$this->assertTrue( $config_transformer->remove( 'variable', 'table_prefix' ) );
		$this->assertFalse( $config_transformer->exists( 'variable', 'table_prefix' ) );
	}

	public function testUpdateSameValueReturnsFalse(): void {
		$source = "<?php\ndefine( 'WP_DEBUG', true );\n";
		file_put_contents( self::$test_config_path, $source );

		$config_transformer = new WPConfigTransformer( self::$test_config_path );
		$this->assertFalse( $config_transformer->update( 'constant', 'WP_DEBUG', 'true', array( 'raw' => true ) ) );
		$this->assertSame( $source, file_get_contents( self::$test_config_path ) );
	}

	public function testParseWpConfigPreservesReturnShape(): void {
		$source = "<?php\ndefine( 'FOO', 'bar', false );\ndefine( 'BAZ', 'qux', );\n\$table_prefix = 'wp_';\n";
		file_put_contents( self::$test_config_path, $source );

		$transformer = new class( self::$test_config_path ) extends WPConfigTransformer {
			/**
			 * @return array<string, array<string, array{src: string, value: string, parts: array<string>, offset: int, value_offset: int}>>
			 */
			public function expose_parse( string $src ): array {
				return $this->parse_wp_config( $src );
			}
		};

		$parsed = $transformer->expose_parse( $source );

		$this->assertSame(
			array( "define( 'FOO'", ", 'bar'", ', false );' ),
			$parsed['constant']['FOO']['parts']
		);
		$this->assertSame(
			array( "define( 'BAZ'", ", 'qux', ", ');' ),
			$parsed['constant']['BAZ']['parts']
		);
		$this->assertSame(
			array( '$table_prefix =', " 'wp_';" ),
			$parsed['variable']['table_prefix']['parts']
		);

		foreach ( array( $parsed['constant']['FOO'], $parsed['constant']['BAZ'], $parsed['variable']['table_prefix'] ) as $entry ) {
			$this->assertSame( $entry['src'], implode( '', $entry['parts'] ) );
			$this->assertSame( $entry['src'], substr( $source, $entry['offset'], strlen( $entry['src'] ) ) );
			$this->assertSame( $entry['value'], substr( $source, $entry['value_offset'], strlen( $entry['value'] ) ) );
		}
	}
}
