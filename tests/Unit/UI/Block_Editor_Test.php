<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit\UI;

use Brain\Monkey;
use Mockery;
use WP_Post;
use Yoast\WP\Duplicate_Post\Plugin_Options;
use Yoast\WP\Duplicate_Post\Rewrite_Copies;
use Yoast\WP\Duplicate_Post\Tests\Unit\TestCase;
use Yoast\WP\Duplicate_Post\UI\Asset_Manager;
use Yoast\WP\Duplicate_Post\UI\Block_Editor;
use Yoast\WP\Duplicate_Post\UI\Edit_Screen;
use Yoast\WP\Duplicate_Post\UI\Link_Builder;

/**
 * Test the Block_Editor class.
 */
final class Block_Editor_Test extends TestCase {

	/**
	 * Holds the object to create the action link to duplicate.
	 *
	 * @var Link_Builder|Mockery\MockInterface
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
	 * Holds the asset manager.
	 *
	 * @var Asset_Manager|Mockery\MockInterface
	 */
	protected $asset_manager;

	/**
	 * The instance.
	 *
	 * @var Block_Editor|Mockery\MockInterface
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

		$this->link_builder   = Mockery::mock( Link_Builder::class );
		$this->rewrite_copies = Mockery::mock( Rewrite_Copies::class );
		$this->edit_screen    = Mockery::mock( Edit_Screen::class );
		$this->asset_manager  = Mockery::mock( Asset_Manager::class );

		$this->instance = Mockery::mock(
			Block_Editor::class,
			[
				$this->link_builder,
				$this->rewrite_copies,
				$this->edit_screen,
				$this->asset_manager,
				$this->plugin_options,
			],
		)->makePartial();
	}

	/**
	 * Tests if the needed attributes are set correctly.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Block_Editor::__construct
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
	}

	/**
	 * Tests the registration of the hooks.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Block_Editor::register_hooks
	 *
	 * @return void
	 */
	public function test_register_hooks() {
		$this->instance->register_hooks();

		$this->assertNotFalse(
			\has_action(
				'init',
				[
					$this->instance,
					'register_post_meta',
				],
			),
			'Does not have expected init action',
		);

		$this->assertNotFalse(
			\has_action(
				'elementor/editor/after_enqueue_styles',
				[
					$this->instance,
					'hide_elementor_post_status',
				],
			),
			'Does not have expected elementor/editor/after_enqueue_styles action',
		);

		$this->assertNotFalse(
			\has_action(
				'elementor/editor/before_enqueue_scripts',
				[
					$this->instance,
					'enqueue_elementor_script',
				],
			),
			'Does not have expected elementor/editor/before_enqueue_scripts action',
		);

		$this->assertNotFalse(
			\has_action(
				'admin_enqueue_scripts',
				[
					$this->instance,
					'should_previously_used_keyword_assessment_run',
				],
			),
			'Does not have expected admin_enqueue_scripts action',
		);

		$this->assertNotFalse(
			\has_action(
				'enqueue_block_editor_assets',
				[
					$this->instance,
					'enqueue_block_editor_scripts',
				],
			),
			'Does not have expected enqueue_block_editor_assets action',
		);

		$this->assertNotFalse(
			\has_filter(
				'wpseo_link_suggestions_indexables',
				[
					$this->instance,
					'remove_original_from_wpseo_link_suggestions',
				],
			),
			'Does not have expected wpseo_link_suggestions_indexables filter',
		);
	}

	/**
	 * Tests that register_post_meta registers the meta for each enabled post type.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Block_Editor::register_post_meta
	 *
	 * @return void
	 */
	public function test_register_post_meta() {
		$this->permissions_helper
			->expects( 'get_enabled_post_types' )
			->andReturn( [ 'post', 'page' ] );

		$expected_args = Mockery::on(
			static function ( $args ) {
				return $args['show_in_rest'] === true
					&& $args['single'] === true
					&& $args['type'] === 'string'
					&& $args['sanitize_callback'] === 'sanitize_text_field'
					&& \is_callable( $args['auth_callback'] );
			},
		);

		Monkey\Functions\expect( '\register_post_meta' )
			->once()
			->with( 'post', '_dp_has_rewrite_republish_copy', $expected_args );

		Monkey\Functions\expect( '\register_post_meta' )
			->once()
			->with( 'page', '_dp_has_rewrite_republish_copy', $expected_args );

		$this->instance->register_post_meta();
	}

