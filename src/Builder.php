<?php

/**
 * Builds the plugin.
 *
 * @package PinkCrab\Perique_Build
 */

declare( strict_types=1 );

namespace PinkCrab\Perique_Build;

/**
 * Everything is done on a copy. The plugin's own folder is never changed, so its dev packages stay as they are.
 */
final class Builder {

	/** The constructor. */
	public function __construct( private Config $config, private Scoper $scoper ) {}

	/**
	 * Build it into dist/<slug>.
	 *
	 * @param callable(string): void $say Told what is happening.
	 */
	public function build( callable $say ): void {
		$copy   = $this->config->work( 'copy' );
		$vendor = $this->config->work( 'vendor' );
		$built  = $this->config->built();

		$say( 'Copying the plugin' );
		Shell::delete( $copy );
		foreach ( $this->config->files as $path ) {
			Shell::copy( "{$this->config->root}/$path", "$copy/$path" );
		}

		$say( 'Installing its packages' );
		Shell::delete( $vendor );
		$locked = is_file( "{$this->config->root}/composer.lock" );
		// Run from the plugin, as packages can be in a folder beside it. Its own vendor folder is not used.
		Shell::must(
			array( 'composer', 'install', '--no-dev', '--no-scripts', '--no-autoloader', '--no-interaction', '--no-progress', '--quiet' ),
			$this->config->root,
			array(
				'COMPOSER_VENDOR_DIR'        => $vendor,
				'COMPOSER_MIRROR_PATH_REPOS' => '1',
			)
		);
		if ( ! $locked ) {
			Shell::delete( "{$this->config->root}/composer.lock" );
		}
		Packages::trim( $vendor );

		$say( 'Prefixing the packages' );
		$packages = ( new Name_Reader() )->read( Php_Files::in( $vendor, array( 'composer' ) ) );
		$this->scoper->scope( $copy, $built, $packages, true );
		$this->scoper->scope( $vendor, "$built/vendor", $packages, false );

		$say( 'Making the autoloader' );
		Packages::autoloader( $built, $this->config->composer, $this->config->prefix );
		Shell::write( $this->config->work( 'packages.json' ), json_encode( $packages->to_array(), JSON_THROW_ON_ERROR ) );
	}

	/** Every name the packages declared, when it was last built. */
	public function packages(): Names {
		$file = $this->config->work( 'packages.json' );
		$list = is_file( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : null;
		if ( ! is_array( $list ) ) {
			throw new Build_Exception( 'It has not been built yet. Run "perique-build build" first.' );
		}
		return Names::from_array( $list );
	}
}
