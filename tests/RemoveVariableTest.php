<?php

use PHPUnit\Framework\Attributes\DataProvider;
use WP_CLI\Tests\TestCase;

/**
 * Removing a variable must remove only its own statement, and leave the statements after it untouched.
 *
 * See: https://github.com/wp-cli/wp-config-transformer/issues/75
 */
class RemoveVariableTest extends TestCase {

	/**
	 * @var string
	 */
	protected static $test_config_path;

	public static function set_up_before_class(): void {
		self::$test_config_path = __DIR__ . '/wp-config-test-remove-variable.php';
	}

	public static function tear_down_after_class(): void {
		if ( file_exists( self::$test_config_path ) ) {
			unlink( self::$test_config_path );
		}
	}

	/**
	 * @return array<string, array{string, string, string}>
	 */
	public static function removeVariableProvider(): array {
		$tail = "\n/**\n * For developers: WordPress debugging mode.\n */\ndefine( 'WP_DEBUG', false );\n\n/* Add any custom values between this line and the \"stop editing\" line. */\n";

		return array(
			'no trailing comment'               => array(
				'table_prefix',
				"<?php\n\$table_prefix = 'wp_';\n{$tail}",
				"<?php\n{$tail}",
			),
			'trailing line comment'             => array(
				'table_prefix',
				"<?php\n\$table_prefix = 'wp_'; // changed from default\n{$tail}",
				"<?php\n{$tail}",
			),
			'trailing hash comment'             => array(
				'table_prefix',
				"<?php\n\$table_prefix = 'wp_'; # changed from default\n{$tail}",
				"<?php\n{$tail}",
			),
			'trailing block comment'            => array(
				'table_prefix',
				"<?php\n\$table_prefix = 'wp_'; /* changed from default */\n{$tail}",
				"<?php\n{$tail}",
			),
			'trailing block and line comment'   => array(
				'table_prefix',
				"<?php\n\t\$table_prefix = 'wp_'; /* changed */ // from default\n{$tail}",
				"<?php\n{$tail}",
			),
			'semicolon in the value'            => array(
				'table_prefix',
				"<?php\n\$table_prefix = 'wp;_'; // changed from default\n{$tail}",
				"<?php\n{$tail}",
			),
			'multi-line value with comments'    => array(
				'list',
				"<?php\n\$list = array(\n\t'a' => 1, // first;\n\t'b' => function () { return 2; },\n); // done\ndefine( 'WP_DEBUG', false );\n",
				"<?php\ndefine( 'WP_DEBUG', false );\n",
			),
			'statement after it on the line'    => array(
				'table_prefix',
				"<?php\n\$table_prefix = 'wp_'; define( 'WP_DEBUG', false );\n",
				"<?php\ndefine( 'WP_DEBUG', false );\n",
			),
			'statement before it on the line'   => array(
				'table_prefix',
				"<?php\ndefine( 'WP_DEBUG', false ); \$table_prefix = 'wp_'; // changed\ndefine( 'WP_CACHE', true );\n",
				"<?php\ndefine( 'WP_DEBUG', false );\ndefine( 'WP_CACHE', true );\n",
			),
			'last line without a line break'    => array(
				'table_prefix',
				"<?php\ndefine( 'WP_DEBUG', false );\n\$table_prefix = 'wp_'; // changed",
				"<?php\ndefine( 'WP_DEBUG', false );\n",
			),
			'variable with a longer name'       => array(
				'table_prefix',
				"<?php\n\$table_prefix_old = 'old_';\n\$table_prefix = 'wp_'; // changed\n",
				"<?php\n\$table_prefix_old = 'old_';\n",
			),
			'duplicate assignments'             => array(
				'table_prefix',
				"<?php\n\$table_prefix = 'old_'; // first\ndefine( 'WP_DEBUG', false );\n\$table_prefix = 'wp_';\n",
				"<?php\ndefine( 'WP_DEBUG', false );\n",
			),
			'closure with an attribute'         => array(
				'fn',
				"<?php\n\$fn = #[Attr]\nfunction () { return 2; };\ndefine( 'WP_DEBUG', false );\n",
				"<?php\ndefine( 'WP_DEBUG', false );\n",
			),
			'assignment in a for header'        => array(
				'table_prefix',
				"<?php\nfor ( \$i = 0; \$table_prefix = 'old_'; \$i++ ) { break; }\n\$table_prefix = 'wp_';\n",
				"<?php\nfor ( \$i = 0; \$table_prefix = 'old_'; \$i++ ) { break; }\n",
			),
			'alternative syntax blocks'         => array(
				'table_prefix',
				"<?php\nif ( defined( 'MULTISITE' ) ):\n\t\$table_prefix = 'ms_';\nelse:\n\t\$table_prefix = 'wp_'; // default\nendif;\ndefine( 'WP_DEBUG', false );\n",
				"<?php\nif ( defined( 'MULTISITE' ) ):\nelse:\nendif;\ndefine( 'WP_DEBUG', false );\n",
			),
			'if without braces'                 => array(
				'table_prefix',
				"<?php\nif ( true ) \$table_prefix = 'old_';\n\$table_prefix = 'wp_';\ndefine( 'WP_DEBUG', false );\n",
				"<?php\nif ( true ) \$table_prefix = 'old_';\ndefine( 'WP_DEBUG', false );\n",
			),
			'local variable in a function'      => array(
				'table_prefix',
				"<?php\n\$table_prefix = 'wp_';\nfunction get_prefix() { \$table_prefix = 'x_'; return \$table_prefix; }\n",
				"<?php\nfunction get_prefix() { \$table_prefix = 'x_'; return \$table_prefix; }\n",
			),
			'assignment in a match arm'         => array(
				'table_prefix',
				"<?php\n\$table_prefix = 'wp_';\n\$result = match ( true ) { \$table_prefix = 'old_' => true };\nif ( true ) { define( 'WP_DEBUG', false ); }\n",
				"<?php\n\$result = match ( true ) { \$table_prefix = 'old_' => true };\nif ( true ) { define( 'WP_DEBUG', false ); }\n",
			),
			'switch labels'                     => array(
				'table_prefix',
				"<?php\nswitch ( true ) {\n\tcase true:\n\t\t\$table_prefix = 'wp_'; // c\n\t\tbreak;\n\tdefault:\n\t\t\$table_prefix = 'x_';\n}\n",
				"<?php\nswitch ( true ) {\n\tcase true:\n\t\tbreak;\n\tdefault:\n}\n",
			),
			'declare block'                     => array(
				'table_prefix',
				"<?php\ndeclare( ticks = 1 ):\n\t\$table_prefix = 'wp_';\nenddeclare;\n",
				"<?php\ndeclare( ticks = 1 ):\nenddeclare;\n",
			),
			'assignment after a ternary colon'  => array(
				'table_prefix',
				"<?php\n\$table_prefix = 'wp_';\n\$x = true ? 1 : \$table_prefix = 'y_';\n",
				"<?php\n\$x = true ? 1 : \$table_prefix = 'y_';\n",
			),
			'compound assignment'               => array(
				'table_prefix',
				"<?php\n\$table_prefix = 'wp_';\n\$table_prefix .= 'site_'; // keep\n",
				"<?php\n\$table_prefix .= 'site_'; // keep\n",
			),
			'assignment ended by a close tag'   => array(
				'table_prefix',
				"<?php\n\$table_prefix = 'wp_';\n?>\n<?php \$table_prefix = 'old_' ?>\n",
				"<?php\n?>\n<?php ?>\n",
			),
			'trailing spaces after it'          => array(
				'table_prefix',
				"<?php\ndefine( 'WP_DEBUG', false ); \$table_prefix = 'wp_';  \ndefine( 'WP_CACHE', true );\n",
				"<?php\ndefine( 'WP_DEBUG', false );\ndefine( 'WP_CACHE', true );\n",
			),
			'multi-line block comment after it' => array(
				'table_prefix',
				"<?php\n\$table_prefix = 'wp_'; /* changed\n from default */\ndefine( 'WP_DEBUG', false );\n",
				"<?php\n/* changed\n from default */\ndefine( 'WP_DEBUG', false );\n",
			),
		);
	}

	/**
	 * @dataProvider removeVariableProvider
	 */
	#[DataProvider( 'removeVariableProvider' )] // phpcs:ignore PHPCompatibility.Attributes.NewAttributes.PHPUnitAttributeFound
	public function testRemoveVariable( string $name, string $source, string $expected ): void {
		file_put_contents( self::$test_config_path, $source );

		$config_transformer = new WPConfigTransformer( self::$test_config_path );
		$this->assertTrue( $config_transformer->remove( 'variable', $name ) );
		$this->assertSame( $expected, file_get_contents( self::$test_config_path ) );
	}
}
