<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit\Admin;

use Brain\Monkey;
use Mockery;
use WP_Role;
use WP_User;
use Yoast\WP\Duplicate_Post\Admin\Plugin_Upgrade;
use Yoast\WP\Duplicate_Post\Plugin_Options;
use Yoast\WP\Duplicate_Post\Tests\Unit\TestCase;

/**
 * Test the Plugin_Upgrade class.
 */
final class Plugin_Upgrade_Test extends TestCase {

	/**
	 * The options that are in the database.
	 *
	 * @var array<string, mixed>
	 */
	protected $options = [];

	/**
	 * The names of the site options that were deleted.
	 *
	 * @var array<string>
	 */
	protected $deleted_site_options = [];

	/**
	 * The instance.
	 *
	 * @var Plugin_Upgrade
	 */
	protected $instance;

	/**
	 * The roles of the site, as WordPress stores them.
	 *
	 * @var array<string, array<string, string|array<string, bool>>>
	 */
	protected $roles;

	/**
	 * Sets the instance, and replaces the option functions of WordPress with functions that work on an array.
	 * As on a single site, a site option is an option.
	 *
	 * @return void
	 */
	protected function set_up() {
		parent::set_up();

		$this->options              = [];
		$this->deleted_site_options = [];
		$this->roles                = [];

		Monkey\Functions\when( 'wp_roles' )->alias(
			function () {
				return (object) [ 'roles' => $this->roles ];
			},
		);

		Monkey\Functions\when( 'get_post_type_object' )->alias(
			static function ( $post_type ) {
				$capabilities = [
					'post' => 'edit_others_posts',
					'page' => 'edit_others_pages',
					'book' => 'edit_others_books',
				];

				return isset( $capabilities[ $post_type ] ) ? (object) [ 'cap' => (object) [ 'edit_others_posts' => $capabilities[ $post_type ] ] ] : null;
			},
		);

		Monkey\Functions\when( 'get_option' )->alias(
			function ( $name, $default_value = false ) {
				return ( $this->options[ $name ] ?? $default_value );
			},
		);
		Monkey\Functions\when( 'add_option' )->alias(
			function ( $name, $value ) {
				if ( \array_key_exists( $name, $this->options ) ) {
					return false;
				}
				$this->options[ $name ] = $value;

				return true;
			},
		);
		Monkey\Functions\when( 'update_option' )->alias(
			function ( $name, $value ) {
				$this->options[ $name ] = $value;

				return true;
			},
		);
		Monkey\Functions\when( 'delete_option' )->alias(
			function ( $name ) {
				unset( $this->options[ $name ] );

				return true;
			},
		);
		Monkey\Functions\when( 'delete_site_option' )->alias(
			function ( $name ) {
				$this->deleted_site_options[] = $name;
				unset( $this->options[ $name ] );

				return true;
			},
		);

		$this->instance = new Plugin_Upgrade( new Plugin_Options() );
	}

	/**
	 * Tests that nothing is changed when the version in the database is the version of the code.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Plugin_Upgrade::upgrade
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Plugin_Upgrade::get_installed_version
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Plugin_Upgrade::get_current_version
	 *
	 * @return void
	 */
	public function test_upgrade_when_the_plugin_is_up_to_date() {
		$this->options['duplicate_post_version'] = \DUPLICATE_POST_CURRENT_VERSION;

		Monkey\Functions\expect( 'get_role' )
			->never();
		Monkey\Functions\expect( 'wp_get_current_user' )
			->never();

		$this->instance->upgrade();

		$this->assertSame( [ 'duplicate_post_version' => \DUPLICATE_POST_CURRENT_VERSION ], $this->options );
		$this->assertSame( [], $this->deleted_site_options );
	}

