<?php

/**
 * A list of names which some code declares.
 *
 * @package PinkCrab\Perique_Build
 */

declare( strict_types=1 );

namespace PinkCrab\Perique_Build;

/**
 * Names are kept without a leading slash. Classes and functions ignore case, as PHP does.
 */
final class Names {

	/** @var array<string, string> Lower case => as written. */
	private array $classes = array();

	/** @var array<string, string> Lower case => as written. */
	private array $functions = array();

	/** @var array<string, string> */
	private array $constants = array();

	/** @var array<string, string> Namespaces known to be in use, without every name inside them. */
	private array $namespaces = array();

	/** Add a class, interface, trait or enum. */
	public function add_class( string $name ): void {
		$this->classes[ strtolower( $name ) ] = $name;
	}

	/** Add a function. */
	public function add_function( string $name ): void {
		$this->functions[ strtolower( $name ) ] = $name;
	}

	/** Add a constant. */
	public function add_constant( string $name ): void {
		$this->constants[ $name ] = $name;
	}

	/** Is this class declared. */
	public function has_class( string $name ): bool {
		return isset( $this->classes[ strtolower( $name ) ] );
	}

	/** Is this function declared. */
	public function has_function( string $name ): bool {
		return isset( $this->functions[ strtolower( $name ) ] );
	}

	/** Is this constant declared. */
	public function has_constant( string $name ): bool {
		return isset( $this->constants[ $name ] );
	}

	/**
	 * Every namespace, leaving out any which sit inside another on the list.
	 *
	 * @param string $inside Only those inside this one.
	 *
	 * @return list<string>
	 */
	public function namespaces( string $inside = '' ): array {
		$found = $this->namespaces;
		foreach ( array( $this->classes, $this->functions, $this->constants ) as $names ) {
			foreach ( $names as $name ) {
				$end = strrpos( $name, '\\' );
				if ( false !== $end ) {
					$namespace                         = substr( $name, 0, $end );
					$found[ strtolower( $namespace ) ] = $namespace;
				}
			}
		}

		$inside = strtolower( ltrim( "$inside\\", '\\' ) );
		$found  = array_filter( $found, static fn( string $key ): bool => str_starts_with( $key, $inside ), ARRAY_FILTER_USE_KEY );

		return array_values(
			array_filter(
				$found,
				static function ( string $name ) use ( $found ): bool {
					$parts = explode( '\\', strtolower( $name ) );
					while ( array_pop( $parts ) && array() !== $parts ) {
						if ( isset( $found[ implode( '\\', $parts ) ] ) ) {
							return false;
						}
					}
					return true;
				}
			)
		);
	}

	/**
	 * The names in no namespace, and the namespaces of the rest.
	 *
	 * @return array{classes: list<string>, functions: list<string>, constants: list<string>, namespaces: list<string>}
	 */
	public function to_array(): array {
		$lists = array(
			'classes'    => self::global( $this->classes ),
			'functions'  => self::global( $this->functions ),
			'constants'  => self::global( $this->constants ),
			'namespaces' => $this->namespaces(),
		);
		foreach ( $lists as &$list ) {
			sort( $list );
		}
		return $lists;
	}

	/**
	 * Make a list from a saved one.
	 *
	 * @param array<mixed> $saved From to_array().
	 */
	public static function from_array( array $saved ): self {
		$names = new self();
		foreach ( array( 'classes', 'functions', 'constants', 'namespaces' ) as $kind ) {
			foreach ( (array) ( $saved[ $kind ] ?? array() ) as $name ) {
				if ( is_string( $name ) ) {
					match ( $kind ) {
						'classes'    => $names->add_class( $name ),
						'functions'  => $names->add_function( $name ),
						'constants'  => $names->add_constant( $name ),
						'namespaces' => $names->namespaces[ strtolower( $name ) ] = $name,
					};
				}
			}
		}
		return $names;
	}

	/**
	 * Only the names in no namespace.
	 *
	 * @param array<string, string> $names The names.
	 *
	 * @return list<string>
	 */
	private static function global( array $names ): array {
		return array_values( array_filter( $names, static fn( string $name ): bool => ! str_contains( $name, '\\' ) ) );
	}
}
