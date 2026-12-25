<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit\Watchers;

use Brain\Monkey;
use Mockery;
use WP_Post;
use Yoast\WP\Duplicate_Post\Rewrite_Copies;
use Yoast\WP\Duplicate_Post\Tests\Unit\TestCase;
use Yoast\WP\Duplicate_Post\UI\Edit_Screen;
use Yoast\WP\Duplicate_Post\Watchers\Original_Post_Watcher;

/**
 * Test the Original_Post_Watcher class.
 */
final class Original_Post_Watcher_Test extends TestCase {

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

		$this->rewrite_copies = Mockery::mock( Rewrite_Copies::class );
		$this->edit_screen    = Mockery::mock( Edit_Screen::class );

		$this->instance = new Original_Post_Watcher( $this->rewrite_copies, $this->edit_screen );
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

		$this->rewrite_copies
			->expects( 'is_copy' )
			->with( $post )
			->andReturnTrue();

		Monkey\Functions\when( 'get_post' )->alias(
			static function ( $post_or_id = null ) use ( $post, $original ) {
				return ( $post_or_id === 7 ) ? $original : $post;
			},
		);

		Monkey\Functions\when( 'get_post_meta' )->alias(
			static function ( $post_id, $key, $single ) {
				$stored = [
					'_dp_original'          => '7',
					'_dp_creation_date_gmt' => '2020-12-01 12:35:55',
				];

				return ( $post_id === 123 && $single === true ) ? $stored[ $key ] : null;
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
	 * @covers \Yoast\WP\Duplicate_Post\Watchers\Original_Post_Watcher::register_hooks
	 *
	 * @return void
	 */
	public function test_register_hooks() {
		$this->instance->register_hooks();

		$this->assertNotFalse( \has_action( 'admin_notices', [ $this->instance, 'add_admin_notice' ] ), 'Does not have expected admin_notices action' );
		$this->assertNotFalse( \has_action( 'enqueue_block_editor_assets', [ $this->instance, 'add_block_editor_notice' ] ), 'Does not have expected enqueue_block_editor_assets action' );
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
			->andReturn( $post );

		$this->rewrite_copies
			->expects( 'is_copy' )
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
}
