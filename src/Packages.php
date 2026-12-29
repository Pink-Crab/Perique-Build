<?php

/**
 * The Composer packages in a vendor folder, and its autoloader.
 *
 * @package PinkCrab\Perique_Build
 */

declare( strict_types=1 );

namespace PinkCrab\Perique_Build;

final class Packages {

	/**
	 * The packages which are installed.
	 *
	 * @return array{packages: list<array<mixed>>, dev: list<string>}
	 */
	public static function installed( string $vendor ): array {
		$file = "$vendor/composer/installed.json";
		$list = is_file( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : null;
		if ( ! is_array( $list ) ) {
			throw new Build_Exception( "There are no Composer packages in $vendor. Run composer install." );
		}
		return array(
			'packages' => array_values( array_filter( (array) ( $list['packages'] ?? array() ), 'is_array' ) ),
			'dev'      => array_values( array_filter( (array) ( $list['dev-package-names'] ?? array() ), 'is_string' ) ),
		);
	}

	/** Delete the folders which packages only use for their own development. */
	public static function trim( string $vendor ): void {
		Shell::delete( "$vendor/bin" );
		foreach ( self::installed( $vendor )['packages'] as $package ) {
			$folder = "$vendor/" . ( is_string( $package['name'] ?? null ) ? $package['name'] : '' );
			$load   = (array) ( $package['autoload'] ?? array() );
			$needed = array_map( static fn( mixed $file ): string => "$folder/" . ( is_string( $file ) ? $file : '' ), (array) ( $load['files'] ?? array() ) );
			foreach ( array( 'tests', 'test', 'Tests', 'docs', 'doc', '.github', '.git' ) as $name ) {
				if ( is_dir( "$folder/$name" ) ) {
					// Some do load a file from there on every site.
					array_map( Shell::delete( ... ), array_diff( Shell::files( "$folder/$name" ), $needed ) );
				}
			}
		}
	}

	/**
	 * Make a new autoloader for a built plugin.
	 *
	 * @param string       $folder   The plugin.
	 * @param array<mixed> $composer Its composer.json.
	 * @param string       $prefix   The namespace its packages are in.
	 */
	public static function autoloader( string $folder, array $composer, string $prefix ): void {
		$load = (array) ( $composer['autoload'] ?? array() );
		// A psr-0 package is no longer in the folder its new name asks for, so everything is listed.
		$load['classmap'] = array( ...(array) ( $load['classmap'] ?? array() ), 'vendor/' );
		$load['files']    = array( ...self::aliases( "$folder/vendor" ), ...(array) ( $load['files'] ?? array() ) );
		// Two plugins with the same loader name can not both run.
		$suffix = md5( $prefix );
		Shell::write(
			"$folder/composer.json",
			json_encode(
				array(
					'name'     => $composer['name'] ?? 'plugin/plugin',
					// Composer skips the files of any package which is not asked for.
					'require'  => (object) ( $composer['require'] ?? array() ),
					'autoload' => $load,
					'config'   => array(
						'autoloader-suffix' => $suffix,
						'allow-plugins'     => false,
					),
				),
				JSON_THROW_ON_ERROR
			)
		);
		Shell::must( array( 'composer', 'dump-autoload', '--classmap-authoritative', '--no-dev', '--no-scripts', '--no-plugins', '--no-interaction', '--quiet' ), $folder );
		Shell::delete( "$folder/composer.json" );
		self::own_files( "$folder/vendor/composer", $prefix );
	}

	/**
	 * Keep the functions which stand in for a missing PHP extension global, as php-scoper has moved them.
	 *
	 * @return list<string> The file to load, if there are any.
	 */
	private static function aliases( string $vendor ): array {
		$file  = "$vendor/scoper-autoload.php";
		$lines = array_filter( explode( "\n", is_file( $file ) ? (string) file_get_contents( $file ) : '' ), static fn( string $line ): bool => str_starts_with( $line, 'if (!function_exists(' ) );
		Shell::delete( $file );
		if ( array() === $lines ) {
			return array();
		}
		Shell::write( "$vendor/perique-build-functions.php", "<?php\n\n" . implode( "\n", $lines ) . "\n" );
		return array( 'vendor/perique-build-functions.php' );
	}

	/**
	 * Give each file which is always loaded its own key.
	 *
	 * Composer loads each key once for the whole site. Two plugins with the same package share one, so the second would
	 * be left without its functions.
	 */
	private static function own_files( string $folder, string $prefix ): void {
		foreach ( array( 'autoload_files.php', 'autoload_static.php' ) as $name ) {
			$file = "$folder/$name";
			if ( is_file( $file ) ) {
				Shell::write(
					$file,
					(string) preg_replace_callback(
						"/^(\s+')([0-9a-f]{32})(' => )/m",
						static fn( array $found ): string => $found[1] . md5( $prefix . $found[2] ) . $found[3],
						(string) file_get_contents( $file )
					)
				);
			}
		}
	}
}
