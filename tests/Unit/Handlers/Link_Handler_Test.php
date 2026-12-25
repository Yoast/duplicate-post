<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit\Handlers;

use Brain\Monkey;
use Exception;
use Mockery;
use RuntimeException;
use WP_Post;
use Yoast\WP\Duplicate_Post\Copy_Permissions;
use Yoast\WP\Duplicate_Post\Handlers\Link_Handler;
use Yoast\WP\Duplicate_Post\Post_Duplicator;
use Yoast\WP\Duplicate_Post\Rewrite_Copies;
use Yoast\WP\Duplicate_Post\Tests\Unit\TestCase;

/**
 * Test the Link_Handler class.
 */
final class Link_Handler_Test extends TestCase {

	/**
	 * Holds the post duplicator.
	 *
	 * @var Post_Duplicator|Mockery\MockInterface
	 */
	protected $post_duplicator;

	/**
	 * The relationship between a post and its Rewrite & Republish copy.
	 *
	 * @var Rewrite_Copies|Mockery\MockInterface
	 */
	protected $rewrite_copies;

	/**
	 * What the user may copy.
	 *
	 * @var Copy_Permissions|Mockery\MockInterface
	 */
	protected $copy_permissions;

	/**
	 * The instance.
	 *
	 * @var Link_Handler
	 */
	protected $instance;

	/**
	 * The post that the link is about.
	 *
	 * @var WP_Post|Mockery\MockInterface
	 */
	protected $post;

	/**
	 * Sets the instance and a request for the post with the ID 123.
	 *
	 * @return void
	 */
	protected function set_up() {
		parent::set_up();

		$this->stubEscapeFunctions();
		$this->stubTranslationFunctions();

		$this->post_duplicator  = Mockery::mock( Post_Duplicator::class );
		$this->rewrite_copies   = Mockery::mock( Rewrite_Copies::class );
		$this->copy_permissions = Mockery::mock( Copy_Permissions::class );

		$this->instance = new Link_Handler( $this->post_duplicator, $this->rewrite_copies, $this->copy_permissions );

		$this->post     = Mockery::mock( WP_Post::class );
		$this->post->ID = 123;

		$_GET['post'] = '123';

		Monkey\Functions\when( 'wp_unslash' )->returnArg();
		Monkey\Functions\when( 'get_post' )->justReturn( $this->post );
	}

	/**
	 * Cleans up after each test.
	 *
	 * @return void
	 */
	protected function tear_down() {
		unset( $_GET['post'] );

		parent::tear_down();
	}

	/**
	 * Tests that each link refuses a post that the user is not allowed to copy, and copies nothing.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Handlers\Link_Handler::new_draft_link_action_handler
	 * @covers \Yoast\WP\Duplicate_Post\Handlers\Link_Handler::clone_link_action_handler
	 * @covers \Yoast\WP\Duplicate_Post\Handlers\Link_Handler::rewrite_link_action_handler
	 *
	 * @dataProvider provide_links
	 *
	 * @param string $method The method that handles the link.
	 * @param string $nonce  The name of the nonce of the link for the post with the ID 123.
	 *
	 * @return void
	 */
	public function test_link_refuses_a_post_that_the_user_cannot_copy( $method, $nonce ) {
		$this->copy_permissions->allows( 'can_user_copy' )->andReturnTrue();

		Monkey\Functions\expect( 'check_admin_referer' )
			->once()
			->with( $nonce );

		$this->copy_permissions
			->expects( 'can_user_copy_post' )
			->once()
			->with( $this->post )
			->andReturnFalse();

		$this->post_duplicator->expects( 'create_duplicate_from_settings' )->never();
		$this->post_duplicator->expects( 'create_duplicate_for_rewrite_and_republish' )->never();

		Monkey\Functions\expect( 'wp_die' )
			->once()
			->with( 'You aren\'t allowed to duplicate this post' )
			->andThrow( Exception::class, 'wp_die called.' );

		$this->expectException( Exception::class );
		$this->expectExceptionMessage( 'wp_die called.' );

		$this->instance->$method();
	}

	/**
	 * Provides the three links.
	 *
	 * @return array<string, array<string>> The method that handles the link, the name of its nonce.
	 */
	public static function provide_links() {
		return [
			'New Draft'           => [ 'new_draft_link_action_handler', 'duplicate_post_new_draft_123' ],
			'Clone'               => [ 'clone_link_action_handler', 'duplicate_post_clone_123' ],
			'Rewrite & Republish' => [ 'rewrite_link_action_handler', 'duplicate_post_rewrite_123' ],
		];
	}

