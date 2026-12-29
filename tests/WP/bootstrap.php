<?php
/**
 * Yoast Duplicate Post plugin test file.
 *
 * @package Yoast\WP\Duplicate_Post\Tests
 */

namespace Yoast\WP\Duplicate_Post\Tests\WP;

use Yoast\WPTestUtils\WPIntegration;

// Disable xdebug backtrace.
if ( \function_exists( 'xdebug_disable' ) ) {
	\xdebug_disable();
}

echo 'Welcome to the Duplicate Post Test Suite' . \PHP_EOL;
echo 'Version: 1.0' . \PHP_EOL . \PHP_EOL;

/*
 * Load the plugin(s).
 */
require_once \dirname( __DIR__, 2 ) . '/vendor/yoast/wp-test-utils/src/WPIntegration/bootstrap-functions.php';

// Get access to tests_add_filter() function.
require_once WPIntegration\get_path_to_wp_test_dir() . 'includes/functions.php';

/*
 * A regression test that runs in a process of its own asks for its kind of request this way.
 */
$duplicate_post_tests_request = Regression\Test_Request::get_current();
if ( $duplicate_post_tests_request !== null && $duplicate_post_tests_request->kind === Regression\Test_Request::WP_ADMIN && ! \defined( 'WP_ADMIN' ) ) {
	\define( 'WP_ADMIN', true );
}
if ( $duplicate_post_tests_request !== null && $duplicate_post_tests_request->kind === Regression\Test_Request::SCHEDULER && ! \defined( 'DOING_CRON' ) ) {
	\define( 'DOING_CRON', true );
}
if ( $duplicate_post_tests_request !== null && \in_array( 'elementor', $duplicate_post_tests_request->other_plugins, true ) ) {
	\define( 'ELEMENTOR_VERSION', '4.4.4' );
}

if ( $duplicate_post_tests_request !== null && $duplicate_post_tests_request->kind === Regression\Test_Request::REST_API ) {
	// WordPress marks a request as one for the REST API right before it starts the REST API, after the plugins are loaded.
	\tests_add_filter(
		'rest_api_init',
		static function () {
			if ( ! \defined( 'REST_REQUEST' ) ) {
				\define( 'REST_REQUEST', true );
			}
		},
		\PHP_INT_MIN,
	);
}

Regression\Test_Request::prepare_wordpress();

\tests_add_filter(
	'muplugins_loaded',
	static function () {
		require_once \dirname( __DIR__, 2 ) . '/duplicate-post.php';

		Regression\Test_Request::load_other_plugins();
	},
);

/*
 * Load WordPress, which will load the Composer autoload file, and load the MockObject autoloader after that.
 */
WPIntegration\bootstrap_it();
