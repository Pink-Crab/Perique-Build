<?php

declare( strict_types=1 );

namespace PinkCrab\Perique_Build\Tests;

use PinkCrab\Perique_Build\Shell;

/** A folder for each test, deleted after it. */
trait Uses_Files {

	protected string $dir;

	protected function setUp(): void {
		$this->dir = sys_get_temp_dir() . '/perique-build-' . bin2hex( random_bytes( 6 ) );
		mkdir( $this->dir );
	}

	protected function tearDown(): void {
		Shell::delete( $this->dir );
	}

	/** Save some files. @param array<string, string> $files Path => what is in it. */
	protected function files( array $files ): void {
		foreach ( $files as $path => $text ) {
			Shell::write( "{$this->dir}/$path", $text );
		}
	}
}
