<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit\UI;

use Brain\Monkey;
use Mockery;
use WP_Admin_Bar;
use WP_Post;
use WP_Query;
use WP_Term;
use Yoast\WP\Duplicate_Post\Permissions_Helper;
use Yoast\WP\Duplicate_Post\Plugin_Options;
use Yoast\WP\Duplicate_Post\Rewrite_Copies;
use Yoast\WP\Duplicate_Post\Tests\Unit\TestCase;
use Yoast\WP\Duplicate_Post\UI\Admin_Bar;
use Yoast\WP\Duplicate_Post\UI\Asset_Manager;
use Yoast\WP\Duplicate_Post\UI\Edit_Screen;
use Yoast\WP\Duplicate_Post\UI\Link_Builder;

/**
 * Test the Admin_Bar class.
 */
final class Admin_Bar_Test extends TestCase {

	/**
	 * Holds the object to create the action link to duplicate.
	 *
	 * @var Link_Builder
	 */
	protected $link_builder;

	/**
	 * The relationship between a post and its Rewrite & Republish copy.
	 *
	 * @var Rewrite_Copies|Mockery\MockInterface
	 */
	protected $rewrite_copies;

	/**
	 * The edit screen of a post.
	 *
	 * @var Edit_Screen|Mockery\MockInterface
	 */
	protected $edit_screen;

	/**
	 * Holds the permissions helper.
	 *
	 * @var Permissions_Helper
	 */
	protected $permissions_helper;

	/**
	 * Holds the asset manager.
	 *
	 * @var Asset_Manager
	 */
	protected $asset_manager;

	/**
	 * The instance.
	 *
	 * @var Admin_Bar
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

		$this->link_builder       = Mockery::mock( Link_Builder::class );
		$this->rewrite_copies     = Mockery::mock( Rewrite_Copies::class );
		$this->edit_screen        = Mockery::mock( Edit_Screen::class );
		$this->permissions_helper = Mockery::mock( Permissions_Helper::class );
		$this->asset_manager      = Mockery::mock( Asset_Manager::class );

		$this->instance = Mockery::mock(
			Admin_Bar::class,
			[
				$this->link_builder,
				$this->rewrite_copies,
				$this->edit_screen,
				$this->permissions_helper,
				$this->asset_manager,
				$this->plugin_options,
			],
		)->makePartial();
	}

	/**
	 * Tests if the needed attributes are set correctly.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Admin_Bar::__construct
	 *
	 * @return void
	 */
	public function test_constructor() {
		$this->assertInstanceOf(
			Link_Builder::class,
			$this->getPropertyValue( $this->instance, 'link_builder' ),
		);

		$this->assertInstanceOf(
			Rewrite_Copies::class,
			$this->getPropertyValue( $this->instance, 'rewrite_copies' ),
		);

		$this->assertInstanceOf(
			Edit_Screen::class,
			$this->getPropertyValue( $this->instance, 'edit_screen' ),
		);

		$this->assertInstanceOf(
			Permissions_Helper::class,
			$this->getPropertyValue( $this->instance, 'permissions_helper' ),
		);

		$this->assertInstanceOf(
			Asset_Manager::class,
			$this->getPropertyValue( $this->instance, 'asset_manager' ),
		);
	}

