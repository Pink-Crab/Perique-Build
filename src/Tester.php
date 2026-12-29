<?php

/**
 * Runs the plugin's own tests on the zip.
 *
 * @package PinkCrab\Perique_Build
 */

declare( strict_types=1 );

namespace PinkCrab\Perique_Build;

/**
 * The tests are prefixed like the plugin. PHPUnit and the other dev packages are loaded without the plugin's packages,
 * so anything still asking for an unprefixed one fails here, as it would on a site.
 */
final class Tester {

	/** The constructor. */
	public function __construct( private Config $config, private Builder $builder, private Scoper $scoper ) {}

	/**
	 * Set up a copy of the zip with the tests in it, and run them.
	 *
	 * @param bool                   $beside Load the unprefixed packages first, as another plugin would.
	 * @param list<string>           $with   Anything to pass to PHPUnit.
	 * @param callable(string): void $say    Told what is happening.
	 *
	 * @return int PHPUnit's exit code.
	 */
	public function test( bool $beside, array $with, callable $say ): int {
		$run    = $this->config->work( 'test' );
		$plugin = "$run/{$this->config->slug}";
		$vendor = "{$this->config->root}/vendor";
		$all    = Packages::installed( $vendor );

		$say( 'Opening the zip' );
		Shell::delete( $run );
		Zip::open( $this->config->zip(), $run );

		$say( 'Prefixing the tests' );
		$packages = $this->names_of( $all, false );
		$this->tests( "$run/tests", $plugin );

		$say( 'Adding the test tools' );
		$this->vendor( $vendor, "$run/tools", $this->names_of( $all, true ) );
		foreach ( glob( "$run/tools/vendor/*/*" ) ?: array() as $tool ) {
			$to = "$plugin/vendor" . substr( $tool, strlen( "$run/tools/vendor" ) );
			if ( ! file_exists( $to ) && ! str_contains( $tool, '/vendor/composer/' ) ) {
				Shell::folder( dirname( $to ) );
				symlink( (string) realpath( $tool ), $to );
			}
		}
		if ( is_dir( "{$this->config->root}/wordpress" ) ) {
			symlink( "{$this->config->root}/wordpress", "$plugin/wordpress" );
		}
		if ( $beside ) {
			$this->vendor( $vendor, "$run/other", $packages );
		}

		$say( $beside ? 'Testing beside another plugin with the same packages' : 'Testing' );
		return Shell::run(
			array( PHP_BINARY, dirname( __DIR__ ) . '/resources/run-tests.php', ...$with ),
			$plugin,
			array(
				'PERIQUE_BUILD_TOOLS' => "$run/tools/vendor/autoload.php",
				'PERIQUE_BUILD_OTHER' => $beside ? "$run/other" : '',
			)
		);
	}

	/**
	 * Prefix the tests, and add them to the plugin.
	 *
	 * @param string $copy   Where to work.
	 * @param string $plugin The plugin.
	 */
	private function tests( string $copy, string $plugin ): void {
		foreach ( $this->config->tests as $path ) {
			if ( file_exists( "{$this->config->root}/$path" ) ) {
				Shell::copy( "{$this->config->root}/$path", "$copy/$path" );
			}
		}
		$this->scoper->scope( $copy, "$copy-built", $this->builder->packages(), true );
		Shell::copy( "$copy-built", $plugin );
	}

	/**
	 * The installed packages which are, or are not, only for development.
	 *
	 * @param array{packages: list<array<mixed>>, dev: list<string>} $all Every package.
	 * @param bool                                                   $dev Which ones.
	 *
	 * @return list<array<mixed>>
	 */
	private function names_of( array $all, bool $dev ): array {
		return array_values( array_filter( $all['packages'], static fn( array $package ): bool => in_array( $package['name'] ?? '', $all['dev'], true ) === $dev ) );
	}

	/**
	 * Make a vendor folder which only has some of the packages.
	 *
	 * @param string             $from     The full vendor folder.
	 * @param string             $to       The folder to make it in.
	 * @param list<array<mixed>> $packages The packages.
	 */
	private function vendor( string $from, string $to, array $packages ): void {
		$names = array();
		foreach ( $packages as $package ) {
			$name = is_string( $package['name'] ?? null ) ? $package['name'] : '';
			$path = is_string( $package['install-path'] ?? null ) ? realpath( "$from/composer/{$package['install-path']}" ) : false;
			if ( false !== $path && str_starts_with( $path, (string) realpath( $from ) ) ) {
				Shell::folder( dirname( "$to/vendor/$name" ) );
				symlink( $path, "$to/vendor/$name" );
			}
			$names[ $name ] = '*';
		}
		Shell::write(
			"$to/vendor/composer/installed.json",
			json_encode(
				array(
					'packages'          => $packages,
					'dev'               => true,
					'dev-package-names' => array(),
				),
				JSON_THROW_ON_ERROR
			)
		);
		Shell::write(
			"$to/composer.json",
			json_encode(
				array(
					'name'         => 'plugin/tools',
					'require'      => $names,
					'autoload-dev' => (object) ( str_ends_with( $to, '/tools' ) ? $this->dev_autoload() : array() ),
				),
				JSON_THROW_ON_ERROR
			)
		);
		Shell::must( array( 'composer', 'dump-autoload', '--no-scripts', '--no-plugins', '--no-interaction', '--quiet', '--ignore-platform-reqs' ), $to );
	}

	/**
	 * How the tests are loaded, from the tools folder.
	 *
	 * @return array<mixed>
	 */
	private function dev_autoload(): array {
		$move = fn( mixed $path ): mixed => is_array( $path )
			? array_map( fn( mixed $one ): string => '../' . basename( $this->config->built() ) . '/' . ( is_string( $one ) ? $one : '' ), $path )
			: '../' . basename( $this->config->built() ) . '/' . ( is_string( $path ) ? $path : '' );
		$load = array();
		foreach ( (array) ( $this->config->composer['autoload-dev'] ?? array() ) as $kind => $paths ) {
			$load[ $kind ] = array_map( $move, (array) $paths );
		}
		return $load;
	}
}
