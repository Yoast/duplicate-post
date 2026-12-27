<?php

namespace Yoast\WP\Duplicate_Post\Tests\WP\Regression;

/**
 * Runs the tests of `WPML_TestCase` with the copies made by the bulk action "Clone".
 *
 * A copy for which other code gives a status or a parent is still made with the documented
 * function, and so is the copy of a test that is about the documented function itself.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 *
 * @coversNothing
 */
final class WPML_Bulk_Test extends WPML_TestCase {

	/**
	 * The way in which the tests of the class make a copy.
	 *
	 * @return string
	 */
	protected function get_way_to_copy() {
		return 'the bulk action';
	}
}