	/**
	 * Tests the registration of the hooks.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Admin_Bar::register_hooks
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	public function test_register_hooks() {
		$this->plugin_options->expects( 'get_key' )
			->with( 'duplicate_post_show_link_in', 'adminbar' )
			->once()
			->andReturn( '1' );

		$this->instance->register_hooks();

		$this->assertNotFalse( \has_action( 'wp_before_admin_bar_render', [ $this->instance, 'admin_bar_render' ] ), 'Does not have expected wp_before_admin_bar_render action' );
		$this->assertNotFalse( \has_action( 'wp_enqueue_scripts', [ $this->instance, 'enqueue_styles' ] ), 'Does not have expected wp_enqueue_scripts action' );
		$this->assertNotFalse( \has_action( 'admin_enqueue_scripts', [ $this->instance, 'enqueue_styles' ] ), 'Does not have expected admin_enqueue_scripts action' );
	}

	/**
	 * Tests the admin_bar_render function when both links are displayed.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Admin_Bar::admin_bar_render
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	public function test_admin_bar_render_successful_both() {
		$this->stubTranslationFunctions();

		global $wp_admin_bar;
		$wp_admin_bar      = Mockery::mock( WP_Admin_Bar::class );
		$post              = Mockery::mock( WP_Post::class );
		$post->post_status = 'publish';

		Monkey\Functions\expect( '\is_admin_bar_showing' )
			->andReturn( true );

		$this->instance
			->expects( 'get_current_post' )
			->andReturn( $post );

		$this->link_builder
			->expects( 'build_new_draft_link' )
			->with( $post )
			->twice();

		$this->link_builder
			->expects( 'build_rewrite_and_republish_link' )
			->with( $post );

		$this->plugin_options->expects( 'get_key' )
			->with( 'duplicate_post_show_link', 'new_draft' )
			->once()
			->andReturn( '1' );

		$this->plugin_options->expects( 'get_key' )
			->with( 'duplicate_post_show_link', 'rewrite_republish' )
			->once()
			->andReturn( '1' );

		$this->rewrite_copies
			->expects( 'can_be_rewritten' )
			->with( $post )
			->andReturnTrue();

		$wp_admin_bar
			->expects( 'add_menu' )
			->times( 3 );

		$this->instance->admin_bar_render();

		// Clean up after the test.
		unset( $GLOBALS['wp_admin_bar'] );
	}

	/**
	 * Tests the admin_bar_render function when only the "Copy to a new draft" link is displayed.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Admin_Bar::admin_bar_render
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	public function test_admin_bar_render_successful_one() {
		$this->stubTranslationFunctions();

		global $wp_admin_bar;
		$wp_admin_bar      = Mockery::mock( WP_Admin_Bar::class );
		$post              = Mockery::mock( WP_Post::class );
		$post->post_status = 'pending';

		Monkey\Functions\expect( '\is_admin_bar_showing' )
			->andReturn( true );

		$this->instance
			->expects( 'get_current_post' )
			->andReturn( $post );

		$this->link_builder
			->expects( 'build_new_draft_link' )
			->with( $post );

		$this->link_builder
			->expects( 'build_rewrite_and_republish_link' )
			->with( $post )
			->never();

		$this->plugin_options->expects( 'get_key' )
			->with( 'duplicate_post_show_link', 'new_draft' )
			->once()
			->andReturn( '1' );

		$this->plugin_options->expects( 'get_key' )
			->with( 'duplicate_post_show_link', 'rewrite_republish' )
			->once()
			->andReturn( '0' );

		$wp_admin_bar
			->expects( 'add_menu' )
			->once();

		$this->instance->admin_bar_render();

		// Clean up after the test.
		unset( $GLOBALS['wp_admin_bar'] );
	}

	/**
	 * Tests the admin_bar_render function when the admin bar is not showing.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Admin_Bar::admin_bar_render
	 *
	 * @return void
	 */
	public function test_admin_bar_render_unsuccessful_no_admin_bar() {
		global $wp_admin_bar;
		$wp_admin_bar      = Mockery::mock( WP_Admin_Bar::class );
		$post              = Mockery::mock( WP_Post::class );
		$post->post_status = 'publish';

		Monkey\Functions\expect( '\is_admin_bar_showing' )
			->andReturn( false );

		$this->instance
			->expects( 'get_current_post' )
			->andReturn( $post )
			->never();

		$this->link_builder
			->expects( 'build_new_draft_link' )
			->with( $post )
			->never();

		$this->link_builder
			->expects( 'build_rewrite_and_republish_link' )
			->with( $post )
			->never();

		$wp_admin_bar
			->expects( 'add_menu' )
			->never();

		$this->instance->admin_bar_render();

		// Clean up after the test.
		unset( $GLOBALS['wp_admin_bar'] );
	}

	/**
	 * Tests the admin_bar_render function when no post is not showing.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Admin_Bar::admin_bar_render
	 *
	 * @return void
	 */
	public function test_admin_bar_render_unsuccessful_no_post() {
		global $wp_admin_bar;
		$wp_admin_bar      = Mockery::mock( WP_Admin_Bar::class );
		$post              = Mockery::mock( WP_Post::class );
		$post->post_status = 'publish';

		Monkey\Functions\expect( '\is_admin_bar_showing' )
			->andReturn( true );

		$this->instance
			->expects( 'get_current_post' )
			->andReturn( false );

		$this->link_builder
			->expects( 'build_new_draft_link' )
			->with( $post )
			->never();

		$this->link_builder
			->expects( 'build_rewrite_and_republish_link' )
			->with( $post )
			->never();

		$wp_admin_bar
			->expects( 'add_menu' )
			->never();

		$this->instance->admin_bar_render();

		// Clean up after the test.
		unset( $GLOBALS['wp_admin_bar'] );
	}

	/**
	 * Tests the enqueue_styles function when the style is enqueued.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Admin_Bar::enqueue_styles
	 *
	 * @return void
	 */
	public function test_enqueue_styles_successful() {
		$post              = Mockery::mock( WP_Post::class );
		$post->post_status = 'publish';

		Monkey\Functions\expect( '\is_admin_bar_showing' )
			->andReturn( true );

		$this->instance->expects( 'get_current_post' )
			->andReturn( $post );

		$this->asset_manager->expects( 'enqueue_styles' );

		$this->instance->enqueue_styles();
	}

