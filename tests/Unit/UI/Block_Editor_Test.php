<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit\UI;

use Brain\Monkey;
use Mockery;
use WP_Post;
use Yoast\WP\Duplicate_Post\Copy_Links;
use Yoast\WP\Duplicate_Post\Plugin_Options;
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
	 * The data that the scripts receive for a post that is no copy and has no copy.
	 *
	 * @var array<string, int|string|bool|array<string, string>|null>
	 */
	private const JS_OBJECT = [
		'postId'                  => 123,
		'newDraftLink'            => 'http://fakeu.rl/new_draft',
		'rewriteAndRepublishLink' => 'http://fakeu.rl/rewrite_and_republish',
		'showLinks'               => [
			'new_draft'         => '1',
			'clone'             => '1',
			'rewrite_republish' => '1',
		],
		'showLinksIn'             => [
			'row'         => '1',
			'adminbar'    => '1',
			'submitbox'   => '1',
			'bulkactions' => '1',
		],
		'rewriting'               => 0,
		'originalEditURL'         => '',
		'showOriginalMetaBox'     => false,
		'originalItem'            => null,
	];

	/**
	 * Holds the object to create the action link to duplicate.
	 *
	 * @var Link_Builder|Mockery\MockInterface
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

		$this->link_builder  = Mockery::mock( Link_Builder::class );
		$this->copy_links    = Mockery::mock( Copy_Links::class );
		$this->edit_screen   = Mockery::mock( Edit_Screen::class );
		$this->asset_manager = Mockery::mock( Asset_Manager::class );

		$this->instance = new Block_Editor(
			$this->link_builder,
			$this->copy_links,
			$this->edit_screen,
			$this->asset_manager,
			$this->plugin_options,
		);
	}

	/**
	 * Stubs what the class reads about the current post.
	 *
	 * Without changes it is the edit screen of the post 123. The post is no copy and has no copy, and the links
	 * are displayed for it. The links that make a copy follow the other links, unless "show_copy_links" says otherwise.
	 *
	 * @param array<string, bool|string|int> $changes What is different from that.
	 *
	 * @return void
	 */
	private function stub_current_post( array $changes = [] ) {
		$state = ( $changes + [
			'is_edit_post'            => true,
			'is_new_post'             => false,
			'has_post'                => true,
			'is_copy'                 => false,
			'has_copy'                => false,
			'show_links'              => true,
			'original_id'             => '',
			'can_edit_original'       => true,
			'show_original_meta_box'  => '0',
			'rewrite_copy_status'     => null,
			'can_edit_rewrite_copy'   => true,
			'is_another_post_current' => false,
			'post_status'             => 'draft',
		] );

		$post = null;
		if ( $state['has_post'] ) {
			$post              = Mockery::mock( WP_Post::class );
			$post->ID          = 123;
			$post->post_status = $state['post_status'];
		}

		$original     = Mockery::mock( WP_Post::class );
		$original->ID = 64;

		$current_post = $post;
		if ( $state['is_another_post_current'] ) {
			$current_post     = Mockery::mock( WP_Post::class );
			$current_post->ID = 789;
		}

		$rewrite_copy = null;
		if ( $state['rewrite_copy_status'] !== null ) {
			$rewrite_copy              = Mockery::mock( WP_Post::class );
			$rewrite_copy->ID          = 456;
			$rewrite_copy->post_status = $state['rewrite_copy_status'];
		}

		$this->edit_screen->allows( 'is_edit_post' )->andReturn( $state['is_edit_post'] );
		$this->edit_screen->allows( 'is_new_post' )->andReturn( $state['is_new_post'] );

		Monkey\Functions\when( '\get_post' )->alias(
			static function ( $post_or_id = null ) use ( $post, $original, $current_post ) {
				if ( empty( $post_or_id ) ) {
					return $current_post;
				}

				return ( [
					64  => $original,
					123 => $post,
				][ $post_or_id ] ?? null );
			},
		);

		$this->copy_links->allows( 'is_rewrite_copy' )->with( $post )->andReturn( $state['is_copy'] );
		$this->copy_links->allows( 'has_rewrite_copy' )->with( $post )->andReturn( $state['has_copy'] );
		$this->copy_links->allows( 'get_rewrite_copy' )->with( $post )->andReturn( $rewrite_copy );
		$this->copy_links->allows( 'get_original_id' )->with( 123 )->andReturn( (int) $state['original_id'] );
		$this->copy_links->allows( 'get_original' )->with( $post )->andReturn( ( $state['original_id'] === '' ) ? null : $original );

		$this->link_builder->allows( 'should_links_be_displayed' )->with( $post )->andReturn( $state['show_links'] );
		$this->link_builder->allows( 'should_copy_links_be_displayed' )->with( $post )->andReturn( ( $state['show_copy_links'] ?? $state['show_links'] ) );
		$this->link_builder->allows( 'build_new_draft_link' )->with( $post )->andReturn( 'http://fakeu.rl/new_draft' );
		$this->link_builder->allows( 'build_rewrite_and_republish_link' )->with( $post )->andReturn( 'http://fakeu.rl/rewrite_and_republish' );
		$this->link_builder->allows( 'build_check_link' )->with( $post )->andReturn( 'http://fakeu.rl/check' );

		$this->plugin_options->allows( 'get' )->with( 'duplicate_post_show_link' )->andReturn( self::JS_OBJECT['showLinks'] );
		$this->plugin_options->allows( 'get' )->with( 'duplicate_post_show_link_in' )->andReturn( self::JS_OBJECT['showLinksIn'] );
		$this->plugin_options->allows( 'get' )->with( 'duplicate_post_show_original_meta_box' )->andReturn( $state['show_original_meta_box'] );

		Monkey\Functions\when( '\get_edit_post_link' )->alias(
			static function ( $post_id, $context ) use ( $state ) {
				// The answer is null when the current user cannot edit the post.
				if ( $post_id === 456 && $context === 'raw' && $state['can_edit_rewrite_copy'] ) {
					return 'http://fakeu.rl/rewrite-copy-edit';
				}

				return ( $post_id === 64 && $context === 'raw' && $state['can_edit_original'] ) ? 'http://fakeu.rl/original-edit' : null;
			},
		);

		Monkey\Functions\when( '\get_option' )->returnArg();
		Monkey\Functions\when( '\get_the_time' )->alias(
			static function ( $format, $dated_post ) use ( $rewrite_copy ) {
				if ( $dated_post !== $rewrite_copy ) {
					return 'the time of another post';
				}

				return ( $format === 'date_format' ) ? 'December 30, 2026' : '10:00 am';
			},
		);

		Monkey\Functions\when( '\current_user_can' )->alias(
			static function ( $capability, $post_id ) use ( $state ) {
				return ( $capability === 'edit_post' && $post_id === 64 && $state['can_edit_original'] );
			},
		);

		Monkey\Functions\when( '\get_permalink' )->justReturn( 'http://fakeu.rl/original-view' );
		Monkey\Functions\when( '\_draft_or_post_title' )->justReturn( 'Tom &amp; Jerry' );
		Monkey\Functions\when( '\esc_url_raw' )->returnArg();
		Monkey\Functions\when( '\wp_create_nonce' )->alias(
			static function ( $action ) {
				return ( $action === 'dp-republish' ) ? '12345678' : 'a nonce for another action';
			},
		);

		Monkey\Functions\when( '\admin_url' )->alias(
			static function ( $path ) {
				return 'http://basic.wordpress.test/wp-admin/' . $path;
			},
		);

		Monkey\Functions\when( '\add_query_arg' )->alias(
			static function ( $arguments, $url ) {
				foreach ( $arguments as $key => $value ) {
					$url .= '&' . $key . '=' . $value;
				}

				return $url;
			},
		);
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
			Copy_Links::class,
			$this->getPropertyValue( $this->instance, 'copy_links' ),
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

		$this->assertFalse( \has_filter( 'elementor/document/config' ), 'The filter of Elementor is attached on a site without Elementor.' );
	}

	/**
	 * Tests that the data about each page is added for Elementor on a site with Elementor.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Block_Editor::register_hooks
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	public function test_register_hooks_with_elementor() {
		$this->activate_elementor();

		Monkey\Filters\expectAdded( 'elementor/document/config' )
			->once()
			->with( [ $this->instance, 'add_page_data_to_elementor_config' ], 10, 2 );

		$this->instance->register_hooks();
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

		$this->copy_links
			->allows( 'is_rewrite_copy' )
			->with( $post )
			->andReturn( $original['is_rewrite_and_republish_copy'] );

		$this->copy_links
			->allows( 'has_rewrite_copy' )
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
	 * Tests which data the scripts of the block editor receive for each state of the current post.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Block_Editor::enqueue_block_editor_scripts
	 * @covers \Yoast\WP\Duplicate_Post\UI\Block_Editor::generate_js_object
	 * @covers \Yoast\WP\Duplicate_Post\UI\Block_Editor::get_new_draft_url
	 * @covers \Yoast\WP\Duplicate_Post\UI\Block_Editor::get_rewrite_url
	 * @covers \Yoast\WP\Duplicate_Post\UI\Block_Editor::get_check_changes_url
	 * @covers \Yoast\WP\Duplicate_Post\UI\Block_Editor::get_original_edit_url
	 *
	 * @dataProvider provide_post_states
	 *
	 * @param array<string, bool|string|int>                            $changes          What is different from a post that is no copy and has no copy.
	 * @param array<string, int|string|bool|array<string, string>|null> $expected         What is different in the data for the edit script.
	 * @param array<string, string>|null                                $expected_strings The data for the strings script, null when it is not loaded.
	 *
	 * @return void
	 */
	public function test_enqueue_block_editor_scripts( $changes, $expected, $expected_strings ) {
		$this->stub_current_post( $changes );

		$this->asset_manager
			->expects( 'enqueue_styles' )
			->once();

		$this->asset_manager
			->expects( 'enqueue_edit_script' )
			->once()
			->andReturnUsing(
				function ( $edit_js_object ) use ( $expected ) {
					$this->assertSame( \array_merge( self::JS_OBJECT, $expected ), $edit_js_object );
				},
			);

		if ( $expected_strings === null ) {
			$this->asset_manager
				->expects( 'enqueue_strings_script' )
				->never();
		}
		else {
			$this->asset_manager
				->expects( 'enqueue_strings_script' )
				->once()
				->with( $expected_strings );
		}

		$this->instance->enqueue_block_editor_scripts();
	}

	/**
	 * Provides states of the current post, with the data that the scripts receive.
	 *
	 * @return array<string, array<string, array<string, int|string|bool|array<string, string>|null>|null>>
	 */
	public static function provide_post_states() {
		$original_item     = [
			'editUrl' => 'http://fakeu.rl/original-edit',
			'viewUrl' => 'http://fakeu.rl/original-view',
			'title'   => 'Tom & Jerry',
			'canEdit' => true,
		];
		$original_edit_url = 'http://basic.wordpress.test/wp-admin/post.php?action=edit&post=64&dprepublished=1&dpcopy=123&dpnonce=12345678';
		$check_link        = [ 'checkLink' => 'http://fakeu.rl/check' ];

		return [
			'a post' => [
				'changes'          => [],
				'expected'         => [],
				'expected_strings' => null,
			],
			'the screen for a new post' => [
				'changes'          => [
					'is_edit_post' => false,
					'is_new_post'  => true,
				],
				'expected'         => [],
				'expected_strings' => null,
			],
			'a post without links' => [
				'changes'          => [ 'show_links' => false ],
				'expected'         => [
					'newDraftLink'            => '',
					'rewriteAndRepublishLink' => '',
				],
				'expected_strings' => null,
			],
			'a post without the links that make a copy' => [
				'changes'          => [ 'show_copy_links' => false ],
				'expected'         => [ 'newDraftLink' => '' ],
				'expected_strings' => null,
			],
			'a post that has a Rewrite & Republish copy' => [
				'changes'          => [ 'has_copy' => true ],
				'expected'         => [ 'rewriteAndRepublishLink' => '' ],
				'expected_strings' => null,
			],
			'a copy that is not for Rewrite & Republish' => [
				'changes'          => [ 'original_id' => '64' ],
				'expected'         => [ 'originalItem' => $original_item ],
				'expected_strings' => null,
			],
			'the setting for the metabox with the original is on' => [
				'changes'          => [ 'show_original_meta_box' => '1' ],
				'expected'         => [ 'showOriginalMetaBox' => true ],
				'expected_strings' => null,
			],
			'a Rewrite & Republish copy' => [
				'changes'          => [
					'is_copy'     => true,
					'show_links'  => false,
					'original_id' => '64',
				],
				'expected'         => [
					'newDraftLink'            => '',
					'rewriteAndRepublishLink' => '',
					'rewriting'               => 1,
					'originalEditURL'         => $original_edit_url,
					'originalItem'            => $original_item,
				],
				'expected_strings' => $check_link,
			],
			'a Rewrite & Republish copy for which the links are displayed' => [
				'changes'          => [
					'is_copy'     => true,
					'original_id' => '64',
				],
				'expected'         => [
					'rewriteAndRepublishLink' => '',
					'rewriting'               => 1,
					'originalEditURL'         => $original_edit_url,
					'originalItem'            => $original_item,
				],
				'expected_strings' => $check_link,
			],
			'a Rewrite & Republish copy without a stored original' => [
				'changes'          => [
					'is_copy'    => true,
					'show_links' => false,
				],
				'expected'         => [
					'newDraftLink'            => '',
					'rewriteAndRepublishLink' => '',
					'rewriting'               => 1,
				],
				'expected_strings' => $check_link,
			],
			'a Rewrite & Republish copy of an original that the user cannot edit' => [
				'changes'          => [
					'is_copy'           => true,
					'show_links'        => false,
					'original_id'       => '64',
					'can_edit_original' => false,
				],
				'expected'         => [
					'newDraftLink'            => '',
					'rewriteAndRepublishLink' => '',
					'rewriting'               => 1,
					'originalEditURL'         => $original_edit_url,
					'originalItem'            => [
						'editUrl' => '',
						'viewUrl' => 'http://fakeu.rl/original-view',
						'title'   => 'Tom & Jerry',
						'canEdit' => false,
					],
				],
				'expected_strings' => $check_link,
			],
		];
	}

	/**
	 * Tests that no script and no style is loaded without a post, and outside the two screens of the editor.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Block_Editor::enqueue_block_editor_scripts
	 *
	 * @dataProvider provide_requests_without_scripts
	 *
	 * @param array<string, bool> $changes What is different from the edit screen of a post.
	 *
	 * @return void
	 */
	public function test_enqueue_block_editor_scripts_loads_nothing( $changes ) {
		$this->stub_current_post( $changes );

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
	 * Provides requests on which the block editor scripts are not loaded.
	 *
	 * @return array<string, array<array<string, bool>>>
	 */
	public static function provide_requests_without_scripts() {
		return [
			'no post' => [ [ 'has_post' => false ] ],
			'neither the edit screen nor the new post screen' => [ [ 'is_edit_post' => false ] ],
		];
	}

	/**
	 * Tests which data the Elementor script receives.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Block_Editor::enqueue_elementor_script
	 * @covers \Yoast\WP\Duplicate_Post\UI\Block_Editor::generate_js_object
	 * @covers \Yoast\WP\Duplicate_Post\UI\Block_Editor::get_new_draft_url
	 * @covers \Yoast\WP\Duplicate_Post\UI\Block_Editor::get_rewrite_url
	 * @covers \Yoast\WP\Duplicate_Post\UI\Block_Editor::get_check_changes_url
	 * @covers \Yoast\WP\Duplicate_Post\UI\Block_Editor::get_original_edit_url
	 *
	 * @return void
	 */
	public function test_enqueue_elementor_script() {
		$this->stub_current_post(
			[
				'is_copy'     => true,
				'show_links'  => false,
				'original_id' => '64',
			],
		);

		$this->asset_manager
			->expects( 'enqueue_elementor_script' )
			->once()
			->andReturnUsing(
				function ( $edit_js_object ) {
					$this->assertSame( 123, $edit_js_object['postId'] );
					$this->assertSame( 1, $edit_js_object['rewriting'] );
					$this->assertSame( 'http://basic.wordpress.test/wp-admin/post.php?action=edit&post=64&dprepublished=1&dpcopy=123&dpnonce=12345678', $edit_js_object['originalEditURL'] );
				},
			);

		$this->instance->enqueue_elementor_script();
	}

	/**
	 * Tests that the Elementor script receives the same data for a post that has a rewrite copy as the block editor does.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Block_Editor::enqueue_elementor_script
	 *
	 * @return void
	 */
	public function test_enqueue_elementor_script_for_a_post_with_a_rewrite_copy() {
		$this->stub_current_post(
			[
				'has_copy'            => true,
				'rewrite_copy_status' => 'draft',
			],
		);

		$this->asset_manager
			->expects( 'enqueue_elementor_script' )
			->once()
			->andReturnUsing(
				function ( $edit_js_object ) {
					$this->assertSame( \array_merge( self::JS_OBJECT, [ 'rewriteAndRepublishLink' => '' ] ), $edit_js_object );
				},
			);

		$this->instance->enqueue_elementor_script();
	}

	/**
	 * Tests which data Elementor receives about a page that is not the current post, next to the data that is there already.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Block_Editor::add_page_data_to_elementor_config
	 * @covers \Yoast\WP\Duplicate_Post\UI\Block_Editor::get_original_edit_url
	 * @covers \Yoast\WP\Duplicate_Post\UI\Block_Editor::get_rewrite_copy_warning
	 *
	 * @dataProvider provide_elementor_pages
	 *
	 * @param array<string, bool|string|null>                       $changes  What is different from a post that is no copy and has no copy.
	 * @param array<string, bool|string|array<string, string>|null> $expected What is different in the data from that of such a post.
	 *
	 * @return void
	 */
	public function test_add_page_data_to_elementor_config( $changes, $expected ) {
		$this->stub_translations_of_the_plugin();
		$this->stub_current_post( ( $changes + [ 'is_another_post_current' => true ] ) );

		$this->assertSame(
			[
				'container'     => 'body',
				'duplicatePost' => \array_merge(
					[
						'rewriting'          => false,
						'originalEditURL'    => '',
						'rewriteCopyWarning' => null,
						'republishText'      => null,
					],
					$expected,
				),
			],
			$this->instance->add_page_data_to_elementor_config( [ 'container' => 'body' ], 123 ),
		);
	}

	/**
	 * Provides the states of a page with the data for each.
	 *
	 * @return array<string, array<string, array<string, bool|string|array<string, string>|null>>>
	 */
	public static function provide_elementor_pages() {
		return [
			'a normal page' => [
				'changes'  => [],
				'expected' => [],
			],
			'a rewrite copy' => [
				'changes'  => [
					'is_copy'     => true,
					'original_id' => '64',
				],
				'expected' => [
					'rewriting'       => true,
					'originalEditURL' => 'http://basic.wordpress.test/wp-admin/post.php?action=edit&post=64&dprepublished=1&dpcopy=123&dpnonce=12345678',
					'republishText'   => 'translated: Republish',
				],
			],
			'a rewrite copy that is pending review' => [
				'changes'  => [
					'is_copy'     => true,
					'original_id' => '64',
					'post_status' => 'pending',
				],
				'expected' => [
					'rewriting'       => true,
					'originalEditURL' => 'http://basic.wordpress.test/wp-admin/post.php?action=edit&post=64&dprepublished=1&dpcopy=123&dpnonce=12345678',
					'republishText'   => 'translated: Republish',
				],
			],
			'a scheduled rewrite copy' => [
				'changes'  => [
					'is_copy'     => true,
					'original_id' => '64',
					'post_status' => 'future',
				],
				'expected' => [
					'rewriting'       => true,
					'originalEditURL' => 'http://basic.wordpress.test/wp-admin/post.php?action=edit&post=64&dprepublished=1&dpcopy=123&dpnonce=12345678',
				],
			],
			'a scheduled page that is no copy' => [
				'changes'  => [ 'post_status' => 'future' ],
				'expected' => [],
			],
			'an original with a rewrite copy in the trash' => [
				'changes'  => [
					'has_copy'            => true,
					'rewrite_copy_status' => 'trash',
				],
				'expected' => [],
			],
			'an original with a scheduled rewrite copy' => [
				'changes'  => [
					'has_copy'            => true,
					'rewrite_copy_status' => 'future',
				],
				'expected' => [
					'rewriteCopyWarning' => [
						'text'     => 'translated: A duplicate is scheduled to replace this post on December 30, 2026 at 10:00 am.',
						'linkText' => 'translated: Edit the duplicate',
						'url'      => 'http://fakeu.rl/rewrite-copy-edit',
					],
				],
			],
			'an original with a draft rewrite copy' => [
				'changes'  => [
					'has_copy'            => true,
					'rewrite_copy_status' => 'draft',
				],
				'expected' => [
					'rewriteCopyWarning' => [
						'text'     => 'translated: Changes you make here will be replaced when the duplicate is republished.',
						'linkText' => 'translated: Edit the duplicate',
						'url'      => 'http://fakeu.rl/rewrite-copy-edit',
					],
				],
			],
			'an original with a rewrite copy that the user cannot edit' => [
				'changes'  => [
					'has_copy'              => true,
					'rewrite_copy_status'   => 'draft',
					'can_edit_rewrite_copy' => false,
				],
				'expected' => [
					'rewriteCopyWarning' => [
						'text'     => 'translated: Changes you make here will be replaced when the duplicate is republished.',
						'linkText' => 'translated: Edit the duplicate',
						'url'      => '',
					],
				],
			],
		];
	}

	/**
	 * Tests that the data for Elementor stays as it is for an ID that no post has.
	 *
	 * WordPress answers with the current post when it is asked for the post 0.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Block_Editor::add_page_data_to_elementor_config
	 *
	 * @dataProvider provide_ids_without_a_post
	 *
	 * @param int $post_id The ID.
	 *
	 * @return void
	 */
	public function test_add_page_data_to_elementor_config_without_a_post( $post_id ) {
		$this->stub_current_post();

		$this->assertSame(
			[ 'container' => 'body' ],
			$this->instance->add_page_data_to_elementor_config( [ 'container' => 'body' ], $post_id ),
		);
	}

	/**
	 * Provides IDs that no post has.
	 *
	 * @return array<string, array<int>>
	 */
	public static function provide_ids_without_a_post() {
		return [
			'an unknown ID' => [ 999 ],
			'no ID'         => [ 0 ],
		];
	}

	/**
	 * Tests that the Elementor script is not loaded without a post.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Block_Editor::enqueue_elementor_script
	 *
	 * @return void
	 */
	public function test_enqueue_elementor_script_without_a_post() {
		$this->stub_current_post( [ 'has_post' => false ] );

		$this->asset_manager
			->expects( 'enqueue_elementor_script' )
			->never();

		$this->instance->enqueue_elementor_script();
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
			->once()
			->withNoArgs()
			->andReturn( $post );

		$this->copy_links
			->expects( 'is_rewrite_copy' )
			->with( $post )
			->once()
			->andReturnTrue();

		Monkey\Functions\expect( '\wp_add_inline_style' )
			->once()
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
			->once()
			->withNoArgs()
			->andReturn( $post );

		$this->copy_links
			->expects( 'is_rewrite_copy' )
			->with( $post )
			->once()
			->andReturnFalse();

		Monkey\Functions\expect( '\wp_add_inline_style' )
			->never();

		$this->instance->hide_elementor_post_status();
	}

	/**
	 * Tests that the deprecated method still gives other code the address for the current post.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Block_Editor::get_original_post_edit_url
	 * @covers \Yoast\WP\Duplicate_Post\UI\Block_Editor::get_original_edit_url
	 *
	 * @return void
	 */
	public function test_get_original_post_edit_url() {
		$this->stub_current_post(
			[
				'is_copy'     => true,
				'original_id' => '64',
			],
		);

		Monkey\Functions\expect( '_deprecated_function' )
			->once()
			->with( Block_Editor::class . '::get_original_post_edit_url', 'Yoast Duplicate Post 4.8' );

		$this->assertSame(
			'http://basic.wordpress.test/wp-admin/post.php?action=edit&post=64&dprepublished=1&dpcopy=123&dpnonce=12345678',
			$this->instance->get_original_post_edit_url(),
		);
	}
}
