<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit\Handlers;

use Brain\Monkey;
use Exception;
use Mockery;
use WP_Post;
use Yoast\WP\Duplicate_Post\Handlers\Bulk_Handler;
use Yoast\WP\Duplicate_Post\Permissions_Helper;
use Yoast\WP\Duplicate_Post\Post_Duplicator;
use Yoast\WP\Duplicate_Post\Post_Types;
use Yoast\WP\Duplicate_Post\Tests\Unit\TestCase;

/**
 * Test the Bulk_Handler class.
 */
final class Bulk_Handler_Test extends TestCase {

	/**
	 * The post types that the plugin works on.
	 *
	 * @var Post_Types|Mockery\MockInterface
	 */
	protected $post_types;

	/**
	 * Holds the permissions helper.
	 *
	 * @var Permissions_Helper|Mockery\Mock
	 */
	protected $permissions_helper;

	/**
	 * Holds the post duplicator.
	 *
	 * @var Post_Duplicator|Mockery\Mock
	 */
	protected $post_duplicator;

	/**
	 * The instance.
	 *
	 * @var Bulk_Handler|Mockery\Mock
	 */
	protected $instance;

	/**
	 * Sets the instance.
	 *
	 * @return void
	 */
	protected function set_up() {
		parent::set_up();

		$this->post_duplicator    = Mockery::mock( Post_Duplicator::class );
		$this->post_types         = Mockery::mock( Post_Types::class );
		$this->permissions_helper = Mockery::mock( Permissions_Helper::class );

		$this->instance = new Bulk_Handler( $this->post_duplicator, $this->post_types, $this->permissions_helper );
	}

	/**
	 * Tests the constructor.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Handlers\Bulk_Handler::__construct
	 *
	 * @return void
	 */
	public function test_constructor() {
		$this->assertInstanceOf(
			Post_Duplicator::class,
			$this->getPropertyValue( $this->instance, 'post_duplicator' ),
		);

		$this->assertInstanceOf(
			Post_Types::class,
			$this->getPropertyValue( $this->instance, 'post_types' ),
		);

		$this->assertInstanceOf(
			Permissions_Helper::class,
			$this->getPropertyValue( $this->instance, 'permissions_helper' ),
		);
	}

	/**
	 * Tests that clone_bulk_action_handler returns early when action is not clone.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Handlers\Bulk_Handler::clone_bulk_action_handler
	 *
	 * @return void
	 */
	public function test_clone_bulk_action_handler_returns_early_for_wrong_action() {
		$redirect_to = 'http://example.com/wp-admin/edit.php';

		$result = $this->instance->clone_bulk_action_handler( $redirect_to, 'trash', [ 1, 2 ] );

		$this->assertSame( $redirect_to, $result );
	}

	/**
	 * Tests that clone_bulk_action_handler skips posts user cannot edit.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Handlers\Bulk_Handler::clone_bulk_action_handler
	 *
	 * @return void
	 */
	public function test_clone_bulk_action_handler_skips_posts_user_cannot_edit() {
		$redirect_to      = 'http://example.com/wp-admin/edit.php';
		$post1            = Mockery::mock( WP_Post::class );
		$post1->ID        = 1;
		$post1->post_type = 'post';
		$post2            = Mockery::mock( WP_Post::class );
		$post2->ID        = 2;
		$post2->post_type = 'post';

		Monkey\Functions\expect( 'get_post' )
			->with( 1 )
			->andReturn( $post1 );

		Monkey\Functions\expect( 'get_post' )
			->with( 2 )
			->andReturn( $post2 );

		$this->permissions_helper
			->allows( 'is_rewrite_and_republish_copy' )
			->with( $post1 )
			->andReturn( false );

		$this->permissions_helper
			->allows( 'is_rewrite_and_republish_copy' )
			->with( $post2 )
			->andReturn( false );

		Monkey\Functions\expect( 'is_post_type_hierarchical' )
			->with( 'post' )
			->andReturn( false );

		Monkey\Functions\expect( 'current_user_can' )
			->with( 'edit_post', 1 )
			->andReturn( false );

		Monkey\Functions\expect( 'current_user_can' )
			->with( 'edit_post', 2 )
			->andReturn( false );

		Monkey\Functions\expect( 'add_query_arg' )
			->andReturnUsing(
				static function ( $key, $value, $url ) {
					return $url . ( ( \strpos( $url, '?' ) === false ) ? '?' : '&' ) . $key . '=' . $value;
				},
			);

		$result = $this->instance->clone_bulk_action_handler( $redirect_to, 'duplicate_post_bulk_clone', [ 1, 2 ] );

		$this->assertStringContainsString( 'bulk_cloned=0', $result );
		$this->assertStringContainsString( 'bulk_cloned_skipped=2', $result );
	}