	/**
	 * Tests the should_previously_used_keyword_assessment_run function.
	 *
	 * @covers       \Yoast\WP\Duplicate_Post\UI\Block_Editor::should_previously_used_keyword_assessment_run
	 * @dataProvider should_previously_used_keyword_assessment_run_provider
	 *
	 * @param array<string, bool> $original Input value.
	 * @param bool                $expected Expected output.
	 *
	 * @return void
	 */
	public function test_should_previously_used_keyword_assessment_run( $original, $expected ) {
		$post = Mockery::mock( WP_Post::class );

		$this->edit_screen
			->expects( 'is_edit_post' )
			->andReturn( $original['is_edit_post_screen'] );

		$this->edit_screen
			->allows( 'is_new_post' )
			->andReturn( $original['is_new_post_screen'] );

		Monkey\Functions\when( '\get_post' )
			->justReturn( $post );

		$this->rewrite_copies
			->allows( 'is_copy' )
			->with( $post )
			->andReturn( $original['is_rewrite_and_republish_copy'] );

		$this->rewrite_copies
			->allows( 'has_copy' )
			->with( $post )
			->andReturn( $original['has_rewrite_and_republish_copy'] );

		$this->instance->should_previously_used_keyword_assessment_run();
		$this->assertSame( $expected, \has_filter( 'wpseo_previously_used_keyword_active' ) );
	}

	/**
	 * Data provider for test_is_edit_post_screen.
	 *
	 * @return array<array<string, bool|array<string, bool>>> The test parameters.
	 */
	public static function should_previously_used_keyword_assessment_run_provider() {
		return [
			[
				'original' => [
					'is_edit_post_screen'            => true,
					'is_new_post_screen'             => false,
					'is_rewrite_and_republish_copy'  => true,
					'has_rewrite_and_republish_copy' => false,
				],
				'expected' => true,
			],
			[
				'original' => [
					'is_edit_post_screen'            => false,
					'is_new_post_screen'             => true,
					'is_rewrite_and_republish_copy'  => true,
					'has_rewrite_and_republish_copy' => false,
				],
				'expected' => true,
			],
			[
				'original' => [
					'is_edit_post_screen'            => true,
					'is_new_post_screen'             => false,
					'is_rewrite_and_republish_copy'  => false,
					'has_rewrite_and_republish_copy' => true,
				],
				'expected' => true,
			],
			[
				'original' => [
					'is_edit_post_screen'            => false,
					'is_new_post_screen'             => false,
					'is_rewrite_and_republish_copy'  => false,
					'has_rewrite_and_republish_copy' => false,
				],
				'expected' => false,
			],
			[
				'original' => [
					'is_edit_post_screen'            => true,
					'is_new_post_screen'             => false,
					'is_rewrite_and_republish_copy'  => false,
					'has_rewrite_and_republish_copy' => false,
				],
				'expected' => false,
			],
			[
				'original' => [
					'is_edit_post_screen'            => false,
					'is_new_post_screen'             => true,
					'is_rewrite_and_republish_copy'  => false,
					'has_rewrite_and_republish_copy' => false,
				],
				'expected' => false,
			],
		];
	}

