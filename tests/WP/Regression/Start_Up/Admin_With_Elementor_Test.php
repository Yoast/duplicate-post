<?php

namespace Yoast\WP\Duplicate_Post\Tests\WP\Regression\Start_Up;

/**
 * Describes what the plugin sets up for a wp-admin page of an administrator on a site where Elementor is active.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
final class Admin_With_Elementor_Test extends Start_Up_TestCase {

	/**
	 * The hooks and priorities at which the plugin is expected to attach code without a function name of its own.
	 *
	 * @return array<int, array{0: string, 1: int}>
	 */
	protected function get_expected_hooks_with_other_code() {
		return \array_merge(
			parent::get_expected_hooks_with_other_code(),
			[
				[ 'duplicate_post_after_republish', 10 ],
				[ 'duplicate_post_rewrite_excludelist_filter', 10 ],
				[ 'elementor/document/config', 10 ],
				[ 'elementor/document/config', 11 ],
			],
		);
	}

	/**
	 * The other plugins that are active during the request.
	 *
	 * @return array<int, string>
	 */
	protected function get_other_plugins() {
		return [ 'elementor' ];
	}
}
