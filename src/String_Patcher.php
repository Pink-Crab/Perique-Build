<?php

/**
 * Prefixes names which are only put together while the plugin runs, and renames hooks.
 *
 * @package PinkCrab\Perique_Build
 */

declare( strict_types=1 );

namespace PinkCrab\Perique_Build;

/**
 * php-scoper changes 'Dompdf\Options', but not "Dompdf\\Adapter\\$name".
 *
 * This is also loaded inside php-scoper, so it can not use any other class.
 */
final class String_Patcher {

	/** Matches the start of a string which begins with a package's namespace. */
	private string $namespaces;

	/** Matches the start of a string which begins like a hook. */
	private string $hooks;

	/**
	 * The constructor.
	 *
	 * @param string       $prefix     The namespace the packages are in.
	 * @param string       $slug       Goes on the front of each hook.
	 * @param list<string> $namespaces The namespaces the packages declare.
	 * @param list<string> $hooks      The start of each hook to rename.
	 */
	public function __construct( private string $prefix, private string $slug, array $namespaces, array $hooks ) {
		$this->namespaces = '/^((?:\\\\{1,2})?)(?=(?:' . self::any(
			array_map( static fn( string $name ): string => str_replace( '\\', '\\\\{1,2}', $name ), $namespaces )
		) . ')\\\\{1,2}(?:\w|$))/';
		$this->hooks      = '/^(?=' . self::any( array_map( static fn( string $hook ): string => preg_quote( $hook, '/' ), $hooks ) ) . ')/';
	}

	/**
	 * Match any of these.
	 *
	 * @param array<string> $names Each one, ready for a pattern.
	 */
	private static function any( array $names ): string {
		return array() === $names ? '(?!)' : implode( '|', $names );
	}

	/** Change every string in some code, and any code which takes its own class name apart. */
	public function patch( string $code ): string {
		$out   = '';
		$start = false;
		foreach ( token_get_all( $code ) as $token ) {
			$text = is_array( $token ) ? $token[1] : $token;
			$type = is_array( $token ) ? $token[0] : $token;
			if ( T_CONSTANT_ENCAPSED_STRING === $type ) {
				$text = $text[0] . $this->change( substr( $text, 1 ) );
			} elseif ( T_ENCAPSED_AND_WHITESPACE === $type && $start ) {
				$text = $this->change( $text );
			}
			// Only the first part of "text $value text" starts the string.
			$start = '"' === $type || T_START_HEREDOC === $type;
			$out  .= $text;
		}
		// php-font-lib finds its font type by counting along its own class name.
		return (string) preg_replace(
			'/\bexplode\(\s*(["\'])\\\\\\\\\1\s*,\s*(get_class\(\s*\$\w+\s*\)|(?:static|self|\$\w+)::class)\s*\)/',
			'explode($1\\\\\\\\$1, str_replace(\'' . str_replace( '\\', '\\\\\\\\', $this->prefix ) . '\\\\\\\\\', \'\', $2))',
			$out
		);
	}

	/** Change one string, given without its first quote. */
	private function change( string $text ): string {
		$prefix = str_replace( '\\', '\\\\\\\\', $this->prefix ) . '\\\\\\\\';
		$text   = (string) preg_replace( $this->namespaces, '$1' . $prefix, $text );
		return (string) preg_replace( $this->hooks, $this->slug . '/', $text );
	}
}
