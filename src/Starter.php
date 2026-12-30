<?php

/**
 * Makes the settings file and the GitHub workflow for a plugin.
 *
 * @package PinkCrab\Perique_Build
 */

declare( strict_types=1 );

namespace PinkCrab\Perique_Build;

final class Starter {

	/** Folders which only hold code for development. */
	private const LEAVE_OUT = array( 'vendor', 'node_modules', 'wordpress', 'tests', 'test', 'dist', 'coverage-report', 'build-names' );

	/** The constructor. */
	public function __construct( private string $root ) {}

	/**
	 * Make each file which is not already there.
	 *
	 * @return list<string> What was done.
	 */
	public function make(): array {
		$composer = Config::composer( $this->root );
		$name     = is_string( $composer['name'] ?? null ) ? $composer['name'] : $this->root;
		$slug     = basename( $name );
		$files    = '';
		foreach ( scandir( $this->root ) ?: array() as $file ) {
			if ( $this->ships( $file ) ) {
				$files .= "\t\t'$file',\n";
			}
		}
		$fill = array(
			'{{slug}}'   => $slug,
			'{{prefix}}' => str_replace( '\\', '\\\\', ( Config::namespaces( $composer )[0] ?? 'Scoped' ) . '\\Vendor' ),
			'{{files}}'  => $files,
			'{{php}}'    => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION,
		);
		return array(
			$this->file( Config::FILE, 'perique-build.php.txt', $fill ),
			$this->file( '.github/workflows/build.yml', 'build.yml', $fill ),
			$this->ignore(),
		);
	}

	/** Should this go in the zip. Only a first guess, for the developer to check. */
	private function ships( string $file ): bool {
		if ( str_starts_with( $file, '.' ) || in_array( $file, self::LEAVE_OUT, true ) || Config::FILE === $file ) {
			return false;
		}
		return is_dir( "{$this->root}/$file" ) || str_ends_with( $file, '.php' ) || in_array( strtolower( $file ), array( 'license', 'license.txt', 'readme.txt' ), true );
	}

	/**
	 * Make a file from a template.
	 *
	 * @param string                $path     Where it goes.
	 * @param string                $template The template.
	 * @param array<string, string> $fill     What to put in it.
	 */
	private function file( string $path, string $template, array $fill ): string {
		if ( file_exists( "{$this->root}/$path" ) ) {
			return "Left $path as it is";
		}
		Shell::write( "{$this->root}/$path", strtr( (string) file_get_contents( dirname( __DIR__ ) . "/resources/$template" ), $fill ) );
		return "Made $path";
	}

	/** Keep what is built out of git. */
	private function ignore(): string {
		$file = "{$this->root}/.gitignore";
		$has  = is_file( $file ) ? (string) file_get_contents( $file ) : '';
		$add  = array_diff( array( '/dist/', '/.perique-build/' ), array_map( 'trim', explode( "\n", $has ) ) );
		if ( array() === $add ) {
			return 'Left .gitignore as it is';
		}
		Shell::write( $file, rtrim( $has ) . ( '' === $has ? '' : "\n\n" ) . "# perique-build\n" . implode( "\n", $add ) . "\n" );
		return 'Added to .gitignore';
	}
}
