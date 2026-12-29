<?php

/**
 * Finds and parses PHP files.
 *
 * @package PinkCrab\Perique_Build
 */

declare( strict_types=1 );

namespace PinkCrab\Perique_Build;

use FilesystemIterator;
use PhpParser\Error;
use PhpParser\Node\Stmt;
use PhpParser\ParserFactory;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

final class Php_Files {

	/**
	 * Every PHP file in a folder, or the file itself.
	 *
	 * @param string       $path The file or folder.
	 * @param list<string> $skip Folders to leave out, by name or by path inside $path.
	 *
	 * @return list<string>
	 */
	public static function in( string $path, array $skip = array() ): array {
		if ( is_file( $path ) ) {
			return array( $path );
		}
		if ( ! is_dir( $path ) ) {
			throw new Build_Exception( "There is nothing at $path. Run \"perique-build build\" first." );
		}

		$from  = strlen( rtrim( $path, '/' ) ) + 1;
		$files = new RecursiveIteratorIterator(
			new RecursiveCallbackFilterIterator(
				new RecursiveDirectoryIterator( $path, FilesystemIterator::SKIP_DOTS ),
				static fn( SplFileInfo $file ): bool => $file->isDir()
					? ! in_array( $file->getFilename(), $skip, true ) && ! in_array( substr( $file->getPathname(), $from ), $skip, true )
					: 'php' === strtolower( $file->getExtension() )
			)
		);

		$found = array();
		foreach ( $files as $file ) {
			if ( $file instanceof SplFileInfo ) {
				$found[] = $file->getPathname();
			}
		}
		sort( $found );
		return $found;
	}

	/**
	 * Parse a file.
	 *
	 * @param string $file The file.
	 *
	 * @return array<Stmt>|null Null if it is not valid PHP. Some packages ship templates which are not.
	 */
	public static function parse( string $file ): ?array {
		try {
			return ( new ParserFactory() )->createForHostVersion()->parse( (string) file_get_contents( $file ) );
		} catch ( Error ) {
			return null;
		}
	}
}