	/**
	 * Tests the enqueueing of the scripts on a post that is not a Rewrite &
	 * Republish copy.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Block_Editor::enqueue_block_editor_scripts
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	public function test_enqueue_block_editor_scripts() {
		$utils                      = Mockery::mock( 'alias:\Yoast\WP\Duplicate_Post\Utils' );
		$post                       = Mockery::mock( WP_Post::class );
		$post->ID                   = 123;
		$post->post_type            = 'post';
		$new_draft_link             = 'http://fakeu.rl/new_draft';
		$rewrite_and_republish_link = 'http://fakeu.rl/rewrite_and_republish';
		$rewriting                  = 0;
		$original_edit_url          = 'http://fakeu.rl/original';

		$show_links = [
			'new_draft'         => '1',
			'clone'             => '1',
			'rewrite_republish' => '1',
		];

		$show_links_in = [
			'row'         => '1',
			'adminbar'    => '1',
			'submitbox'   => '1',
			'bulkactions' => '1',
		];

		$this->edit_screen
			->expects( 'is_edit_post' )
			->andReturnFalse();

		$this->edit_screen
			->expects( 'is_new_post' )
			->andReturnTrue();

		Monkey\Functions\expect( '\get_post' )
			->andReturn( $post );

		$this->rewrite_copies
			->expects( 'is_copy' )
			->with( $post )
			->twice()
			->andReturnFalse();

		$this->instance
			->expects( 'get_new_draft_permalink' )
			->andReturn( $new_draft_link );

		$this->instance
			->expects( 'get_rewrite_republish_permalink' )
			->andReturn( $rewrite_and_republish_link );

		$this->plugin_options
			->expects( 'get' )
			->with( 'duplicate_post_show_link' )
			->andReturn( $show_links );

		$this->plugin_options
			->expects( 'get' )
			->with( 'duplicate_post_show_link_in' )
			->andReturn( $show_links_in );

		$this->instance
			->expects( 'get_original_post_edit_url' )
			->andReturn( $original_edit_url );

		$this->plugin_options->allows( 'get' )
			->with( 'duplicate_post_show_original_meta_box' )
			->andReturn( '0' );

		$utils
			->expects( 'get_original' )
			->with( $post )
			->andReturnNull();

		$post_type_object            = Mockery::mock( 'WP_Post_Type' );
		$post_type_object->rest_base = 'posts';

		Monkey\Functions\expect( '\get_post_type_object' )
			->with( 'post' )
			->andReturn( $post_type_object );

		$edit_js_object = [
			'postId'                  => 123,
			'restBase'                => 'posts',
			'newDraftLink'            => $new_draft_link,
			'rewriteAndRepublishLink' => $rewrite_and_republish_link,
			'showLinks'               => $show_links,
			'showLinksIn'             => $show_links_in,
			'rewriting'               => $rewriting,
			'originalEditURL'         => $original_edit_url,
			'showOriginalMetaBox'     => false,
			'originalItem'            => null,
		];

		$this->asset_manager
			->expects( 'enqueue_styles' );

		$this->asset_manager
			->expects( 'enqueue_edit_script' )
			->with( $edit_js_object );

		$this->instance
			->expects( 'get_check_permalink' )
			->never();

		$this->instance->enqueue_block_editor_scripts();
	}

	/**
	 * Tests the enqueueing of the scripts on a post that is a Rewrite &
	 * Republish copy.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Block_Editor::enqueue_block_editor_scripts
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	public function test_get_enqueue_block_editor_scripts_rewrite_and_republish() {
		$utils                      = Mockery::mock( 'alias:\Yoast\WP\Duplicate_Post\Utils' );
		$post                       = Mockery::mock( WP_Post::class );
		$post->ID                   = 123;
		$post->post_type            = 'post';
		$new_draft_link             = 'http://fakeu.rl/new_draft';
		$rewrite_and_republish_link = 'http://fakeu.rl/rewrite_and_republish';
		$rewriting                  = 1;
		$original_edit_url          = 'http://fakeu.rl/original';
		$check_link                 = 'http://fakeu.rl/check';

		$show_links = [
			'new_draft'         => '1',
			'clone'             => '1',
			'rewrite_republish' => '1',
		];

		$show_links_in = [
			'row'         => '1',
			'adminbar'    => '1',
			'submitbox'   => '1',
			'bulkactions' => '1',
		];

		$this->edit_screen
			->expects( 'is_edit_post' )
			->andReturnTrue();

		Monkey\Functions\expect( '\get_post' )
			->andReturn( $post );

		$this->rewrite_copies
			->expects( 'is_copy' )
			->with( $post )
			->twice()
			->andReturnTrue();

		$this->instance
			->expects( 'get_new_draft_permalink' )
			->andReturn( $new_draft_link );

		$this->instance
			->expects( 'get_rewrite_republish_permalink' )
			->andReturn( $rewrite_and_republish_link );

		$this->plugin_options
			->expects( 'get' )
			->with( 'duplicate_post_show_link' )
			->andReturn( $show_links );

		$this->plugin_options
			->expects( 'get' )
			->with( 'duplicate_post_show_link_in' )
			->andReturn( $show_links_in );

		$this->instance
			->expects( 'get_original_post_edit_url' )
			->andReturn( $original_edit_url );

		$this->plugin_options->allows( 'get' )
			->with( 'duplicate_post_show_original_meta_box' )
			->andReturn( '0' );

		$utils
			->expects( 'get_original' )
			->with( $post )
			->andReturnNull();

		$post_type_object            = Mockery::mock( 'WP_Post_Type' );
		$post_type_object->rest_base = 'posts';

		Monkey\Functions\expect( '\get_post_type_object' )
			->with( 'post' )
			->andReturn( $post_type_object );

		$edit_js_object = [
			'postId'                  => 123,
			'restBase'                => 'posts',
			'newDraftLink'            => $new_draft_link,
			'rewriteAndRepublishLink' => $rewrite_and_republish_link,
			'showLinks'               => $show_links,
			'showLinksIn'             => $show_links_in,
			'rewriting'               => $rewriting,
			'originalEditURL'         => $original_edit_url,
			'showOriginalMetaBox'     => false,
			'originalItem'            => null,
		];

		$this->asset_manager
			->expects( 'enqueue_styles' );

		$this->asset_manager
			->expects( 'enqueue_edit_script' )
			->with( $edit_js_object );

		$this->instance
			->expects( 'get_check_permalink' )
			->andReturn( $check_link );

		$string_js_object = [
			'checkLink' => $check_link,
		];

		$this->asset_manager
			->expects( 'enqueue_strings_script' )
			->with( $string_js_object );

		$this->instance->enqueue_block_editor_scripts();
	}

	/**
	 * Tests that the original item data falls back to an empty edit URL when the
	 * current user cannot edit the original post.
	 *
	 * `get_edit_post_link()` returns null when the user lacks `edit_post` on the
	 * original; passing that null to `esc_url_raw()` triggers a deprecation on PHP 8.1+.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Block_Editor::enqueue_block_editor_scripts
	 * @covers \Yoast\WP\Duplicate_Post\UI\Block_Editor::generate_js_object
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	public function test_enqueue_block_editor_scripts_when_original_cannot_be_edited() {
		$utils                      = Mockery::mock( 'alias:\Yoast\WP\Duplicate_Post\Utils' );
		$post                       = Mockery::mock( WP_Post::class );
		$post->ID                   = 123;
		$original                   = Mockery::mock( WP_Post::class );
		$original->ID               = 456;
		$new_draft_link             = 'http://fakeu.rl/new_draft';
		$rewrite_and_republish_link = 'http://fakeu.rl/rewrite_and_republish';
		$original_edit_url          = 'http://fakeu.rl/original';
		$check_link                 = 'http://fakeu.rl/check';

		$show_links = [
			'new_draft'         => '1',
			'clone'             => '1',
			'rewrite_republish' => '1',
		];

		$show_links_in = [
			'row'         => '1',
			'adminbar'    => '1',
			'submitbox'   => '1',
			'bulkactions' => '1',
		];

		$this->edit_screen
			->expects( 'is_edit_post' )
			->andReturnTrue();

		Monkey\Functions\expect( '\get_post' )
			->andReturn( $post );

		$this->rewrite_copies
			->expects( 'is_copy' )
			->with( $post )
			->twice()
			->andReturnTrue();

		$this->instance
			->expects( 'get_new_draft_permalink' )
			->andReturn( $new_draft_link );

		$this->instance
			->expects( 'get_rewrite_republish_permalink' )
			->andReturn( $rewrite_and_republish_link );

		$this->plugin_options
			->expects( 'get' )
			->with( 'duplicate_post_show_link' )
			->andReturn( $show_links );

		$this->plugin_options
			->expects( 'get' )
			->with( 'duplicate_post_show_link_in' )
			->andReturn( $show_links_in );

		$this->instance
			->expects( 'get_original_post_edit_url' )
			->andReturn( $original_edit_url );

		$this->plugin_options->allows( 'get' )
			->with( 'duplicate_post_show_original_meta_box' )
			->andReturn( '0' );

		$utils
			->expects( 'get_original' )
			->with( $post )
			->andReturn( $original );

		// The user cannot edit the original, so get_edit_post_link returns null.
		Monkey\Functions\expect( '\get_edit_post_link' )
			->with( $original->ID, 'raw' )
			->andReturnNull();
		Monkey\Functions\expect( '\get_permalink' )
			->with( $original->ID )
			->andReturn( 'http://fakeu.rl/original-view' );
		Monkey\Functions\expect( '\_draft_or_post_title' )
			->with( $original )
			->andReturn( 'Original Title' );
		Monkey\Functions\expect( '\current_user_can' )
			->with( 'edit_post', $original->ID )
			->andReturnFalse();
		Monkey\Functions\when( '\esc_url_raw' )->returnArg();

		$edit_js_object = [
			'postId'                  => 123,
			'newDraftLink'            => $new_draft_link,
			'rewriteAndRepublishLink' => $rewrite_and_republish_link,
			'showLinks'               => $show_links,
			'showLinksIn'             => $show_links_in,
			'rewriting'               => 1,
			'originalEditURL'         => $original_edit_url,
			'showOriginalMetaBox'     => false,
			'originalItem'            => [
				'editUrl' => '',
				'viewUrl' => 'http://fakeu.rl/original-view',
				'title'   => 'Original Title',
				'canEdit' => false,
			],
		];

		$this->asset_manager
			->expects( 'enqueue_styles' );

		$this->asset_manager
			->expects( 'enqueue_edit_script' )
			->with( $edit_js_object );

		$this->instance
			->expects( 'get_check_permalink' )
			->andReturn( $check_link );

		$this->asset_manager
			->expects( 'enqueue_strings_script' )
			->with( [ 'checkLink' => $check_link ] );

		$this->instance->enqueue_block_editor_scripts();
	}

	/**
	 * Tests the enqueueing of the scripts when no post is displayed.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Block_Editor::enqueue_block_editor_scripts
	 *
	 * @return void
	 */
	public function test_enqueue_block_editor_scripts_no_post() {
		$this->edit_screen
			->expects( 'is_edit_post' )
			->andReturnTrue();

		Monkey\Functions\expect( '\get_post' )
			->andReturnNull();

		$this->asset_manager
			->expects( 'enqueue_styles' )
			->never();

		$this->asset_manager
			->expects( 'enqueue_edit_script' )
			->never();

		$this->asset_manager
			->expects( 'enqueue_strings_script' )
			->never();

		$this->instance->enqueue_block_editor_scripts();
	}

