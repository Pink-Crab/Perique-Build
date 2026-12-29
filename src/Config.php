<?php

/**
 * The settings for one plugin.
 *
 * @package PinkCrab\Perique_Build
 */

declare( strict_types=1 );

namespace PinkCrab\Perique_Build;

final class Config {

	/** The settings file, in the plugin's folder. */
	public const FILE = 'perique-build.php';

	/**
	 * The constructor. Use load().
	 *
	 * @param string        $root       The plugin's folder.
	 * @param string        $slug       The plugin's folder name on a site.
	 * @param string        $prefix     The namespace its packages move into.
	 * @param list<string>  $files      What goes in the zip.
	 * @param list<string>  $hooks      The start of each hook which should be renamed.
	 * @param list<string>  $ignore     Names which the check should not report.
	 * @param list<string>  $tests      Anything else which the tests need.
	 * @param array<mixed>  $composer   The plugin's composer.json.
	 */
	private function __construct(
		public readonly string $root,
		public readonly string $slug,
		public readonly string $prefix,
		public readonly array $files,
		public readonly array $hooks,
		public readonly array $ignore,
		public readonly array $tests,
		public readonly array $composer
	) {}

	/** Read the settings. Anything left out is worked out from composer.json. */
	public static function load( string $root ): self {
		$composer = self::composer( $root );
		$file     = "$root/" . self::FILE;
		if ( ! is_file( $file ) ) {
			throw new Build_Exception( 'There is no ' . self::FILE . ' here. Run "perique-build init" to make one.' );
		}
		$set = require $file;
		if ( ! is_array( $set ) ) {
			throw new Build_Exception( self::FILE . ' has to return an array.' );
		}

		$name = is_string( $composer['name'] ?? null ) ? $composer['name'] : $root;
		$text = static fn( string $key, string $fallback ): string => is_string( $set[ $key ] ?? null ) ? $set[ $key ] : $fallback;
		$list = static fn( string $key, array $fallback ): array => array_values( array_filter( (array) ( $set[ $key ] ?? $fallback ), 'is_string' ) );
		$self = new self(
			$root,
			$text( 'slug', basename( $name ) ),
			trim( $text( 'prefix', ( self::namespaces( $composer )[0] ?? 'Scoped' ) . '\\Vendor' ), '\\' ),
			$list( 'files', array() ),
			$list( 'hooks', array( 'PinkCrab/', 'pinkcrab/' ) ),
			$list( 'ignore', array() ),
			$list( 'tests', array( 'tests', 'phpunit.xml.dist' ) ),
			$composer
		);
		foreach ( $self->files as $path ) {
			if ( ! file_exists( "$root/$path" ) ) {
				throw new Build_Exception( "\"$path\" is on the list of files in " . self::FILE . ', but it is not here.' );
			}
		}
		if ( array() === $self->files ) {
			throw new Build_Exception( 'The list of files in ' . self::FILE . ' is empty.' );
		}
		return $self;
	}

	/**
	 * The plugin's own namespaces.
	 *
	 * @return list<string>
	 */
	public function own_namespaces(): array {
		return self::namespaces( $this->composer );
	}

	/** A folder for work, which is not kept in git. */
	public function work( string $path = '' ): string {
		return "{$this->root}/.perique-build" . ( '' === $path ? '' : "/$path" );
	}

	/** The built plugin's folder. */
	public function built(): string {
		return "{$this->root}/dist/{$this->slug}";
	}

	/** The zip. */
	public function zip(): string {
		return $this->built() . '.zip';
	}

	/**
	 * Read composer.json.
	 *
	 * @return array<mixed>
	 */
	public static function composer( string $root ): array {
		$found = is_file( "$root/composer.json" ) ? json_decode( (string) file_get_contents( "$root/composer.json" ), true ) : null;
		if ( ! is_array( $found ) ) {
			throw new Build_Exception( "There is no composer.json which can be read in $root" );
		}
		return $found;
	}

	/**
	 * The namespaces a composer.json, or a package, loads.
	 *
	 * @param array<mixed> $composer The settings.
	 *
	 * @return list<string>
	 */
	public static function namespaces( array $composer ): array {
		$load  = (array) ( $composer['autoload'] ?? array() );
		$found = array_keys( (array) ( $load['psr-4'] ?? array() ) + (array) ( $load['psr-0'] ?? array() ) );
		return array_values( array_filter( array_map( static fn( int|string $name ): string => trim( (string) $name, '\\' ), $found ) ) );
	}
}
