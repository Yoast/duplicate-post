<?php

namespace Yoast\WP\Duplicate_Post\Tests\WP\Regression\Start_Up;

use ReflectionFunction;
use Yoast\WP\Duplicate_Post\Tests\WP\Regression\Plugin_Callbacks;
use Yoast\WP\Duplicate_Post\Tests\WP\Regression\Separate_Request_TestCase;

/**
 * Base class for the tests that describe what the plugin sets up when WordPress starts.
 *
 * Each child class is one situation: a kind of request, a user and stored settings. This
 * class states what the plugin is expected to set up on a wp-admin page of an
 * administrator, on a site with the settings of a fresh install. A child class overrides
 * the methods for what differs in its situation.
 *
 * The expectations hold what other code can notice: the functions other code can call
 * or detach by name, the hooks and priorities at which the plugin takes part, and what
 * the plugin registers with WordPress. They do not hold the names of classes and
 * methods, or the order of functions with the same priority. A refactor that only moves
 * code leaves them as they are.
 */
abstract class Start_Up_TestCase extends Separate_Request_TestCase {

	use Plugin_Callbacks;

	/**
	 * Tests that the functions with a name of their own are attached at the expected hooks and priorities.
	 *
	 * @coversNothing
	 *
	 * @return void
	 */
	public function test_functions_with_a_name_are_attached() {
		$this->assertSame(
			$this->sort_list( $this->get_expected_attached_functions() ),
			$this->sort_list( $this->get_attached_functions() ),
		);
	}

	/**
	 * Tests that the plugin attaches its other code at the expected hooks and priorities.
	 *
	 * @coversNothing
	 *
	 * @return void
	 */
	public function test_other_code_is_attached_at_the_expected_hooks() {
		$this->assertSame(
			$this->sort_list( $this->get_expected_hooks_with_other_code() ),
			$this->sort_list( $this->get_hooks_with_other_code() ),
		);
	}

	/**
	 * Tests that the functions other code can call are the expected ones.
	 *
	 * @coversNothing
	 *
	 * @return void
	 */
	public function test_functions_that_other_code_can_call() {
		$functions = [];
		foreach ( \get_defined_functions()['user'] as $function ) {
			if ( $this->is_plugin_file( ( new ReflectionFunction( $function ) )->getFileName() ) ) {
				$functions[] = $function;
			}
		}

		$this->assertSame(
			$this->sort_list( $this->get_expected_available_functions() ),
			$this->sort_list( $functions ),
		);
	}

	/**
	 * Tests that the post statuses, settings, REST routes, abilities, admin pages and bulk actions are the expected ones.
	 *
	 * @coversNothing
	 *
	 * @return void
	 */
	public function test_registrations() {
		$this->assertSame(
			$this->sort_deep( $this->get_expected_post_statuses() ),
			$this->sort_deep( $this->get_post_statuses() ),
			'The post statuses differ.',
		);
		$this->assertSame(
			$this->sort_deep( $this->get_expected_settings() ),
			$this->sort_deep( $this->get_settings() ),
			'The settings differ.',
		);
		$this->assertSame(
			$this->sort_deep( $this->get_expected_rest_routes() ),
			$this->sort_deep( $this->get_rest_routes() ),
			'The REST routes differ.',
		);
		$this->assertSame(
			$this->sort_deep( $this->get_expected_abilities() ),
			$this->sort_deep( $this->get_abilities() ),
			'The abilities differ.',
		);
		$this->assertSame(
			$this->sort_deep( $this->get_expected_admin_pages() ),
			$this->sort_deep( $this->get_admin_pages() ),
			'The admin pages differ.',
		);
		$this->assertSame(
			$this->sort_deep( $this->get_expected_bulk_actions() ),
			$this->sort_deep( $this->get_offered_bulk_actions() ),
			'The bulk actions differ.',
		);
	}

