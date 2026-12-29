<?php

/**
 * Checks that every name in the built plugin leads somewhere.
 *
 * @package PinkCrab\Perique_Build
 */

declare( strict_types=1 );

namespace PinkCrab\Perique_Build;

use PhpParser\Node;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\InterpolatedStringPart;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Scalar\String_;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\NodeVisitorAbstract;

/**
 * A wrong name often gives no error. class_exists() just becomes false, and a feature is quietly off.
 */
final class Checker extends NodeVisitorAbstract {

	private Names $names;
	private string $file = '';

	/** @var list<string> The namespaces the packages are in, without the prefix. */
	private array $packages = array();

	/** @var array<string, list<string>> Problem => where. */
	private array $problems = array();

	/**
	 * The constructor.
	 *
	 * @param string       $prefix The namespace the packages are in.
	 * @param list<string> $ignore Names which are not a problem.
	 */
	public function __construct( private string $prefix, private array $ignore = array() ) {
		$this->names = new Names();
	}

	/** Check a built plugin. */
	public function check( string $folder ): void {
		$files       = Php_Files::in( $folder );
		$this->names = ( new Name_Reader() )->read( $files );
		foreach ( $this->names->namespaces( $this->prefix ) as $namespace ) {
			$this->packages[] = substr( $namespace, strlen( $this->prefix ) + 1 );
		}
		foreach ( $files as $file ) {
			$this->file = substr( $file, strlen( $folder ) + 1 );
			// Composer's own list of packages holds their first names.
			if ( str_starts_with( $this->file, 'vendor/composer/' ) || 'vendor/autoload.php' === $this->file ) {
				continue;
			}
			$code = Php_Files::parse( $file );
			if ( null !== $code ) {
				( new NodeTraverser( new NameResolver(), $this ) )->traverse( $code );
			} elseif ( ! str_starts_with( $this->file, 'vendor/' ) ) {
				$this->problem( 'This is not valid PHP', '', 1 );
			}
		}
	}

	/**
	 * Names which will not work.
	 *
	 * @return array<string, list<string>> Problem => where.
	 */
	public function problems(): array {
		ksort( $this->problems );
		return $this->problems;
	}

	/** Look at each name and string. */
	public function enterNode( Node $node ): null {
		if ( ( $node instanceof FuncCall || $node instanceof ConstFetch ) && $node->name instanceof FullyQualified ) {
			// The name itself comes next, and is not a class.
			$node->name->setAttribute( 'called', true );
			$this->name( $node->name->toString(), $node instanceof FuncCall ? $this->names->has_function( ... ) : $this->names->has_constant( ... ), $node->getStartLine() );
		} elseif ( $node instanceof FullyQualified && ! $node->hasAttribute( 'called' ) ) {
			$this->name( $node->toString(), $this->names->has_class( ... ), $node->getStartLine() );
		} elseif ( $node instanceof String_ || $node instanceof InterpolatedStringPart ) {
			$this->text( ltrim( $node->value, '\\' ), $node->getStartLine() );
		}
		return null;
	}

	/**
	 * Check a name used in code.
	 *
	 * @param string                 $name The name.
	 * @param callable(string): bool $has  Is it in the plugin.
	 * @param int                    $line Where it is.
	 */
	private function name( string $name, callable $has, int $line ): void {
		if ( $has( $name ) ) {
			return;
		}
		if ( str_starts_with( strtolower( $name ), strtolower( $this->prefix ) . '\\' ) ) {
			$first = substr( $name, strlen( $this->prefix ) + 1 );
			// Only a package's own namespace is ever prefixed, so it asked for something it does not have to begin with.
			if ( ! str_contains( $first, '\\' ) || ! str_starts_with( $this->file, 'vendor/' ) ) {
				$this->problem( 'is prefixed, but is not in the plugin', $first, $line );
			}
		} elseif ( $has( "{$this->prefix}\\$name" ) ) {
			$this->problem( 'is in the plugin, but is not prefixed here', $name, $line );
		}
	}

	/** Check a string which could be a name, or the start of one which is put together later. */
	private function text( string $text, int $line ): void {
		if ( 1 !== preg_match( '/^\w+(\\\\\w+)*(\\\\|::\w+)?$/', $text ) ) {
			return;
		}
		foreach ( $this->packages as $package ) {
			if ( str_starts_with( strtolower( $text ), strtolower( $package ) . '\\' ) ) {
				$this->problem( 'is in the plugin, but is not prefixed here', $text, $line );
				return;
			}
		}
	}

	/** Note a problem, unless the settings say to ignore it. */
	private function problem( string $problem, string $name, int $line ): void {
		if ( ! in_array( $name, $this->ignore, true ) ) {
			$this->problems[ trim( "$name $problem" ) ][] = "{$this->file}:$line";
		}
	}
}