	/**
	 * Tests that clone_bulk_action_handler processes posts user can edit.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Handlers\Bulk_Handler::clone_bulk_action_handler
	 *
	 * @return void
	 */
	public function test_clone_bulk_action_handler_processes_posts_user_can_edit() {
		$redirect_to     = 'http://example.com/wp-admin/edit.php';
		$post            = Mockery::mock( WP_Post::class );
		$post->ID        = 1;
		$post->post_type = 'post';

		Monkey\Functions\expect( 'current_user_can' )
			->with( 'edit_post', 1 )
			->andReturn( true );

		Monkey\Functions\expect( 'get_post' )
			->with( 1 )
			->andReturn( $post );

		$this->permissions_helper
			->expects( 'is_rewrite_and_republish_copy' )
			->with( $post )
			->andReturn( false );

		Monkey\Functions\expect( 'is_post_type_hierarchical' )
			->with( 'post' )
			->andReturn( false );

		$this->post_duplicator
			->expects( 'create_duplicate_from_settings' )
			->with( $post )
			->andReturn( 2 );

		$this->post_duplicator
			->expects( 'is_refusal' )
			->with( 2 )
			->andReturn( false );

		Monkey\Functions\expect( 'is_wp_error' )
			->with( 2 )
			->andReturn( false );

		Monkey\Functions\expect( 'add_query_arg' )
			->with( 'bulk_cloned', 1, $redirect_to )
			->andReturn( $redirect_to . '?bulk_cloned=1' );

		$result = $this->instance->clone_bulk_action_handler( $redirect_to, 'duplicate_post_bulk_clone', [ 1 ] );

		$this->assertSame( $redirect_to . '?bulk_cloned=1', $result );
	}

	/**
	 * Tests that clone_bulk_action_handler does not increment counter when duplication returns WP_Error.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Handlers\Bulk_Handler::clone_bulk_action_handler
	 *
	 * @return void
	 */
	public function test_clone_bulk_action_handler_handles_wp_error() {
		$redirect_to     = 'http://example.com/wp-admin/edit.php';
		$post            = Mockery::mock( WP_Post::class );
		$post->ID        = 1;
		$post->post_type = 'post';
		$wp_error        = Mockery::mock( 'WP_Error' );

		Monkey\Functions\expect( 'current_user_can' )
			->with( 'edit_post', 1 )
			->andReturn( true );

		Monkey\Functions\expect( 'get_post' )
			->with( 1 )
			->andReturn( $post );

		$this->permissions_helper
			->expects( 'is_rewrite_and_republish_copy' )
			->with( $post )
			->andReturn( false );

		Monkey\Functions\expect( 'is_post_type_hierarchical' )
			->with( 'post' )
			->andReturn( false );

		$this->post_duplicator
			->expects( 'create_duplicate_from_settings' )
			->with( $post )
			->andReturn( $wp_error );

		$this->post_duplicator
			->expects( 'is_refusal' )
			->with( $wp_error )
			->andReturn( false );

		Monkey\Functions\expect( 'is_wp_error' )
			->with( $wp_error )
			->andReturn( true );

		Monkey\Functions\expect( 'add_query_arg' )
			->andReturnUsing(
				static function ( $key, $value, $url ) {
					return $url . ( ( \strpos( $url, '?' ) === false ) ? '?' : '&' ) . $key . '=' . $value;
				},
			);

		$result = $this->instance->clone_bulk_action_handler( $redirect_to, 'duplicate_post_bulk_clone', [ 1 ] );

		$this->assertStringContainsString( 'bulk_cloned=0', $result );
	}