	/**
	 * Tests the enqueueing of the scripts when no post is displayed.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Block_Editor::enqueue_block_editor_scripts
	 *
	 * @return void
	 */
	public function test_enqueue_block_editor_scripts_not_editor() {
		$this->edit_screen
			->expects( 'is_edit_post' )
			->andReturnFalse();

		$this->edit_screen
			->expects( 'is_new_post' )
			->andReturnFalse();

		$this->asset_manager
			->expects( 'enqueue_styles' )
			->never();

		$this->asset_manager
			->expects( 'enqueue_edit_script' )
			->never();

		$this->asset_manager
			->expects( 'enqueue_strings_script' )
			->never();

		$this->instance->enqueue_block_editor_scripts();
	}

	/**
	 * Tests the get_new_draft_permalink function when a link is returned.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Block_Editor::get_new_draft_permalink
	 *
	 * @return void
	 */
	public function test_get_new_draft_permalink_successful() {
		$post = Mockery::mock( WP_Post::class );
		$url  = 'http://basic.wordpress.test/wp-admin/admin.php?action=duplicate_post_new_draft&post=201&_wpnonce=94038b7dee';

		Monkey\Functions\expect( '\get_post' )
			->andReturn( $post );

		$this->link_builder
			->expects( 'should_links_be_displayed' )
			->with( $post )
			->andReturnTrue();

		$this->link_builder
			->expects( 'build_new_draft_link' )
			->with( $post )
			->andReturn( $url );

		$this->assertSame( $url, $this->instance->get_new_draft_permalink() );
	}

