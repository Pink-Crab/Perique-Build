<?php

declare( strict_types=1 );

namespace PinkCrab\Perique_Build\Tests;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use PinkCrab\Perique_Build\Shell;

/** Runs a little plugin's own tests on its zip, with the real command and the real PHPUnit. */
#[Group( 'build' )]
final class Test_Tester extends TestCase {

	use Uses_A_Plugin { setUp as private plugin; }

	protected function setUp(): void {
		$this->plugin();
		$this->files(
			array(
				'my-plugin/phpunit.xml.dist'    => '<phpunit bootstrap="tests/bootstrap.php"><testsuites><testsuite name="a"><directory suffix="Test.php">tests</directory></testsuite></testsuites></phpunit>',
				'my-plugin/tests/bootstrap.php' => '<?php class WC_Order {} function wc_get_order() {} function apply_filters( $hook, $value ) { return $value; } require dirname( __DIR__ ) . "/my-plugin.php";',
				'my-plugin/tests/MainTest.php'  => '<?php namespace Mine\Tests; use Pack\Thing; use Old\Thing as Old; class MainTest extends \PHPUnit\Framework\TestCase {
					public function test_names(): void { $all = my_plugin_run()->all(); $this->assertSame( Thing::class, $all[0] ); $this->assertSame( Old::class, $all[5] ); $this->assertSame( "Mine\Vendor", substr( Thing::class, 0, 11 ) ); }
					public function test_helper(): void { $this->assertSame( "ok", Tool::OK ); fwrite( STDERR, class_exists( "Pa" . "ck\Thing" ) ? "Both copies.\n" : "One copy.\n" ); }
				}',
				'my-plugin/tests/Tool.php'      => '<?php namespace Mine\Tests; class Tool { const OK = "ok"; }',
			)
		);
		$root     = "{$this->dir}/my-plugin";
		$composer = json_decode( (string) file_get_contents( "$root/composer.json" ), true );

