<?php

/**
 * Reads the names which code declares.
 *
 * @package PinkCrab\Perique_Build
 */

declare( strict_types=1 );

namespace PinkCrab\Perique_Build;

use PhpParser\Node;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\Const_;
use PhpParser\Node\Stmt\Function_;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\NodeVisitorAbstract;

final class Name_Reader extends NodeVisitorAbstract {

	private Names $names;

	/** The constructor. */
	public function __construct() {
		$this->names = new Names();
	}

	/**
	 * Read files.
	 *
	 * @param iterable<string> $files The files.
	 */
	public function read( iterable $files ): Names {
		$this->names = new Names();
		foreach ( $files as $file ) {
			$code = Php_Files::parse( $file );
			if ( null !== $code ) {
				( new NodeTraverser( new NameResolver(), $this ) )->traverse( $code );
			}
		}
		return $this->names;
	}

	/** Note anything which declares a name. */
	public function enterNode( Node $node ): null {
		if ( $node instanceof ClassLike && null !== $node->namespacedName ) {
			$this->names->add_class( $node->namespacedName->toString() );
		} elseif ( $node instanceof Function_ && null !== $node->namespacedName ) {
			$this->names->add_function( $node->namespacedName->toString() );
		} elseif ( $node instanceof Const_ ) {
			foreach ( $node->consts as $const ) {
				$this->names->add_constant( (string) $const->namespacedName );
			}
		} elseif ( $node instanceof FuncCall && $node->name instanceof Name ) {
			$this->call( $node, $node->name->toLowerString() );
		}
		return null;
	}

	/** Names can also be declared by calling define() or class_alias(). */
	private function call( FuncCall $call, string $called ): void {
		$which = 'class_alias' === $called ? 1 : 0;
		$value = $call->isFirstClassCallable() ? null : ( $call->getArgs()[ $which ]->value ?? null );
		if ( ! $value instanceof String_ ) {
			return;
		}
		$name = ltrim( $value->value, '\\' );
		if ( 'class_alias' === $called ) {
			$this->names->add_class( $name );
		} elseif ( 'define' === $called ) {
			$this->names->add_constant( $name );
		}
	}
}