	/**
	 * Tests the get_new_draft_permalink function when a link should not be
	 * displayed.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Block_Editor::get_new_draft_permalink
	 *
	 * @return void
	 */
	public function test_get_new_draft_permalink_unsuccessful() {
		$post = Mockery::mock( WP_Post::class );

		Monkey\Functions\expect( '\get_post' )
			->andReturn( $post );

		$this->link_builder
			->expects( 'should_links_be_displayed' )
			->with( $post )
			->andReturnFalse();

		$this->link_builder
			->expects( 'build_new_draft_link' )
			->with( $post )
			->never();

		$this->assertSame( '', $this->instance->get_new_draft_permalink() );
	}

	/**
	 * Tests the get_rewrite_republish_permalink function when a link is
	 * returned.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Block_Editor::get_rewrite_republish_permalink
	 *
	 * @return void
	 */
	public function test_get_rewrite_republish_permalink_successful() {
		$post = Mockery::mock( WP_Post::class );
		$url  = 'http://basic.wordpress.test/wp-admin/admin.php?action=duplicate_post_rewrite&post=201&_wpnonce=5e7abf68c9';

		Monkey\Functions\expect( '\get_post' )
			->andReturn( $post );

		$this->rewrite_copies
			->expects( 'is_copy' )
			->with( $post )
			->andReturnFalse();

		$this->rewrite_copies
			->expects( 'has_copy' )
			->with( $post )
			->andReturnFalse();

		$this->link_builder
			->expects( 'should_links_be_displayed' )
			->with( $post )
			->andReturnTrue();

		$this->link_builder
			->expects( 'build_rewrite_and_republish_link' )
			->with( $post )
			->andReturn( $url );

		$this->assertSame( $url, $this->instance->get_rewrite_republish_permalink() );
	}