	/**
	 * The functions with a name of their own that the plugin is expected to attach: hook, priority and function.
	 *
	 * Other code can detach these by name.
	 *
	 * @return array<int, array{0: string, 1: int, 2: string}>
	 */
	protected function get_expected_attached_functions() {
		return [
			[ 'duplicate_post_after_duplicated', 10, 'duplicate_post_copy_post_meta_info' ],
			[ 'duplicate_post_after_duplicated', 50, 'duplicate_post_copy_post_taxonomies' ],
			[ 'plugins_loaded', 10, '__duplicate_post_main' ],
		];
	}

	/**
	 * The hooks and priorities at which the plugin is expected to attach code without a function name of its own.
	 *
	 * @return array<int, array{0: string, 1: int}>
	 */
	protected function get_expected_hooks_with_other_code() {
		return \array_merge( $this->get_hooks_on_every_wp_admin_page(), $this->get_hooks_for_the_links() );
	}

	/**
	 * The hooks and priorities that the plugin uses on every wp-admin page, whatever the settings.
	 *
	 * On a site that is part of a network the welcome notice is not attached.
	 *
	 * @return array<int, array{0: string, 1: int}>
	 */
	protected function get_hooks_on_every_wp_admin_page() {
		$hooks = [
			[ 'activate_' . \plugin_basename( \DUPLICATE_POST_FILE ), 10 ],
			[ 'add_meta_boxes', 10 ],
			[ 'admin_action_duplicate_post_check_changes', 10 ],
			[ 'admin_action_duplicate_post_clone', 10 ],
			[ 'admin_action_duplicate_post_new_draft', 10 ],
			[ 'admin_action_duplicate_post_rewrite', 10 ],
			[ 'admin_enqueue_scripts', 10 ],
			[ 'admin_enqueue_scripts', 9 ],
			[ 'admin_init', 10 ],
			[ 'admin_menu', 10 ],
			[ 'admin_notices', 10 ],
			[ 'before_delete_post', 10 ],
			[ 'display_post_states', 10 ],
			[ 'duplicate_post_after_rewriting', 10 ],
			[ 'duplicate_post_copy_options', 1 ],
			[ 'duplicate_post_excludelist_filter', 10 ],
			[ 'elementor/editor/after_enqueue_styles', 10 ],
			[ 'elementor/editor/before_enqueue_scripts', 9 ],
			[ 'enqueue_block_editor_assets', 10 ],
			[ 'enqueue_block_editor_assets', 11 ],
			[ 'future_to_publish', 10 ],
			[ 'get_sample_permalink_html', 10 ],
			[ 'handle_bulk_actions-edit-page', 10 ],
			[ 'handle_bulk_actions-edit-post', 10 ],
			[ 'init', 10 ],
			[ 'load-post.php', 10 ],
			[ 'load-post.php', 11 ],
			[ 'map_meta_cap', 10 ],
			[ 'plugin_action_links_' . \plugin_basename( \DUPLICATE_POST_FILE ), 10 ],
			[ 'plugin_row_meta', 10 ],
			[ 'post_submitbox_misc_actions', 90 ],
			[ 'post_updated_messages', 10 ],
			[ 'pre_post_update', 10 ],
			[ 'publish_future_post', 5 ],
			[ 'redirect_post_location', \PHP_INT_MAX ],
			[ 'removable_query_args', 10 ],
			[ 'rest_api_init', 10 ],
			[ 'rest_pre_insert_page', 10 ],
			[ 'rest_pre_insert_post', 10 ],
			[ 'rest_request_after_callbacks', 10 ],
			[ 'settings_page_duplicatepost', 10 ],
			[ 'shutdown', 0 ],
			[ 'wp_abilities_api_categories_init', 10 ],
			[ 'wp_abilities_api_init', 10 ],
			[ 'wp_after_execute_ability', 10 ],
			[ 'wp_after_insert_post', \PHP_INT_MAX ],
			[ 'wp_ajax_duplicate_post_dismiss_permissions_notice', 10 ],
			[ 'wp_before_execute_ability', 10 ],
			[ 'wp_insert_post_data', 1 ],
			[ 'wpseo_link_suggestions_indexables', 10 ],
		];

		if ( ! \is_multisite() ) {
			$hooks[] = [ 'wp_ajax_duplicate_post_dismiss_notice', 10 ];
		}

		return $hooks;
	}

