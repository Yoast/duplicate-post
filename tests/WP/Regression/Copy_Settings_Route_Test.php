<?php

namespace Yoast\WP\Duplicate_Post\Tests\WP\Regression;

/**
 * Runs the tests of `Copy_Settings_TestCase` with the copies made by a request to the REST route of the plugin.
 *
 * Every test is one request to the REST API. In such a request WordPress does not load what
 * it loads for a page of wp-admin, and the plugin does not load its documented function.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 *
 * @coversNothing
 */
final class Copy_Settings_Route_Test extends Copy_Settings_TestCase {

	/**
	 * The kind of request.
	 *
	 * @return string
	 */
	protected function get_request_kind() {
		return Test_Request::REST_API;
	}

	/**
	 * The way in which the tests of the class make a copy.
	 *
	 * @return string
	 */
	protected function get_way_to_copy() {
		return 'the REST route';
	}
}
