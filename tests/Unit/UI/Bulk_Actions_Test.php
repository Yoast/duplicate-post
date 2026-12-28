<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit\UI;

use Brain\Monkey;
use Mockery;
use Yoast\WP\Duplicate_Post\Copy_Permissions;
use Yoast\WP\Duplicate_Post\Plugin_Options;
use Yoast\WP\Duplicate_Post\Post_Types;
use Yoast\WP\Duplicate_Post\Tests\Unit\TestCase;
use Yoast\WP\Duplicate_Post\UI\Bulk_Actions;

/**
 * Test the Bulk_Actions class.
 */
final class Bulk_Actions_Test extends TestCase {

	/**
	 * The post types that the plugin works on.
	 *
	 * @var Post_Types|Mockery\MockInterface
	 */
	protected $post_types;

	/**
	 * What the user may copy.
	 *
	 * @var Copy_Permissions|Mockery\MockInterface
	 */
	protected $copy_permissions;

	/**
	 * The instance.
	 *
	 * @var Bulk_Actions
	 */
	protected $instance;

	/**
	 * The options of the plugin.
	 *
	 * @var Plugin_Options|Mockery\MockInterface
	 */
	protected $plugin_options;

	/**
	 * Sets the instance.
	 *
	 * @return void
	 */
	protected function set_up() {
		parent::set_up();

		$this->plugin_options = Mockery::mock( Plugin_Options::class );

		$this->post_types       = Mockery::mock( Post_Types::class );
		$this->copy_permissions = Mockery::mock( Copy_Permissions::class );
		$this->instance         = Mockery::mock( Bulk_Actions::class, [ $this->post_types, $this->copy_permissions, $this->plugin_options ] )->makePartial();
	}

	/**
	 * Tests if the needed attributes are set correctly.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Bulk_Actions::__construct
	 *
	 * @return void
	 */
	public function test_constructor() {
		$this->assertInstanceOf(
			Post_Types::class,
			$this->getPropertyValue( $this->instance, 'post_types' ),
		);

		$this->assertInstanceOf(
			Copy_Permissions::class,
			$this->getPropertyValue( $this->instance, 'copy_permissions' ),
		);
	}

	/**
	 * Tests the registration of the hooks.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Bulk_Actions::register_hooks
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	public function test_register_hooks() {
		$this->plugin_options->expects( 'get_key' )
			->with( 'duplicate_post_show_link_in', 'bulkactions' )
			->once()
			->andReturn( '1' );

		$this->instance->register_hooks();

		$this->assertNotFalse( \has_action( 'admin_init', [ $this->instance, 'add_bulk_filters' ] ), 'Does not have expected admin_init action' );
	}

	/**
	 * Tests the add_bulk_filters function when a filter is added.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Bulk_Actions::add_bulk_filters
	 *
	 * @return void
	 */
	public function test_add_bulk_filters_successful() {
		$duplicate_post_types_enabled = [ 'post', 'page' ];

		$this->copy_permissions->expects( 'can_user_copy' )
			->andReturnTrue();

		$this->post_types->expects( 'get_enabled' )
			->andReturn( $duplicate_post_types_enabled );

		$this->instance->add_bulk_filters();
		$this->assertNotFalse( \has_filter( 'bulk_actions-edit-post', [ $this->instance, 'register_bulk_action' ] ), 'Does not have expected bulk_actions-edit-post filter' );
		$this->assertNotFalse( \has_filter( 'bulk_actions-edit-page', [ $this->instance, 'register_bulk_action' ] ), 'Does not have expected bulk_actions-edit-page filter' );
	}

	/**
	 * Tests the add_bulk_filters function when the user is not allowed to copy.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Bulk_Actions::add_bulk_filters
	 *
	 * @return void
	 */
	public function test_add_bulk_filters_unsuccessful_user_not_allowed() {
		$this->plugin_options->allows( 'get' )
			->with( 'duplicate_post_show_bulkactions' )
			->andReturn( '1' );

		$this->copy_permissions
			->expects( 'can_user_copy' )
			->andReturnFalse();

		$this->post_types
			->expects( 'get_enabled' )
			->never();

		$this->instance->add_bulk_filters();
		$this->assertFalse( \has_filter( 'bulk_actions-edit-post', [ $this->instance, 'register_bulk_action' ] ), 'Does not have expected bulk_actions-edit-post filter' );
		$this->assertFalse( \has_filter( 'bulk_actions-edit-page', [ $this->instance, 'register_bulk_action' ] ), 'Does not have expected bulk_actions-edit-page filter' );
	}

	/**
	 * Tests the add_bulk_filters function when no post types are enabled.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Bulk_Actions::add_bulk_filters
	 *
	 * @return void
	 */
	public function test_add_bulk_filters_unsuccessful_no_enabled_post_types() {
		$duplicate_post_types_enabled = [];

		$this->plugin_options->allows( 'get' )
			->with( 'duplicate_post_show_bulkactions' )
			->andReturn( '1' );

		$this->copy_permissions->expects( 'can_user_copy' )
			->andReturnTrue();

		$this->post_types->expects( 'get_enabled' )
			->andReturn( $duplicate_post_types_enabled );

		$this->instance->add_bulk_filters();
		$this->assertFalse( \has_filter( 'bulk_actions-edit-post', [ $this->instance, 'register_bulk_action' ] ), 'Does not have expected bulk_actions-edit-post filter' );
		$this->assertFalse( \has_filter( 'bulk_actions-edit-page', [ $this->instance, 'register_bulk_action' ] ), 'Does not have expected bulk_actions-edit-page filter' );
	}

	/**
	 * Tests that the bulk action "Clone" is offered only to a user who can create posts of the post type of the list.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Bulk_Actions::register_bulk_action
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @dataProvider provide_rights_to_create
	 *
	 * @param bool                  $can_create Whether the user can create posts of the post type of the list.
	 * @param array<string, string> $expected   The expected bulk actions.
	 *
	 * @return void
	 */
	public function test_register_bulk_action( $can_create, $expected ) {
		$this->stubTranslationFunctions();

		Monkey\Functions\when( '\current_filter' )->justReturn( 'bulk_actions-edit-book' );

		$this->copy_permissions->expects( 'can_user_create_posts' )
			->with( 'book' )
			->once()
			->andReturn( $can_create );

		$this->plugin_options->expects( 'get_key' )
			->with( 'duplicate_post_show_link', 'clone' )
			->once()
			->andReturn( '1' );

		$this->plugin_options->expects( 'get_key' )
			->with( 'duplicate_post_show_link', 'rewrite_republish' )
			->once()
			->andReturn( '1' );

		$array = [
			'edit'  => 'Edit',
			'trash' => 'Move to Trash',
		];

		$this->assertSame( $expected, $this->instance->register_bulk_action( $array ) );
	}

	/**
	 * Provides whether the user can create posts of the post type of the list, with the bulk actions of the list.
	 *
	 * @return array<string, array{0: bool, 1: array<string, string>}>
	 */
	public static function provide_rights_to_create() {
		return [
			'the user can create posts of the post type' => [
				true,
				[
					'edit'                      => 'Edit',
					'trash'                     => 'Move to Trash',
					'duplicate_post_bulk_clone' => 'Clone',
					'duplicate_post_bulk_rewrite_republish' => 'Rewrite & Republish',
				],
			],
			'the user cannot create posts of the post type' => [
				false,
				[
					'edit'  => 'Edit',
					'trash' => 'Move to Trash',
					'duplicate_post_bulk_rewrite_republish' => 'Rewrite & Republish',
				],
			],
		];
	}
}