	/**
	 * Tests that a new install gives the default roles the right to copy, builds the rights of the
	 * current user again after that, and stores the default settings.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Plugin_Upgrade::upgrade
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Plugin_Upgrade::get_installed_version
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Plugin_Upgrade::get_current_version
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Plugin_Upgrade::migrate_show_links_in_options
	 *
	 * @return void
	 */
	public function test_upgrade_on_a_new_install() {
		$roles_that_can_copy = [];

		$editor = Mockery::mock( WP_Role::class );
		$editor
			->expects( 'add_cap' )
			->with( 'copy_posts' )
			->andReturnUsing(
				static function () use ( &$roles_that_can_copy ) {
					$roles_that_can_copy[] = 'editor';
				},
			);

		$administrator = Mockery::mock( WP_Role::class );
		$administrator
			->expects( 'add_cap' )
			->with( 'copy_posts' )
			->andReturnUsing(
				static function () use ( &$roles_that_can_copy ) {
					$roles_that_can_copy[] = 'administrator';
				},
			);

		$roles_when_the_rights_are_built = null;

		$user = Mockery::mock( WP_User::class );
		$user
			->expects( 'get_role_caps' )
			->andReturnUsing(
				static function () use ( &$roles_that_can_copy, &$roles_when_the_rights_are_built ) {
					$roles_when_the_rights_are_built = $roles_that_can_copy;

					return [];
				},
			);

		Monkey\Functions\expect( 'wp_get_current_user' )
			->once()
			->andReturn( $user );

		Monkey\Functions\expect( 'get_role' )
			->once()
			->with( 'editor' )
			->andReturn( $editor );
		Monkey\Functions\expect( 'get_role' )
			->once()
			->with( 'administrator' )
			->andReturn( $administrator );
		Monkey\Functions\expect( 'get_role' )
			->once()
			->with( 'wpseo_manager' )
			->andReturn( null );
		Monkey\Functions\expect( 'get_role' )
			->once()
			->with( 'wpseo_editor' )
			->andReturn( null );

		$this->instance->upgrade();

		$expected                               = $this->get_default_settings();
		$expected['duplicate_post_show_notice'] = 1;
		$expected['duplicate_post_version']     = \DUPLICATE_POST_CURRENT_VERSION;

		$this->assert_same_options( $expected );
		$this->assertSame( [ 'duplicate_post_version' ], $this->deleted_site_options );
		$this->assertSame( [ 'editor', 'administrator' ], $roles_when_the_rights_are_built, 'The rights of the current user were built before the roles got the right to copy.' );
	}

	/**
	 * Tests that an update adds every setting that is missing with its default, also when the site is on version 4.0 or later.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Plugin_Upgrade::upgrade
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Plugin_Upgrade::get_installed_version
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Plugin_Upgrade::get_current_version
	 *
	 * @return void
	 */
	public function test_upgrade_adds_the_settings_that_are_missing() {
		$this->options = [ 'duplicate_post_version' => '4.0.0' ];

		$this->instance->upgrade();

		$expected                               = $this->get_default_settings();
		$expected['duplicate_post_show_notice'] = 0;
		$expected['duplicate_post_version']     = \DUPLICATE_POST_CURRENT_VERSION;

		$this->assert_same_options( $expected );
	}

	/**
	 * Tests that a new install gives the right to copy to the two roles of Yoast SEO when they exist.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Plugin_Upgrade::upgrade
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Plugin_Upgrade::get_installed_version
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Plugin_Upgrade::get_current_version
	 *
	 * @return void
	 */
	public function test_upgrade_on_a_new_install_with_the_roles_of_yoast_seo() {
		foreach ( [ 'editor', 'administrator', 'wpseo_manager', 'wpseo_editor' ] as $name ) {
			$role = Mockery::mock( WP_Role::class );
			$role
				->expects( 'add_cap' )
				->with( 'copy_posts' );

			Monkey\Functions\expect( 'get_role' )
				->once()
				->with( $name )
				->andReturn( $role );
		}

		$user = Mockery::mock( WP_User::class );
		$user->expects( 'get_role_caps' );

		Monkey\Functions\expect( 'wp_get_current_user' )
			->once()
			->andReturn( $user );

		$this->instance->upgrade();

		$this->assertSame( 1, $this->options['duplicate_post_show_notice'] );
	}

