<?php

namespace Yoast\WP\Duplicate_Post\Tests\WP\Regression;

/**
 * Runs the tests of `Copy_Details_TestCase` with the copies made by the bulk action "Clone".
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 *
 * @coversNothing
 */
final class Copy_Details_Bulk_Test extends Copy_Details_TestCase {

	/**
	 * The way in which the tests of the class make a copy.
	 *
	 * @return string
	 */
	protected function get_way_to_copy() {
		return 'the bulk action';
	}
}