	/**
	 * Tests the get_rewrite_republish_permalink function when the post is a Rewrite & Republish copy.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Block_Editor::get_rewrite_republish_permalink
	 *
	 * @return void
	 */
	public function test_get_rewrite_republish_permalink_unsuccessful_is_rewrite_and_republish() {
		$post = Mockery::mock( WP_Post::class );

		Monkey\Functions\expect( '\get_post' )
			->andReturn( $post );

		$this->rewrite_copies
			->expects( 'is_copy' )
			->with( $post )
			->andReturnTrue();

		$this->rewrite_copies
			->expects( 'has_copy' )
			->with( $post )
			->never();

		$this->link_builder
			->expects( 'should_links_be_displayed' )
			->with( $post )
			->never();

		$this->link_builder
			->expects( 'build_rewrite_and_republish_link' )
			->with( $post )
			->never();

		$this->assertSame( '', $this->instance->get_rewrite_republish_permalink() );
		$this->assertTrue( Monkey\Filters\applied( 'duplicate_post_show_link' ) === 0 );
	}

	/**
	 * Tests the get_rewrite_republish_permalink function when the post has a Rewrite & Republish copy.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Block_Editor::get_rewrite_republish_permalink
	 *
	 * @return void
	 */
	public function test_get_rewrite_republish_permalink_unsuccessful_has_a_rewrite_and_republish() {
		$post = Mockery::mock( WP_Post::class );

		Monkey\Functions\expect( '\get_post' )
			->andReturn( $post );

		$this->rewrite_copies
			->expects( 'is_copy' )
			->with( $post )
			->andReturnFalse();

		$this->rewrite_copies
			->expects( 'has_copy' )
			->with( $post )
			->andReturnTrue();

		$this->link_builder
			->expects( 'should_links_be_displayed' )
			->with( $post )
			->never();

		$this->link_builder
			->expects( 'build_rewrite_and_republish_link' )
			->with( $post )
			->never();

		$this->assertSame( '', $this->instance->get_rewrite_republish_permalink() );
	}