	/**
	 * Tests that clone_bulk_action_handler stops at the first copy that is refused, with the message of the refusal.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Handlers\Bulk_Handler::clone_bulk_action_handler
	 *
	 * @return void
	 */
	public function test_clone_bulk_action_handler_dies_when_the_copy_is_refused() {
		$redirect_to     = 'http://example.com/wp-admin/edit.php';
		$post            = Mockery::mock( WP_Post::class );
		$post->ID        = 1;
		$post->post_type = 'post';
		$wp_error        = Mockery::mock( 'WP_Error' );

		$this->stubEscapeFunctions();

		Monkey\Functions\expect( 'current_user_can' )
			->with( 'edit_post', 1 )
			->andReturn( true );

		Monkey\Functions\expect( 'get_post' )
			->once()
			->with( 1 )
			->andReturn( $post );

		$this->permissions_helper
			->expects( 'is_rewrite_and_republish_copy' )
			->with( $post )
			->andReturn( false );

		Monkey\Functions\expect( 'is_post_type_hierarchical' )
			->with( 'post' )
			->andReturn( false );

		$this->post_duplicator
			->expects( 'create_duplicate_from_settings' )
			->with( $post )
			->andReturn( $wp_error );

		$this->post_duplicator
			->expects( 'is_refusal' )
			->with( $wp_error )
			->andReturn( true );

		$wp_error
			->expects( 'get_error_message' )
			->andReturn( 'The copy is refused' );

		Monkey\Functions\expect( 'wp_die' )
			->once()
			->with( 'The copy is refused' )
			->andThrow( Exception::class, 'wp_die called.' );

		$this->expectException( Exception::class );
		$this->expectExceptionMessage( 'wp_die called.' );

		$this->instance->clone_bulk_action_handler( $redirect_to, 'duplicate_post_bulk_clone', [ 1, 2 ] );
	}

