<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit\Watchers;

use Brain\Monkey;
use Mockery;
use WP_Post;
use Yoast\WP\Duplicate_Post\Permissions_Helper;
use Yoast\WP\Duplicate_Post\Rewrite_Copies;
use Yoast\WP\Duplicate_Post\Tests\Unit\TestCase;
use Yoast\WP\Duplicate_Post\Watchers\Copied_Post_Watcher;

/**
 * Test the Copied_Post_Watcher class.
 */
final class Copied_Post_Watcher_Test extends TestCase {

	/**
	 * The relationship between a post and its Rewrite & Republish copy.
	 *
	 * @var Rewrite_Copies|Mockery\MockInterface
	 */
	protected $rewrite_copies;

	/**
	 * Holds the permissions helper.
	 *
	 * @var Permissions_Helper
	 */
	protected $permissions_helper;

	/**
	 * The instance.
	 *
	 * @var Copied_Post_Watcher
	 */
	protected $instance;

	/**
	 * Sets the instance.
	 *
	 * @return void
	 */
	protected function set_up() {
		parent::set_up();

		$this->rewrite_copies     = Mockery::mock( Rewrite_Copies::class );
		$this->permissions_helper = Mockery::mock( Permissions_Helper::class );

		$this->instance = Mockery::mock(
			Copied_Post_Watcher::class,
		)->makePartial();
		$this->instance->__construct( $this->rewrite_copies, $this->permissions_helper );
	}

	/**
	 * Tests the constructor.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Watchers\Copied_Post_Watcher::__construct
	 *
	 * @return void
	 */
	public function test_constructor() {
		$this->assertInstanceOf(
			Rewrite_Copies::class,
			$this->getPropertyValue( $this->instance, 'rewrite_copies' ),
		);

		$this->assertInstanceOf(
			Permissions_Helper::class,
			$this->getPropertyValue( $this->instance, 'permissions_helper' ),
		);
	}

	/**
	 * Tests the registration of the hooks.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Watchers\Copied_Post_Watcher::register_hooks
	 *
	 * @return void
	 */
	public function test_register_hooks() {
		$this->instance->register_hooks();

		$this->assertNotFalse( \has_action( 'admin_notices', [ $this->instance, 'add_admin_notice' ] ), 'Does not have expected admin_notices action' );
		$this->assertNotFalse( \has_action( 'enqueue_block_editor_assets', [ $this->instance, 'add_block_editor_notice' ] ), 'Does not have expected enqueue_block_editor_assets action' );
	}

	/**
	 * Tests the get_notice_text function when the copy is not scheduled.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Watchers\Copied_Post_Watcher::get_notice_text
	 *
	 * @return void
	 */
	public function test_get_notice_text_not_scheduled() {
		$this->stubTranslationFunctions();
		$this->stubEscapeFunctions();

		$post = Mockery::mock( WP_Post::class );
		$copy = Mockery::mock( WP_Post::class );

		$copy->ID          = 456;
		$copy->post_status = 'dp-rewrite-republish';

		$this->rewrite_copies
			->expects( 'get_copy' )
			->with( $post )
			->andReturn( $copy );

		Monkey\Functions\when( '\get_edit_post_link' )
			->justReturn( 'http://example.com/edit?post=456' );

		$this->assertSame(
			'A duplicate of this post was made. Please note that any changes you make to this post will be replaced when the duplicated version is republished. <a href="http://example.com/edit?post=456">Edit the duplicate.</a>',
			$this->instance->get_notice_text( $post ),
		);
	}