	/**
	 * The hooks and priorities that the plugin uses for its links in the list of posts, the edit screen, the admin bar and the bulk actions.
	 *
	 * @return array<int, array{0: string, 1: int}>
	 */
	protected function get_hooks_for_the_links() {
		return [
			[ 'bulk_actions-edit-page', 10 ],
			[ 'bulk_actions-edit-post', 10 ],
			[ 'page_row_actions', 10 ],
			[ 'post_row_actions', 10 ],
			[ 'post_submitbox_start', 10 ],
			[ 'wp_before_admin_bar_render', 10 ],
			[ 'wp_enqueue_scripts', 10 ],
		];
	}

	/**
	 * The functions of the plugin that other code is expected to be able to call.
	 *
	 * @return array<int, string>
	 */
	protected function get_expected_available_functions() {
		return \array_merge(
			$this->get_functions_on_every_page(),
			[
				'duplicate_post_add_plugin_links',
				'duplicate_post_addslashes_deep',
				'duplicate_post_addslashes_to_strings_only',
				'duplicate_post_admin_init',
				'duplicate_post_copy_attachments',
				'duplicate_post_copy_children',
				'duplicate_post_copy_comments',
				'duplicate_post_copy_post_meta_info',
				'duplicate_post_copy_post_taxonomies',
				'duplicate_post_create_duplicate',
				'duplicate_post_dismiss_notice',
				'duplicate_post_get_current_version',
				'duplicate_post_get_installed_version',
				'duplicate_post_jetpack_add_to_excludelist',
				'duplicate_post_jetpack_disable_markdown',
				'duplicate_post_jetpack_enable_markdown',
				'duplicate_post_jetpack_init',
				'duplicate_post_migrate_show_links_in_options',
				'duplicate_post_plugin_upgrade',
				'duplicate_post_show_update_notice',
				'duplicate_post_wp_slash',
				'duplicate_post_wpml_copy_translations',
				'duplicate_post_wpml_init',
				'duplicate_wpml_string_packages',
			],
		);
	}

	/**
	 * The functions of the plugin that other code can call on every page, also outside wp-admin.
	 *
	 * @return array<int, string>
	 */
	protected function get_functions_on_every_page() {
		return [
			'__duplicate_post_main',
			'duplicate_post_clone_post_link',
			'duplicate_post_get_clone_post_link',
			'duplicate_post_get_original',
			'duplicate_post_is_post_type_enabled',
			'duplicate_post_plugin_actions',
		];
	}

	/**
	 * The post statuses that the plugin is expected to register, with how WordPress shows them.
	 *
	 * @return array<string, array<string, bool>>
	 */
	protected function get_expected_post_statuses() {
		return [
			'dp-rewrite-republish' => [
				'internal'                  => true,
				'show_in_admin_status_list' => false,
				'show_in_admin_all_list'    => false,
			],
		];
	}

	/**
	 * The settings that the plugin is expected to register with WordPress, by the group of their form.
	 *
	 * @return array<string, array<int, string>>
	 */
	protected function get_expected_settings() {
		return [
			'duplicate_post_group' => [
				'duplicate_post_blacklist',
				'duplicate_post_copyattachments',
				'duplicate_post_copyauthor',
				'duplicate_post_copychildren',
				'duplicate_post_copycomments',
				'duplicate_post_copycontent',
				'duplicate_post_copydate',
				'duplicate_post_copyexcerpt',
				'duplicate_post_copyformat',
				'duplicate_post_copymenuorder',
				'duplicate_post_copypassword',
				'duplicate_post_copyslug',
				'duplicate_post_copystatus',
				'duplicate_post_copytemplate',
				'duplicate_post_copythumbnail',
				'duplicate_post_copytitle',
				'duplicate_post_increase_menu_order_by',
				'duplicate_post_preserve_date_on_scheduled_republish',
				'duplicate_post_roles',
				'duplicate_post_show_link',
				'duplicate_post_show_link_in',
				'duplicate_post_show_notice',
				'duplicate_post_show_original_column',
				'duplicate_post_show_original_in_post_states',
				'duplicate_post_show_original_meta_box',
				'duplicate_post_taxonomies_blacklist',
				'duplicate_post_title_prefix',
				'duplicate_post_title_suffix',
				'duplicate_post_types_enabled',
			],
		];
	}

