<?php

declare( strict_types=1 );

namespace PinkCrab\Perique_Build\Tests;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use PinkCrab\Perique_Build\Config;
use PinkCrab\Perique_Build\Shell;
use PinkCrab\Perique_Build\Zip;

/** Builds a real little plugin with the real command. The first run downloads php-scoper. */
#[Group( 'build' )]
final class Test_Build extends TestCase {

	use Uses_Files { setUp as private folder; }

	private const PHAR = '/.phpunit.cache/php-scoper-0.19.0.phar';

	protected function setUp(): void {
		$this->folder();
		$this->files(
			array(
				'packages/pack/composer.json'      => '{"name":"test/pack","version":"1.0.0","autoload":{"psr-4":{"Pack\\\\":"src"},"files":["src/functions.php","tests/needed.php"]}}',
				'packages/pack/src/Thing.php'      => '<?php namespace Pack; class Thing { public static function make( string $kind ): object { $class = "Pack\\\\Kind\\\\$kind"; return new $class(); } public function order(): bool { return class_exists( "WC_Order" ) && function_exists( "wc_get_order" ) && apply_filters( "PinkCrab/thing", true ); } }',
				'packages/pack/src/Kind/One.php'   => '<?php namespace Pack\Kind; class One { public function part(): string { return explode( "\\\\", get_class( $this ) )[1]; } }',
				'packages/pack/src/functions.php'  => '<?php namespace Pack; function helper(): string { return __FUNCTION__; }',
				'packages/pack/tests/needed.php'   => '<?php define( "PACK_LOADED", true );',
				'packages/pack/tests/ATest.php'    => '<?php class ATest extends WP_UnitTestCase {}',
				'packages/old/composer.json'       => '{"name":"test/old","version":"1.0.0","autoload":{"psr-0":{"Old":"src/"}}}',
				'packages/old/src/Old/Thing.php'   => '<?php namespace Old; class Thing {}',
				'my-plugin/composer.json'          => '{"name":"test/my-plugin","repositories":[{"type":"path","url":"../packages/*","options":{"symlink":false}},{"packagist.org":false}],"require":{"test/pack":"*","test/old":"*"},"autoload":{"psr-4":{"Mine\\\\":"src/"}}}',
				'my-plugin/my-plugin.php'          => '<?php require __DIR__ . "/vendor/autoload.php"; function my_plugin_run() { return new Mine\Main(); }',
				'my-plugin/src/Main.php'           => '<?php namespace Mine; use Pack\Thing; use function Pack\helper; class Main { public function all(): array { return array( Thing::class, get_class( Thing::make( "One" ) ), Thing::make( "One" )->part(), helper(), ( new Thing() )->order(), get_class( new \Old\Thing() ), new \WC_Order() instanceof \WC_Order, PHP_VERSION_ID > 1 ); } }',
				'my-plugin/README.md'              => 'Not in the zip.',
			)
		);
		$cached = dirname( __DIR__ ) . self::PHAR;
		if ( is_file( $cached ) ) {
			Shell::copy( $cached, "{$this->dir}/my-plugin/.perique-build/" . basename( self::PHAR ) );
		}
	}

	/** Run the command. @return array{int, string} The exit code, and what it said. */
	private function command( string ...$args ): array {
		$run = proc_open( array( PHP_BINARY, dirname( __DIR__ ) . '/bin/perique-build', ...$args ), array( 1 => array( 'pipe', 'w' ), 2 => array( 'redirect', 1 ) ), $pipes, "{$this->dir}/my-plugin" );
		$this->assertIsResource( $run );
		$said = (string) stream_get_contents( $pipes[1] );
		$code = proc_close( $run );
		$got  = "{$this->dir}/my-plugin/.perique-build/" . basename( self::PHAR );
		if ( is_file( $got ) ) {
			Shell::copy( $got, dirname( __DIR__ ) . self::PHAR );
		}
		return array( $code, $said );
	}

