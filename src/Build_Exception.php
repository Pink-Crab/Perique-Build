<?php

/**
 * Something stopped the build. The message is shown as it is.
 *
 * @package PinkCrab\Perique_Build
 */

declare( strict_types=1 );

namespace PinkCrab\Perique_Build;

use RuntimeException;

class Build_Exception extends RuntimeException {}