	/**
	 * Tests that an update keeps the settings of the site, hides the welcome notice and stores the new version.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Plugin_Upgrade::upgrade
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Plugin_Upgrade::get_installed_version
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Plugin_Upgrade::get_current_version
	 *
	 * @return void
	 */
	public function test_upgrade_on_an_update() {
		$settings_of_the_site = [
			'duplicate_post_copytitle'                    => '0',
			'duplicate_post_copydate'                     => '1',
			'duplicate_post_copystatus'                   => '1',
			'duplicate_post_copyslug'                     => '1',
			'duplicate_post_copyexcerpt'                  => '0',
			'duplicate_post_copycontent'                  => '0',
			'duplicate_post_copythumbnail'                => '0',
			'duplicate_post_copytemplate'                 => '0',
			'duplicate_post_copyformat'                   => '0',
			'duplicate_post_copyauthor'                   => '1',
			'duplicate_post_copypassword'                 => '1',
			'duplicate_post_copyattachments'              => '1',
			'duplicate_post_copychildren'                 => '1',
			'duplicate_post_copycomments'                 => '1',
			'duplicate_post_copymenuorder'                => '0',
			'duplicate_post_title_prefix'                 => 'Copy of',
			'duplicate_post_title_suffix'                 => '(copy)',
			'duplicate_post_increase_menu_order_by'       => '3',
			'duplicate_post_taxonomies_blacklist'         => [ 'category' ],
			'duplicate_post_types_enabled'                => [ 'post' ],
			'duplicate_post_show_original_column'         => '1',
			'duplicate_post_show_original_in_post_states' => '1',
			'duplicate_post_show_original_meta_box'       => '1',
			'duplicate_post_show_link'                    => [ 'clone' => '1' ],
			'duplicate_post_show_link_in'                 => [ 'row' => '1' ],
		];

		$this->options                                 = $settings_of_the_site;
		$this->options['duplicate_post_version']       = '4.0.0';
		$this->options['duplicate_post_show_notice']   = 1;
		$this->options['duplicate_post_blacklist']     = 'a_custom_field, another_custom_field';
		$this->options['duplicate_post_show_adminbar'] = '1';

		Monkey\Functions\expect( 'get_role' )
			->never();
		Monkey\Functions\expect( 'wp_get_current_user' )
			->never();

		$this->instance->upgrade();

		foreach ( $settings_of_the_site as $name => $value ) {
			$this->assertSame( $value, $this->options[ $name ], 'The setting ' . $name . ' was changed.' );
		}
		$this->assertSame( 0, $this->options['duplicate_post_show_notice'] );
		$this->assertSame( 'a_custom_field,another_custom_field', $this->options['duplicate_post_blacklist'] );
		$this->assertSame( '1', $this->options['duplicate_post_show_adminbar'] );
		$this->assertSame( \DUPLICATE_POST_CURRENT_VERSION, $this->options['duplicate_post_version'] );
		$this->assertSame( [ 'duplicate_post_version' ], $this->deleted_site_options );
	}

	/**
	 * Tests that an update asks for the notice about who can copy a post, only when the update brings
	 * that change to a site where a role is allowed to copy and not allowed to edit the posts of other users.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Plugin_Upgrade::upgrade
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Plugin_Upgrade::get_installed_version
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Plugin_Upgrade::get_current_version
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Plugin_Upgrade::has_role_that_copies_without_editing
	 *
	 * @dataProvider provide_updates_for_the_permissions_notice
	 *
	 * @param string|null               $installed_version  The version in the database. Null on a new install.
	 * @param array<string, bool>|array $author_rights      The capabilities of the role Author.
	 * @param bool                      $expected           Whether the update asks for the notice.
	 * @param array<int, string>|null   $enabled_post_types The post types that the plugin works on. Null for the setting at install.
	 *
	 * @return void
	 */
	public function test_upgrade_asks_for_the_permissions_notice( $installed_version, $author_rights, $expected, $enabled_post_types = null ) {
		if ( $installed_version !== null ) {
			$this->options['duplicate_post_version'] = $installed_version;
		}
		if ( $enabled_post_types !== null ) {
			$this->options['duplicate_post_types_enabled'] = $enabled_post_types;
		}

		$this->roles = [
			'editor' => [
				'name'         => 'Editor',
				'capabilities' => [
					'copy_posts'        => true,
					'edit_others_posts' => true,
					'edit_others_pages' => true,
					'edit_others_books' => true,
				],
			],
			'author' => [
				'name'         => 'Author',
				'capabilities' => $author_rights,
			],
		];

		Monkey\Functions\when( 'get_role' )->justReturn( null );
		Monkey\Functions\when( 'wp_get_current_user' )->justReturn( Mockery::mock( WP_User::class, [ 'get_role_caps' => [] ] ) );

		$this->instance->upgrade();

		$this->assertSame( $expected, isset( $this->options['duplicate_post_show_permissions_notice'] ) );
		if ( $expected ) {
			$this->assertSame( 1, $this->options['duplicate_post_show_permissions_notice'] );
		}
	}