	/**
	 * Tests the get_rewrite_republish_permalink function when the links should not be displayed.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Block_Editor::get_rewrite_republish_permalink
	 *
	 * @return void
	 */
	public function test_get_rewrite_republish_permalink_unsuccessful_links_should_not_be_displayed() {
		$post              = Mockery::mock( WP_Post::class );
		$post->post_status = 'publish';

		Monkey\Functions\expect( '\get_post' )
			->andReturn( $post );

		$this->rewrite_copies
			->expects( 'is_copy' )
			->with( $post )
			->andReturnFalse();

		$this->rewrite_copies
			->expects( 'has_copy' )
			->with( $post )
			->andReturnFalse();

		$this->link_builder
			->expects( 'should_links_be_displayed' )
			->with( $post )
			->andReturnFalse();

		$this->link_builder
			->expects( 'build_rewrite_and_republish_link' )
			->with( $post )
			->never();

		$this->assertSame( '', $this->instance->get_rewrite_republish_permalink() );
	}

	/**
	 * Tests the get_check_permalink function when a link is returned.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Block_Editor::get_check_permalink
	 *
	 * @return void
	 */
	public function test_get_check_permalink_successful() {
		$post = Mockery::mock( WP_Post::class );
		$url  = 'http://basic.wordpress.test/wp-admin/admin.php?action=duplicate_post_check_changes&post=201&_wpnonce=5e7abf68c9';

		Monkey\Functions\expect( '\get_post' )
			->andReturn( $post );

		$this->rewrite_copies
			->expects( 'is_copy' )
			->with( $post )
			->andReturnTrue();

		$this->link_builder
			->expects( 'build_check_link' )
			->with( $post )
			->andReturn( $url );

		$this->assertSame( $url, $this->instance->get_check_permalink() );
	}

	/**
	 * Tests the get_check_permalink function when the post is not intended for
	 * Rewrite & Republish.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Block_Editor::get_check_permalink
	 *
	 * @return void
	 */
	public function test_get_check_permalink_not_rewrite_and_republish() {
		$post = Mockery::mock( WP_Post::class );

		Monkey\Functions\expect( '\get_post' )
			->andReturn( $post );

		$this->rewrite_copies
			->expects( 'is_copy' )
			->with( $post )
			->andReturnFalse();

		$this->link_builder
			->expects( 'build_check_link' )
			->with( $post )
			->never();

		$this->assertSame( '', $this->instance->get_check_permalink() );
	}

