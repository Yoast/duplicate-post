<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit\Watchers;

use Brain\Monkey;
use Mockery;
use WP_Post;
use Yoast\WP\Duplicate_Post\Copy_Links;
use Yoast\WP\Duplicate_Post\Tests\Unit\TestCase;
use Yoast\WP\Duplicate_Post\UI\Edit_Screen;
use Yoast\WP\Duplicate_Post\Watchers\Original_Post_Watcher;

/**
 * Test the Original_Post_Watcher class.
 */
final class Original_Post_Watcher_Test extends TestCase {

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
	 * The instance.
	 *
	 * @var Original_Post_Watcher
	 */
	protected $instance;

	/**
	 * Sets the instance.
	 *
	 * @return void
	 */
	protected function set_up() {
		parent::set_up();

		$this->copy_links  = Mockery::mock( Copy_Links::class );
		$this->edit_screen = Mockery::mock( Edit_Screen::class );

		$this->instance = new Original_Post_Watcher( $this->copy_links, $this->edit_screen );
	}

	/**
	 * Makes the post a Rewrite & Republish copy that was created on 1 December 2020 at 12:35:55.
	 *
	 * @param WP_Post|Mockery\MockInterface $post              The copy.
	 * @param string                        $original_modified When the original was changed for the last time.
	 *
	 * @return void
	 */
	private function stub_copy_of_an_original( $post, $original_modified ) {
		$post->ID = 123;

		$original                    = Mockery::mock( WP_Post::class );
		$original->post_modified_gmt = $original_modified;

		$this->copy_links
			->expects( 'is_rewrite_copy' )
			->with( $post )
			->andReturnTrue();

		$this->copy_links
			->expects( 'get_original' )
			->with( $post )
			->andReturn( $original );

		Monkey\Functions\when( 'get_post' )->justReturn( $post );

		Monkey\Functions\when( 'get_post_meta' )->alias(
			static function ( $post_id, $key, $single ) {
				return ( $post_id === 123 && $key === '_dp_creation_date_gmt' && $single === true ) ? '2020-12-01 12:35:55' : null;
			},
		);
	}

	/**
	 * Makes the post the only one that has an ID, the ID 123.
	 *
	 * @param WP_Post|Mockery\MockInterface      $post         The post.
	 * @param WP_Post|Mockery\MockInterface|null $current_post The post that WordPress works with.
	 *
	 * @return void
	 */
	private function stub_pages( $post, $current_post = null ) {
		Monkey\Functions\when( 'get_post' )->alias(
			static function ( $post_id = null ) use ( $post, $current_post ) {
				if ( empty( $post_id ) ) {
					return $current_post;
				}

				return ( $post_id === 123 ) ? $post : null;
			},
		);
	}

