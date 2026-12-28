<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit\Handlers;

use Brain\Monkey;
use Exception;
use Mockery;
use WP_Error;
use WP_Post;
use Yoast\WP\Duplicate_Post\Copy_Links;
use Yoast\WP\Duplicate_Post\Copy_Permissions;
use Yoast\WP\Duplicate_Post\Handlers\Bulk_Handler;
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
	 * The links between a post and its copies.
	 *
	 * @var Copy_Links|Mockery\MockInterface
	 */
	protected $copy_links;

	/**
	 * Holds the post duplicator.
	 *
	 * @var Post_Duplicator|Mockery\Mock
	 */
	protected $post_duplicator;

	/**
	 * What the user may copy.
	 *
	 * @var Copy_Permissions|Mockery\MockInterface
	 */
	protected $copy_permissions;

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

		$this->post_duplicator  = Mockery::mock( Post_Duplicator::class );
		$this->post_types       = Mockery::mock( Post_Types::class );
		$this->copy_links       = Mockery::mock( Copy_Links::class );
		$this->copy_permissions = Mockery::mock( Copy_Permissions::class );

		$this->instance = new Bulk_Handler( $this->post_duplicator, $this->post_types, $this->copy_links, $this->copy_permissions );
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
			Copy_Links::class,
			$this->getPropertyValue( $this->instance, 'copy_links' ),
		);

		$this->assertInstanceOf(
			Copy_Permissions::class,
			$this->getPropertyValue( $this->instance, 'copy_permissions' ),
		);
	}

	/**
	 * Tests that both bulk actions return early for another action.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Handlers\Bulk_Handler::bulk_action_handler
	 * @covers \Yoast\WP\Duplicate_Post\Handlers\Bulk_Handler::handle_bulk_clone
	 * @covers \Yoast\WP\Duplicate_Post\Handlers\Bulk_Handler::handle_bulk_rewrite
	 *
	 * @return void
	 */
	public function test_bulk_action_handler_returns_early_for_another_action() {
		$redirect_to = 'http://example.com/wp-admin/edit.php';

		$result = $this->instance->bulk_action_handler( $redirect_to, 'trash', [ 1, 2 ] );

		$this->assertSame( $redirect_to, $result );
	}

	/**
	 * Tests that the bulk clone skips posts user cannot edit.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Handlers\Bulk_Handler::bulk_action_handler
	 * @covers \Yoast\WP\Duplicate_Post\Handlers\Bulk_Handler::handle_bulk_clone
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

		Monkey\Functions\when( 'get_post' )->alias(
			static function ( $post_id ) use ( $post1, $post2 ) {
				return ( $post_id === 1 ) ? $post1 : $post2;
			},
		);

		$this->copy_links
			->allows( 'is_rewrite_copy' )
			->with( $post1 )
			->andReturn( false );

		$this->copy_links
			->allows( 'is_rewrite_copy' )
			->with( $post2 )
			->andReturn( false );

		Monkey\Functions\expect( 'is_post_type_hierarchical' )->never();

		$this->copy_permissions
			->expects( 'check_copy' )
			->once()
			->withArgs(
				static function ( $post ) use ( $post1 ) {
					return $post === $post1;
				},
			)
			->andReturn( new WP_Error( 'duplicate_post_cannot_edit', 'The reason' ) );

		$this->copy_permissions
			->expects( 'check_copy' )
			->once()
			->withArgs(
				static function ( $post ) use ( $post2 ) {
					return $post === $post2;
				},
			)
			->andReturn( new WP_Error( 'duplicate_post_cannot_edit', 'The reason' ) );

		Monkey\Functions\expect( 'add_query_arg' )
			->twice()
			->andReturnUsing(
				static function ( $key, $value, $url ) {
					return $url . ( ( \strpos( $url, '?' ) === false ) ? '?' : '&' ) . $key . '=' . $value;
				},
			);

		$result = $this->instance->bulk_action_handler( $redirect_to, 'duplicate_post_bulk_clone', [ 1, 2 ] );

		$this->assertStringContainsString( 'bulk_cloned=0', $result );
		$this->assertStringContainsString( 'bulk_cloned_skipped=2', $result );
	}

	/**
	 * Tests that the bulk clone processes posts user can edit.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Handlers\Bulk_Handler::bulk_action_handler
	 * @covers \Yoast\WP\Duplicate_Post\Handlers\Bulk_Handler::handle_bulk_clone
	 *
	 * @return void
	 */
	public function test_clone_bulk_action_handler_processes_posts_user_can_edit() {
		$redirect_to     = 'http://example.com/wp-admin/edit.php';
		$post            = Mockery::mock( WP_Post::class );
		$post->ID        = 1;
		$post->post_type = 'post';

		$this->copy_permissions
			->expects( 'check_copy' )
			->once()
			->with( $post )
			->andReturn( true );

		Monkey\Functions\expect( 'get_post' )
			->once()
			->with( 1 )
			->andReturn( $post );

		$this->copy_links
			->expects( 'is_rewrite_copy' )
			->with( $post )
			->andReturn( false );

		Monkey\Functions\expect( 'is_post_type_hierarchical' )
			->once()
			->with( 'post' )
			->andReturn( false );

		$this->post_duplicator
			->expects( 'create_copy' )
			->with( $post )
			->andReturn( 2 );

		$this->post_duplicator
			->expects( 'is_refusal' )
			->with( 2 )
			->andReturn( false );

		Monkey\Functions\expect( 'is_wp_error' )
			->once()
			->with( 2 )
			->andReturn( false );

		Monkey\Functions\expect( 'add_query_arg' )
			->once()
			->with( 'bulk_cloned', 1, $redirect_to )
			->andReturn( $redirect_to . '?bulk_cloned=1' );

		$result = $this->instance->bulk_action_handler( $redirect_to, 'duplicate_post_bulk_clone', [ 1 ] );

		$this->assertSame( $redirect_to . '?bulk_cloned=1', $result );
	}

	/**
	 * Tests that the bulk clone does not increment counter when duplication returns WP_Error.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Handlers\Bulk_Handler::bulk_action_handler
	 * @covers \Yoast\WP\Duplicate_Post\Handlers\Bulk_Handler::handle_bulk_clone
	 *
	 * @return void
	 */
	public function test_clone_bulk_action_handler_handles_wp_error() {
		$redirect_to     = 'http://example.com/wp-admin/edit.php';
		$post            = Mockery::mock( WP_Post::class );
		$post->ID        = 1;
		$post->post_type = 'post';
		$wp_error        = Mockery::mock( 'WP_Error' );

		$this->copy_permissions
			->expects( 'check_copy' )
			->once()
			->with( $post )
			->andReturn( true );

		Monkey\Functions\expect( 'get_post' )
			->once()
			->with( 1 )
			->andReturn( $post );

		$this->copy_links
			->expects( 'is_rewrite_copy' )
			->with( $post )
			->andReturn( false );

		Monkey\Functions\expect( 'is_post_type_hierarchical' )
			->once()
			->with( 'post' )
			->andReturn( false );

		$this->post_duplicator
			->expects( 'create_copy' )
			->with( $post )
			->andReturn( $wp_error );

		$this->post_duplicator
			->expects( 'is_refusal' )
			->with( $wp_error )
			->andReturn( false );

		Monkey\Functions\expect( 'is_wp_error' )
			->once()
			->with( $wp_error )
			->andReturn( true );

		Monkey\Functions\expect( 'add_query_arg' )
			->once()
			->andReturnUsing(
				static function ( $key, $value, $url ) {
					return $url . ( ( \strpos( $url, '?' ) === false ) ? '?' : '&' ) . $key . '=' . $value;
				},
			);

		$result = $this->instance->bulk_action_handler( $redirect_to, 'duplicate_post_bulk_clone', [ 1 ] );

		$this->assertStringContainsString( 'bulk_cloned=0', $result );
	}

	/**
	 * Tests that the bulk clone stops at the first copy that is refused, with the message of the refusal.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Handlers\Bulk_Handler::bulk_action_handler
	 * @covers \Yoast\WP\Duplicate_Post\Handlers\Bulk_Handler::handle_bulk_clone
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

		$this->copy_permissions
			->expects( 'check_copy' )
			->once()
			->with( $post )
			->andReturn( true );

		Monkey\Functions\expect( 'get_post' )
			->once()
			->with( 1 )
			->andReturn( $post );

		$this->copy_links
			->expects( 'is_rewrite_copy' )
			->with( $post )
			->andReturn( false );

		Monkey\Functions\expect( 'is_post_type_hierarchical' )
			->once()
			->with( 'post' )
			->andReturn( false );

		$this->post_duplicator
			->expects( 'create_copy' )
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

		$this->instance->bulk_action_handler( $redirect_to, 'duplicate_post_bulk_clone', [ 1, 2 ] );
	}

	/**
	 * Tests that a selected page is left to a selected ancestor only when every page between them copies its children.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Handlers\Bulk_Handler::bulk_action_handler
	 * @covers \Yoast\WP\Duplicate_Post\Handlers\Bulk_Handler::handle_bulk_clone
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
		$this->copy_permissions->allows( 'check_copy' )->andReturnTrue();
		Monkey\Functions\when( 'is_wp_error' )->justReturn( false );
		Monkey\Functions\when( 'add_query_arg' )->returnArg( 2 );

		$this->copy_links->allows( 'is_rewrite_copy' )->andReturn( false );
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
			->expects( 'create_copy' )
			->once()
			->with( $posts[1] )
			->andReturn( 11 );
		$this->post_duplicator
			->expects( 'create_copy' )
			->times( $expected_copies )
			->with( $posts[3] )
			->andReturn( 13 );

		$this->assertSame(
			( 1 + $expected_copies ),
			$this->instance->bulk_action_handler( $redirect_to, 'duplicate_post_bulk_clone', [ 1, 3 ] ),
		);
	}

	/**
	 * Tests that a selected page that the user may not copy is counted as passed over, and that a selected page under it is copied on its own.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Handlers\Bulk_Handler::bulk_action_handler
	 * @covers \Yoast\WP\Duplicate_Post\Handlers\Bulk_Handler::handle_bulk_clone
	 * @covers \Yoast\WP\Duplicate_Post\Handlers\Bulk_Handler::is_copied_by_an_ancestor
	 *
	 * @dataProvider provide_selections_under_a_page_that_the_user_may_not_copy
	 *
	 * @param array<int> $selected         The IDs of the selected pages. Page 3 is under page 2, which is under page 1.
	 * @param array<int> $expected_copies  The IDs of the pages that the bulk action copies itself.
	 * @param string     $expected_address The address that WordPress goes to afterwards.
	 *
	 * @return void
	 */
	public function test_clone_bulk_action_handler_for_a_page_under_a_page_that_the_user_may_not_copy( $selected, $expected_copies, $expected_address ) {
		$parent_ids = [
			1 => 0,
			2 => 1,
			3 => 2,
		];
		$posts      = [];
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
		Monkey\Functions\when( 'is_wp_error' )->justReturn( false );
		Monkey\Functions\when( 'add_query_arg' )->alias(
			static function ( $key, $value, $url ) {
				return $url . '&' . $key . '=' . $value;
			},
		);

		$this->copy_links->allows( 'is_rewrite_copy' )->andReturn( false );
		$this->post_duplicator->allows( 'is_refusal' )->andReturn( false );
		$this->post_duplicator->allows( 'get_copy_options' )->andReturn( [ 'copy_children' => true ] );

		// The user may copy every page but page 2.
		$this->copy_permissions
			->allows( 'check_copy' )
			->andReturnUsing(
				static function ( $post ) {
					return ( $post->ID !== 2 ) ? true : new WP_Error( 'duplicate_post_cannot_edit', 'The reason' );
				},
			);

		$copied = [];
		$this->post_duplicator
			->allows( 'create_copy' )
			->andReturnUsing(
				static function ( $post ) use ( &$copied ) {
					$copied[] = $post->ID;

					return ( $post->ID + 10 );
				},
			);

		$this->assertSame(
			$expected_address,
			$this->instance->bulk_action_handler( 'edit.php?', 'duplicate_post_bulk_clone', $selected ),
		);
		$this->assertSame( $expected_copies, $copied );
	}

	/**
	 * Provides selections of pages, in a tree where the user may not copy the page in the middle.
	 *
	 * @return array<string, array{0: array<int>, 1: array<int>, 2: string}>
	 */
	public static function provide_selections_under_a_page_that_the_user_may_not_copy() {
		return [
			'the parent that the user may not copy is selected too' => [
				[ 2, 3 ],
				[ 3 ],
				'edit.php?&bulk_cloned=1&bulk_cloned_skipped=1',
			],
			'the page that the user may not copy stands between two selected pages' => [
				[ 1, 3 ],
				[ 1, 3 ],
				'edit.php?&bulk_cloned=2',
			],
			'the page that the user may not copy is selected with its parent' => [
				[ 1, 2 ],
				[ 1 ],
				'edit.php?&bulk_cloned=1&bulk_cloned_skipped=1',
			],
			'every page is selected' => [
				[ 1, 2, 3 ],
				[ 1, 3 ],
				'edit.php?&bulk_cloned=2&bulk_cloned_skipped=1',
			],
		];
	}

	/**
	 * Tests that a selected page whose parent does not exist any more is copied, and that no options are asked for that parent.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Handlers\Bulk_Handler::bulk_action_handler
	 * @covers \Yoast\WP\Duplicate_Post\Handlers\Bulk_Handler::handle_bulk_clone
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
		$this->copy_permissions->allows( 'check_copy' )->andReturnTrue();
		Monkey\Functions\when( 'is_wp_error' )->justReturn( false );
		Monkey\Functions\when( 'add_query_arg' )->returnArg( 2 );

		$this->copy_links->allows( 'is_rewrite_copy' )->andReturn( false );
		$this->post_duplicator->allows( 'is_refusal' )->andReturn( false );

		$this->post_duplicator
			->expects( 'get_copy_options' )
			->never();

		$this->post_duplicator
			->expects( 'create_copy' )
			->once()
			->with( $post )
			->andReturn( 13 );

		$this->assertSame( 1, $this->instance->bulk_action_handler( 'http://example.com/wp-admin/edit.php', 'duplicate_post_bulk_clone', [ 3 ] ) );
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
	 * Tests what the bulk rewrite counts: a rewrite that starts, a rewrite that is refused as skipped,
	 * and nothing for a rewrite copy that is not stored.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Handlers\Bulk_Handler::bulk_action_handler
	 * @covers \Yoast\WP\Duplicate_Post\Handlers\Bulk_Handler::handle_bulk_rewrite
	 *
	 * @dataProvider provide_results_of_a_bulk_rewrite
	 *
	 * @param array<int, int|string> $results          The answer of create_rewrite_copy() for each ticked post, by the ID of the post:
	 *                                                 the ID of the copy, or the code of an error.
	 * @param string                 $expected_address The address that WordPress goes to afterwards.
	 *
	 * @return void
	 */
	public function test_rewrite_bulk_action_handler_counts_the_results( array $results, $expected_address ) {
		$this->stub_wordpress_for_a_bulk_rewrite();

		$this->copy_links->allows( 'can_be_rewritten' )->andReturnTrue();
		$this->post_duplicator
			->expects( 'create_rewrite_copy' )
			->times( \count( $results ) )
			->andReturnUsing(
				static function ( $post ) use ( $results ) {
					$result = $results[ $post->ID ];

					return \is_int( $result ) ? $result : new WP_Error( $result, 'The reason' );
				},
			);
		$this->post_duplicator
			->allows( 'is_refusal' )
			->andReturnUsing(
				static function ( $result ) {
					return $result instanceof WP_Error && $result->get_error_code() === 'duplicate_post_cannot_edit';
				},
			);

		Monkey\Functions\expect( 'wp_die' )->never();

		$this->assertSame(
			$expected_address,
			$this->instance->bulk_action_handler( 'edit.php?', 'duplicate_post_bulk_rewrite_republish', \array_keys( $results ) ),
		);
	}

	/**
	 * Provides the answers of create_rewrite_copy() for the ticked posts, with the address that WordPress goes to afterwards.
	 *
	 * @return array<string, array{0: array<int, int|string>, 1: string}>
	 */
	public static function provide_results_of_a_bulk_rewrite() {
		return [
			'two rewrites that start' => [
				[
					1 => 11,
					2 => 12,
				],
				'edit.php?&bulk_rewriting=2',
			],
			'two rewrites that are refused' => [
				[
					1 => 'duplicate_post_cannot_edit',
					2 => 'duplicate_post_cannot_edit',
				],
				'edit.php?&bulk_rewriting=0&bulk_rewriting_skipped=2',
			],
			'a rewrite copy that is not stored' => [
				[ 1 => 'db_insert_error' ],
				'edit.php?&bulk_rewriting=0',
			],
			'a refusal, an error and then a rewrite that starts' => [
				[
					1 => 'duplicate_post_cannot_edit',
					2 => 'db_insert_error',
					3 => 13,
				],
				'edit.php?&bulk_rewriting=1&bulk_rewriting_skipped=1',
			],
		];
	}

	/**
	 * Tests that the bulk rewrite passes over a post that cannot be rewritten and a post that does not exist, without counting them,
	 * and goes on with the post after them.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Handlers\Bulk_Handler::bulk_action_handler
	 * @covers \Yoast\WP\Duplicate_Post\Handlers\Bulk_Handler::handle_bulk_rewrite
	 *
	 * @return void
	 */
	public function test_rewrite_bulk_action_handler_passes_over_posts_that_cannot_be_rewritten() {
		$this->stub_wordpress_for_a_bulk_rewrite();

		$this->copy_links
			->expects( 'can_be_rewritten' )
			->twice()
			->andReturnUsing(
				static function ( $post ) {
					return $post->ID === 2;
				},
			);
		$this->post_duplicator
			->expects( 'create_rewrite_copy' )
			->once()
			->withArgs(
				static function ( $post ) {
					return $post->ID === 2;
				},
			)
			->andReturn( 12 );
		$this->post_duplicator
			->expects( 'is_refusal' )
			->once()
			->with( 12 )
			->andReturnFalse();

		$this->assertSame(
			'edit.php?&bulk_rewriting=1',
			$this->instance->bulk_action_handler( 'edit.php?', 'duplicate_post_bulk_rewrite_republish', [ 1, 404, 2 ] ),
		);
	}

	/**
	 * Makes WordPress find every post apart from the one with the ID 404, recognize an error, and add a value to an address.
	 *
	 * @return void
	 */
	private function stub_wordpress_for_a_bulk_rewrite() {
		Monkey\Functions\when( 'get_post' )->alias(
			static function ( $post_id ) {
				if ( $post_id === 404 ) {
					return null;
				}

				$post     = Mockery::mock( WP_Post::class );
				$post->ID = $post_id;

				return $post;
			},
		);
		Monkey\Functions\when( 'is_wp_error' )->alias(
			static function ( $value ) {
				return $value instanceof WP_Error;
			},
		);
		Monkey\Functions\when( 'add_query_arg' )->alias(
			static function ( $key, $value, $url ) {
				return $url . '&' . $key . '=' . $value;
			},
		);
	}
}