	/**
	 * Provides updates and the rights of the role Author.
	 *
	 * @return array<string, array<mixed>> The installed version, the capabilities of the role Author, the expectation.
	 */
	public static function provide_updates_for_the_permissions_notice() {
		return [
			'an Author is allowed to copy'              => [ '4.7', [ 'copy_posts' => true ], true ],
			'an Author was denied editing of others'    => [
				'4.7',
				[
					'copy_posts'        => true,
					'edit_others_posts' => false,
					'edit_others_pages' => true,
				],
				true,
			],
			'an Author is not allowed to copy'          => [ '4.7', [ 'edit_posts' => true ], false ],
			'an Author is allowed to edit all posts and pages' => [
				'4.7',
				[
					'copy_posts'        => true,
					'edit_others_posts' => true,
					'edit_others_pages' => true,
				],
				false,
			],
			'an Author is allowed to edit all posts and not all pages' => [
				'4.7',
				[
					'copy_posts'        => true,
					'edit_others_posts' => true,
				],
				true,
			],
			'an Author is not allowed to edit all pages, and the plugin does not work on pages' => [
				'4.7',
				[
					'copy_posts'        => true,
					'edit_others_posts' => true,
				],
				false,
				[ 'post' ],
			],
			'an Author is not allowed to edit all posts of a custom type' => [
				'4.7',
				[
					'copy_posts'        => true,
					'edit_others_posts' => true,
					'edit_others_pages' => true,
				],
				true,
				[ 'post', 'book' ],
			],
			'a post type that does not exist comes before one that the Author is not allowed to edit' => [
				'4.7',
				[ 'copy_posts' => true ],
				true,
				[ 'gone', 'post' ],
			],
			'the plugin works on a post type that does not exist' => [
				'4.7',
				[
					'copy_posts'        => true,
					'edit_others_posts' => true,
				],
				false,
				[ 'post', 'gone' ],
			],
			'the site had the change before the update' => [ '4.8', [ 'copy_posts' => true ], false ],
			'a new install'                             => [ null, [ 'copy_posts' => true ], false ],
		];
	}

	/**
	 * Tests that the post format moves from the list of taxonomies to leave out to its own setting,
	 * and that the routine goes on to the end after that.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Plugin_Upgrade::upgrade
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Plugin_Upgrade::get_installed_version
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Plugin_Upgrade::get_current_version
	 *
	 * @return void
	 */
	public function test_upgrade_moves_the_post_format_to_its_setting() {
		$this->options = [
			'duplicate_post_version'              => '4.0.0',
			'duplicate_post_taxonomies_blacklist' => [ 'post_format', 'category' ],
		];

		$this->instance->upgrade();

		$this->assertSame( 0, $this->options['duplicate_post_copyformat'] );
		$this->assertSame( [ 1 => 'category' ], $this->options['duplicate_post_taxonomies_blacklist'] );
		$this->assertSame( \DUPLICATE_POST_CURRENT_VERSION, $this->options['duplicate_post_version'] );
	}

	/**
	 * Tests that the template and the featured image move from the list of custom fields to leave out to their own settings.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Plugin_Upgrade::upgrade
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Plugin_Upgrade::get_installed_version
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Plugin_Upgrade::get_current_version
	 *
	 * @dataProvider provide_lists_of_custom_fields
	 *
	 * @param string     $stored_list   The list of custom fields before the update.
	 * @param int|string $copy_template The expected setting for the template.
	 * @param int|string $copy_image    The expected setting for the featured image.
	 *
	 * @return void
	 */
	public function test_upgrade_moves_custom_fields_to_their_settings( $stored_list, $copy_template, $copy_image ) {
		$this->options = [
			'duplicate_post_version'   => '4.0.0',
			'duplicate_post_blacklist' => $stored_list,
		];

		$this->instance->upgrade();

		$this->assertSame( $copy_template, $this->options['duplicate_post_copytemplate'] );
		$this->assertSame( $copy_image, $this->options['duplicate_post_copythumbnail'] );
		$this->assertSame( 'a_custom_field', $this->options['duplicate_post_blacklist'] );
	}

	/**
	 * Provides lists of custom fields to leave out, as stored before the update.
	 *
	 * @return array<string, array<string|int>> The list, with the expected settings for the template and the featured image.
	 */
	public static function provide_lists_of_custom_fields() {
		return [
			'Only the template'       => [ '_wp_page_template, a_custom_field', 0, '1' ],
			'Only the featured image' => [ 'a_custom_field, _thumbnail_id', '1', 0 ],
			'Both'                    => [ '_wp_page_template, a_custom_field, _thumbnail_id', 0, 0 ],
		];
	}

	/**
	 * Tests that a taxonomy list that is stored as text is read as a list with one entry.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Plugin_Upgrade::upgrade
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Plugin_Upgrade::get_installed_version
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Plugin_Upgrade::get_current_version
	 *
	 * @return void
	 */
	public function test_upgrade_with_a_taxonomy_list_stored_as_text() {
		$this->options = [
			'duplicate_post_version'              => '4.0.0',
			'duplicate_post_taxonomies_blacklist' => 'post_format',
		];

		$this->instance->upgrade();

		$this->assertSame( 0, $this->options['duplicate_post_copyformat'] );
		$this->assertSame( [], $this->options['duplicate_post_taxonomies_blacklist'] );
	}