	/**
	 * The REST routes that the plugin is expected to register, with the methods they answer to.
	 *
	 * @return array<string, array<int, string>>
	 */
	protected function get_expected_rest_routes() {
		return [
			'/duplicate-post/v1'                           => [ 'GET' ],
			'/duplicate-post/v1/clone/(?P<post_id>\d+)'    => [ 'POST' ],
			'/duplicate-post/v1/info/(?P<post_id>\d+)'     => [ 'GET' ],
			'/duplicate-post/v1/original/(?P<post_id>\d+)' => [ 'DELETE' ],
			'/duplicate-post/v1/rewrite/(?P<post_id>\d+)'  => [ 'POST' ],
		];
	}

	/**
	 * The abilities that the plugin is expected to register, each with its category.
	 *
	 * @return array<string, string>
	 */
	protected function get_expected_abilities() {
		return [
			'duplicate-post/clone'    => 'duplicate-post',
			'duplicate-post/get-info' => 'duplicate-post',
			'duplicate-post/rewrite'  => 'duplicate-post',
		];
	}

	/**
	 * The pages that the plugin is expected to add to the admin menu.
	 *
	 * @return array<int, array<string, string>>
	 */
	protected function get_expected_admin_pages() {
		return [
			[
				'parent'     => 'options-general.php',
				'page'       => 'duplicatepost',
				'capability' => 'manage_options',
			],
		];
	}

	/**
	 * The bulk actions that the plugin is expected to offer to the user of the request, by post type.
	 *
	 * @return array<string, array<int, string>>
	 */
	protected function get_expected_bulk_actions() {
		return [
			'page' => [ 'duplicate_post_bulk_clone', 'duplicate_post_bulk_rewrite_republish' ],
			'post' => [ 'duplicate_post_bulk_clone', 'duplicate_post_bulk_rewrite_republish' ],
		];
	}

	/**
	 * Sorts a list, so that two lists can be compared whatever their order. What is inside an entry stays as it is.
	 *
	 * @param array<int, mixed> $entries The list.
	 *
	 * @return array<int, mixed>
	 */
	private function sort_list( array $entries ) {
		\sort( $entries );

		return $entries;
	}

	/**
	 * Sorts a value and everything inside it, so that two values can be compared whatever their order.
	 *
	 * @param mixed $value The value.
	 *
	 * @return mixed The value, with lists sorted by value and other arrays sorted by key.
	 */
	private function sort_deep( $value ) {
		if ( ! \is_array( $value ) ) {
			return $value;
		}

		$is_list = ( \array_keys( $value ) === \array_keys( \array_values( $value ) ) );
		$value   = \array_map( [ $this, 'sort_deep' ], $value );

		if ( $is_list ) {
			\sort( $value );

			return $value;
		}

		\ksort( $value, \SORT_STRING );

		return $value;
	}

	/**
	 * Lists the functions of the plugin with a name of their own that are attached to a hook.
	 *
	 * @return array<int, array{0: string, 1: int, 2: string}> The hook, the priority and the function.
	 */
	private function get_attached_functions() {
		global $wp_filter;

		$functions = [];
		foreach ( $wp_filter as $hook_name => $hook ) {
			foreach ( $hook->callbacks as $priority => $callbacks ) {
				foreach ( $callbacks as $callback ) {
					$name = $this->get_name_of_plugin_function( $callback['function'] );
					if ( $name !== null ) {
						$functions[] = [ $hook_name, $priority, $name ];
					}
				}
			}
		}

		return $functions;
	}