	/**
	 * Tests the successful get_original_post_edit_url.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Block_Editor::get_original_post_edit_url
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	public function test_get_original_post_edit_url_successful() {
		$utils       = Mockery::mock( 'alias:\Yoast\WP\Duplicate_Post\Utils' );
		$post        = Mockery::mock( WP_Post::class );
		$post->ID    = 128;
		$original_id = 64;
		$nonce       = '12345678';

		Monkey\Functions\expect( '\get_post' )
			->andReturn( $post );

		$this->rewrite_copies
			->expects( 'is_copy' )
			->with( $post )
			->andReturnTrue();

		$utils
			->expects( 'get_original_post_id' )
			->with( $post->ID )
			->andReturn( $original_id );

		Monkey\Functions\expect( '\admin_url' )
			->andReturnUsing(
				static function ( $query_string ) {
					return 'http://basic.wordpress.test/wp-admin/' . $query_string;
				},
			);

		Monkey\Functions\expect( '\wp_create_nonce' )
			->with( 'dp-republish' )
			->andReturn( $nonce );

		Monkey\Functions\expect( '\add_query_arg' )
			->andReturnUsing(
				static function ( $arguments, $query_string ) {
					foreach ( $arguments as $key => $value ) {
						$query_string .= '&' . $key . '=' . $value;
					}

					return $query_string;
				},
			);

		$this->assertSame(
			'http://basic.wordpress.test/wp-admin/post.php?action=edit&post=64&dprepublished=1&dpcopy=128&dpnonce=12345678',
			$this->instance->get_original_post_edit_url(),
		);
	}

	/**
	 * Tests the unsuccessful get_original_post_edit_url when the post is not a Rewrite & Republish copy.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Block_Editor::get_original_post_edit_url
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	public function test_get_original_post_edit_url_not_rewrite_and_republish() {
		$post     = Mockery::mock( WP_Post::class );
		$post->ID = 128;

		Monkey\Functions\expect( '\get_post' )
			->andReturn( $post );

		$this->rewrite_copies
			->expects( 'is_copy' )
			->with( $post )
			->andReturnFalse();

		$this->assertSame(
			'',
			$this->instance->get_original_post_edit_url(),
		);
	}

	/**
	 * Tests the get_original_post_edit_url when there is no post.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Block_Editor::get_original_post_edit_url
	 *
	 * @return void
	 */
	public function test_get_original_post_edit_url_no_post() {
		Monkey\Functions\expect( '\get_post' )
			->andReturnNull();

		$this->assertSame(
			'',
			$this->instance->get_original_post_edit_url(),
		);
	}

	/**
	 * Tests the get_original_post_edit_url function when there is no original.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Block_Editor::get_original_post_edit_url
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	public function test_get_original_post_edit_url_no_original() {
		$utils       = Mockery::mock( 'alias:\Yoast\WP\Duplicate_Post\Utils' );
		$post        = Mockery::mock( WP_Post::class );
		$post->ID    = 128;
		$original_id = '';

		Monkey\Functions\expect( '\get_post' )
			->andReturn( $post );

		$this->rewrite_copies
			->expects( 'is_copy' )
			->with( $post )
			->andReturnTrue();

		$utils
			->expects( 'get_original_post_id' )
			->with( $post->ID )
			->andReturn( $original_id );

		$this->assertSame(
			'',
			$this->instance->get_original_post_edit_url(),
		);
	}

	/**
	 * Tests the hiding of the Elementor post status field.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Block_Editor::hide_elementor_post_status
	 *
	 * @return void
	 */
	public function test_hide_elementor_post_status() {
		$post = Mockery::mock( WP_Post::class );

		Monkey\Functions\expect( '\get_post' )
			->andReturn( $post );

		$this->rewrite_copies
			->expects( 'is_copy' )
			->with( $post )
			->once()
			->andReturnTrue();

		Monkey\Functions\expect( '\wp_add_inline_style' )
			->with(
				'elementor-editor',
				'.elementor-control-post_status { display: none !important; }',
			);

		$this->instance->hide_elementor_post_status();
	}

	/**
	 * Tests the hiding of the Elementor post status field doesn't trigger on normal posts.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Block_Editor::hide_elementor_post_status
	 *
	 * @return void
	 */
	public function test_dont_remove_elementor_post_status() {
		$post = Mockery::mock( WP_Post::class );

		Monkey\Functions\expect( '\get_post' )
			->andReturn( $post );

		$this->rewrite_copies
			->expects( 'is_copy' )
			->with( $post )
			->once()
			->andReturnFalse();

		Monkey\Functions\expect( '\wp_add_inline_style' )
			->never();

		$this->instance->hide_elementor_post_status();
	}
}
