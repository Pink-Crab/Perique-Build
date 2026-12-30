<?php

declare( strict_types=1 );

namespace PinkCrab\Perique_Build\Tests;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use PinkCrab\Perique_Build\Config;
use PinkCrab\Perique_Build\Zip;

/** Builds a real little plugin with the real command. */
#[Group( 'build' )]
final class Test_Build extends TestCase {

	use Uses_A_Plugin;

	#[TestDox( 'init makes the settings, a workflow and the ignored folders, and never replaces them.' )]
	public function test_init(): void {
		$this->assertSame( 0, $this->command( 'init' )[0] );
		$root   = "{$this->dir}/my-plugin";
		$config = Config::load( $root );
		$this->assertSame( array( 'my-plugin', 'Mine\Vendor', array( 'my-plugin.php', 'src' ) ), array( $config->slug, $config->prefix, $config->files ) );
		$this->assertStringContainsString( 'path: dist/my-plugin.zip', (string) file_get_contents( "$root/.github/workflows/build.yml" ) );
		$this->assertStringContainsString( "php-version: '" . PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION . "'", (string) file_get_contents( "$root/.github/workflows/build.yml" ) );
		$this->assertStringNotContainsString( '{{', str_replace( '${{', '', (string) file_get_contents( "$root/.github/workflows/build.yml" ) ) );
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

	#[TestDox( 'A name is prefixed however it is written, and one beside a package but not in it is left alone.' )]
	public function test_ways_of_writing(): void {
		$this->files(
			array(
				'packages/deep/composer.json' => '{"name":"test/deep","version":"1.0.0","autoload":{"psr-4":{"Deep\\\\Er\\\\":""}}}',
				'packages/deep/Thing.php'     => '<?php namespace Deep\Er; class Thing {}',
				'my-plugin/composer.json'     => str_replace( '"test/old":"*"', '"test/old":"*","test/deep":"*"', (string) file_get_contents( "{$this->dir}/my-plugin/composer.json" ) ),
				'my-plugin/src/ways.php'      => '<?php
					use Deep\Er;
					use Old\Thing as Alias;
					function my_ways( ?Pack\Thing $thing = null ): array {
						return array( Pack\Thing::class, \Pack\Thing::class, Er\Thing::class, Deep\Er\Thing::class, Alias::class, Pack\helper(), $thing instanceof Pack\Thing, Deep\Other::class, \Deep\Other::class, Someone\Thing::class, WC_Order::class );
					}',
			)
		);
		$this->command( 'init' );
		list( $code, $said ) = $this->command( 'build' );
		$this->assertSame( 0, $code, $said );
		$run  = "\$at = '{$this->dir}/my-plugin/dist/my-plugin'; require \"\$at/my-plugin.php\"; require \"\$at/src/ways.php\"; echo json_encode( my_ways( new Mine\\Vendor\\Pack\\Thing() ) );";
		$pack = 'Mine\Vendor\Pack\Thing';
		$deep = 'Mine\Vendor\Deep\Er\Thing';
		$this->assertSame(
			array( $pack, $pack, $deep, $deep, 'Mine\Vendor\Old\Thing', 'Mine\Vendor\Pack\helper', true, 'Deep\Other', 'Deep\Other', 'Someone\Thing', 'WC_Order' ),
			json_decode( (string) shell_exec( PHP_BINARY . ' -r ' . escapeshellarg( $run ) . ' 2>&1' ), true )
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

	#[TestDox( 'A function which stands in for a missing PHP extension still works everywhere, and gives way to the real one.' )]
	public function test_stand_ins(): void {
		$this->files(
			array(
				'packages/fill/composer.json' => '{"name":"test/fill","version":"1.0.0","autoload":{"files":["bootstrap.php"]}}',
				'packages/fill/bootstrap.php' => '<?php if ( ! function_exists( "mb_strrev" ) ) { function mb_strrev() {} } if ( ! function_exists( "mb_strtoupper" ) ) { function mb_strtoupper( $text ) { return "stand in"; } }',
				'my-plugin/src/Upper.php'     => '<?php namespace Mine; class Upper { public function get(): string { return mb_strtoupper( "a" ); } }',
			)
		);
		$composer = (string) file_get_contents( "{$this->dir}/my-plugin/composer.json" );
		$this->files( array( 'my-plugin/composer.json' => str_replace( '"test/old":"*"', '"test/old":"*","test/fill":"*"', $composer ) ) );
		$this->command( 'init' );
		list( $code, $said ) = $this->command( 'build' );
		$this->assertSame( 0, $code, $said );

		$run = "require '{$this->dir}/my-plugin/dist/my-plugin/my-plugin.php'; echo mb_strtoupper( 'a' );";
		$this->assertSame( 'A', shell_exec( PHP_BINARY . ' -r ' . escapeshellarg( $run ) ) );
		$this->assertSame( 'stand in', shell_exec( PHP_BINARY . ' -d disable_functions=mb_strtoupper -r ' . escapeshellarg( $run ) ) );
		$this->assertSame( 'stand in', shell_exec( PHP_BINARY . ' -d disable_functions=mb_strtoupper -r ' . escapeshellarg( str_replace( "mb_strtoupper( 'a' )", '( new Mine\\Upper() )->get()', $run ) ) ) );
	}

	#[TestDox( 'The settings can change the code, name the hooks, and leave a name out of the check.' )]
	public function test_uses_settings(): void {
		$this->files(
			array(
				'my-plugin/perique-build.php' => '<?php return array( "slug" => "other", "prefix" => "Else\\Where", "files" => array( "my-plugin.php", "src" ), "hooks" => array( "mine/" ), "ignore" => array( "Pack\\Gone" ), "patchers" => array( static fn( $file, $prefix, $code ) => str_replace( "SWAP", "$prefix is done", $code ) ) );',
				'my-plugin/src/Extra.php'     => '<?php namespace Mine; class Extra { public $all = array( "SWAP", "mine/hook", "PinkCrab/hook", \Pack\Gone::class ); }',
			)
		);
		list( $code, $said ) = $this->command( 'build' );
		$this->assertSame( 0, $code, $said );
		require "{$this->dir}/my-plugin/dist/other/src/Extra.php";
		$this->assertSame( array( 'Else\Where is done', 'other/mine/hook', 'PinkCrab/hook', 'Else\Where\Pack\Gone' ), ( new \Mine\Extra() )->all ); // @phpstan-ignore class.notFound
	}

	#[TestDox( 'Only the php-scoper expected is ever run.' )]
	public function test_wrong_phar(): void {
		$this->command( 'init' );
		$this->files( array( 'my-plugin/.perique-build/' . basename( self::PHAR ) => '<?php echo "HACKED";' ) );
		list( $code, $said ) = $this->command( 'build' );
		$this->assertSame( 1, $code );
		$this->assertStringContainsString( 'is not the php-scoper expected', $said );
		$this->assertStringNotContainsString( 'HACKED', $said );
	}

	#[TestDox( 'Packages which can not be installed stop the build, and no composer.lock is left behind.' )]
	public function test_composer_fails(): void {
		$this->command( 'init' );
		$this->files( array( 'my-plugin/composer.json' => '{"name":"test/my-plugin","repositories":[{"packagist.org":false}],"require":{"test/none":"*"}}' ) );
		$this->assertStringContainsString( 'This failed with code 2: composer install', $this->command( 'build' )[1] );
		$this->assertFileDoesNotExist( "{$this->dir}/my-plugin/composer.lock" );
	}

	#[TestDox( 'Problems with the settings are said plainly.' )]
	public function test_settings(): void {
		$wrong = array(
			'<?php return array( "files" => array( "sorce" ) );' => '"sorce" is on the list of files',
			'<?php return array( "files" => array() );'          => 'The list of files in perique-build.php is empty',
			'<?php return 1;'                                    => 'perique-build.php has to return an array',
		);
		$this->assertStringContainsString( 'There is no perique-build.php here', $this->command( 'build' )[1] );
		foreach ( $wrong as $settings => $message ) {
			$this->files( array( 'my-plugin/perique-build.php' => $settings ) );
			$this->assertStringContainsString( $message, $this->command( 'build' )[1] );
		}
		$this->files( array( 'my-plugin/composer.json' => 'not json' ) );
		$this->assertStringContainsString( 'There is no composer.json which can be read', $this->command( 'build' )[1] );
	}

	#[TestDox( 'Help is shown when asked for, and when the command is not known.' )]
	public function test_help(): void {
		$this->assertSame( 0, $this->command( '--help' )[0] );
		list( $code, $said ) = $this->command( 'nonsense' );
		$this->assertSame( 1, $code );
		$this->assertStringContainsString( 'perique-build <command>', $said );
	}
}
