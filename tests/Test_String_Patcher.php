<?php

declare( strict_types=1 );

namespace PinkCrab\Perique_Build\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use PinkCrab\Perique_Build\String_Patcher;

final class Test_String_Patcher extends TestCase {

	private function patch( string $code ): string {
		return substr( ( new String_Patcher( 'My\Vendor', 'my-plugin', array( 'Dompdf', 'PinkCrab\Route' ), array( 'PinkCrab/' ) ) )->patch( "<?php $code" ), 6 );
	}

	/** @return iterable<string, array{string, string}> Before, and after. */
	public static function strings(): iterable {
		yield 'put together in one string' => array( '"Dompdf\\\\Adapter\\\\$name"', '"My\\\\Vendor\\\\Dompdf\\\\Adapter\\\\$name"' );
		yield 'put together with a dot' => array( "'Dompdf\\\\Adapter\\\\' . \$name", "'My\\\\Vendor\\\\Dompdf\\\\Adapter\\\\' . \$name" );
		yield 'one slash' => array( "'PinkCrab\\Route\\Thing'", "'My\\\\Vendor\\\\PinkCrab\\Route\\Thing'" );
		yield 'starts with a slash' => array( "'\\\\Dompdf\\\\Options'", "'\\\\My\\\\Vendor\\\\Dompdf\\\\Options'" );
		yield 'in a heredoc' => array( "<<<T\nDompdf\\\\\$name\nT", "<<<T\nMy\\\\Vendor\\\\Dompdf\\\\\$name\nT" );
		yield 'already done' => array( "'My\\\\Vendor\\\\Dompdf\\\\Options'", "'My\\\\Vendor\\\\Dompdf\\\\Options'" );
		yield 'only looks the same' => array( "'Dompdfs\\\\Options'", "'Dompdfs\\\\Options'" );
		yield 'another package by the same people' => array( "'PinkCrab\\\\Other\\\\A'", "'PinkCrab\\\\Other\\\\A'" );
		yield 'just a word' => array( "'Dompdf makes PDFs'", "'Dompdf makes PDFs'" );
		yield 'later in a string' => array( '"Made by $a Dompdf\\\\Options"', '"Made by $a Dompdf\\\\Options"' );
		yield 'a hook' => array( "'PinkCrab/App/boot'", "'my-plugin/PinkCrab/App/boot'" );
		yield 'a hook with a value' => array( '"PinkCrab/App/$name"', '"my-plugin/PinkCrab/App/$name"' );
		yield 'a class counting along its own name' => array( 'explode("\\\\", get_class($this))[1]', 'explode("\\\\", str_replace(\'My\\\\Vendor\\\\\', \'\', get_class($this)))[1]' );
		yield 'code' => array( 'new Dompdf\Options();', 'new Dompdf\Options();' );
	}

	#[DataProvider( 'strings' )]
	#[TestDox( 'A string is only changed when it starts a name: $_dataName' )]
	public function test_strings( string $before, string $after ): void {
		$this->assertSame( $after, $this->patch( $before ) );
	}
}
