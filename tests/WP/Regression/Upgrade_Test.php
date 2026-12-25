<?php

namespace Yoast\WP\Duplicate_Post\Tests\WP\Regression;

/**
 * Describes what the first wp-admin page stores after the plugin was installed or updated.
 *
 * Every case is one wp-admin request to a site that was left behind by an older version.
 * The test compares everything the plugin has stored afterwards with the settings of an
 * installed site, so that an update that also changes something else is noticed.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 *
 * @coversNothing
 */
final class Upgrade_Test extends Separate_Request_TestCase {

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
	 * The rights that differ from those of an installed site.
	 *
	 * @return array<string, array<string, bool>>
	 */
	protected function get_changed_rights() {
		return ( $this->getProvidedData()[0]['rights'] ?? [] );
	}

	/**
	 * The settings that are stored for the whole network.
	 *
	 * @return array<string, mixed>
	 */
	protected function get_network_settings() {
		return ( $this->getProvidedData()[0]['network settings'] ?? [] );
	}

	/**
	 * Tests what the plugin has stored after the first wp-admin page.
	 *
	 * @dataProvider provide_sites_before_the_request
	 *
	 * @param array<string, mixed> $site_before    The site before the request.
	 * @param array<string, mixed> $settings_after The settings that differ from those of an installed site afterwards. Null for a setting that is not stored.
	 * @param array<int, string>   $roles_after    The roles that can copy posts afterwards.
	 *
	 * @return void
	 */
	public function test_first_wp_admin_page_brings_the_site_up_to_date( array $site_before, array $settings_after, array $roles_after ) {
		Site_State::forget_cached_values();

		$expected = \array_merge( Site_State::get_installed_settings(), $settings_after );
		foreach ( $expected as $name => $value ) {
			if ( $value === null ) {
				unset( $expected[ $name ] );
			}
		}
		\ksort( $expected, \SORT_STRING );

		$this->assertSame( $expected, Site_State::get_plugin_settings() );
		$this->assertSame( $roles_after, Site_State::get_roles_that_can_copy() );

		$this->assertSame(
			( \is_multisite() ) ? false : \DUPLICATE_POST_CURRENT_VERSION,
			\get_site_option( 'duplicate_post_version' ),
			'The version is still stored for the whole network.',
		);
	}

