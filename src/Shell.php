<?php

/**
 * Runs commands and moves files.
 *
 * @package PinkCrab\Perique_Build
 */

declare( strict_types=1 );

namespace PinkCrab\Perique_Build;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

final class Shell {

	/**
	 * Run a command, and show what it says.
	 *
	 * @param list<string>          $command The command.
	 * @param string                $folder  Where to run it.
	 * @param array<string, string> $env     Anything to add to the environment.
	 *
	 * @return int The exit code.
	 */
	public static function run( array $command, string $folder, array $env = array() ): int {
		// STDOUT and STDERR are passed on as they are, so progress shows as it happens.
		$process = proc_open( $command, array( STDIN, STDOUT, STDERR ), $pipes, $folder, $env + getenv() );
		return is_resource( $process ) ? proc_close( $process ) : 1;
	}

	/**
	 * Run a command which has to work.
	 *
	 * @param list<string>          $command The command.
	 * @param string                $folder  Where to run it.
	 * @param array<string, string> $env     Anything to add to the environment.
	 */
	public static function must( array $command, string $folder, array $env = array() ): void {
		$code = self::run( $command, $folder, $env );
		if ( 0 !== $code ) {
			throw new Build_Exception( "This failed with code $code: " . implode( ' ', $command ) );
		}
	}

	/** Copy a file or folder. Links are followed. */
	public static function copy( string $from, string $to ): void {
		if ( is_dir( $from ) ) {
			self::folder( $to );
			foreach ( new FilesystemIterator( $from ) as $file ) {
				if ( $file instanceof SplFileInfo ) {
					self::copy( $file->getPathname(), "$to/" . $file->getFilename() );
				}
			}
			return;
		}
		self::folder( dirname( $to ) );
		if ( ! copy( $from, $to ) ) {
			throw new Build_Exception( "$from could not be copied to $to" );
		}
	}

	/** Make a folder, if it is not there. */
	public static function folder( string $path ): void {
		if ( ! is_dir( $path ) && ! mkdir( $path, 0777, true ) && ! is_dir( $path ) ) {
			throw new Build_Exception( "$path could not be made." );
		}
	}

	/** Delete a file or folder. A link is deleted, and never what it points at. */
	public static function delete( string $path ): void {
		if ( is_link( $path ) || is_file( $path ) ) {
			unlink( $path );
		} elseif ( is_dir( $path ) ) {
			foreach ( new FilesystemIterator( $path ) as $file ) {
				if ( $file instanceof SplFileInfo ) {
					self::delete( $file->getPathname() );
				}
			}
			rmdir( $path );
		}
	}

	/** Save a file, and make its folder. */
	public static function write( string $file, string $text ): void {
		self::folder( dirname( $file ) );
		if ( false === file_put_contents( $file, $text ) ) {
			throw new Build_Exception( "$file could not be saved." );
		}
	}

	/**
	 * Every file in a folder, by its path inside it.
	 *
	 * @return array<string, string> Path inside => full path.
	 */
	public static function files( string $folder ): array {
		$found = array();
		foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $folder, FilesystemIterator::SKIP_DOTS ) ) as $file ) {
			if ( $file instanceof SplFileInfo ) {
				$found[ substr( $file->getPathname(), strlen( $folder ) + 1 ) ] = $file->getPathname();
			}
		}
		ksort( $found );
		return $found;
	}
}
