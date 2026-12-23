<?php

namespace Yoast\WP\Duplicate_Post\Tests\WP\Regression\Start_Up;

use Yoast\WP\Duplicate_Post\Tests\WP\Regression\Site_State;

/**
 * Describes what the plugin sets up and stores on the first wp-admin page after it was activated.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
final class First_Request_Test extends Start_Up_TestCase {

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
	 * Whether the plugin was installed in an earlier request.
	 *
	 * @return bool
	 */
	protected function is_plugin_installed() {
		return false;
	}

	/**
	 * Checks that the site never had the plugin, before the request goes on.
	 *
	 * @return void
	 */
	public function set_up() {
		$this->assertSame( [], Site_State::get_plugin_settings(), 'The site already had settings of the plugin before the first request.' );
		$this->assertSame( [], Site_State::get_roles_that_can_copy(), 'A role could already copy posts before the first request.' );

		parent::set_up();
	}

	/**
	 * Tests that the first request stores the settings that the other tests take as those of an installed site,
	 * and that WordPress loads each of them when it starts.
	 *
	 * @coversNothing
	 *
	 * @return void
	 */
	public function test_first_request_stores_the_installed_settings() {
		Site_State::forget_cached_values();

		$this->assertSame( Site_State::get_installed_settings(), Site_State::get_plugin_settings() );
		$this->assertSame( [], \array_keys( \array_diff_key( Site_State::get_plugin_settings(), \wp_load_alloptions() ) ), 'WordPress does not load these settings when it starts.' );
	}

	/**
	 * Tests that the first request lets the roles copy posts that the other tests take as those of an installed site.
	 *
	 * @coversNothing
	 *
	 * @return void
	 */
	public function test_first_request_lets_the_installed_roles_copy_posts() {
		Site_State::forget_cached_values();

		$this->assertSame( Site_State::INSTALLED_ROLES, Site_State::get_roles_that_can_copy() );
	}
}
