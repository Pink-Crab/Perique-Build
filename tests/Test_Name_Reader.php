<?php

declare( strict_types=1 );

namespace PinkCrab\Perique_Build\Tests;

use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use PinkCrab\Perique_Build\Name_Reader;
use PinkCrab\Perique_Build\Names;
use PinkCrab\Perique_Build\Php_Files;

final class Test_Name_Reader extends TestCase {

	use Uses_Files;

	private function read( string $code ): Names {
		$this->files( array( 'code.php' => "<?php\n$code" ) );
		return ( new Name_Reader() )->read( Php_Files::in( $this->dir ) );
	}

	#[TestDox( 'Every way of declaring a global name is found.' )]
	public function test_global(): void {
		$names = $this->read(
			'class A {} interface B {} trait C {} enum D {} abstract class E {}
			if ( ! function_exists( "f" ) ) { function f() { function inner() {} } }
			const G = 1, H = 2; define( "I", 1 ); defined( "NOT_THIS" ); \define( "J", 1 ); class_alias( "A", "K" );'
		)->to_array();
		$this->assertSame( array( 'A', 'B', 'C', 'D', 'E', 'K' ), $names['classes'] );
		$this->assertSame( array( 'f', 'inner' ), $names['functions'] );
		$this->assertSame( array( 'G', 'H', 'I', 'J' ), $names['constants'] );
	}

	#[TestDox( 'Methods, closures and anonymous classes are not names, even beside "{$text}".' )]
	public function test_not_names(): void {
		$names = $this->read( 'class A { const X = 1; function method() { $a = "{$this->b}"; return new class { function deep() {} }; } } $f = function () {};' )->to_array();
		$this->assertSame( array( array( 'A' ), array(), array() ), array( $names['classes'], $names['functions'], $names['constants'] ) );
	}

	#[TestDox( 'Names in a namespace are found, and saved as just the outer namespace.' )]
	public function test_namespaced(): void {
		$names = $this->read( 'namespace One { class A {} function f() {} const C = 1; } namespace One\Two { class B {} } namespace Oneself { class C {} }' );
		$this->assertTrue( $names->has_class( 'one\a' ) && $names->has_function( 'One\F' ) && $names->has_constant( 'One\C' ) );
		$this->assertFalse( $names->has_constant( 'One\c' ) );
		$this->assertSame( array( 'classes' => array(), 'functions' => array(), 'constants' => array(), 'namespaces' => array( 'One', 'Oneself' ) ), $names->to_array() );
	}

	#[TestDox( 'A file which is not valid PHP does not stop the rest being read.' )]
	public function test_broken(): void {
		$this->files( array( 'a.php' => '<?php class {', 'b.php' => '<?php class B {}', 'tests/c.php' => '<?php class C {}', 'd.txt' => '<?php class D {}' ) );
		$this->assertSame( array( 'B' ), ( new Name_Reader() )->read( Php_Files::in( $this->dir, array( 'tests' ) ) )->to_array()['classes'] );
	}

	#[TestDox( 'The namespaces inside another can be asked for.' )]
	public function test_inside(): void {
		$names = $this->read( 'namespace A\\B { class X {} } namespace A\\B\\C { class X {} } namespace A\\Bee { class X {} } namespace A { class X {} }' );
		$this->assertSame( array( 'A' ), $names->namespaces() );
		$this->assertSame( array( 'A\\B', 'A\\Bee' ), $names->namespaces( 'A' ) );
		$this->assertSame( array( 'A\\B\\C' ), $names->namespaces( 'A\\B' ) );
	}

	#[TestDox( 'A saved list reads back the same.' )]
	public function test_saved(): void {
		$names = $this->read( 'namespace N\S { class A {} } namespace { class B {} function f() {} const C = 1; }' )->to_array();
		$this->assertSame( $names, Names::from_array( $names )->to_array() );
	}
}
