<?php

namespace Yoast\WP\Duplicate_Post\Tests\WP\Regression;

/**
 * Describes what the plugin stores when it is activated.
 *
 * Every case is one request that is not a wp-admin page, in which WordPress announces
 * the activation of the plugin: the request of `wp plugin activate`. The test compares
 * everything the plugin has stored afterwards with the settings of an installed site.
 * `Upgrade_Test` holds the cases of an update in full. The cases here show that the
 * activation does the same as the first wp-admin page.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 *
 * @coversNothing
 */
final class Activation_Test extends Separate_Request_TestCase {

	/**
	 * The kind of request.
	 *
	 * @return string
	 */
	protected function get_request_kind() {
		return Test_Request::FRONT_END;
	}

	/**
	 * The role of the user who makes the request, or an empty text when nobody is logged in.
	 *
	 * @return string
	 */
	protected function get_user_role() {
		return ( $this->getProvidedData()[0]['role'] ?? 'administrator' );
	}

	/**
	 * Whether the plugin was installed in an earlier request.
	 *
	 * @return bool
	 */
	protected function is_plugin_installed() {
		return ( $this->getProvidedData()[0]['is installed'] ?? true );
	}

	/**
	 * The settings that the older version left behind.
	 *
	 * @return array<string, mixed>
	 */
	protected function get_stored_settings() {
		return ( $this->getProvidedData()[0]['settings'] ?? [] );
	}

	/**
	 * Tests what the plugin has stored after the activation, and that a user who is logged in can copy posts right away.
	 *
	 * @dataProvider provide_sites_before_the_activation
	 *
	 * @param array<string, mixed> $site_before    The site before the request.
	 * @param array<string, mixed> $settings_after The settings that differ from those of an installed site afterwards.
	 *
	 * @return void
	 */
	public function test_activation_brings_the_site_up_to_date( array $site_before, array $settings_after ) {
		$could_copy_before = \current_user_can( 'copy_posts' );

		$this->activate_plugin();

		Site_State::forget_cached_values();

		$expected = \array_merge( Site_State::get_installed_settings(), $settings_after );
		\ksort( $expected, \SORT_STRING );

		$this->assertSame( $expected, Site_State::get_plugin_settings() );
		$this->assertSame( Site_State::INSTALLED_ROLES, Site_State::get_roles_that_can_copy() );
		// The first user of a network has every right from the start.
		$this->assertSame( ( ( $site_before['is installed'] ?? true ) || ( \is_multisite() && \is_super_admin() ) ), $could_copy_before, 'The user of the request could copy posts before the activation of a site that never had the plugin.' );
		$this->assertSame( \is_user_logged_in(), \current_user_can( 'copy_posts' ), 'A user who is logged in can copy posts right after the activation, and nobody else.' );
	}

	/**
	 * Provides sites as they are before the activation, and what is stored afterwards.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: array<string, mixed>}>
	 */
	public static function provide_sites_before_the_activation() {
		return [
			'a site that never had the plugin gets the settings and the roles of an installed site' => [
				[ 'is installed' => false ],
				[],
			],
			'a site that never had the plugin: an editor who is logged in can copy in the same request' => [
				[
					'is installed' => false,
					'role'         => 'editor',
				],
				[],
			],
			'a site that never had the plugin, activated with nobody logged in, as WP-CLI does' => [
				[
					'is installed' => false,
					'role'         => '',
				],
				[],
			],
			'a site with an older version: the welcome notice is hidden and the new version is stored' => [
				[
					'settings' => [ 'duplicate_post_version' => '4.5' ],
				],
				[ 'duplicate_post_show_notice' => '0' ],
			],
		];
	}
}
