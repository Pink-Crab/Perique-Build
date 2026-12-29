<?php

declare( strict_types=1 );

namespace PinkCrab\Perique_Build\Tests;

use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use PinkCrab\Perique_Build\Checker;

final class Test_Checker extends TestCase {

	use Uses_Files;

	/** @param list<string> $ignore Names to ignore. */
	private function check( string $own, string $vendor = '', array $ignore = array() ): Checker {
		$this->files(
			array(
				'src/Own.php'                 => "<?php\nnamespace My;\n$own",
				'vendor/pack/a.php'           => "<?php\nnamespace My\\Vendor\\Pack;\nclass A { const X = 1; }\nfunction f() {}\nconst C = 1;\n$vendor",
				'vendor/composer/packages.php' => "<?php return array( 'Pack\\\\A' );",
			)
		);
		$checker = new Checker( 'My\Vendor', $ignore );
		$checker->check( $this->dir );
		return $checker;
	}

	#[TestDox( 'Names which are in the plugin are right, and so are those of WordPress, other plugins and other packages.' )]
	public function test_right(): void {
		$checker = $this->check(
			'use My\Vendor\Pack\A; use function My\Vendor\Pack\f; use const My\Vendor\Pack\C;
			new A(); f(); echo C, A::X; class_exists( "My\Vendor\Pack\A" ); $a = "My\\Vendor\\Pack\\$b"; $c = "Packing\Up"; $d = "Pack";
			\wc_get_order( 1 ); new \WC_Order(); class_exists( "Symfony\Mailer" ); echo \COOKIEPATH;'
		);
		$this->assertSame( array(), $checker->problems() );
	}

	#[TestDox( 'A prefixed name which is not in the plugin is found.' )]
	public function test_mistake(): void {
		$this->assertSame(
			array(
				'COOKIEPATH is prefixed, but is not in the plugin'   => array( 'src/Own.php:5' ),
				'WC_Order is prefixed, but is not in the plugin'     => array( 'src/Own.php:3' ),
				'wc_get_order is prefixed, but is not in the plugin' => array( 'src/Own.php:4' ),
			),
			$this->check( "new \\My\\Vendor\\WC_Order();\n\\My\\Vendor\\wc_get_order();\necho \\My\\Vendor\\COOKIEPATH;" )->problems()
		);
	}

	#[TestDox( 'A mistake which a package already had is not reported, but one in the plugin is.' )]
	public function test_already_wrong(): void {
		$this->assertSame( array(), $this->check( '', 'new \My\Vendor\Pack\Gone();' )->problems() );
		$this->assertCount( 1, $this->check( 'new \My\Vendor\Pack\Gone();' )->problems() );
	}

	#[TestDox( 'A function is not mistaken for a class of the same name.' )]
	public function test_kinds(): void {
		$this->assertCount( 1, $this->check( 'new \My\Vendor\Pack\f();' )->problems() );
	}

	#[TestDox( "A package's name which was left without its prefix is found, in the plugin or another package." )]
	public function test_unprefixed(): void {
		$own    = $this->check( 'new \Pack\A(); $a = "Pack\\\\" . $b; \Pack\f();' );
		$vendor = $this->check( '', '$a = "Pack\A";' );
		$this->assertSame( array( 'Pack\ is in the plugin, but is not prefixed here', 'Pack\A is in the plugin, but is not prefixed here', 'Pack\f is in the plugin, but is not prefixed here' ), array_keys( $own->problems() ) );
		$this->assertSame( array( 'Pack\A is in the plugin, but is not prefixed here' => array( 'vendor/pack/a.php:6' ) ), $vendor->problems() );
	}

	#[TestDox( 'Names on the ignore list are not reported.' )]
	public function test_ignore(): void {
		$this->assertSame( array(), $this->check( 'new \My\Vendor\WC_Order();', '', array( 'WC_Order' ) )->problems() );
	}

	#[TestDox( 'Broken code in the plugin is reported. Broken templates in a package are not.' )]
	public function test_broken(): void {
		$this->files( array( 'vendor/pack/b.php' => '<?php class {' ) );
		$this->assertSame( array( 'This is not valid PHP' ), array_keys( $this->check( 'class {' )->problems() ) );
	}
}