	/**
	 * Provides sites as an older version left them, and what is stored after the first wp-admin page.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: array<string, mixed>, 2: array<int, string>}>
	 */
	public static function provide_sites_before_the_request() {
		return [
			'a site that never had the plugin: the roles of Yoast SEO can copy too' => [
				[
					'is installed' => false,
					'rights'       => [
						'wpseo_manager' => [ 'read' => true ],
						'wpseo_editor'  => [ 'read' => true ],
						'shop_manager'  => [ 'read' => true ],
					],
				],
				[],
				[ 'administrator', 'editor', 'wpseo_editor', 'wpseo_manager' ],
			],
			'an update hides the welcome notice and stores the new version' => [
				[
					'settings' => [ 'duplicate_post_version' => '4.5' ],
				],
				[ 'duplicate_post_show_notice' => '0' ],
				[ 'administrator', 'editor' ],
			],
			'an update keeps the settings and the roles the site owner chose' => [
				[
					'settings' => [
						'duplicate_post_version'       => '4.5',
						'duplicate_post_copydate'      => '1',
						'duplicate_post_copytitle'     => '0',
						'duplicate_post_types_enabled' => [ 'page' ],
						'duplicate_post_title_prefix'  => 'Copy of',
						'duplicate_post_show_link'     => [
							'new_draft'         => '1',
							'clone'             => '0',
							'rewrite_republish' => '0',
						],
					],
					'rights'   => [
						'editor' => [ 'copy_posts' => false ],
						'author' => [ 'copy_posts' => true ],
					],
				],
				[
					'duplicate_post_show_notice'   => '0',
					'duplicate_post_show_permissions_notice' => '1',
					'duplicate_post_copydate'      => '1',
					'duplicate_post_copytitle'     => '0',
					'duplicate_post_types_enabled' => [ 'page' ],
					'duplicate_post_title_prefix'  => 'Copy of',
					'duplicate_post_show_link'     => [
						'new_draft'         => '1',
						'clone'             => '0',
						'rewrite_republish' => '0',
					],
				],
				[ 'administrator', 'author' ],
			],
			'an update adds the settings that the older version did not have yet' => [
				[
					'settings' => [
						'duplicate_post_version'       => '4.5',
						'duplicate_post_copymenuorder' => null,
						'duplicate_post_show_link'     => null,
						'duplicate_post_show_original_meta_box' => null,
					],
				],
				[ 'duplicate_post_show_notice' => '0' ],
				[ 'administrator', 'editor' ],
			],
			'an update from before 4.0 moves the four "Show links in" settings into the one that replaced them' => [
				[
					'settings' => [
						'duplicate_post_version'        => '3.2.6',
						'duplicate_post_show_link_in'   => null,
						'duplicate_post_show_row'       => '0',
						'duplicate_post_show_adminbar'  => '1',
						'duplicate_post_show_submitbox' => '0',
					],
				],
				[
					'duplicate_post_show_notice'  => '0',
					'duplicate_post_show_link_in' => [
						'row'         => '0',
						'adminbar'    => '1',
						'submitbox'   => '0',
						'bulkactions' => '1',
					],
				],
				[ 'administrator', 'editor' ],
			],
			'an update from after 4.0 keeps the "Show links in" setting' => [
				[
					'settings' => [
						'duplicate_post_version'      => '4.1',
						'duplicate_post_show_link_in' => [
							'row'         => '1',
							'adminbar'    => '0',
							'submitbox'   => '0',
							'bulkactions' => '1',
						],
					],
				],
				[
					'duplicate_post_show_notice'  => '0',
					'duplicate_post_show_link_in' => [
						'row'         => '1',
						'adminbar'    => '0',
						'submitbox'   => '0',
						'bulkactions' => '1',
					],
				],
				[ 'administrator', 'editor' ],
			],
			'an update turns the template and the featured image in "Do not copy these fields" into their own settings' => [
				[
					'settings' => [
						'duplicate_post_version'   => '4.5',
						'duplicate_post_blacklist' => 'colour, _wp_page_template,_thumbnail_id',
					],
				],
				[
					'duplicate_post_show_notice'   => '0',
					'duplicate_post_blacklist'     => 'colour',
					'duplicate_post_copytemplate'  => '0',
					'duplicate_post_copythumbnail' => '0',
				],
				[ 'administrator', 'editor' ],
			],
			'an update turns the post format in "Do not copy these taxonomies" into its own setting' => [
				[
					'settings' => [
						'duplicate_post_version' => '4.5',
						'duplicate_post_taxonomies_blacklist' => [ 'post_tag', 'post_format' ],
					],
				],
				[
					'duplicate_post_show_notice'          => '0',
					'duplicate_post_taxonomies_blacklist' => [ 'post_tag' ],
					'duplicate_post_copyformat'           => '0',
				],
				[ 'administrator', 'editor' ],
			],
			'the same when the taxonomies are stored as one name and not as a list' => [
				[
					'settings' => [
						'duplicate_post_version' => '4.5',
						'duplicate_post_taxonomies_blacklist' => 'post_format',
					],
				],
				[
					'duplicate_post_show_notice'          => '0',
					'duplicate_post_taxonomies_blacklist' => [],
					'duplicate_post_copyformat'           => '0',
				],
				[ 'administrator', 'editor' ],
			],
			'an update removes a version that was stored for the whole network' => [
				[
					'settings'         => [ 'duplicate_post_version' => '4.5' ],
					'network settings' => [ 'duplicate_post_version' => '3.1' ],
				],
				[ 'duplicate_post_show_notice' => '0' ],
				[ 'administrator', 'editor' ],
			],
			'a site that is up to date is left alone' => [
				[
					'settings' => [ 'duplicate_post_copymenuorder' => null ],
					'rights'   => [
						'editor' => [ 'copy_posts' => false ],
					],
				],
				[ 'duplicate_post_copymenuorder' => null ],
				[ 'administrator' ],
			],
		];
	}
}