		$composer['autoload-dev'] = array( 'psr-4' => array( 'Mine\\Tests\\' => 'tests/' ) );
		file_put_contents( "$root/composer.json", json_encode( $composer ) );
		$this->install();
		$this->command( 'init' );
	}

	/** Do what "composer install" would, with this package's own copy of PHPUnit. */
	private function install(): void {
		$vendor   = "{$this->dir}/my-plugin/vendor";
		$own      = dirname( __DIR__ ) . '/vendor';
		$packages = array();
		$dev      = array();
		foreach ( json_decode( (string) file_get_contents( "$own/composer/installed.json" ), true )['packages'] as $package ) {
			if ( preg_match( '#^(myclabs|nikic|phar-io|phpunit|sebastian|staabm|theseer)/#', $package['name'] ) ) {
				$packages[] = $package;
				$dev[]      = $package['name'];
				Shell::folder( dirname( "$vendor/{$package['name']}" ) );
				symlink( "$own/{$package['name']}", "$vendor/{$package['name']}" );
			}
		}
		foreach ( glob( "{$this->dir}/packages/*" ) as $folder ) {
			$package = json_decode( (string) file_get_contents( "$folder/composer.json" ), true );
			Shell::folder( "$vendor/test" );
			symlink( $folder, "$vendor/{$package['name']}" );
			$packages[] = $package + array( 'type' => 'library', 'version_normalized' => '1.0.0.0', 'install-path' => "../{$package['name']}" );
		}
		Shell::write( "$vendor/composer/installed.json", json_encode( array( 'packages' => $packages, 'dev' => true, 'dev-package-names' => $dev ) ) );
	}

	/** Run the command, and check how it ended. */
	private function expect( int $wanted, string ...$args ): string {
		list( $code, $said ) = $this->command( ...$args );
		$this->assertSame( $wanted, $code, $said );
		return $said;
	}

	#[TestDox( 'The tests are changed to match, and pass on the zip with none of the packages unprefixed.' )]
	public function test_alone(): void {
		$this->expect( 0, 'build' );
		$said = $this->expect( 0, 'test' );
		$this->assertStringContainsString( 'OK (2 tests, 4 assertions)', $said );
		$this->assertStringContainsString( 'One copy.', $said );
	}

	#[TestDox( 'It is the zip which is tested, not the plugin\'s folder.' )]
	public function test_zip(): void {
		$this->expect( 0, 'build' );
		$this->files( array( 'my-plugin/src/Main.php' => '<?php broken' ) );
		$this->expect( 0, 'test' );
	}

	#[TestDox( 'Anything else typed is passed to PHPUnit, and its exit code comes back.' )]
	public function test_passes_on(): void {
		$this->expect( 0, 'build' );
		$this->assertStringContainsString( 'OK (1 test, 1 assertion)', $this->expect( 0, 'test', '--filter', 'test_helper' ) );
		$this->files( array( 'my-plugin/tests/BadTest.php' => '<?php class BadTest extends \PHPUnit\Framework\TestCase { public function test_bad(): void { $this->assertTrue( false ); } }' ) );
		$this->assertStringContainsString( 'Failures: 1', $this->expect( 1, 'test' ) );
	}

	#[TestDox( 'A name the check can not see, still asking for an unprefixed package, fails.' )]
	public function test_hidden_name(): void {
		$this->files(
			array(
				'my-plugin/src/Hidden.php'       => '<?php namespace Mine; class Hidden { public function get(): object { $name = implode( "\\\\", array( "Pack", "Thing" ) ); return new $name(); } }',
				'my-plugin/tests/HiddenTest.php' => '<?php class HiddenTest extends \PHPUnit\Framework\TestCase { public function test_get(): void { $this->assertIsObject( ( new Mine\Hidden() )->get() ); } }',
			)
		);
		$this->expect( 0, 'build' );
		$this->assertStringContainsString( 'Class "Pack\Thing" not found', $this->expect( 2, 'test' ) );
	}

	#[TestDox( 'With --beside, an unprefixed copy of every package is loaded first, and Perique is started.' )]
	public function test_beside(): void {
		$this->files(
			array(
				'packages/perique/composer.json'       => '{"name":"test/perique","version":"1.0.0","autoload":{"psr-4":{"PinkCrab\\\\Perique\\\\":"src"}}}',
				'packages/perique/src/Application/App_Factory.php' => '<?php namespace PinkCrab\Perique\Application; class App_Factory { public function __construct( string $folder ) {} public function default_setup(): self { return $this; } public function boot(): void { echo "Started " . self::class . "\n"; } }',
				'wp/includes/functions.php'            => '<?php function tests_add_filter( $hook, $call ) { echo "On $hook\n"; $call(); }',
			)
		);
		Shell::delete( "{$this->dir}/my-plugin/vendor" );
		$this->install();
		$this->env = array( 'WP_PHPUNIT__DIR' => "{$this->dir}/wp" );

		$this->expect( 0, 'build' );
		$said = $this->expect( 0, 'test', '--beside' );
		$this->assertStringContainsString( "On muplugins_loaded\nStarted PinkCrab\Perique\Application\App_Factory\nAnother Perique plugin is running.", $said );
		$this->assertStringContainsString( 'Both copies.', $said );
		$this->assertStringContainsString( 'OK (2 tests, 4 assertions)', $said );
	}

	#[TestDox( 'A release builds, then tests alone and beside another plugin.' )]
	public function test_release(): void {
		$said = $this->expect( 0, 'release' );
		$this->assertMatchesRegularExpression( '/Every name is right.*Built dist.*One copy\..*OK \(2.*Both copies\..*OK \(2/s', $said );
	}

	#[TestDox( 'A release stops at the first thing which is wrong.' )]
	public function test_release_stops(): void {
		$this->files( array( 'my-plugin/tests/BadTest.php' => '<?php class BadTest extends \PHPUnit\Framework\TestCase { public function test_bad(): void { $this->assertTrue( false ); } }' ) );
		$this->assertStringNotContainsString( 'beside', $this->expect( 1, 'release' ) );
		$this->files( array( 'my-plugin/src/Bad.php' => '<?php namespace Mine; class Bad { public $a = \Pack\Gone::class; }' ) );
		$this->assertStringNotContainsString( 'Opening the zip', $this->expect( 1, 'release' ) );
	}

	#[TestDox( 'check looks at what was last built, and testing first needs a build.' )]
	public function test_check(): void {
		$this->assertStringContainsString( 'Run "perique-build build" first', $this->expect( 1, 'test' ) );
		$this->assertStringContainsString( 'Run "perique-build build" first', $this->expect( 1, 'check' ) );
		$this->expect( 0, 'build' );
		$this->expect( 0, 'check' );
		$this->files( array( 'my-plugin/dist/my-plugin/src/Later.php' => '<?php new \Pack\Thing();' ) );
		$this->assertStringContainsString( 'Pack\Thing', $this->expect( 1, 'check' ) );
	}
}
