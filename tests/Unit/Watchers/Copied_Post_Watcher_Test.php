<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit\Watchers;

use Brain\Monkey;
use Mockery;
use WP_Post;
use Yoast\WP\Duplicate_Post\Copy_Links;
use Yoast\WP\Duplicate_Post\Tests\Unit\TestCase;
use Yoast\WP\Duplicate_Post\UI\Edit_Screen;
use Yoast\WP\Duplicate_Post\Watchers\Copied_Post_Watcher;

/**
 * Test the Copied_Post_Watcher class.
 */
final class Copied_Post_Watcher_Test extends TestCase {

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

		$this->copy_links  = Mockery::mock( Copy_Links::class );
		$this->edit_screen = Mockery::mock( Edit_Screen::class );

		$this->instance = new Copied_Post_Watcher( $this->copy_links, $this->edit_screen );
	}

	/**
	 * Gives the post a Rewrite & Republish copy, and stubs what the text of the notice is built from.
	 *
	 * @param WP_Post|Mockery\MockInterface $post            The post.
	 * @param string|null                   $copy_status     The status of the copy, null when the copy does not exist any more.
	 * @param string|null                   $edit_link       The link to edit the copy, null when the user cannot edit it.
	 * @param int                           $edit_link_calls How many times the link to edit the copy is asked for.
	 *
	 * @return void
	 */
	private function stub_copy( $post, $copy_status, $edit_link, $edit_link_calls ) {
		$this->stubTranslationFunctions();
		$this->stubEscapeFunctions();

		$post->post_type = 'post';

		$copy = null;
		if ( $copy_status !== null ) {
			$copy              = Mockery::mock( WP_Post::class );
			$copy->ID          = 456;
			$copy->post_status = $copy_status;
		}

		Monkey\Functions\expect( '\get_post' )
			->once()
			->withNoArgs()
			->andReturn( $post );

		$this->copy_links
			->expects( 'has_rewrite_copy' )
			->with( $post )
			->andReturnTrue();

		$this->copy_links
			->expects( 'get_rewrite_copy' )
			->with( $post )
			->andReturn( $copy );

		if ( $edit_link_calls === 0 ) {
			Monkey\Functions\expect( '\get_edit_post_link' )->never();
		}
		else {
			Monkey\Functions\expect( '\get_edit_post_link' )
				->once()
				->with( 456, 'raw' )
				->andReturn( $edit_link );
		}

		Monkey\Functions\when( '\admin_url' )
			->justReturn( 'http://example.com/wp-admin/edit.php' );

		Monkey\Functions\when( '\add_query_arg' )->alias(
			static function ( $args, $url ) {
				return $url . '?post_status=' . $args['post_status'] . '&post_type=' . $args['post_type'];
			},
		);

		Monkey\Functions\when( '\get_option' )->alias(
			static function ( $name ) {
				return ( $name === 'date_format' ) ? 'Y/m/d' : 'g:i a';
			},
		);

		Monkey\Functions\when( '\get_the_time' )->alias(
			static function ( $format ) {
				return ( $format === 'Y/m/d' ) ? '2020/12/02' : '10:30 am';
			},
		);
	}

	/**
	 * Provides the states of a copy with the text of the notice for each.
	 *
	 * @return array<string, array<string, string|int|null>>
	 */
	public static function provide_copies() {
		return [
			'a copy that is not scheduled' => [
				'copy_status'     => 'dp-rewrite-republish',
				'edit_link'       => 'http://example.com/edit?post=456',
				'edit_link_calls' => 1,
				'expected_text'   => 'A duplicate of this post was made. Please note that any changes you make to this post will be replaced when the duplicated version is republished. <a href="http://example.com/edit?post=456">Edit the duplicate.</a>',
			],
			'a copy that the user cannot edit' => [
				'copy_status'     => 'dp-rewrite-republish',
				'edit_link'       => null,
				'edit_link_calls' => 1,
				'expected_text'   => 'A duplicate of this post was made. Please note that any changes you make to this post will be replaced when the duplicated version is republished.',
			],
			'a scheduled copy' => [
				'copy_status'     => 'future',
				'edit_link'       => 'http://example.com/edit?post=456',
				'edit_link_calls' => 1,
				'expected_text'   => 'A duplicate of this post was made, which is scheduled to replace this post on 2020/12/02 at 10:30 am. <a href="http://example.com/edit?post=456">Edit the duplicate.</a>',
			],
			'a copy that does not exist any more' => [
				'copy_status'     => null,
				'edit_link'       => null,
				'edit_link_calls' => 0,
				'expected_text'   => 'A duplicate of this post was made. Please note that any changes you make to this post will be replaced when the duplicated version is republished.',
			],
			'a copy in the trash' => [
				'copy_status'     => 'trash',
				'edit_link'       => null,
				'edit_link_calls' => 0,
				'expected_text'   => 'You can only make one Rewrite & Republish duplicate at a time, and a duplicate of this post already exists in the trash. Permanently delete it if you want to make a new duplicate. <a href="http://example.com/wp-admin/edit.php?post_status=trash&post_type=post">View trash.</a>',
			],
		];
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
	 * Tests the add_admin_notice function on the Classic Editor.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Watchers\Copied_Post_Watcher::add_admin_notice
	 * @covers \Yoast\WP\Duplicate_Post\Watchers\Copied_Post_Watcher::build_notice_text
	 *
	 * @dataProvider provide_copies
	 *
	 * @param string|null $copy_status     The status of the copy, null when the copy does not exist any more.
	 * @param string|null $edit_link       The link to edit the copy, null when the user cannot edit it.
	 * @param int         $edit_link_calls How many times the link to edit the copy is asked for.
	 * @param string      $expected_text   The text of the notice.
	 *
	 * @return void
	 */
	public function test_add_admin_notice_classic( $copy_status, $edit_link, $edit_link_calls, $expected_text ) {
		$post = Mockery::mock( WP_Post::class );

		$this->edit_screen
			->expects( 'is_classic_editor' )
			->andReturnTrue();

		$this->stub_copy( $post, $copy_status, $edit_link, $edit_link_calls );

		Monkey\Functions\expect( '\wp_kses' )
			->once()
			->with( $expected_text, [ 'a' => [ 'href' => [] ] ] )
			->andReturn( 'the text with only the allowed tags' );

		$this->instance->add_admin_notice();

		$this->expectOutputString( '<div id="message" class="notice notice-warning is-dismissible fade"><p>the text with only the allowed tags</p></div>' );
	}

	/**
	 * Tests the add_admin_notice function when not on the Classic editor.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Watchers\Copied_Post_Watcher::add_admin_notice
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
	 * Tests the add_admin_notice function when the post does not have a copy intended for Rewrite & Republish.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Watchers\Copied_Post_Watcher::add_admin_notice
	 *
	 * @return void
	 */
	public function test_add_admin_notice_not_rewrite_and_republish() {
		$post = Mockery::mock( WP_Post::class );

		$this->edit_screen
			->expects( 'is_classic_editor' )
			->andReturnTrue();

		Monkey\Functions\expect( '\get_post' )
			->once()
			->withNoArgs()
			->andReturn( $post );

		$this->copy_links
			->expects( 'has_rewrite_copy' )
			->with( $post )
			->andReturnFalse();

		$this->instance->add_admin_notice();

		$this->expectOutputString( '' );
	}

	/**
	 * Tests the add_block_editor_notice function.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Watchers\Copied_Post_Watcher::add_block_editor_notice
	 * @covers \Yoast\WP\Duplicate_Post\Watchers\Copied_Post_Watcher::build_notice_text
	 *
	 * @dataProvider provide_copies
	 *
	 * @param string|null $copy_status     The status of the copy, null when the copy does not exist any more.
	 * @param string|null $edit_link       The link to edit the copy, null when the user cannot edit it.
	 * @param int         $edit_link_calls How many times the link to edit the copy is asked for.
	 * @param string      $expected_text   The text of the notice.
	 *
	 * @return void
	 */
	public function test_add_block_editor_notice( $copy_status, $edit_link, $edit_link_calls, $expected_text ) {
		$post = Mockery::mock( WP_Post::class );

		$this->stub_copy( $post, $copy_status, $edit_link, $edit_link_calls );

		$notice = [
			'text'          => $expected_text,
			'status'        => 'warning',
			'isDismissible' => true,
			'isHTML'        => true,
		];

		Monkey\Functions\expect( '\wp_json_encode' )
			->once()
			->with( $notice )
			->andReturn( '{"the":"notice"}' );

		Monkey\Functions\expect( '\wp_add_inline_script' )
			->once()
			->with(
				'duplicate_post_edit_script',
				'duplicatePostNotices.has_rewrite_and_republish_notice = {"the":"notice"};',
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
			->once()
			->withNoArgs()
			->andReturn( $post );

		$this->copy_links
			->expects( 'has_rewrite_copy' )
			->with( $post )
			->andReturnFalse();

		$this->copy_links
			->expects( 'get_rewrite_copy' )
			->never();

		Monkey\Functions\expect( '\wp_json_encode' )
			->never();

		Monkey\Functions\expect( '\wp_add_inline_script' )
			->never();

		$this->instance->add_block_editor_notice();
	}
}
