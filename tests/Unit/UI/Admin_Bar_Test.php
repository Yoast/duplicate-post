<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit\UI;

use Brain\Monkey;
use Mockery;
use WP_Admin_Bar;
use WP_Post;
use WP_Query;
use WP_Term;
use Yoast\WP\Duplicate_Post\Copy_Links;
use Yoast\WP\Duplicate_Post\Plugin_Options;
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
	 * The links between a post and its copies.
	 *
	 * @var Copy_Links|Mockery\MockInterface
	 */
	protected $copy_links;

	/**
	 * The edit screen of a post.
	 *
	 * @var Edit_Screen|Mockery\MockInterface
	 */
	protected $edit_screen;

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

		$this->link_builder  = Mockery::mock( Link_Builder::class );
		$this->copy_links    = Mockery::mock( Copy_Links::class );
		$this->edit_screen   = Mockery::mock( Edit_Screen::class );
		$this->asset_manager = Mockery::mock( Asset_Manager::class );

		$this->instance = new Admin_Bar(
			$this->link_builder,
			$this->copy_links,
			$this->edit_screen,
			$this->asset_manager,
			$this->plugin_options,
		);
	}

	/**
	 * Removes the globals that the tests set.
	 *
	 * @return void
	 */
	protected function tear_down() {
		unset( $GLOBALS['wp_the_query'], $GLOBALS['wp_admin_bar'] );

		parent::tear_down();
	}

	/**
	 * Stubs the request, as the class sees it.
	 *
	 * Without changes it is the edit screen of a post in wp-admin. The post type is public and shows in the
	 * admin bar, and the links are displayed for the post.
	 *
	 * @param array<string, bool|string|object|null> $changes What is different from that request.
	 *
	 * @return WP_Post|Mockery\MockInterface The post of the request.
	 */
	private function stub_request( array $changes = [] ) {
		$request = ( $changes + [
			'is_admin'         => true,
			'current'          => 'a post',
			'is_edit_post'     => true,
			'is_singular'      => false,
			'post_type_object' => (object) [
				'public'            => true,
				'show_in_admin_bar' => true,
			],
			'show_links'       => true,
		] );

		$post            = Mockery::mock( WP_Post::class );
		$post->post_type = 'post';

		/*
		 * Take note that the property being set is not a property declared on WP_Term,
		 * it just needs to be set to test a specific edge-case.
		 */
		$term            = Mockery::mock( WP_Term::class );
		$term->post_type = 'post';

		$objects = [
			'a post'  => $post,
			'a term'  => $term,
			'nothing' => null,
		];
		$current = $objects[ $request['current'] ];

		Monkey\Functions\when( '\is_admin' )
			->justReturn( $request['is_admin'] );

		Monkey\Functions\when( '\get_post' )
			->justReturn( ( $request['is_admin'] ) ? $current : null );

		$GLOBALS['wp_the_query'] = Mockery::mock( WP_Query::class );
		$GLOBALS['wp_the_query']
			->allows( 'get_queried_object' )
			->andReturn( ( $request['is_admin'] ) ? null : $current );

		$this->edit_screen
			->allows( 'is_edit_post' )
			->andReturn( $request['is_edit_post'] );

		Monkey\Functions\when( '\is_singular' )->alias(
			static function ( $post_type ) use ( $request ) {
				return ( $post_type === 'post' && $request['is_singular'] );
			},
		);

		Monkey\Functions\when( '\get_post_type_object' )->alias(
			static function ( $post_type ) use ( $request ) {
				return ( $post_type === 'post' ) ? $request['post_type_object'] : null;
			},
		);

		$this->link_builder
			->allows( 'should_links_be_displayed' )
			->with( $post )
			->andReturn( $request['show_links'] );
		$this->link_builder
			->allows( 'should_copy_links_be_displayed' )
			->with( $post )
			->andReturn( ( $request['show_copy_links'] ?? $request['show_links'] ) );

		return $post;
	}

	/**
	 * Stubs the admin bar, the settings and the links, for a post that can be rewritten.
	 *
	 * @param WP_Post|Mockery\MockInterface $post              The post of the request.
	 * @param string                        $new_draft         The setting for the "Copy to a new draft" link.
	 * @param string                        $rewrite_republish The setting for the "Rewrite & Republish" link.
	 * @param bool                          $can_be_rewritten  Whether the post can be rewritten.
	 *
	 * @return WP_Admin_Bar|Mockery\MockInterface The admin bar.
	 */
	private function stub_admin_bar( $post, $new_draft = '1', $rewrite_republish = '1', $can_be_rewritten = true ) {
		$this->stubTranslationFunctions();

		$this->plugin_options
			->allows( 'get_key' )
			->with( 'duplicate_post_show_link', 'new_draft' )
			->andReturn( $new_draft );

		$this->plugin_options
			->allows( 'get_key' )
			->with( 'duplicate_post_show_link', 'rewrite_republish' )
			->andReturn( $rewrite_republish );

		$this->copy_links
			->allows( 'can_be_rewritten' )
			->with( $post )
			->andReturn( $can_be_rewritten );

		$this->link_builder
			->allows( 'build_new_draft_link' )
			->with( $post )
			->andReturn( 'http://example.com/new-draft' );

		$this->link_builder
			->allows( 'build_rewrite_and_republish_link' )
			->with( $post )
			->andReturn( 'http://example.com/rewrite' );

		$GLOBALS['wp_admin_bar'] = Mockery::mock( WP_Admin_Bar::class );

		return $GLOBALS['wp_admin_bar'];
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
			Copy_Links::class,
			$this->getPropertyValue( $this->instance, 'copy_links' ),
		);

		$this->assertInstanceOf(
			Edit_Screen::class,
			$this->getPropertyValue( $this->instance, 'edit_screen' ),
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
	 * Tests which entries the admin bar gets for each combination of the settings.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Admin_Bar::admin_bar_render
	 * @covers \Yoast\WP\Duplicate_Post\UI\Admin_Bar::find_current_post
	 * @covers \Yoast\WP\Duplicate_Post\UI\Admin_Bar::post_type_has_admin_bar
	 *
	 * @dataProvider provide_link_settings
	 *
	 * @param string                            $new_draft         The setting for the "Copy to a new draft" link.
	 * @param string                            $rewrite_republish The setting for the "Rewrite & Republish" link.
	 * @param bool                              $can_be_rewritten  Whether the post can be rewritten.
	 * @param array<int, array<string, string>> $expected_menus    The entries that the admin bar gets.
	 * @param bool                              $show_copy_links   Whether the links that make a copy are displayed for the post.
	 *
	 * @return void
	 */
	public function test_admin_bar_render( $new_draft, $rewrite_republish, $can_be_rewritten, $expected_menus, $show_copy_links = true ) {
		Monkey\Functions\when( '\is_admin_bar_showing' )
			->justReturn( true );

		$post         = $this->stub_request( [ 'show_copy_links' => $show_copy_links ] );
		$wp_admin_bar = $this->stub_admin_bar( $post, $new_draft, $rewrite_republish, $can_be_rewritten );

		$wp_admin_bar
			->expects( 'add_menu' )
			->times( \count( $expected_menus ) )
			->andReturnUsing(
				function ( $menu ) use ( &$expected_menus ) {
					$this->assertSame( \array_shift( $expected_menus ), $menu );
				},
			);

		$this->instance->admin_bar_render();
	}

	/**
	 * Provides the settings for the two links, with the entries that the admin bar gets.
	 *
	 * @return array<string, array<string, string|bool|array<int, array<string, string>>>>
	 */
	public static function provide_link_settings() {
		$new_draft_alone = [
			'id'    => 'new-draft',
			'title' => '<span class="ab-icon"></span><span class="ab-label">Copy to a new draft</span>',
			'href'  => 'http://example.com/new-draft',
		];
		$rewrite_alone   = [
			'id'    => 'rewrite-republish',
			'title' => '<span class="ab-icon"></span><span class="ab-label">Rewrite & Republish</span>',
			'href'  => 'http://example.com/rewrite',
		];

		return [
			'both links' => [
				'new_draft'         => '1',
				'rewrite_republish' => '1',
				'can_be_rewritten'  => true,
				'expected_menus'    => [
					[
						'id'    => 'duplicate-post',
						'title' => '<span class="ab-icon"></span><span class="ab-label">Duplicate Post</span>',
						'href'  => 'http://example.com/new-draft',
					],
					[
						'id'     => 'new-draft',
						'parent' => 'duplicate-post',
						'title'  => 'Copy to a new draft',
						'href'   => 'http://example.com/new-draft',
					],
					[
						'id'     => 'rewrite-republish',
						'parent' => 'duplicate-post',
						'title'  => 'Rewrite & Republish',
						'href'   => 'http://example.com/rewrite',
					],
				],
			],
			'only the new draft link' => [
				'new_draft'         => '1',
				'rewrite_republish' => '0',
				'can_be_rewritten'  => true,
				'expected_menus'    => [ $new_draft_alone ],
			],
			'both links, for a post that cannot be rewritten' => [
				'new_draft'         => '1',
				'rewrite_republish' => '1',
				'can_be_rewritten'  => false,
				'expected_menus'    => [ $new_draft_alone ],
			],
			'only the Rewrite & Republish link' => [
				'new_draft'         => '0',
				'rewrite_republish' => '1',
				'can_be_rewritten'  => true,
				'expected_menus'    => [ $rewrite_alone ],
			],
			'both links, for a post without the links that make a copy' => [
				'new_draft'         => '1',
				'rewrite_republish' => '1',
				'can_be_rewritten'  => true,
				'expected_menus'    => [ $rewrite_alone ],
				'show_copy_links'   => false,
			],
			'only the new draft link, for a post without the links that make a copy' => [
				'new_draft'         => '1',
				'rewrite_republish' => '0',
				'can_be_rewritten'  => true,
				'expected_menus'    => [],
				'show_copy_links'   => false,
			],
			'no link' => [
				'new_draft'         => '0',
				'rewrite_republish' => '0',
				'can_be_rewritten'  => true,
				'expected_menus'    => [],
			],
		];
	}

	/**
	 * Tests that the admin bar gets its entries on each request that has a post.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Admin_Bar::admin_bar_render
	 * @covers \Yoast\WP\Duplicate_Post\UI\Admin_Bar::find_current_post
	 * @covers \Yoast\WP\Duplicate_Post\UI\Admin_Bar::post_type_has_admin_bar
	 *
	 * @dataProvider provide_requests_with_a_post
	 *
	 * @param array<string, bool|string|object|null> $changes What is different from the edit screen of a post in wp-admin.
	 *
	 * @return void
	 */
	public function test_admin_bar_render_with_a_post( $changes ) {
		Monkey\Functions\when( '\is_admin_bar_showing' )
			->justReturn( true );

		$post         = $this->stub_request( $changes );
		$wp_admin_bar = $this->stub_admin_bar( $post );

		$this->permissions_helper
			->expects( 'get_rewrite_and_republish_copy' )
			->with( $post )
			->andReturnNull();

		$wp_admin_bar
			->expects( 'add_menu' )
			->times( 3 );

		$this->instance->admin_bar_render();
	}

	/**
	 * Tests that the admin bar gets no entry on a request without a post that the links are for.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Admin_Bar::admin_bar_render
	 * @covers \Yoast\WP\Duplicate_Post\UI\Admin_Bar::find_current_post
	 * @covers \Yoast\WP\Duplicate_Post\UI\Admin_Bar::post_type_has_admin_bar
	 *
	 * @dataProvider provide_requests_without_a_post
	 *
	 * @param array<string, bool|string|object|null> $changes What is different from the edit screen of a post in wp-admin.
	 *
	 * @return void
	 */
	public function test_admin_bar_render_without_a_post( $changes ) {
		Monkey\Functions\when( '\is_admin_bar_showing' )
			->justReturn( true );

		$post         = $this->stub_request( $changes );
		$wp_admin_bar = $this->stub_admin_bar( $post );

		$this->permissions_helper
			->expects( 'get_rewrite_and_republish_copy' )
			->with( $post )
			->andReturnNull();

		$wp_admin_bar
			->expects( 'add_menu' )
			->once();

		$this->instance->admin_bar_render();

		// Clean up after the test.
		unset( $GLOBALS['wp_admin_bar'] );
	}

	/**
	 * Tests that the "Edit Rewritten Post" link is added when a copy exists.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Admin_Bar::admin_bar_render
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	public function test_admin_bar_render_adds_edit_rewritten_post_link() {
		$this->stubTranslationFunctions();

		global $wp_admin_bar;
		$wp_admin_bar      = Mockery::mock( WP_Admin_Bar::class );
		$post              = Mockery::mock( WP_Post::class );
		$post->post_status = 'publish';
		$copy              = Mockery::mock( WP_Post::class );
		$copy->ID          = 456;
		$copy->post_status = 'dp-rewrite-republish';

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
			->never();

		$utils = Mockery::mock( 'alias:\Yoast\WP\Duplicate_Post\Utils' );

		$utils->expects( 'get_option' )
			->with( 'duplicate_post_show_link', 'new_draft' )
			->once()
			->andReturn( '1' );

		$utils->expects( 'get_option' )
			->with( 'duplicate_post_show_link', 'rewrite_republish' )
			->once()
			->andReturn( '0' );

		$this->permissions_helper
			->expects( 'get_rewrite_and_republish_copy' )
			->with( $post )
			->andReturn( $copy );

		Monkey\Functions\expect( '\get_edit_post_link' )
			->with( $copy->ID )
			->andReturn( 'http://example.com/wp-admin/post.php?post=456&action=edit' );

		$nodes = [];

		$wp_admin_bar
			->expects( 'add_menu' )
			->twice()
			->andReturnUsing(
				static function ( $args ) use ( &$nodes ) {
					$nodes[] = $args;
				},
			);

		$this->instance->admin_bar_render();

		$this->assertSame( 'edit-rewrite-republish', $nodes[1]['id'] );
		$this->assertSame( 'Edit Rewritten Post', $nodes[1]['title'] );
		$this->assertSame( 'http://example.com/wp-admin/post.php?post=456&action=edit', $nodes[1]['href'] );

		// Clean up after the test.
		unset( $GLOBALS['wp_admin_bar'] );
	}

	/**
	 * Tests that no "Edit Rewritten Post" link is added for a trashed copy.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Admin_Bar::admin_bar_render
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	public function test_admin_bar_render_does_not_add_link_for_trashed_copy() {
		$this->stubTranslationFunctions();

		global $wp_admin_bar;
		$wp_admin_bar      = Mockery::mock( WP_Admin_Bar::class );
		$post              = Mockery::mock( WP_Post::class );
		$post->post_status = 'publish';
		$copy              = Mockery::mock( WP_Post::class );
		$copy->ID          = 456;
		$copy->post_status = 'trash';

		Monkey\Functions\expect( '\is_admin_bar_showing' )
			->andReturn( true );

		$this->instance
			->expects( 'get_current_post' )
			->andReturn( $post );

		$this->link_builder
			->expects( 'build_new_draft_link' )
			->with( $post );

		$utils = Mockery::mock( 'alias:\Yoast\WP\Duplicate_Post\Utils' );

		$utils->expects( 'get_option' )
			->with( 'duplicate_post_show_link', 'new_draft' )
			->once()
			->andReturn( '1' );

		$utils->expects( 'get_option' )
			->with( 'duplicate_post_show_link', 'rewrite_republish' )
			->once()
			->andReturn( '0' );

		$this->permissions_helper
			->expects( 'get_rewrite_and_republish_copy' )
			->with( $post )
			->andReturn( $copy );

		Monkey\Functions\expect( '\get_edit_post_link' )
			->never();

		$wp_admin_bar
			->expects( 'add_menu' )
			->once();

		$this->instance->admin_bar_render();

		// Clean up after the test.
		unset( $GLOBALS['wp_admin_bar'] );
	}

	/**
	 * Tests that no "Edit Rewritten Post" link is added when the copy cannot be edited.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Admin_Bar::admin_bar_render
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	public function test_admin_bar_render_does_not_add_link_when_copy_is_not_editable() {
		$this->stubTranslationFunctions();

		global $wp_admin_bar;
		$wp_admin_bar      = Mockery::mock( WP_Admin_Bar::class );
		$post              = Mockery::mock( WP_Post::class );
		$post->post_status = 'publish';
		$copy              = Mockery::mock( WP_Post::class );
		$copy->ID          = 456;
		$copy->post_status = 'dp-rewrite-republish';

		Monkey\Functions\expect( '\is_admin_bar_showing' )
			->andReturn( true );

		$this->instance
			->expects( 'get_current_post' )
			->andReturn( $post );

		$this->link_builder
			->expects( 'build_new_draft_link' )
			->with( $post );

		$utils = Mockery::mock( 'alias:\Yoast\WP\Duplicate_Post\Utils' );

		$utils->expects( 'get_option' )
			->with( 'duplicate_post_show_link', 'new_draft' )
			->once()
			->andReturn( '1' );

		$utils->expects( 'get_option' )
			->with( 'duplicate_post_show_link', 'rewrite_republish' )
			->once()
			->andReturn( '0' );

		$this->permissions_helper
			->expects( 'get_rewrite_and_republish_copy' )
			->with( $post )
			->andReturn( $copy );

		Monkey\Functions\expect( '\get_edit_post_link' )
			->with( $copy->ID )
			->andReturn( '' );

		$wp_admin_bar
			->expects( 'add_menu' )
			->never();

		$this->instance->admin_bar_render();
	}

	/**
	 * Tests that the admin bar gets no entry when it is not showing.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Admin_Bar::admin_bar_render
	 *
	 * @return void
	 */
	public function test_admin_bar_render_without_an_admin_bar() {
		Monkey\Functions\when( '\is_admin_bar_showing' )
			->justReturn( false );

		$post         = $this->stub_request();
		$wp_admin_bar = $this->stub_admin_bar( $post );

		$wp_admin_bar
			->expects( 'add_menu' )
			->never();

		$this->instance->admin_bar_render();
	}

	/**
	 * Tests that the styles are loaded on each request that has a post.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Admin_Bar::enqueue_styles
	 * @covers \Yoast\WP\Duplicate_Post\UI\Admin_Bar::find_current_post
	 * @covers \Yoast\WP\Duplicate_Post\UI\Admin_Bar::post_type_has_admin_bar
	 *
	 * @dataProvider provide_requests_with_a_post
	 *
	 * @param array<string, bool|string|object|null> $changes What is different from the edit screen of a post in wp-admin.
	 *
	 * @return void
	 */
	public function test_enqueue_styles_with_a_post( $changes ) {
		Monkey\Functions\when( '\is_admin_bar_showing' )
			->justReturn( true );

		$this->stub_request( $changes );

		$this->asset_manager
			->expects( 'enqueue_styles' )
			->once();

		$this->instance->enqueue_styles();
	}

	/**
	 * Tests that the styles are not loaded on a request without a post that the links are for.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Admin_Bar::enqueue_styles
	 * @covers \Yoast\WP\Duplicate_Post\UI\Admin_Bar::find_current_post
	 * @covers \Yoast\WP\Duplicate_Post\UI\Admin_Bar::post_type_has_admin_bar
	 *
	 * @dataProvider provide_requests_without_a_post
	 *
	 * @param array<string, bool|string|object|null> $changes What is different from the edit screen of a post in wp-admin.
	 *
	 * @return void
	 */
	public function test_enqueue_styles_without_a_post( $changes ) {
		Monkey\Functions\when( '\is_admin_bar_showing' )
			->justReturn( true );

		$this->stub_request( $changes );

		$this->asset_manager
			->expects( 'enqueue_styles' )
			->never();

		$this->instance->enqueue_styles();
	}

	/**
	 * Tests that the styles are not loaded when the admin bar is not showing.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Admin_Bar::enqueue_styles
	 *
	 * @return void
	 */
	public function test_enqueue_styles_without_an_admin_bar() {
		Monkey\Functions\when( '\is_admin_bar_showing' )
			->justReturn( false );

		$this->stub_request();

		$this->asset_manager
			->expects( 'enqueue_styles' )
			->never();

		$this->instance->enqueue_styles();
	}

	/**
	 * Provides requests that have a post that the links are for.
	 *
	 * @return array<string, array<array<string, bool|string|object|null>>>
	 */
	public static function provide_requests_with_a_post() {
		return [
			'the edit screen of a post in wp-admin' => [ [] ],
			'a single post on the front end'        => [
				[
					'is_admin'     => false,
					'is_edit_post' => false,
					'is_singular'  => true,
				],
			],
		];
	}

	/**
	 * Provides requests that have no post that the links are for.
	 *
	 * Each request differs in one point from a request that has such a post.
	 *
	 * @return array<string, array<array<string, bool|string|object|null>>>
	 */
	public static function provide_requests_without_a_post() {
		return [
			'wp-admin without a post' => [
				[ 'current' => 'nothing' ],
			],
			'a term on the front end' => [
				[
					'is_admin'     => false,
					'is_edit_post' => false,
					'is_singular'  => true,
					'current'      => 'a term',
				],
			],
			'neither the edit screen nor a single post' => [
				[ 'is_edit_post' => false ],
			],
			'a post type that is not public' => [
				[
					'post_type_object' => (object) [
						'public'            => false,
						'show_in_admin_bar' => true,
					],
				],
			],
			'a post type that is not in the admin bar' => [
				[
					'post_type_object' => (object) [
						'public'            => true,
						'show_in_admin_bar' => false,
					],
				],
			],
			'a post type that is neither' => [
				[
					'post_type_object' => (object) [
						'public'            => false,
						'show_in_admin_bar' => false,
					],
				],
			],
			'a post type that does not exist' => [
				[ 'post_type_object' => null ],
			],
			'a post without links' => [
				[ 'show_links' => false ],
			],
		];
	}
}
