<?php

/**
 * php-scoper's settings. It runs inside php-scoper, so only it and String_Patcher can be used.
 */

declare( strict_types=1 );

use Isolated\Symfony\Component\Finder\Finder;
use PinkCrab\Perique_Build\String_Patcher;

require_once dirname( __DIR__ ) . '/src/String_Patcher.php';

$job     = json_decode( (string) file_get_contents( (string) getenv( 'PERIQUE_BUILD_JOB' ) ), true );
$strings = new String_Patcher( $job['prefix'], $job['slug'], $job['packages'], $job['hooks'] );

return array(
	'prefix'                  => $job['prefix'],
	'finders'                 => array( Finder::create()->files()->ignoreDotFiles( false )->in( $job['from'] ) ),
	'exclude-namespaces'      => $job['namespaces'],
	'exclude-classes'         => $job['classes'],
	'exclude-functions'       => $job['functions'],
	'exclude-constants'       => $job['constants'],
	'expose-global-constants' => false,
	'expose-global-classes'   => false,
	'expose-global-functions' => false,
	'patchers'                => array(
		static fn( string $file, string $prefix, string $code ): string => str_ends_with( $file, '.php' ) ? $strings->patch( $code ) : $code,
		...array_values( (array) ( ( require $job['config'] )['patchers'] ?? array() ) ),
	),
);
