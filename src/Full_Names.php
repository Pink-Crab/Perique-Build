<?php

/**
 * Writes Pack\Thing as \Pack\Thing.
 *
 * @package PinkCrab\Perique_Build
 */

declare( strict_types=1 );

namespace PinkCrab\Perique_Build;

use PhpParser\Node;
use PhpParser\Node\Name;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\NodeVisitorAbstract;

/**
 * Php-scoper has to leave the plugin's files which have no namespace alone, or their functions would be moved. It then
 * also leaves alone any name in them which does not start with a slash or come from a "use".
 */
final class Full_Names extends NodeVisitorAbstract {

	/**
	 * Where each slash goes.
	 *
	 * @var list<int>
	 */
	private array $places = array();

	/** Change a file, if it needs it. */
	public static function write( string $file ): void {
		$self = new self();
		$code = Php_Files::parse( $file );
		foreach ( $code ?? array() as $node ) {
			if ( $node instanceof Node\Stmt\Namespace_ && null !== $node->name ) {
				return;
			}
		}
		( new NodeTraverser( new NameResolver( null, array( 'replaceNodes' => false ) ), $self ) )->traverse( $code ?? array() );
		if ( array() === $self->places ) {
			return;
		}
		$text = (string) file_get_contents( $file );
		rsort( $self->places );
		foreach ( $self->places as $place ) {
			$text = substr_replace( $text, '\\', $place, 0 );
		}
		Shell::write( $file, $text );
	}

	/** Find the names which are the same once PHP has looked them up, so no "use" is behind them. */
	public function enterNode( Node $node ): null {
		if ( $node instanceof Name && $node->isQualified() ) {
			$full = $node->getAttribute( 'resolvedName' );
			if ( $full instanceof Name && $full->toString() === $node->toString() ) {
				$this->places[] = $node->getStartFilePos();
			}
		}
		return null;
	}
}
