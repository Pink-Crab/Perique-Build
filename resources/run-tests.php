<?php

/**
 * Starts PHPUnit with the test tools, and none of the plugin's own packages.
 */

declare( strict_types=1 );

$perique_build_tools = (string) getenv( 'PERIQUE_BUILD_TOOLS' );
$perique_build_other = (string) getenv( 'PERIQUE_BUILD_OTHER' );

require $perique_build_tools;
define( 'PHPUNIT_COMPOSER_INSTALL', $perique_build_tools );

if ( '' !== $perique_build_other ) {
	require "$perique_build_other/vendor/autoload.php";

	// Start a small Perique plugin, before the one being tested.
	$perique_build_wp = (string) getenv( 'WP_PHPUNIT__DIR' );
	if ( class_exists( 'PinkCrab\Perique\Application\App_Factory' ) && is_file( "$perique_build_wp/includes/functions.php" ) ) {
		require_once "$perique_build_wp/includes/functions.php";
		tests_add_filter(
			'muplugins_loaded',
			static function () use ( $perique_build_other ): void {
				( new PinkCrab\Perique\Application\App_Factory( $perique_build_other ) )->default_setup()->boot();
				echo "Another Perique plugin is running.\n";
			},
			1
		);
	}
}

if ( class_exists( PHPUnit\TextUI\Command::class ) ) {
	PHPUnit\TextUI\Command::main();
} else {
	$perique_build_code = ( new PHPUnit\TextUI\Application() )->run( (array) $_SERVER['argv'] );
	exit( (int) $perique_build_code );
}
