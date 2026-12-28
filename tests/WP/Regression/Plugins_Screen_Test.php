<?php

namespace Yoast\WP\Duplicate_Post\Tests\WP\Regression;

/**
 * Describes what the plugin adds to the Plugins screen, and when it shows its welcome notice.
 *
 * Every test is one wp-admin request. Browser tests check how the notice and the links
 * look. These tests check the conditions that a browser test cannot easily prepare: the
 * role of the user, the screen, and what is stored.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 *
 * @coversNothing
 */
final class Plugins_Screen_Test extends Separate_Request_TestCase {

	/**
	 * The role of the user who makes the request.
	 *
	 * @return string
	 */
	protected function get_user_role() {
		return ( $this->getProvidedData()[0]['role of the user'] ?? 'administrator' );
	}

	/**
	 * The rights that differ from those of an installed site.
	 *
	 * @return array<string, array<string, bool>>
	 */
	protected function get_changed_rights() {
		return ( $this->getProvidedData()[0]['rights'] ?? [] );
	}

	/**
	 * The settings that were changed before the request.
	 *
	 * @return array<string, mixed>
	 */
	protected function get_stored_settings() {
		return [ 'duplicate_post_show_notice' => ( $this->getProvidedData()[0]['notice setting'] ?? '1' ) ];
	}

	/**
	 * The settings that are stored for the whole network.
	 *
	 * @return array<string, mixed>
	 */
	protected function get_network_settings() {
		return [ 'duplicate_post_show_notice' => ( $this->getProvidedData()[0]['notice setting'] ?? '1' ) ];
	}

	/**
	 * Tests on which screens, and for which users, the welcome notice is shown.
	 *
	 * @dataProvider provide_requests_for_the_welcome_notice
	 *
	 * @param array<string, mixed> $request  The request: who makes it and what is stored.
	 * @param string               $screen   The screen.
	 * @param bool                 $is_shown Whether the welcome notice is shown.
	 *
	 * @return void
	 */
	public function test_welcome_notice_is_shown_to_the_right_user_on_the_right_screen( array $request, $screen, $is_shown ) {
		$notices = $this->get_admin_notices( $screen );

		if ( \is_multisite() ) {
			$notices .= $this->get_admin_notices( $screen . '-network' );
		}

		$this->assertSame( $is_shown, ( \strpos( $notices, 'id="duplicate-post-notice"' ) !== false ) );
	}

	/**
	 * Provides users, stored settings and screens, and whether the welcome notice is shown.
	 *
	 * On a site that is part of a network, only the cases without a notice are provided.
	 * Where the notice appears on a network is not checked.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string, 2: bool}>
	 */
	public static function provide_requests_for_the_welcome_notice() {
		$cases = [
			'an administrator on the Dashboard'           => [ [], 'dashboard', true ],
			'an administrator on the Plugins screen'      => [ [], 'plugins', true ],
			'an administrator on the list of posts'       => [ [], 'edit-post', false ],
			'an administrator on the settings page of the plugin' => [ [], 'settings_page_duplicatepost', false ],
			'after the notice was closed'                 => [ [ 'notice setting' => '0' ], 'plugins', false ],
			'an editor: the role may not change settings' => [ [ 'role of the user' => 'editor' ], 'dashboard', false ],
			'an editor whose role was given the right to change settings' => [
				[
					'role of the user' => 'editor',
					'rights'           => [
						'editor' => [ 'manage_options' => true ],
					],
				],
				'dashboard',
				true,
			],
		];

		if ( ! \is_multisite() ) {
			return $cases;
		}

		foreach ( $cases as $name => $case ) {
			if ( $case[2] ) {
				unset( $cases[ $name ] );
			}
		}

		return $cases;
	}

	/**
	 * Tests that the notice stays away after the user closed it, and not after a request without the check of the page.
	 *
	 * @dataProvider provide_requests_that_close_the_notice
	 *
	 * @param array<string, mixed> $request         The request: who makes it and what is stored.
	 * @param bool                 $has_valid_check Whether the request carries the check that the page of the notice carries.
	 * @param string               $setting_after   The stored setting afterwards.
	 *
	 * @return void
	 */
	public function test_closed_welcome_notice_stays_away( array $request, $has_valid_check, $setting_after ) {
		$this->close_welcome_notice( ( $has_valid_check ) ? \wp_create_nonce( 'duplicate_post_dismiss_notice' ) : 'not-valid' );

		Site_State::forget_cached_values();

		$this->assertSame( $setting_after, (string) \get_site_option( 'duplicate_post_show_notice' ) );
	}

	/**
	 * Provides requests that close the notice, and the stored setting afterwards.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: bool, 2: string}>
	 */
	public static function provide_requests_that_close_the_notice() {
		return [
			'an administrator closes the notice'           => [ [], true, '0' ],
			'a request without the check of the page'      => [ [], false, '1' ],
			'an editor: the role may not change settings'  => [ [ 'role of the user' => 'editor' ], true, '1' ],
		];
	}

	/**
	 * Tests that the row of the plugin on the Plugins screen gets a link to the settings before the links
	 * that are already there, and a link to the documentation after the details that are already there.
	 *
	 * @return void
	 */
	public function test_row_of_the_plugin_links_to_the_settings_and_the_documentation() {
		$existing = $this->get_links_that_are_already_there();
		$links    = $this->get_plugins_screen_links( $existing );

		$this->assertSame( [ 'settings', 'deactivate' ], \array_keys( $links['actions'] ) );
		$this->assertSame( $existing['actions']['deactivate'], $links['actions']['deactivate'] );
		$this->assertSame( [ \admin_url( 'options-general.php?page=duplicatepost' ) ], $this->get_addresses( [ $links['actions']['settings'] ] ) );

		$this->assertCount( 3, $links['details'] );
		$this->assertSame( $existing['details'], \array_slice( $links['details'], 0, 2 ) );
		$this->assertSame( [ 'https://yoa.st/4jr' ], $this->get_addresses( \array_slice( $links['details'], 2 ) ) );
	}

	/**
	 * Tests that the rows of other plugins stay as they are.
	 *
	 * @return void
	 */
	public function test_rows_of_other_plugins_get_no_links() {
		$existing = $this->get_links_that_are_already_there();

		$this->assertSame( $existing, $this->get_plugins_screen_links( $existing, 'another-plugin/another-plugin.php' ) );
	}

	/**
	 * The links that WordPress puts in the row of a plugin before it asks the plugins for theirs.
	 *
	 * @return array{actions: array<string, string>, details: array<int, string>}
	 */
	private function get_links_that_are_already_there() {
		return [
			'actions' => [
				'deactivate' => '<a href="plugins.php?action=deactivate">Deactivate</a>',
			],
			'details' => [
				'Version 1.2.3',
				'<a href="https://example.org/">Visit plugin site</a>',
			],
		];
	}

	/**
	 * Reads the addresses that a list of HTML links points to.
	 *
	 * @param array<int|string, string> $links The links.
	 *
	 * @return array<int, string>
	 */
	private function get_addresses( array $links ) {
		$addresses = [];
		foreach ( $links as $link ) {
			$this->assertSame( 1, \preg_match( '/^<a href="([^"]+)"/', $link, $matches ), 'This is not a link: ' . $link );

			$addresses[] = \html_entity_decode( $matches[1], \ENT_QUOTES );
		}

		return $addresses;
	}
}