	/**
	 * Tests the enqueue_styles function when the admin bar is not showing.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Admin_Bar::enqueue_styles
	 *
	 * @return void
	 */
	public function test_enqueue_styles_unsuccessful_no_admin_bar() {
		$post              = Mockery::mock( WP_Post::class );
		$post->post_status = 'publish';

		Monkey\Functions\expect( '\is_admin_bar_showing' )
			->andReturn( false );

		$this->instance->expects( 'get_current_post' )
			->andReturn( $post )
			->never();

		$this->asset_manager->expects( 'enqueue_styles' )
			->never();

		$this->instance->enqueue_styles();
	}

	/**
	 * Tests the enqueue_styles function when no post is not showing.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Admin_Bar::enqueue_styles
	 *
	 * @return void
	 */
	public function test_enqueue_styles_unsuccessful_no_post() {
		$post              = Mockery::mock( WP_Post::class );
		$post->post_status = 'publish';

		Monkey\Functions\expect( '\is_admin_bar_showing' )
			->andReturn( true );

		$this->instance->expects( 'get_current_post' )
			->andReturn( false );

		$this->asset_manager->expects( 'enqueue_styles' )
			->never();

		$this->instance->enqueue_styles();
	}

	/**
	 * Tests the get_current_post function when a post is returned in the backend.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Admin_Bar::get_current_post
	 *
	 * @return void
	 */
	public function test_get_current_post_successful_backend() {
		global $wp_the_query;
		$wp_the_query    = Mockery::mock( WP_Query::class );
		$post            = Mockery::mock( WP_Post::class );
		$post->post_type = 'post';

		Monkey\Functions\expect( '\is_admin' )
			->andReturn( true );

		Monkey\Functions\expect( '\get_post' )
			->andReturn( $post );

		$wp_the_query->expects( 'get_queried_object' )
			->never();

		$this->permissions_helper
			->expects( 'should_links_be_displayed' )
			->with( $post )
			->andReturnTrue();

		$this->edit_screen
			->expects( 'is_edit_post' )
			->andReturnTrue();

		Monkey\Functions\expect( '\get_post_type_object' )
			->once()
			->with( 'post' )
			->andReturn(
				(object) [
					'public'            => true,
					'show_in_admin_bar' => true,
				],
			);

		$this->assertSame( $post, $this->instance->get_current_post() );

		// Clean up after the test.
		unset( $GLOBALS['wp_the_query'] );
	}

	/**
	 * Tests the get_current_post function when a post is returned in the frontend.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Admin_Bar::get_current_post
	 *
	 * @return void
	 */
	public function test_get_current_post_successful_frontend() {
		global $wp_the_query;
		$wp_the_query    = Mockery::mock( WP_Query::class );
		$post            = Mockery::mock( WP_Post::class );
		$post->post_type = 'post';

		Monkey\Functions\expect( '\is_admin' )
			->andReturn( false );

		Monkey\Functions\expect( '\get_post' )
			->never();

		$wp_the_query
			->expects( 'get_queried_object' )
			->andReturn( $post );

		$this->permissions_helper
			->expects( 'should_links_be_displayed' )
			->with( $post )
			->andReturnTrue();

		$this->edit_screen
			->expects( 'is_edit_post' )
			->andReturnTrue();

		Monkey\Functions\expect( '\get_post_type_object' )
			->once()
			->with( 'post' )
			->andReturn(
				(object) [
					'public'            => true,
					'show_in_admin_bar' => true,
				],
			);

		$this->assertSame( $post, $this->instance->get_current_post() );

		// Clean up after the test.
		unset( $GLOBALS['wp_the_query'] );
	}

	/**
	 * Tests the get_current_post function when no post is returned in the backend.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Admin_Bar::get_current_post
	 *
	 * @return void
	 */
	public function test_get_current_post_unsuccessful_backend() {
		global $wp_the_query;
		$wp_the_query = Mockery::mock( WP_Query::class );
		$post         = null;

		Monkey\Functions\expect( '\is_admin' )
			->andReturn( true );

		Monkey\Functions\expect( '\get_post' )
			->andReturn( $post );

		$wp_the_query
			->expects( 'get_queried_object' )
			->never();

		$this->permissions_helper
			->expects( 'should_links_be_displayed' )
			->with( $post )
			->never();

		$this->edit_screen
			->expects( 'is_edit_post' )
			->never();

		Monkey\Functions\expect( '\get_post_type_object' )
			->never();

		$this->assertFalse( $this->instance->get_current_post() );
		$this->assertTrue( Monkey\Filters\applied( 'duplicate_post_show_link' ) === 0 );

		// Clean up after the test.
		unset( $GLOBALS['wp_the_query'] );
	}