	#[TestDox( 'init makes the settings, a workflow and the ignored folders, and never replaces them.' )]
	public function test_init(): void {
		$this->assertSame( 0, $this->command( 'init' )[0] );
		$root   = "{$this->dir}/my-plugin";
		$config = Config::load( $root );
		$this->assertSame( array( 'my-plugin', 'Mine\Vendor', array( 'my-plugin.php', 'src' ) ), array( $config->slug, $config->prefix, $config->files ) );
		$this->assertStringContainsString( 'path: dist/my-plugin.zip', (string) file_get_contents( "$root/.github/workflows/build.yml" ) );
		$this->assertStringNotContainsString( '{{slug}}', (string) file_get_contents( "$root/.github/workflows/build.yml" ) );
		$this->assertStringContainsString( '/dist/', (string) file_get_contents( "$root/.gitignore" ) );

		file_put_contents( "$root/perique-build.php", '<?php return array( "mine" => 1 );' );
		$this->assertStringContainsString( 'Left perique-build.php as it is', $this->command( 'init' )[1] );
		$this->assertStringContainsString( 'mine', (string) file_get_contents( "$root/perique-build.php" ) );
	}

	#[TestDox( 'The zip runs, with its packages prefixed and the names of WordPress and other plugins left alone.' )]
	public function test_build(): void {
		$this->command( 'init' );
		list( $code, $said ) = $this->command( 'build' );
		$this->assertSame( 0, $code, $said );
		$this->assertStringContainsString( 'Every name is right', $said );
		$this->assertDirectoryDoesNotExist( "{$this->dir}/my-plugin/vendor", 'The plugin itself is left as it was.' );

		Zip::open( "{$this->dir}/my-plugin/dist/my-plugin.zip", "{$this->dir}/site" );
		$this->assertFileDoesNotExist( "{$this->dir}/site/my-plugin/README.md" );
		$this->assertFileDoesNotExist( "{$this->dir}/site/my-plugin/vendor/test/pack/tests/ATest.php" );

		// Another plugin has already loaded the same files, and WooCommerce is there.
		$keys = "\$GLOBALS['__composer_autoload_files'] = array( md5( 'test/pack:src/functions.php' ) => true, md5( 'test/pack:tests/needed.php' ) => true );";
		$this->files( array( 'site/run.php' => "<?php $keys class WC_Order {} function wc_get_order() {} function apply_filters( \$hook, \$value ) { return \$hook; } require 'my-plugin/my-plugin.php'; echo json_encode( array( my_plugin_run()->all(), defined( 'PACK_LOADED' ) || defined( 'Mine\\Vendor\\PACK_LOADED' ) ) );" ) );
		exec( PHP_BINARY . ' -d display_errors=1 ' . escapeshellarg( "{$this->dir}/site/run.php" ) . ' 2>&1', $out );
		$this->assertSame(
			array( array( 'Mine\Vendor\Pack\Thing', 'Mine\Vendor\Pack\Kind\One', 'Kind', 'Mine\Vendor\Pack\helper', true, 'Mine\Vendor\Old\Thing', true, true ), true ),
			json_decode( implode( "\n", $out ), true ),
			implode( "\n", $out )
		);
	}

	#[TestDox( 'A name which will not work stops the build, and leaves no zip behind.' )]
	public function test_stops(): void {
		$this->command( 'init' );
		$this->files( array( 'my-plugin/src/Bad.php' => '<?php namespace Mine; class Bad { public $a = \Pack\Gone::class; }', 'my-plugin/dist/my-plugin.zip' => 'old' ) );
		list( $code, $said ) = $this->command( 'build' );
		$this->assertSame( 1, $code );
		$this->assertStringContainsString( 'Pack\Gone is prefixed, but is not in the plugin', $said );
		$this->assertFileDoesNotExist( "{$this->dir}/my-plugin/dist/my-plugin.zip" );
	}

	#[TestDox( 'Problems with the settings are said plainly.' )]
	public function test_settings(): void {
		$this->assertStringContainsString( 'There is no perique-build.php here', $this->command( 'build' )[1] );
		$this->files( array( 'my-plugin/perique-build.php' => '<?php return array( "files" => array( "sorce" ) );' ) );
		$this->assertStringContainsString( '"sorce" is on the list of files', $this->command( 'build' )[1] );
		$this->assertSame( 1, $this->command( 'nonsense' )[0] );
	}
}
