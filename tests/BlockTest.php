<?php

use WP_CLI\Tests\TestCase;

class BlockTest extends TestCase {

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
	 * @var array<string, array<int, string>>
	 */
	protected static $block_data = array();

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

		$block_data = explode( PHP_EOL . '---' . PHP_EOL, self::get_fixture_contents( 'block-data.txt' ) );

		self::$block_data['constant'] = array_values(
			array_filter(
				$block_data,
				function ( $v ) {
					return ( false !== strpos( $v, 'TEST_CONST_#' ) );
				}
			)
		);

		// Trailing commas were introduced in PHP 7.3, see https://wiki.php.net/rfc/trailing-comma-function-calls.
		if ( PHP_VERSION_ID >= 70300 ) {
			self::$block_data['constant'] = array_merge( self::$block_data['constant'], self::getConstantsWithTrailingComma() );
		}

		self::$block_data['variable'] = array_values(
			array_filter(
				$block_data,
				function ( $v ) {
					return ( false !== strpos( $v, 'test_var_#' ) );
				}
			)
		);

		$contents = '<?php' . PHP_EOL . PHP_EOL;

		foreach ( self::$block_data['constant'] as $b => $block ) {
			foreach ( self::$raw_data as $d => $data ) {
				$contents .= str_replace( 'TEST_CONST_#', "TEST_CONST_BLOCK_{$b}_RAW_{$d}", $block ) . PHP_EOL;
			}
			foreach ( self::$string_data as $d => $data ) {
				$contents .= str_replace( 'TEST_CONST_#', "TEST_CONST_BLOCK_{$b}_STRING_{$d}", $block ) . PHP_EOL;
			}
		}

		foreach ( self::$block_data['variable'] as $b => $block ) {
			foreach ( self::$raw_data as $d => $data ) {
				$contents .= str_replace( 'test_var_#', "test_var_block_{$b}_raw_{$d}", $block ) . PHP_EOL;
			}
			foreach ( self::$string_data as $d => $data ) {
				$contents .= str_replace( 'test_var_#', "test_var_block_{$b}_string_{$d}", $block ) . PHP_EOL;
			}
		}

		self::$test_config_path = __DIR__ . '/wp-config-test-block.php';
		file_put_contents( self::$test_config_path, $contents );
		self::$config_transformer = new WPConfigTransformer( self::$test_config_path );
	}

	/**
	 * @return array<int, string>
	 */
	private static function getConstantsWithTrailingComma() {
		// Note: Heredoc/nowdoc with an indented closing marker is not supported in PHP 7.2 or earlier.
		$multiline = <<<'MULTILIE'
			define(
				"TEST_CONST_#", "oldvalue",
			);
MULTILIE;

		return [
			'define("TEST_CONST_#", "oldvalue",);',
			'define("TEST_CONST_#", "oldvalue", );',
			'define("TEST_CONST_#", "oldvalue",  );',
			'define("TEST_CONST_#", "oldvalue", false,   );',
			$multiline,
		];
	}

	public static function tear_down_after_class(): void {
		unlink( self::$test_config_path );
	}

	public function testBlockRawConstants(): void {
		foreach ( self::$block_data['constant'] as $b => $block ) {
			foreach ( self::$raw_data as $d => $data ) {
				$name = "TEST_CONST_BLOCK_{$b}_RAW_{$d}";
				$this->assertTrue( self::$config_transformer->exists( 'constant', $name ), $name );
				$this->assertTrue( self::$config_transformer->update( 'constant', $name, $data, array( 'raw' => true ) ), $name );
			}
		}
	}

	public function testBlockStringConstants(): void {
		foreach ( self::$block_data['constant'] as $b => $block ) {
			foreach ( self::$string_data as $d => $data ) {
				$name = "TEST_CONST_BLOCK_{$b}_STRING_{$d}";
				$this->assertTrue( self::$config_transformer->exists( 'constant', $name ), $name );
				$this->assertTrue( self::$config_transformer->update( 'constant', $name, $data ), $name );
			}
		}
	}

	public function testBlockRawVariables(): void {
		foreach ( self::$block_data['variable'] as $b => $block ) {
			foreach ( self::$raw_data as $d => $data ) {
				$name = "test_var_block_{$b}_raw_{$d}";
				$this->assertTrue( self::$config_transformer->exists( 'variable', $name ), "\${$name}" );
				$this->assertTrue( self::$config_transformer->update( 'variable', $name, $data, array( 'raw' => true ) ), "\${$name}" );
			}
		}
	}

	public function testBlockStringVariables(): void {
		foreach ( self::$block_data['variable'] as $b => $block ) {
			foreach ( self::$string_data as $d => $data ) {
				$name = "test_var_block_{$b}_string_{$d}";
				$this->assertTrue( self::$config_transformer->exists( 'variable', $name ), "\${$name}" );
				$this->assertTrue( self::$config_transformer->update( 'variable', $name, $data ), "\${$name}" );
			}
		}
	}

	public function testConfigValues(): void {
		require_once self::$test_config_path;

		// Constants
		foreach ( self::$block_data['constant'] as $b => $block ) {
			// Raw
			foreach ( self::$raw_data as $d => $data ) {
				// Convert string to a real value.
				eval( "\$data = $data;" ); // phpcs:ignore Squiz.PHP.Eval.Discouraged
				$name = "TEST_CONST_BLOCK_{$b}_RAW_{$d}";
				$this->assertTrue( defined( $name ), $name );
				$this->assertNotSame( 'oldvalue', constant( $name ), $name );
				$this->assertEquals( $data, constant( $name ), $name );
			}
			// Strings
			foreach ( self::$string_data as $d => $data ) {
				$name = "TEST_CONST_BLOCK_{$b}_STRING_{$d}";
				$this->assertTrue( defined( $name ), $name );
				$this->assertNotSame( 'oldvalue', constant( $name ), $name );
				$this->assertEquals( $data, constant( $name ), $name );
			}
		}

		// Variables
		foreach ( self::$block_data['variable'] as $b => $block ) {
			// Raw
			foreach ( self::$raw_data as $d => $data ) {
				// Convert string to a real value.
				eval( "\$data = $data;" ); // phpcs:ignore Squiz.PHP.Eval.Discouraged
				$name = "test_var_block_{$b}_raw_{$d}";
				$this->assertTrue( ( isset( ${$name} ) || is_null( ${$name} ) ), "\${$name}" );
				$this->assertNotSame( 'oldvalue', ${$name}, "\${$name}" );
				$this->assertEquals( $data, ${$name}, "\${$name}" );
			}
			// Strings
			foreach ( self::$string_data as $d => $data ) {
				$name = "test_var_block_{$b}_string_{$d}";
				$this->assertTrue( ( isset( ${$name} ) || is_null( ${$name} ) ), "\${$name}" );
				$this->assertNotSame( 'oldvalue', ${$name}, "\${$name}" );
				$this->assertEquals( $data, ${$name}, "\${$name}" );
			}
		}
	}
}