	/**
	 * Tests the get_current_post function when a non-post is returned in the frontend.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Admin_Bar::get_current_post
	 *
	 * @return void
	 */
	public function test_get_current_post_unsuccessful_frontend() {
		global $wp_the_query;
		$wp_the_query = Mockery::mock( WP_Query::class );
		$post         = Mockery::mock( WP_Term::class );

		/*
		 * Take note that the property being set is not a property declared on WP_Term,
		 * it just needs to be set to test a specific edge-case.
		 */
		$post->post_type = 'post';

		Monkey\Functions\expect( '\is_admin' )
			->andReturn( false );

		Monkey\Functions\expect( '\get_post' )
			->never();

		$wp_the_query
			->expects( 'get_queried_object' )
			->andReturn( $post );

		$this->permissions_helper
			->expects( 'should_links_be_displayed' )
			->with( $post )
			->never();

		$this->edit_screen
			->expects( 'is_edit_post' )
			->never();

		Monkey\Functions\expect( '\is_singular' )
			->never();

		Monkey\Functions\expect( '\get_post_type_object' )
			->never();

		$this->assertFalse( $this->instance->get_current_post() );
		$this->assertTrue( Monkey\Filters\applied( 'duplicate_post_show_link' ) === 0 );

		// Clean up after the test.
		unset( $GLOBALS['wp_the_query'] );
	}

	/**
	 * Tests the get_current_post function when the post type does not show in the admin bar.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Admin_Bar::get_current_post
	 * @covers \Yoast\WP\Duplicate_Post\UI\Admin_Bar::post_type_has_admin_bar
	 *
	 * @dataProvider provide_post_types_without_admin_bar
	 *
	 * @param object|null $post_type_object The post type object.
	 *
	 * @return void
	 */
	public function test_get_current_post_unsuccessful_post_type_without_admin_bar( $post_type_object ) {
		$post            = Mockery::mock( WP_Post::class );
		$post->post_type = 'post';

		Monkey\Functions\expect( '\is_admin' )
			->andReturn( true );

		Monkey\Functions\expect( '\get_post' )
			->andReturn( $post );

		$this->edit_screen
			->expects( 'is_edit_post' )
			->andReturnTrue();

		Monkey\Functions\expect( '\get_post_type_object' )
			->once()
			->with( 'post' )
			->andReturn( $post_type_object );

		$this->permissions_helper
			->expects( 'should_links_be_displayed' )
			->never();

		$this->assertFalse( $this->instance->get_current_post() );
	}

	/**
	 * Provides post type objects of post types that do not show in the admin bar.
	 *
	 * @return array<string, array<object|null>>
	 */
	public static function provide_post_types_without_admin_bar() {
		return [
			'a post type that is not public'           => [
				(object) [
					'public'            => false,
					'show_in_admin_bar' => true,
				],
			],
			'a post type that is not in the admin bar' => [
				(object) [
					'public'            => true,
					'show_in_admin_bar' => false,
				],
			],
			'a post type that is neither'              => [
				(object) [
					'public'            => false,
					'show_in_admin_bar' => false,
				],
			],
			'a post type that does not exist'          => [ null ],
		];
	}

	/**
	 * Tests the get_current_post function when the link should not be displayed.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Admin_Bar::get_current_post
	 *
	 * @return void
	 */
	public function test_get_current_post_unsuccessful_should_not_be_displayed() {
		global $wp_the_query;
		$wp_the_query    = Mockery::mock( WP_Query::class );
		$post            = Mockery::mock( WP_Post::class );
		$post->post_type = 'post';

		Monkey\Functions\expect( '\is_admin' )
			->andReturn( true );

		Monkey\Functions\expect( '\get_post' )
			->andReturn( $post );

		$wp_the_query
			->expects( 'get_queried_object' )
			->never();

		$this->edit_screen
			->expects( 'is_edit_post' )
			->once()
			->andReturnTrue();

		Monkey\Functions\expect( '\is_singular' )
			->andReturn( false );

		Monkey\Functions\expect( '\get_post_type_object' )
			->once()
			->with( 'post' )
			->andReturn(
				(object) [
					'public'            => true,
					'show_in_admin_bar' => true,
				],
			);

		$this->permissions_helper
			->expects( 'should_links_be_displayed' )
			->with( $post )
			->once()
			->andReturnFalse();

		$this->assertSame( false, $this->instance->get_current_post() );

		// Clean up after the test.
		unset( $GLOBALS['wp_the_query'] );
	}
}
