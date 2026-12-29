<?php

/**
 * Runs php-scoper.
 *
 * @package PinkCrab\Perique_Build
 */

declare( strict_types=1 );

namespace PinkCrab\Perique_Build;

/**
 * This uses its single file release, so its packages can never clash with the plugin's.
 */
final class Scoper {

	private const VERSION = '0.19.0';
	private const SHA256  = '4260a0fb3e66a5367ecf49e8a40addd5bd79e4717d554a293211e00768649844';
	private const URL     = 'https://github.com/humbug/php-scoper/releases/download/%s/php-scoper.phar';

	/** The constructor. */
	public function __construct( private Config $config ) {}

	/**
	 * Prefix the packages' names, and nothing else.
	 *
	 * Any other name belongs to WordPress, another plugin or PHP. So none of those ever have to be listed.
	 *
	 * @param string $from     The folder, which has to be a copy.
	 * @param string $to       Where the result goes. Anything already there is deleted.
	 * @param Names  $packages Every name the packages declare.
	 * @param bool   $own      Is this the plugin's own code. Its global functions have to stay global.
	 */
	public function scope( string $from, string $to, Names $packages, bool $own ): void {
		$declared = $packages->to_array();
		$job      = $this->config->work( 'job.json' );
		$beside   = self::beside( $declared['namespaces'] );
		if ( $own ) {
			array_map( Full_Names::write( ... ), Php_Files::in( $from ) );
		}
		Shell::write(
			$job,
			json_encode(
				array(
					'from'       => $from,
					'slug'       => $this->config->slug,
					'prefix'     => $this->config->prefix,
					'hooks'      => $this->config->hooks,
					'packages'   => $declared['namespaces'],
					'namespaces' => array( self::others( $declared['namespaces'], $own ) ),
					'classes'    => array( self::except( $declared['classes'], '$)[^\\\\]+$/i' ), ...$beside ),
					'functions'  => array( self::except( $declared['functions'], '$)[^\\\\]+$/i' ), ...$beside ),
					'constants'  => array( self::except( $declared['constants'], '$)[^\\\\]+$/' ), ...$beside ),
					'config'     => "{$this->config->root}/" . Config::FILE,
				),
				JSON_THROW_ON_ERROR
			)
		);
		Shell::delete( $to );
		Shell::must(
			array( PHP_BINARY, '-d', 'memory_limit=-1', '-d', 'error_reporting=' . ( E_ALL & ~E_DEPRECATED ), $this->phar(), 'scope', '--config=' . dirname( __DIR__ ) . '/resources/scoper.inc.php', "--output-dir=$to", '--force', '--no-interaction', '--quiet' ),
			$from,
			array( 'PERIQUE_BUILD_JOB' => $job )
		);
	}

	/**
	 * A pattern for every name but these.
	 *
	 * @param list<string> $names The names.
	 * @param string       $rest  How the pattern ends.
	 */
	private static function except( array $names, string $rest ): string {
		$names = array_map( static fn( string $name ): string => preg_quote( $name, '/' ), $names );
		return '/^(?!(?:' . ( array() === $names ? '(?!)' : implode( '|', $names ) ) . ')' . $rest;
	}

	/**
	 * A pattern for every namespace but the packages' own.
	 *
	 * @param list<string> $namespaces The packages' namespaces.
	 * @param bool         $none       Also match having no namespace.
	 */
	private static function others( array $namespaces, bool $none ): string {
		$ours = array_map( static fn( string $name ): string => preg_quote( $name, '/' ) . '(?:\\\\|$)', $namespaces );
		foreach ( array_keys( self::outer( $namespaces ) ) as $outer ) {
			$ours[] = preg_quote( $outer, '/' ) . '$';
		}
		return '/^(?!(?:' . ( array() === $ours ? '(?!)' : implode( '|', $ours ) ) . '))' . ( $none ? '.*' : '.+' ) . '$/i';
	}

	/**
	 * The namespaces around the packages' own, and what the packages have in each.
	 *
	 * After "use Sabberworm\CSS", php-scoper looks up CSS\Parser as if CSS was a class in Sabberworm.
	 *
	 * @param list<string> $namespaces The packages' namespaces.
	 *
	 * @return array<string, list<string>>
	 */
	private static function outer( array $namespaces ): array {
		$found = array();
		foreach ( $namespaces as $namespace ) {
			$parts = explode( '\\', $namespace );
			$last  = array_pop( $parts );
			while ( array() !== $parts ) {
				$found[ implode( '\\', $parts ) ][] = $last;

				$last = array_pop( $parts );
			}
		}
		return $found;
	}

	/**
	 * Patterns for everything else in the namespaces around the packages' own, as it belongs to someone else.
	 *
	 * @param list<string> $namespaces The packages' namespaces.
	 *
	 * @return list<string>
	 */
	private static function beside( array $namespaces ): array {
		$found = array();
		foreach ( self::outer( $namespaces ) as $outer => $ours ) {
			$ours    = array_map( static fn( string $name ): string => preg_quote( $name, '/' ), array_unique( $ours ) );
			$found[] = '/^' . preg_quote( $outer, '/' ) . '\\\\(?!(?:' . implode( '|', $ours ) . ')$)[^\\\\]+$/i';
		}
		return $found;
	}

	/** Get php-scoper. It is only ever run if it is exactly the file expected. */
	private function phar(): string {
		$file = $this->config->work( 'php-scoper-' . self::VERSION . '.phar' );
		if ( ! is_file( $file ) ) {
			$got = file_get_contents( sprintf( self::URL, self::VERSION ) );
			if ( false === $got ) {
				throw new Build_Exception( 'php-scoper could not be downloaded.' );
			}
			Shell::write( $file, $got );
		}
		if ( ! hash_equals( self::SHA256, (string) hash_file( 'sha256', $file ) ) ) {
			throw new Build_Exception( "$file is not the php-scoper expected. Delete it and try again." );
		}
		return $file;
	}
}
