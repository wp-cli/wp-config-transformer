<?php

use WP_CLI\Tests\TestCase;

class SaveTest extends TestCase {

	/**
	 * @var string
	 */
	private $temp_dir;

	protected function setUp(): void {
		parent::setUp();
		$this->temp_dir = sys_get_temp_dir() . '/wp-config-transformer-test-' . uniqid();
		mkdir( $this->temp_dir );
	}

	protected function tearDown(): void {
		foreach ( glob( $this->temp_dir . '/*' ) ?: [] as $file ) {
			unlink( $file );
		}
		foreach ( glob( $this->temp_dir . '/.*' ) ?: [] as $file ) {
			if ( is_file( $file ) ) {
				unlink( $file );
			}
		}
		rmdir( $this->temp_dir );
		parent::tearDown();
	}

	public function testSavePreservesPermissionsAndLeavesNoTempFiles(): void {
		$path = $this->temp_dir . '/wp-config.php';
		file_put_contents( $path, "<?php\ndefine( 'DB_NAME', 'old' );\n" );
		chmod( $path, 0640 );

		$transformer = new WPConfigTransformer( $path );
		$transformer->update( 'constant', 'DB_NAME', 'new' );

		$this->assertStringContainsString( "'new'", (string) file_get_contents( $path ) );
		$this->assertSame( 0640, fileperms( $path ) & 0777 );
		$this->assertSame( [ $path ], glob( $this->temp_dir . '/*' ) );
		$this->assertEmpty( glob( $this->temp_dir . '/.wp-config-*' ) );
	}

	public function testSaveThroughSymlinkUpdatesTargetAndKeepsLink(): void {
		$target = $this->temp_dir . '/real-config.php';
		$link   = $this->temp_dir . '/wp-config.php';
		file_put_contents( $target, "<?php\ndefine( 'DB_NAME', 'old' );\n" );
		symlink( $target, $link );

		$transformer = new WPConfigTransformer( $link );
		$transformer->update( 'constant', 'DB_NAME', 'new' );

		$this->assertTrue( is_link( $link ) );
		$this->assertStringContainsString( "'new'", (string) file_get_contents( $target ) );
	}
}
