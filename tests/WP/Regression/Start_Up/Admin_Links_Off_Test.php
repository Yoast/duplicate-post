<?php

namespace Yoast\WP\Duplicate_Post\Tests\WP\Regression\Start_Up;

/**
 * Describes what the plugin sets up for a wp-admin page of an administrator when every link to the plugin is hidden.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
final class Admin_Links_Off_Test extends Start_Up_TestCase {

	/**
	 * The hooks and priorities at which the plugin is expected to attach code without a function name of its own.
	 *
	 * @return array<int, array{0: string, 1: int}>
	 */
	protected function get_expected_hooks_with_other_code() {
		return $this->get_hooks_on_every_wp_admin_page();
	}

	/**
	 * The bulk actions that the plugin is expected to offer to the user of the request, by post type.
	 *
	 * @return array<string, array<int, string>>
	 */
	protected function get_expected_bulk_actions() {
		return [];
	}

	/**
	 * The settings that differ from the ones the plugin stores when it is installed.
	 *
	 * @return array<string, mixed>
	 */
	protected function get_stored_settings() {
		return [
			'duplicate_post_show_link'    => [
				'new_draft'         => '0',
				'clone'             => '0',
				'rewrite_republish' => '0',
			],
			'duplicate_post_show_link_in' => [
				'row'         => '0',
				'adminbar'    => '0',
				'submitbox'   => '0',
				'bulkactions' => '0',
			],
		];
	}
}