	/**
	 * Tests the constructor.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Watchers\Original_Post_Watcher::__construct
	 *
	 * @return void
	 */
	public function test_constructor() {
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
	 * @covers \Yoast\WP\Duplicate_Post\Watchers\Original_Post_Watcher::register_hooks
	 *
	 * @return void
	 */
	public function test_register_hooks() {
		$this->instance->register_hooks();

		$this->assertNotFalse( \has_action( 'admin_notices', [ $this->instance, 'add_admin_notice' ] ), 'Does not have expected admin_notices action' );
		$this->assertNotFalse( \has_action( 'enqueue_block_editor_assets', [ $this->instance, 'add_block_editor_notice' ] ), 'Does not have expected enqueue_block_editor_assets action' );
		$this->assertFalse( \has_filter( 'elementor/document/config' ), 'The filter of Elementor is attached on a site without Elementor.' );
	}

	/**
	 * Tests that the warning is added for Elementor on a site with Elementor, after the other data about the page.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Watchers\Original_Post_Watcher::register_hooks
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
			->with( [ $this->instance, 'add_original_changed_warning_to_elementor_config' ], 11, 2 );

		$this->instance->register_hooks();
	}

	/**
	 * Tests the add_admin_notice function on the Classic Editor.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Watchers\Original_Post_Watcher::add_admin_notice
	 * @covers \Yoast\WP\Duplicate_Post\Watchers\Original_Post_Watcher::build_notice_text
	 * @covers \Yoast\WP\Duplicate_Post\Watchers\Original_Post_Watcher::has_original_changed
	 *
	 * @return void
	 */
	public function test_add_admin_notice_classic() {
		$this->stubEscapeFunctions();
		$this->stubTranslationFunctions();

		$post = Mockery::mock( WP_Post::class );

		$this->edit_screen
			->expects( 'is_classic_editor' )
			->andReturnTrue();

		$this->stub_copy_of_an_original( $post, '2020-12-02 11:30:45' );

		$this->instance->add_admin_notice();

		$this->expectOutputString( '<div id="message" class="notice notice-warning is-dismissible fade"><p>The original post has been edited in the meantime. If you click "Republish", this rewritten post will replace the original post.</p></div>' );
	}

	/**
	 * Tests the add_admin_notice function when not on the Classic editor.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Watchers\Original_Post_Watcher::add_admin_notice
	 *
	 * @return void
	 */
	public function test_add_admin_notice_not_classic() {
		$this->edit_screen
			->expects( 'is_classic_editor' )
			->andReturnFalse();

		$this->instance->add_admin_notice();

		$this->expectOutputString( '' );
	}

	/**
	 * Tests the add_admin_notice function when the original has not changed.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Watchers\Original_Post_Watcher::add_admin_notice
	 * @covers \Yoast\WP\Duplicate_Post\Watchers\Original_Post_Watcher::has_original_changed
	 *
	 * @return void
	 */
	public function test_add_admin_notice_original_not_changed() {
		$post = Mockery::mock( WP_Post::class );

		$this->edit_screen
			->expects( 'is_classic_editor' )
			->andReturnTrue();

		Monkey\Functions\expect( '\get_post' )
			->once()
			->withNoArgs()
			->andReturn( $post );

		$this->copy_links
			->expects( 'is_rewrite_copy' )
			->with( $post )
			->andReturnFalse();

		$this->instance->add_admin_notice();

		$this->expectOutputString( '' );
	}

	/**
	 * Tests the add_admin_notice function when the original was changed for the last time before the copy was made.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Watchers\Original_Post_Watcher::add_admin_notice
	 * @covers \Yoast\WP\Duplicate_Post\Watchers\Original_Post_Watcher::has_original_changed
	 *
	 * @dataProvider provide_times_without_a_change
	 *
	 * @param string $original_modified When the original was changed for the last time.
	 *
	 * @return void
	 */
	public function test_add_admin_notice_original_older_than_the_copy( $original_modified ) {
		$post = Mockery::mock( WP_Post::class );

		$this->edit_screen
			->expects( 'is_classic_editor' )
			->andReturnTrue();

		$this->stub_copy_of_an_original( $post, $original_modified );

		$this->instance->add_admin_notice();

		$this->expectOutputString( '' );
	}

	/**
	 * Provides times at which the original was changed, none of them after the copy was made.
	 *
	 * @return array<string, array<string>>
	 */
	public static function provide_times_without_a_change() {
		return [
			'the day before'  => [ '2020-11-30 11:30:45' ],
			'the same second' => [ '2020-12-01 12:35:55' ],
		];
	}

	/**
	 * Tests the add_block_editor_notice function.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Watchers\Original_Post_Watcher::add_block_editor_notice
	 * @covers \Yoast\WP\Duplicate_Post\Watchers\Original_Post_Watcher::build_notice_text
	 * @covers \Yoast\WP\Duplicate_Post\Watchers\Original_Post_Watcher::has_original_changed
	 *
	 * @return void
	 */
	public function test_add_block_editor_notice() {
		$this->stubTranslationFunctions();

		$post = Mockery::mock( WP_Post::class );

		$this->stub_copy_of_an_original( $post, '2020-12-02 11:30:45' );

		$notice = [
			'text'          => 'The original post has been edited in the meantime. If you click "Republish", this rewritten post will replace the original post.',
			'status'        => 'warning',
			'isDismissible' => true,
		];

		Monkey\Functions\expect( '\wp_json_encode' )
			->once()
			->with( $notice )
			->andReturn( '{"text":"notice","status":"warning","isDismissible":true}' );

		Monkey\Functions\expect( '\wp_add_inline_script' )
			->once()
			->with(
				'duplicate_post_edit_script',
				'duplicatePostNotices.has_original_changed_notice = {"text":"notice","status":"warning","isDismissible":true};',
				'before',
			);

		$this->instance->add_block_editor_notice();
	}

	/**
	 * Tests the add_block_editor_notice function when the original has not changed.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Watchers\Original_Post_Watcher::add_block_editor_notice
	 * @covers \Yoast\WP\Duplicate_Post\Watchers\Original_Post_Watcher::has_original_changed
	 *
	 * @return void
	 */
	public function test_add_block_editor_notice_original_not_changed() {
		$post = Mockery::mock( WP_Post::class );

		$this->stub_copy_of_an_original( $post, '2020-12-01 12:35:55' );

		Monkey\Functions\expect( '\wp_json_encode' )
			->never();

		Monkey\Functions\expect( '\wp_add_inline_script' )
			->never();

		$this->instance->add_block_editor_notice();
	}

	/**
	 * Tests that Elementor receives the warning for a copy whose original has changed, next to the data that is there already.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Watchers\Original_Post_Watcher::add_original_changed_warning_to_elementor_config
	 * @covers \Yoast\WP\Duplicate_Post\Watchers\Original_Post_Watcher::build_notice_text
	 * @covers \Yoast\WP\Duplicate_Post\Watchers\Original_Post_Watcher::has_original_changed
	 *
	 * @return void
	 */
	public function test_add_original_changed_warning_to_elementor_config() {
		$this->stub_translations_of_the_plugin();

		$post = Mockery::mock( WP_Post::class );

		$this->stub_copy_of_an_original( $post, '2020-12-02 11:30:45' );
		$this->stub_pages( $post );

		$this->assertSame(
			[
				'container'     => 'body',
				'duplicatePost' => [
					'rewriting'              => true,
					'originalChangedWarning' => [
						'text' => 'translated: The original post has been edited in the meantime. If you click "Republish", this rewritten post will replace the original post.',
					],
				],
			],
			$this->instance->add_original_changed_warning_to_elementor_config(
				[
					'container'     => 'body',
					'duplicatePost' => [ 'rewriting' => true ],
				],
				123,
			),
		);
	}

	/**
	 * Tests that the data for Elementor stays as it is for a copy whose original was changed for the last time before the copy was made.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Watchers\Original_Post_Watcher::add_original_changed_warning_to_elementor_config
	 * @covers \Yoast\WP\Duplicate_Post\Watchers\Original_Post_Watcher::has_original_changed
	 *
	 * @dataProvider provide_times_without_a_change
	 *
	 * @param string $original_modified When the original was changed for the last time.
	 *
	 * @return void
	 */
	public function test_elementor_config_original_older_than_the_copy( $original_modified ) {
		$post = Mockery::mock( WP_Post::class );

		$this->stub_copy_of_an_original( $post, $original_modified );
		$this->stub_pages( $post );

		$config = [ 'duplicatePost' => [ 'rewriting' => true ] ];

		$this->assertSame( $config, $this->instance->add_original_changed_warning_to_elementor_config( $config, 123 ) );
	}

	/**
	 * Tests that the data for Elementor stays as it is for a page that is no copy.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Watchers\Original_Post_Watcher::add_original_changed_warning_to_elementor_config
	 * @covers \Yoast\WP\Duplicate_Post\Watchers\Original_Post_Watcher::has_original_changed
	 *
	 * @return void
	 */
	public function test_elementor_config_of_a_normal_page() {
		$post = Mockery::mock( WP_Post::class );

		$this->stub_pages( $post );
		$this->copy_links
			->expects( 'is_rewrite_copy' )
			->with( $post )
			->andReturnFalse();

		$config = [ 'duplicatePost' => [ 'rewriting' => false ] ];

		$this->assertSame( $config, $this->instance->add_original_changed_warning_to_elementor_config( $config, 123 ) );
	}

	/**
	 * Tests that the data for Elementor stays as it is when it has no usable entry of the plugin, or when no post has the ID.
	 *
	 * The current post is a copy whose original has changed. WordPress answers with it when it is asked for the post 0.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Watchers\Original_Post_Watcher::add_original_changed_warning_to_elementor_config
	 *
	 * @dataProvider provide_elementor_configs_without_a_warning
	 *
	 * @param array<string, array<string, bool>|string|null> $config  The data that Elementor loads for the page.
	 * @param int                                            $post_id The ID of the page.
	 *
	 * @return void
	 */
	public function test_elementor_config_stays_as_it_is( $config, $post_id ) {
		$this->stubTranslationFunctions();

		$post                        = Mockery::mock( WP_Post::class );
		$post->ID                    = 123;
		$original                    = Mockery::mock( WP_Post::class );
		$original->post_modified_gmt = '2020-12-02 11:30:45';

		$this->copy_links->allows( 'is_rewrite_copy' )->andReturnTrue();
		$this->copy_links->allows( 'get_original' )->andReturn( $original );
		Monkey\Functions\when( 'get_post_meta' )->justReturn( '2020-12-01 12:35:55' );
		$this->stub_pages( $post, $post );

		$this->assertSame( $config, $this->instance->add_original_changed_warning_to_elementor_config( $config, $post_id ) );
	}

	/**
	 * Provides data for Elementor to which no warning can be added, with the ID of the page.
	 *
	 * @return array<string, array<string, array<string, array<string, bool>|string|null>|int>>
	 */
	public static function provide_elementor_configs_without_a_warning() {
		return [
			'no entry of the plugin' => [
				'config'  => [ 'container' => 'body' ],
				'post_id' => 123,
			],
			'an entry that is no list' => [
				'config'  => [ 'duplicatePost' => 'text' ],
				'post_id' => 123,
			],
			'an unknown ID' => [
				'config'  => [ 'duplicatePost' => [ 'rewriting' => true ] ],
				'post_id' => 999,
			],
			'no ID' => [
				'config'  => [ 'duplicatePost' => [ 'rewriting' => true ] ],
				'post_id' => 0,
			],
		];
	}
}
