<?php
/**
 * PHPUnit bootstrap file
 *
 * @package Yoast\WP\Duplicate_Post\Tests
 */

namespace Yoast\WP\Duplicate_Post\Tests\Unit;

use Yoast\WP\Duplicate_Post\Tests\Unit\Doubles\Formatter_Double;
use Yoast\WP\Duplicate_Post\Tests\Unit\Doubles\REST_Response_Double;
use Yoast\WP\Duplicate_Post\Tests\Unit\Doubles\REST_Server_Double;
use Yoast\WP\Duplicate_Post\Tests\Unit\Doubles\WP_CLI_Double;
use Yoast\WP\Duplicate_Post\Tests\Unit\Doubles\WP_Error_Double;

\define( 'OBJECT', 'OBJECT' );
\define( 'ARRAY_A', 'ARRAY_A' );
\define( 'ARRAY_N', 'ARRAY_N' );

\define( 'DUPLICATE_POST_FILE', '/var/www/html/wp-content/plugins/duplicate-post/duplicate-post.php' );
\define( 'DUPLICATE_POST_CURRENT_VERSION', '4.0' );

if ( \file_exists( \dirname( __DIR__, 2 ) . '/vendor/autoload.php' ) === false ) {
	echo \PHP_EOL, 'ERROR: Run `composer install` to generate the autoload files before running the unit tests.', \PHP_EOL;
	exit( 1 );
}

require_once __DIR__ . '/../../vendor/yoast/wp-test-utils/src/BrainMonkey/bootstrap.php';
require_once __DIR__ . '/../../vendor/autoload.php';

\class_alias( WP_Error_Double::class, 'WP_Error' );
\class_alias( REST_Server_Double::class, 'WP_REST_Server' );
\class_alias( REST_Response_Double::class, 'WP_REST_Response' );
\class_alias( WP_CLI_Double::class, 'WP_CLI' );
\class_alias( Formatter_Double::class, 'WP_CLI\Formatter' );
