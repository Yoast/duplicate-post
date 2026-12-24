<?php

namespace Yoast\WP\Duplicate_Post\Tests\WP\Regression\Start_Up;

/**
 * Describes what the plugin sets up for a wp-admin page of an administrator when every setting that adds something is ticked.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
final class Admin_Everything_On_Test extends Start_Up_TestCase {

	/**
	 * The functions with a name of their own that the plugin is expected to attach: hook, priority and function.
	 *
	 * @return array<int, array{0: string, 1: int, 2: string}>
	 */
	protected function get_expected_attached_functions() {
		return \array_merge(
			parent::get_expected_attached_functions(),
			[
				[ 'duplicate_post_after_duplicated', 20, 'duplicate_post_copy_children' ],
				[ 'duplicate_post_after_duplicated', 30, 'duplicate_post_copy_attachments' ],
				[ 'duplicate_post_after_duplicated', 40, 'duplicate_post_copy_comments' ],
				[ 'duplicate_post_after_duplicated', 45, 'duplicate_post_copy_notes' ],
			],
		);
	}

	/**
	 * The hooks and priorities at which the plugin is expected to attach code without a function name of its own.
	 *
	 * @return array<int, array{0: string, 1: int}>
	 */
	protected function get_expected_hooks_with_other_code() {
		return \array_merge(
			parent::get_expected_hooks_with_other_code(),
			[
				[ 'manage_page_posts_columns', 10 ],
				[ 'manage_page_posts_custom_column', 10 ],
				[ 'manage_post_posts_columns', 10 ],
				[ 'manage_post_posts_custom_column', 10 ],
				[ 'quick_edit_custom_box', 10 ],
				[ 'save_post', 10 ],
			],
		);
	}

	/**
	 * The settings that differ from the ones the plugin stores when it is installed.
	 *
	 * @return array<string, mixed>
	 */
	protected function get_stored_settings() {
		return [
			'duplicate_post_copychildren'                 => '1',
			'duplicate_post_copyattachments'              => '1',
			'duplicate_post_copycomments'                 => '1',
			'duplicate_post_copynotes'                    => '1',
			'duplicate_post_show_original_column'         => '1',
			'duplicate_post_show_original_in_post_states' => '1',
			'duplicate_post_show_original_meta_box'       => '1',
		];
	}
}
