<?php

namespace Yoast\WP\Duplicate_Post\Tests\WP\Regression\Start_Up;

use Yoast\WP\Duplicate_Post\Tests\WP\Regression\Test_Request;

/**
 * Describes what the plugin sets up for a page of the site that a visitor opens.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
final class Front_End_Test extends Start_Up_TestCase {

	/**
	 * The functions with a name of their own that the plugin is expected to attach: hook, priority and function.
	 *
	 * @return array<int, array{0: string, 1: int, 2: string}>
	 */
	protected function get_expected_attached_functions() {
		return [
			[ 'plugins_loaded', 10, '__duplicate_post_main' ],
		];
	}

	/**
	 * The hooks and priorities at which the plugin is expected to attach code without a function name of its own.
	 *
	 * @return array<int, array{0: string, 1: int}>
	 */
	protected function get_expected_hooks_with_other_code() {
		return [
			[ 'activate_' . \plugin_basename( \DUPLICATE_POST_FILE ), 10 ],
			[ 'add_meta_boxes', 10 ],
			[ 'admin_action_duplicate_post_check_changes', 10 ],
			[ 'admin_action_duplicate_post_clone', 10 ],
			[ 'admin_action_duplicate_post_new_draft', 10 ],
			[ 'admin_action_duplicate_post_rewrite', 10 ],
			[ 'admin_enqueue_scripts', 10 ],
			[ 'admin_enqueue_scripts', 9 ],
			[ 'admin_init', 10 ],
			[ 'admin_notices', 10 ],
			[ 'before_delete_post', 10 ],
			[ 'display_post_states', 10 ],
			[ 'duplicate_post_after_rewriting', 10 ],
			[ 'elementor/editor/after_enqueue_styles', 10 ],
			[ 'elementor/editor/before_enqueue_scripts', 9 ],
			[ 'enqueue_block_editor_assets', 10 ],
			[ 'enqueue_block_editor_assets', 11 ],
			[ 'future_to_publish', 10 ],
			[ 'get_sample_permalink_html', 10 ],
			[ 'init', 10 ],
			[ 'load-post.php', 10 ],
			[ 'load-post.php', 11 ],
			[ 'map_meta_cap', 10 ],
			[ 'page_row_actions', 10 ],
			[ 'post_row_actions', 10 ],
			[ 'post_submitbox_misc_actions', 90 ],
			[ 'post_submitbox_start', 10 ],
			[ 'post_updated_messages', 10 ],
			[ 'pre_post_update', 10 ],
			[ 'publish_future_post', 5 ],
			[ 'redirect_post_location', \PHP_INT_MAX ],
			[ 'removable_query_args', 10 ],
			[ 'rest_api_init', 10 ],
			[ 'rest_pre_insert_page', 10 ],
			[ 'rest_pre_insert_post', 10 ],
			[ 'rest_request_after_callbacks', 10 ],
			[ 'shutdown', 0 ],
			[ 'wp_abilities_api_categories_init', 10 ],
			[ 'wp_abilities_api_init', 10 ],
			[ 'wp_after_execute_ability', 10 ],
			[ 'wp_after_insert_post', \PHP_INT_MAX ],
			[ 'wp_ajax_duplicate_post_dismiss_permissions_notice', 10 ],
			[ 'wp_before_admin_bar_render', 10 ],
			[ 'wp_before_execute_ability', 10 ],
			[ 'wp_enqueue_scripts', 10 ],
			[ 'wp_insert_post_data', 1 ],
			[ 'wpseo_link_suggestions_indexables', 10 ],
		];
	}

	/**
	 * The functions of the plugin that other code is expected to be able to call.
	 *
	 * @return array<int, string>
	 */
	protected function get_expected_available_functions() {
		return $this->get_functions_on_every_page();
	}

	/**
	 * The settings that the plugin is expected to register with WordPress, by the group of their form.
	 *
	 * @return array<string, array<int, string>>
	 */
	protected function get_expected_settings() {
		return [];
	}

	/**
	 * The pages that the plugin is expected to add to the admin menu.
	 *
	 * @return array<int, array<string, string>>
	 */
	protected function get_expected_admin_pages() {
		return [];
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
	 * The kind of request.
	 *
	 * @return string
	 */
	protected function get_request_kind() {
		return Test_Request::FRONT_END;
	}

	/**
	 * The role of the user who makes the request: nobody is logged in.
	 *
	 * @return string
	 */
	protected function get_user_role() {
		return '';
	}
}
