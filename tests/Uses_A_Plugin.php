<?php

declare( strict_types=1 );

namespace PinkCrab\Perique_Build\Tests;

use PinkCrab\Perique_Build\Shell;

/** A real little plugin with two packages, and the real command to build it. The first run downloads php-scoper. */
trait Uses_A_Plugin {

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

	/** Anything to add to the command's environment. @var array<string, string> */
	protected array $env = array();

	/** Run the command. @return array{int, string} The exit code, and what it said. */
	protected function command( string ...$args ): array {
		$run = proc_open( array( PHP_BINARY, dirname( __DIR__ ) . '/bin/perique-build', ...$args ), array( 1 => array( 'pipe', 'w' ), 2 => array( 'redirect', 1 ) ), $pipes, "{$this->dir}/my-plugin", $this->env + getenv() );
		$this->assertIsResource( $run );
		$said = (string) stream_get_contents( $pipes[1] );
		$code = proc_close( $run );
		$got  = "{$this->dir}/my-plugin/.perique-build/" . basename( self::PHAR );
		if ( 0 === $code && is_file( $got ) && ! is_file( dirname( __DIR__ ) . self::PHAR ) ) {
			Shell::copy( $got, dirname( __DIR__ ) . self::PHAR );
		}
		return array( $code, $said );
	}
}