	/**
	 * Lists the hooks and priorities at which the plugin attached code without a function name of its own.
	 *
	 * @return array<int, array{0: string, 1: int}> The hook and the priority, once for each pair.
	 */
	private function get_hooks_with_other_code() {
		global $wp_filter;

		$hooks = [];
		foreach ( $wp_filter as $hook_name => $hook ) {
			foreach ( $hook->callbacks as $priority => $callbacks ) {
				foreach ( $callbacks as $callback ) {
					if ( $this->is_plugin_code_without_a_name( $callback['function'] ) ) {
						$hooks[] = [ $hook_name, $priority ];

						break;
					}
				}
			}
		}

		return $hooks;
	}

	/**
	 * Lists the post statuses of the plugin, with how WordPress shows them.
	 *
	 * @return array<string, array<string, bool>>
	 */
	private function get_post_statuses() {
		$statuses = [];
		foreach ( \get_post_stati( [], 'objects' ) as $status ) {
			if ( \strpos( $status->name, 'dp-' ) !== 0 ) {
				continue;
			}

			$statuses[ $status->name ] = [
				'internal'                  => (bool) $status->internal,
				'show_in_admin_status_list' => (bool) $status->show_in_admin_status_list,
				'show_in_admin_all_list'    => (bool) $status->show_in_admin_all_list,
			];
		}

		return $statuses;
	}

	/**
	 * Lists the settings that the plugin registered with WordPress, by the group of their form.
	 *
	 * @return array<string, array<int, string>>
	 */
	private function get_settings() {
		$settings = [];
		foreach ( \get_registered_settings() as $name => $setting ) {
			if ( \strpos( $name, 'duplicate_post_' ) === 0 ) {
				$settings[ $setting['group'] ][] = $name;
			}
		}

		return $settings;
	}

	/**
	 * Lists the REST routes of the plugin, with the methods they answer to.
	 *
	 * @return array<string, array<int, string>>
	 */
	private function get_rest_routes() {
		$routes = [];
		foreach ( \rest_get_server()->get_routes() as $route => $handlers ) {
			if ( \strpos( $route, '/duplicate-post' ) !== 0 ) {
				continue;
			}

			$methods = [];
			foreach ( $handlers as $handler ) {
				$methods = \array_merge( $methods, \array_keys( $handler['methods'] ) );
			}

			$routes[ $route ] = \array_values( \array_unique( $methods ) );
		}

		return $routes;
	}

	/**
	 * Lists the abilities of the plugin, each with its category.
	 *
	 * @return array<string, string>
	 */
	private function get_abilities() {
		$abilities = [];
		foreach ( \wp_get_abilities() as $ability ) {
			if ( \strpos( $ability->get_name(), 'duplicate-post/' ) === 0 ) {
				$abilities[ $ability->get_name() ] = $ability->get_category();
			}
		}

		return $abilities;
	}

	/**
	 * Lists the pages that plugins added to the admin menu: the entries for which WordPress has code to show a page.
	 *
	 * Duplicate Post is the only plugin on the test site that adds pages.
	 *
	 * @return array<int, array<string, string>>
	 */
	private function get_admin_pages() {
		global $submenu;

		$pages = [];
		foreach ( (array) $submenu as $menu_file => $entries ) {
			foreach ( $entries as $entry ) {
				if ( \get_plugin_page_hook( $entry[2], $menu_file ) !== null ) {
					$pages[] = [
						'parent'     => $menu_file,
						'page'       => $entry[2],
						'capability' => $entry[1],
					];
				}
			}
		}

		return $pages;
	}

	/**
	 * Lists the bulk actions that the plugin offers to the user of the request, by post type.
	 *
	 * @return array<string, array<int, string>>
	 */
	private function get_offered_bulk_actions() {
		$actions = [];
		foreach ( \get_post_types( [ 'show_ui' => true ] ) as $post_type ) {
			$offered = $this->get_bulk_actions( $post_type );
			if ( $offered !== [] ) {
				$actions[ $post_type ] = $offered;
			}
		}

		return $actions;
	}
}
