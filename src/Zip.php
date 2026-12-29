<?php

/**
 * Makes and opens a zip.
 *
 * @package PinkCrab\Perique_Build
 */

declare( strict_types=1 );

namespace PinkCrab\Perique_Build;

use PharData;
use ZipArchive;

/**
 * PHP does not always have its zip extension, but Phar can do the same.
 */
final class Zip {

	/** Zip a folder, so that it opens as one folder of the same name. */
	public static function make( string $folder, string $zip ): void {
		Shell::delete( $zip );
		$name = basename( $folder );
		if ( class_exists( ZipArchive::class ) ) {
			$new = new ZipArchive();
			$new->open( $zip, ZipArchive::CREATE );
			foreach ( Shell::files( $folder ) as $inside => $file ) {
				$new->addFile( $file, "$name/$inside" );
			}
			$new->close();
		} else {
			$new = new PharData( $zip );
			$new->buildFromIterator( new \ArrayIterator( array_combine( array_map( static fn( string $inside ): string => "$name/$inside", array_keys( Shell::files( $folder ) ) ), Shell::files( $folder ) ) ) );
			$new->compressFiles( \Phar::GZ );
		}
		if ( ! is_file( $zip ) ) {
			throw new Build_Exception( "$zip could not be made." );
		}
	}

	/** Open a zip into a folder. */
	public static function open( string $zip, string $folder ): void {
		if ( ! is_file( $zip ) ) {
			throw new Build_Exception( "There is no $zip. Run \"perique-build build\" first." );
		}
		Shell::folder( $folder );
		( new PharData( $zip ) )->extractTo( $folder, null, true );
	}
}