	/**
	 * Tests that a selected page is left to a selected ancestor only when every page between them copies its children.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Handlers\Bulk_Handler::clone_bulk_action_handler
	 * @covers \Yoast\WP\Duplicate_Post\Handlers\Bulk_Handler::is_copied_by_an_ancestor
	 *
	 * @dataProvider provide_ancestors_that_copy_their_children
	 *
	 * @param bool $parent_copies_children      Whether the parent, which is not selected, copies its children.
	 * @param bool $grandparent_copies_children Whether the grandparent, which is selected, copies its children.
	 * @param int  $expected_copies             How many times the bulk action copies the page itself.
	 *
	 * @return void
	 */
	public function test_clone_bulk_action_handler_for_a_page_with_a_selected_ancestor( $parent_copies_children, $grandparent_copies_children, $expected_copies ) {
		$redirect_to = 'http://example.com/wp-admin/edit.php';
		$parent_ids  = [
			1 => 0,
			2 => 1,
			3 => 2,
		];
		$posts       = [];
		foreach ( \array_keys( $parent_ids ) as $id ) {
			$posts[ $id ]            = Mockery::mock( WP_Post::class );
			$posts[ $id ]->ID        = $id;
			$posts[ $id ]->post_type = 'page';
		}

		Monkey\Functions\when( 'get_post' )->alias(
			static function ( $id ) use ( $posts ) {
				return $posts[ $id ];
			},
		);
		Monkey\Functions\when( 'wp_get_post_parent_id' )->alias(
			static function ( $id ) use ( $parent_ids ) {
				return $parent_ids[ $id ];
			},
		);
		Monkey\Functions\when( 'is_post_type_hierarchical' )->justReturn( true );
		Monkey\Functions\when( 'current_user_can' )->justReturn( true );
		Monkey\Functions\when( 'is_wp_error' )->justReturn( false );
		Monkey\Functions\when( 'add_query_arg' )->returnArg( 2 );

		$this->permissions_helper->allows( 'is_rewrite_and_republish_copy' )->andReturn( false );
		$this->post_duplicator->allows( 'is_refusal' )->andReturn( false );

		$this->post_duplicator
			->allows( 'get_copy_options' )
			->with( $posts[2] )
			->andReturn( [ 'copy_children' => $parent_copies_children ] );
		$this->post_duplicator
			->allows( 'get_copy_options' )
			->with( $posts[1] )
			->andReturn( [ 'copy_children' => $grandparent_copies_children ] );

		$this->post_duplicator
			->expects( 'create_duplicate_from_settings' )
			->once()
			->with( $posts[1] )
			->andReturn( 11 );
		$this->post_duplicator
			->expects( 'create_duplicate_from_settings' )
			->times( $expected_copies )
			->with( $posts[3] )
			->andReturn( 13 );

		$this->assertSame(
			( 1 + $expected_copies ),
			$this->instance->clone_bulk_action_handler( $redirect_to, 'duplicate_post_bulk_clone', [ 1, 3 ] ),
		);
	}

	/**
	 * Tests that a selected page whose parent does not exist any more is copied, and that no options are asked for that parent.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Handlers\Bulk_Handler::clone_bulk_action_handler
	 * @covers \Yoast\WP\Duplicate_Post\Handlers\Bulk_Handler::is_copied_by_an_ancestor
	 *
	 * @return void
	 */
	public function test_clone_bulk_action_handler_for_a_page_whose_parent_is_missing() {
		$post            = Mockery::mock( WP_Post::class );
		$post->ID        = 3;
		$post->post_type = 'page';

		Monkey\Functions\when( 'get_post' )->alias(
			static function ( $id ) use ( $post ) {
				return ( $id === 3 ) ? $post : null;
			},
		);
		Monkey\Functions\when( 'wp_get_post_parent_id' )->justReturn( 2 );
		Monkey\Functions\when( 'is_post_type_hierarchical' )->justReturn( true );
		Monkey\Functions\when( 'current_user_can' )->justReturn( true );
		Monkey\Functions\when( 'is_wp_error' )->justReturn( false );
		Monkey\Functions\when( 'add_query_arg' )->returnArg( 2 );

		$this->permissions_helper->allows( 'is_rewrite_and_republish_copy' )->andReturn( false );
		$this->post_duplicator->allows( 'is_refusal' )->andReturn( false );

		$this->post_duplicator
			->expects( 'get_copy_options' )
			->never();

		$this->post_duplicator
			->expects( 'create_duplicate_from_settings' )
			->once()
			->with( $post )
			->andReturn( 13 );

		$this->assertSame( 1, $this->instance->clone_bulk_action_handler( 'http://example.com/wp-admin/edit.php', 'duplicate_post_bulk_clone', [ 3 ] ) );
	}

	/**
	 * Provides which ancestors of a selected page copy their children, and how often the bulk action copies the page itself.
	 *
	 * @return array<string, array{0: bool, 1: bool, 2: int}>
	 */
	public static function provide_ancestors_that_copy_their_children() {
		return [
			'every ancestor copies its children'    => [ true, true, 0 ],
			'the parent does not copy its children' => [ false, true, 1 ],
			'the selected ancestor does not copy its children' => [ true, false, 1 ],
		];
	}