	/**
	 * Tests that no link is appended when the current user cannot edit the copy.
	 *
	 * `get_edit_post_link()` returns `null` (not an empty string) when the user
	 * lacks the `edit_post` capability for the copy, so the message should not
	 * gain a broken link with an empty `href`.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Watchers\Copied_Post_Watcher::get_notice_text
	 *
	 * @return void
	 */
	public function test_get_notice_text_not_scheduled_without_edit_link() {
		$this->stubTranslationFunctions();
		$this->stubEscapeFunctions();

		$post = Mockery::mock( WP_Post::class );
		$copy = Mockery::mock( WP_Post::class );

		$copy->ID          = 456;
		$copy->post_status = 'dp-rewrite-republish';

		$this->rewrite_copies
			->expects( 'get_copy' )
			->with( $post )
			->andReturn( $copy );

		Monkey\Functions\when( '\get_edit_post_link' )
			->justReturn( null );

		$this->assertSame(
			'A duplicate of this post was made. Please note that any changes you make to this post will be replaced when the duplicated version is republished.',
			$this->instance->get_notice_text( $post ),
		);
	}

	/**
	 * Tests the get_notice_text function when the copy is scheduled.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Watchers\Copied_Post_Watcher::get_notice_text
	 *
	 * @return void
	 */
	public function test_get_notice_text_scheduled() {
		$this->stubTranslationFunctions();
		$this->stubEscapeFunctions();

		$post = Mockery::mock( WP_Post::class );
		$copy = Mockery::mock( WP_Post::class );

		$copy->ID          = 789;
		$copy->post_status = 'future';

		$this->rewrite_copies
			->expects( 'get_copy' )
			->with( $post )
			->andReturn( $copy );

		Monkey\Functions\when( '\get_edit_post_link' )
			->justReturn( 'http://example.com/edit?post=789' );

		Monkey\Functions\expect( '\get_option' )
			->twice()
			->andReturnValues( [ 'Y/m/d', 'g:i a' ] );

		Monkey\Functions\expect( '\get_the_time' )
			->twice()
			->andReturnValues( [ '2020/12/02', '10:30 am' ] );

		$this->assertSame(
			'A duplicate of this post was made, which is scheduled to replace this post on 2020/12/02 at 10:30 am. <a href="http://example.com/edit?post=789">Edit the duplicate.</a>',
			$this->instance->get_notice_text( $post ),
		);
	}

	/**
	 * Tests the get_notice_text function when the stored copy does not exist any more.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Watchers\Copied_Post_Watcher::get_notice_text
	 *
	 * @return void
	 */
	public function test_get_notice_text_copy_is_gone() {
		$this->stubTranslationFunctions();
		$this->stubEscapeFunctions();

		$post = Mockery::mock( WP_Post::class );

		$this->rewrite_copies
			->expects( 'get_copy' )
			->with( $post )
			->andReturn( null );

		Monkey\Functions\expect( '\get_edit_post_link' )->never();

		$this->assertSame(
			'A duplicate of this post was made. Please note that any changes you make to this post will be replaced when the duplicated version is republished.',
			$this->instance->get_notice_text( $post ),
		);
	}

	/**
	 * Tests the get_notice_text function when the copy is in the trash.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Watchers\Copied_Post_Watcher::get_notice_text
	 *
	 * @return void
	 */
	public function test_get_notice_text_copy_in_the_trash() {
		$this->stubTranslationFunctions();
		$this->stubEscapeFunctions();

		$post = Mockery::mock( WP_Post::class );

		$post->post_type = 'post';

		$copy              = Mockery::mock( WP_Post::class );
		$copy->ID          = 456;
		$copy->post_status = 'trash';

		$this->rewrite_copies
			->expects( 'get_copy' )
			->with( $post )
			->andReturn( $copy );

		Monkey\Functions\when( '\admin_url' )
			->justReturn( 'http://example.com/wp-admin/edit.php' );

		Monkey\Functions\when( '\add_query_arg' )
			->justReturn( 'http://example.com/wp-admin/edit.php?post_status=trash&post_type=post' );

		$this->assertSame(
			'You can only make one Rewrite & Republish duplicate at a time, and a duplicate of this post already exists in the trash. Permanently delete it if you want to make a new duplicate. <a href="http://example.com/wp-admin/edit.php?post_status=trash&post_type=post">View trash.</a>',
			$this->instance->get_notice_text( $post ),
		);
	}