	/**
	 * Tests that an update from a version before 4.0 moves the four old settings for the places of the links into one setting.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Plugin_Upgrade::upgrade
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Plugin_Upgrade::get_installed_version
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Plugin_Upgrade::get_current_version
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Plugin_Upgrade::migrate_show_links_in_options
	 *
	 * @return void
	 */
	public function test_upgrade_from_a_version_before_4_0() {
		$this->options = [
			'duplicate_post_version'        => '3.2.6',
			'duplicate_post_show_row'       => '1',
			'duplicate_post_show_adminbar'  => '0',
			'duplicate_post_show_submitbox' => '0',
		];

		$this->instance->upgrade();

		$this->assertSame(
			[
				'row'         => '1',
				'adminbar'    => '0',
				'submitbox'   => '0',
				'bulkactions' => '1',
			],
			$this->options['duplicate_post_show_link_in'],
		);
		$this->assertArrayNotHasKey( 'duplicate_post_show_row', $this->options );
		$this->assertArrayNotHasKey( 'duplicate_post_show_adminbar', $this->options );
		$this->assertArrayNotHasKey( 'duplicate_post_show_submitbox', $this->options );
	}

	/**
	 * Tests that the four old settings are replaced by one setting, with the given default for a setting that is missing.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Plugin_Upgrade::migrate_show_links_in_options
	 *
	 * @return void
	 */
	public function test_migrate_show_links_in_options() {
		$this->options = [
			'duplicate_post_show_row'         => '1',
			'duplicate_post_show_submitbox'   => '1',
			'duplicate_post_show_bulkactions' => '0',
		];

		$this->instance->migrate_show_links_in_options(
			[
				'row'         => '0',
				'adminbar'    => '0',
				'submitbox'   => '0',
				'bulkactions' => '1',
			],
		);

		$this->assertSame(
			[
				'duplicate_post_show_link_in' => [
					'row'         => '1',
					'adminbar'    => '0',
					'submitbox'   => '1',
					'bulkactions' => '0',
				],
			],
			$this->options,
		);
	}

	/**
	 * Returns the settings that the routine adds, each with its default.
	 *
	 * @return array<string, string|array<string|int, string>> The default settings.
	 */
	private function get_default_settings() {
		return [
			'duplicate_post_copytitle'                    => '1',
			'duplicate_post_copydate'                     => '0',
			'duplicate_post_copystatus'                   => '0',
			'duplicate_post_copyslug'                     => '0',
			'duplicate_post_copyexcerpt'                  => '1',
			'duplicate_post_copycontent'                  => '1',
			'duplicate_post_copythumbnail'                => '1',
			'duplicate_post_copytemplate'                 => '1',
			'duplicate_post_copyformat'                   => '1',
			'duplicate_post_copyauthor'                   => '0',
			'duplicate_post_copypassword'                 => '0',
			'duplicate_post_copyattachments'              => '0',
			'duplicate_post_copychildren'                 => '0',
			'duplicate_post_copycomments'                 => '0',
			'duplicate_post_copymenuorder'                => '1',
			'duplicate_post_title_prefix'                 => '',
			'duplicate_post_title_suffix'                 => '',
			'duplicate_post_increase_menu_order_by'       => '',
			'duplicate_post_taxonomies_blacklist'         => [],
			'duplicate_post_blacklist'                    => '',
			'duplicate_post_types_enabled'                => [ 'post', 'page' ],
			'duplicate_post_show_original_column'         => '0',
			'duplicate_post_show_original_in_post_states' => '0',
			'duplicate_post_show_original_meta_box'       => '0',
			'duplicate_post_preserve_date_on_scheduled_republish' => '0',
			'duplicate_post_show_link'                    => [
				'new_draft'         => '1',
				'clone'             => '1',
				'rewrite_republish' => '1',
			],
			'duplicate_post_show_link_in'                 => [
				'row'         => '1',
				'adminbar'    => '1',
				'submitbox'   => '1',
				'bulkactions' => '1',
			],
		];
	}

	/**
	 * Asserts that the options in the database are the expected ones, in any order.
	 *
	 * @param array<string, mixed> $expected The expected options.
	 *
	 * @return void
	 */
	private function assert_same_options( $expected ) {
		$actual = $this->options;

		\ksort( $expected );
		\ksort( $actual );

		$this->assertSame( $expected, $actual );
	}
}