	/**
	 * Tests that rewrite_bulk_action_handler returns early when action is not rewrite.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Handlers\Bulk_Handler::rewrite_bulk_action_handler
	 *
	 * @return void
	 */
	public function test_rewrite_bulk_action_handler_returns_early_for_wrong_action() {
		$redirect_to = 'http://example.com/wp-admin/edit.php';

		$result = $this->instance->rewrite_bulk_action_handler( $redirect_to, 'trash', [ 1, 2 ] );

		$this->assertSame( $redirect_to, $result );
	}

	/**
	 * Tests that rewrite_bulk_action_handler skips posts user cannot edit.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Handlers\Bulk_Handler::rewrite_bulk_action_handler
	 *
	 * @return void
	 */
	public function test_rewrite_bulk_action_handler_skips_posts_user_cannot_edit() {
		$redirect_to        = 'http://example.com/wp-admin/edit.php';
		$post1              = Mockery::mock( WP_Post::class );
		$post1->ID          = 1;
		$post1->post_status = 'publish';
		$post2              = Mockery::mock( WP_Post::class );
		$post2->ID          = 2;
		$post2->post_status = 'publish';

		Monkey\Functions\expect( 'get_post' )
			->with( 1 )
			->andReturn( $post1 );

		Monkey\Functions\expect( 'get_post' )
			->with( 2 )
			->andReturn( $post2 );

		$this->permissions_helper
			->allows( 'should_rewrite_and_republish_be_allowed' )
			->with( $post1 )
			->andReturn( true );

		$this->permissions_helper
			->allows( 'should_rewrite_and_republish_be_allowed' )
			->with( $post2 )
			->andReturn( true );

		Monkey\Functions\expect( 'current_user_can' )
			->with( 'edit_post', 1 )
			->andReturn( false );

		Monkey\Functions\expect( 'current_user_can' )
			->with( 'edit_post', 2 )
			->andReturn( false );

		Monkey\Functions\expect( 'add_query_arg' )
			->andReturnUsing(
				static function ( $key, $value, $url ) {
					return $url . ( ( \strpos( $url, '?' ) === false ) ? '?' : '&' ) . $key . '=' . $value;
				},
			);

		$result = $this->instance->rewrite_bulk_action_handler( $redirect_to, 'duplicate_post_bulk_rewrite_republish', [ 1, 2 ] );

		$this->assertStringContainsString( 'bulk_rewriting=0', $result );
		$this->assertStringContainsString( 'bulk_rewriting_skipped=2', $result );
	}

	/**
	 * Tests that rewrite_bulk_action_handler processes posts user can edit.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Handlers\Bulk_Handler::rewrite_bulk_action_handler
	 *
	 * @return void
	 */
	public function test_rewrite_bulk_action_handler_processes_posts_user_can_edit() {
		$redirect_to       = 'http://example.com/wp-admin/edit.php';
		$post              = Mockery::mock( WP_Post::class );
		$post->ID          = 1;
		$post->post_status = 'publish';

		Monkey\Functions\expect( 'current_user_can' )
			->with( 'edit_post', 1 )
			->andReturn( true );

		Monkey\Functions\expect( 'get_post' )
			->with( 1 )
			->andReturn( $post );

		$this->permissions_helper
			->expects( 'should_rewrite_and_republish_be_allowed' )
			->with( $post )
			->andReturn( true );

		$this->post_duplicator
			->expects( 'create_duplicate_for_rewrite_and_republish' )
			->with( $post )
			->andReturn( 2 );

		Monkey\Functions\expect( 'is_wp_error' )
			->with( 2 )
			->andReturn( false );

		Monkey\Functions\expect( 'add_query_arg' )
			->with( 'bulk_rewriting', 1, $redirect_to )
			->andReturn( $redirect_to . '?bulk_rewriting=1' );

		$result = $this->instance->rewrite_bulk_action_handler( $redirect_to, 'duplicate_post_bulk_rewrite_republish', [ 1 ] );

		$this->assertSame( $redirect_to . '?bulk_rewriting=1', $result );
	}
}