	/**
	 * Tests that the clone handler redirects to a relative post list URL.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Handlers\Link_Handler::clone_link_action_handler
	 *
	 * @return void
	 */
	public function test_clone_link_action_handler_uses_relative_redirect_url() {
		$this->post->post_type = 'post';

		$this->copy_permissions->expects( 'can_user_copy' )->andReturnTrue();
		$this->copy_permissions->expects( 'can_user_copy_post' )->with( $this->post )->andReturnTrue();
		$this->rewrite_copies->expects( 'is_copy' )->with( $this->post )->andReturnFalse();
		$this->post_duplicator->expects( 'create_duplicate_from_settings' )->with( $this->post )->andReturn( 456 );
		$this->post_duplicator->expects( 'is_refusal' )->with( 456 )->andReturnFalse();

		Monkey\Functions\expect( '\\check_admin_referer' )
			->with( 'duplicate_post_clone_123' );
		Monkey\Functions\expect( '\\is_wp_error' )
			->with( 456 )
			->andReturn( false );
		Monkey\Functions\expect( '\\wp_get_referer' )
			->andReturn( 'https://admin.example.test/wp-admin/edit.php' );
		Monkey\Functions\expect( '\\remove_query_arg' )
			->with( [ 'trashed', 'untrashed', 'deleted', 'cloned', 'ids' ], 'https://admin.example.test/wp-admin/edit.php' )
			->andReturn( 'https://admin.example.test/wp-admin/edit.php' );
		Monkey\Functions\expect( '\\wp_make_link_relative' )
			->with( 'https://admin.example.test/wp-admin/edit.php' )
			->andReturn( '/wp-admin/edit.php' );
		Monkey\Functions\expect( '\\add_query_arg' )
			->with(
				[
					'cloned' => 1,
					'ids'    => 123,
				],
				'/wp-admin/edit.php',
			)
			->andReturn( '/wp-admin/edit.php?cloned=1&ids=123' );
		Monkey\Functions\expect( '\\wp_safe_redirect' )
			->with( '/wp-admin/edit.php?cloned=1&ids=123' )
			->andThrow( new RuntimeException() );

		$this->expectException( RuntimeException::class );
		$this->instance->clone_link_action_handler();
	}

	/**
	 * Tests that the clone handler redirects to a relative post list URL when the referer is rejected.
	 *
	 * This covers installs where the WordPress Address and the Site Address are on different
	 * hosts: wp_get_referer() returns false and the admin_url() fallback must stay usable.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Handlers\Link_Handler::clone_link_action_handler
	 *
	 * @return void
	 */
	public function test_clone_link_action_handler_falls_back_to_relative_post_list_url() {
		$this->post->post_type = 'post';

		$this->copy_permissions->expects( 'can_user_copy' )->andReturnTrue();
		$this->copy_permissions->expects( 'can_user_copy_post' )->with( $this->post )->andReturnTrue();
		$this->rewrite_copies->expects( 'is_copy' )->with( $this->post )->andReturnFalse();
		$this->post_duplicator->expects( 'create_duplicate_from_settings' )->with( $this->post )->andReturn( 456 );
		$this->post_duplicator->expects( 'is_refusal' )->with( 456 )->andReturnFalse();

		Monkey\Functions\expect( '\\check_admin_referer' )
			->with( 'duplicate_post_clone_123' );
		Monkey\Functions\expect( '\\is_wp_error' )
			->with( 456 )
			->andReturn( false );
		Monkey\Functions\expect( '\\wp_get_referer' )
			->andReturn( false );
		Monkey\Functions\expect( '\\admin_url' )
			->with( 'edit.php' )
			->andReturn( 'https://admin.example.test/wp-admin/edit.php' );
		Monkey\Functions\expect( '\\add_query_arg' )
			->with( 'post_type', 'post', 'https://admin.example.test/wp-admin/edit.php' )
			->andReturn( 'https://admin.example.test/wp-admin/edit.php?post_type=post' );
		Monkey\Functions\expect( '\\wp_make_link_relative' )
			->with( 'https://admin.example.test/wp-admin/edit.php?post_type=post' )
			->andReturn( '/wp-admin/edit.php?post_type=post' );
		Monkey\Functions\expect( '\\add_query_arg' )
			->with(
				[
					'cloned' => 1,
					'ids'    => 123,
				],
				'/wp-admin/edit.php?post_type=post',
			)
			->andReturn( '/wp-admin/edit.php?post_type=post&cloned=1&ids=123' );
		Monkey\Functions\expect( '\\wp_safe_redirect' )
			->with( '/wp-admin/edit.php?post_type=post&cloned=1&ids=123' )
			->andThrow( new RuntimeException() );

		$this->expectException( RuntimeException::class );
		$this->instance->clone_link_action_handler();
	}
}