	/**
	 * Tests the add_admin_notice function on the Classic Editor.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Watchers\Copied_Post_Watcher::add_admin_notice
	 *
	 * @return void
	 */
	public function test_add_admin_notice_classic() {
		$this->stubEscapeFunctions();

		$post = Mockery::mock( WP_Post::class );

		$this->permissions_helper
			->expects( 'is_classic_editor' )
			->andReturnTrue();

		Monkey\Functions\expect( '\get_post' )
			->andReturn( $post );

		$this->rewrite_copies
			->expects( 'has_copy' )
			->with( $post )
			->andReturnTrue();

		$this->instance
			->expects( 'get_notice_text' )
			->andReturn( 'notice' );

		Monkey\Functions\expect( '\wp_kses' )
			->with( 'notice', [ 'a' => [ 'href' => [] ] ] )
			->andReturn( 'notice' );

		$this->instance->add_admin_notice();

		$this->expectOutputString( '<div id="message" class="notice notice-warning is-dismissible fade"><p>notice</p></div>' );
	}

	/**
	 * Tests the add_admin_notice function when not on the Classic editor.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Watchers\Copied_Post_Watcher::add_admin_notice
	 *
	 * @return void
	 */
	public function test_add_admin_notice_not_classic() {
		$this->permissions_helper
			->expects( 'is_classic_editor' )
			->andReturnFalse();

		$this->instance->add_admin_notice();

		$this->expectOutputString( '' );
	}

	/**
	 * Tests the add_admin_notice function when the post does not have a copy intended for Rewrite & Republish.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Watchers\Copied_Post_Watcher::add_admin_notice
	 *
	 * @return void
	 */
	public function test_add_admin_notice_not_rewrite_and_republish() {
		$post = Mockery::mock( WP_Post::class );

		$this->permissions_helper
			->expects( 'is_classic_editor' )
			->andReturnTrue();

		Monkey\Functions\expect( '\get_post' )
			->andReturn( $post );

		$this->rewrite_copies
			->expects( 'has_copy' )
			->with( $post )
			->andReturnFalse();

		$this->instance->add_admin_notice();

		$this->expectOutputString( '' );
	}

	/**
	 * Tests the add_block_editor_notice function.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Watchers\Copied_Post_Watcher::add_block_editor_notice
	 *
	 * @return void
	 */
	public function test_add_block_editor_notice() {
		$post = Mockery::mock( WP_Post::class );

		Monkey\Functions\expect( '\get_post' )
			->andReturn( $post );

		$this->rewrite_copies
			->expects( 'has_copy' )
			->with( $post )
			->andReturnTrue();

		$this->instance
			->expects( 'get_notice_text' )
			->with( $post )
			->andReturn( 'notice' );

		$notice = [
			'text'          => 'notice',
			'status'        => 'warning',
			'isDismissible' => true,
			'isHTML'        => true,
		];

		Monkey\Functions\expect( '\wp_json_encode' )
			->with( $notice )
			->andReturn( '{"text":"notice","status":"warning","isDismissible":true,"isHTML":true}' );

		Monkey\Functions\expect( '\wp_add_inline_script' )
			->with(
				'duplicate_post_edit_script',
				'duplicatePostNotices.has_rewrite_and_republish_notice = {"text":"notice","status":"warning","isDismissible":true,"isHTML":true};',
				'before',
			);

		$this->instance->add_block_editor_notice();
	}

	/**
	 * Tests the add_block_editor_notice function when the post does not have a copy intended for Rewrite & Republish.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Watchers\Copied_Post_Watcher::add_block_editor_notice
	 *
	 * @return void
	 */
	public function test_add_block_editor_notice_not_rewrite_and_republish() {
		$post = Mockery::mock( WP_Post::class );

		Monkey\Functions\expect( '\get_post' )
			->andReturn( $post );

		$this->rewrite_copies
			->expects( 'has_copy' )
			->with( $post )
			->andReturnFalse();

		$this->instance
			->expects( 'get_notice_text' )
			->never();

		Monkey\Functions\expect( '\wp_json_encode' )
			->never();

		Monkey\Functions\expect( '\wp_add_inline_script' )
			->never();

		$this->instance->add_block_editor_notice();
	}
}
