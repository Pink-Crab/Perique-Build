<?php

/**
 * The perique-build command.
 *
 * @package PinkCrab\Perique_Build
 */

declare( strict_types=1 );

namespace PinkCrab\Perique_Build;

final class Console {

	private const HELP = <<<'TEXT'
		perique-build <command>

		  init                     Make perique-build.php, and a GitHub workflow
		  build                    Build dist/<plugin> and its zip, then check it
		  check                    Check what was last built
		  test [--beside] [...]    Run the plugin's tests on the zip. Anything else is passed to PHPUnit
		  release                  Build, check, then test alone and beside another Perique plugin

		TEXT;

	/** The constructor. */
	public function __construct( private string $root ) {}

	/**
	 * Run a command.
	 *
	 * @param list<string> $args What was typed.
	 *
	 * @return int The exit code.
	 */
	public function run( array $args ): int {
		$command = array_shift( $args ) ?? 'help';
		try {
			return match ( $command ) {
				'init'    => $this->init(),
				'build'   => $this->build(),
				'check'   => $this->check( Config::load( $this->root ) ),
				'test'    => $this->test( $args ),
				'release' => $this->release(),
				default   => $this->help( $command ),
			};
		} catch ( Build_Exception $e ) {
			$this->say( 'Stopped: ' . $e->getMessage() );
			return 1;
		}
	}

	/** Show the commands. */
	private function help( string $asked ): int {
		echo self::HELP; // phpcs:ignore WordPress.Security.EscapeOutput -- Goes to a terminal.
		return in_array( $asked, array( 'help', '--help', '-h' ), true ) ? 0 : 1;
	}

	/** Show what is happening. */
	private function say( string $line ): void {
		echo "$line\n"; // phpcs:ignore WordPress.Security.EscapeOutput -- Goes to a terminal.
	}

	/** Make the files a plugin needs. */
	private function init(): int {
		foreach ( ( new Starter( $this->root ) )->make() as $line ) {
			$this->say( $line );
		}
		return 0;
	}

	/** Build, check and zip. */
	private function build(): int {
		$config = Config::load( $this->root );
		$this->builder( $config )->build( $this->say( ... ) );
		if ( 0 !== $this->check( $config ) ) {
			// An old zip must not be mistaken for this one.
			Shell::delete( $config->zip() );
			return 1;
		}
		$this->say( 'Making the zip' );
		Zip::make( $config->built(), $config->zip() );
		$this->say( sprintf( 'Built dist/%s.zip, %.1f MB', $config->slug, filesize( $config->zip() ) / 1000000 ) );
		return 0;
	}

	/** Check what was built. */
	private function check( Config $config ): int {
		$this->say( 'Checking every name' );
		$checker = new Checker( $config->prefix, $config->ignore );
		$checker->check( $config->built() );
		foreach ( $checker->problems() as $problem => $places ) {
			$this->say( "  $problem\n    " . implode( "\n    ", array_slice( $places, 0, 3 ) ) . ( count( $places ) > 3 ? "\n    and " . ( count( $places ) - 3 ) . ' more' : '' ) );
		}
		$wrong = count( $checker->problems() );
		$this->say( 0 === $wrong ? 'Every name is right' : "$wrong names will not work" );
		return 0 === $wrong ? 0 : 1;
	}

	/**
	 * Test the zip.
	 *
	 * @param list<string> $args What was typed.
	 */
	private function test( array $args ): int {
		$config = Config::load( $this->root );
		$with   = array_values( array_diff( $args, array( '--beside' ) ) );
		return ( new Tester( $config, $this->builder( $config ), new Scoper( $config ) ) )->test( $with !== $args, $with, $this->say( ... ) );
	}

	/** Do everything a release needs. */
	private function release(): int {
		return $this->build() ?: $this->test( array() ) ?: $this->test( array( '--beside' ) );
	}

	/** Make the builder. */
	private function builder( Config $config ): Builder {
		return new Builder( $config, new Scoper( $config ) );
	}
}
