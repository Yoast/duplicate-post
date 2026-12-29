<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit\Handlers;

use Brain\Monkey;
use Exception;
use Mockery;
use RuntimeException;
use WP_Error;
use WP_Post;
use Yoast\WP\Duplicate_Post\Copy_Permissions;
use Yoast\WP\Duplicate_Post\Handlers\Link_Handler;
use Yoast\WP\Duplicate_Post\Post_Duplicator;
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
		$this->copy_permissions = Mockery::mock( Copy_Permissions::class );

		$this->instance = new Link_Handler( $this->post_duplicator, $this->copy_permissions );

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
		unset( $_GET['post'], $_GET['classic-editor'] );

		parent::tear_down();
	}

	/**
	 * Tests that the links "New Draft" and "Clone" ask for the copy with the right values, without a check of the post
	 * of their own, and show the message of a copy that is refused.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Handlers\Link_Handler::new_draft_link_action_handler
	 * @covers \Yoast\WP\Duplicate_Post\Handlers\Link_Handler::clone_link_action_handler
	 *
	 * @dataProvider provide_links_that_copy
	 *
	 * @param string            $method    The method that handles the link.
	 * @param string            $nonce     The name of the nonce of the link for the post with the ID 123.
	 * @param array<int, mixed> $arguments What create_copy() receives after the post.
	 *
	 * @return void
	 */
	public function test_link_shows_the_message_of_a_copy_that_is_refused( $method, $nonce, array $arguments ) {
		$error = new WP_Error( 'duplicate_post_cannot_edit', 'The reason of the refusal' );

		$this->copy_permissions->allows( 'can_user_copy' )->andReturnTrue();
		$this->copy_permissions->expects( 'can_user_copy_post' )->never();
		$this->copy_permissions->expects( 'check_copy' )->never();

		Monkey\Functions\expect( 'check_admin_referer' )
			->once()
			->with( $nonce );

		$this->post_duplicator
			->expects( 'create_copy' )
			->once()
			->with( $this->post, ...$arguments )
			->andReturn( $error );
		$this->post_duplicator
			->expects( 'is_refusal' )
			->once()
			->with( $error )
			->andReturnTrue();
		$this->post_duplicator->expects( 'create_duplicate_from_settings' )->never();

		Monkey\Functions\expect( 'wp_die' )
			->once()
			->with( 'The reason of the refusal' )
			->andThrow( Exception::class, 'wp_die called.' );

		$this->expectException( Exception::class );
		$this->expectExceptionMessage( 'wp_die called.' );

		$this->instance->$method();
	}

	/**
	 * Tests that the links "New Draft" and "Clone" show a message of their own when the copy is not stored.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Handlers\Link_Handler::new_draft_link_action_handler
	 * @covers \Yoast\WP\Duplicate_Post\Handlers\Link_Handler::clone_link_action_handler
	 *
	 * @dataProvider provide_links_that_copy
	 *
	 * @param string            $method    The method that handles the link.
	 * @param string            $nonce     The name of the nonce of the link for the post with the ID 123.
	 * @param array<int, mixed> $arguments What create_copy() receives after the post.
	 *
	 * @return void
	 */
	public function test_link_shows_a_message_when_the_copy_is_not_stored( $method, $nonce, array $arguments ) {
		$error = new WP_Error( 'db_insert_error', 'The reason of WordPress' );

		$this->copy_permissions->allows( 'can_user_copy' )->andReturnTrue();

		Monkey\Functions\expect( 'check_admin_referer' )
			->once()
			->with( $nonce );
		Monkey\Functions\when( 'is_wp_error' )->justReturn( true );

		$this->post_duplicator
			->expects( 'create_copy' )
			->once()
			->with( $this->post, ...$arguments )
			->andReturn( $error );
		$this->post_duplicator
			->expects( 'is_refusal' )
			->once()
			->with( $error )
			->andReturnFalse();

		Monkey\Functions\expect( 'wp_die' )
			->once()
			->with( 'Copy creation failed, could not create a copy.' )
			->andThrow( Exception::class, 'wp_die called.' );

		$this->expectException( Exception::class );
		$this->expectExceptionMessage( 'wp_die called.' );

		$this->instance->$method();
	}

	/**
	 * Provides the two links that make a copy.
	 *
	 * @return array<string, array<string|array<int, mixed>>> The method that handles the link, the name of its nonce, what create_copy() receives after the post.
	 */
	public static function provide_links_that_copy() {
		return [
			'New Draft' => [ 'new_draft_link_action_handler', 'duplicate_post_new_draft_123', [ [], 'draft' ] ],
			'Clone'     => [ 'clone_link_action_handler', 'duplicate_post_clone_123', [] ],
		];
	}

	/**
	 * Tests that the link "Rewrite & Republish" leaves the checks of the post to create_rewrite_copy(),
	 * and shows the message of a rewrite that is refused.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Handlers\Link_Handler::rewrite_link_action_handler
	 *
	 * @return void
	 */
	public function test_rewrite_link_shows_the_message_of_a_rewrite_that_is_refused() {
		$this->expect_rewrite_link_result( new WP_Error( 'duplicate_post_not_published', 'The reason & the refusal' ), true );

		Monkey\Functions\when( 'esc_html' )->alias( 'htmlspecialchars' );
		Monkey\Functions\expect( 'wp_die' )
			->once()
			->with( 'The reason &amp; the refusal' )
			->andThrow( Exception::class, 'wp_die called.' );

		$this->expectException( Exception::class );
		$this->expectExceptionMessage( 'wp_die called.' );

		$this->instance->rewrite_link_action_handler();
	}

	/**
	 * Tests that the link "Rewrite & Republish" shows a message of its own when the rewrite copy is not stored.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Handlers\Link_Handler::rewrite_link_action_handler
	 *
	 * @return void
	 */
	public function test_rewrite_link_shows_a_message_when_the_copy_is_not_stored() {
		$this->expect_rewrite_link_result( new WP_Error( 'db_insert_error', 'The reason of WordPress' ), false );

		Monkey\Functions\when( 'is_wp_error' )->justReturn( true );
		Monkey\Functions\expect( 'wp_die' )
			->once()
			->with( 'Copy creation failed, could not create a copy.' )
			->andThrow( Exception::class, 'wp_die called.' );

		$this->expectException( Exception::class );
		$this->expectExceptionMessage( 'wp_die called.' );

		$this->instance->rewrite_link_action_handler();
	}

	/**
	 * Tests that the link "Rewrite & Republish" starts no rewrite when WordPress refuses the nonce of the request.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Handlers\Link_Handler::rewrite_link_action_handler
	 *
	 * @return void
	 */
	public function test_rewrite_link_checks_the_nonce_before_the_rewrite_starts() {
		$this->copy_permissions->allows( 'can_user_copy' )->andReturnTrue();

		Monkey\Functions\expect( 'check_admin_referer' )
			->once()
			->with( 'duplicate_post_rewrite_123' )
			->andThrow( Exception::class, 'The nonce is refused.' );

		$this->post_duplicator->expects( 'create_rewrite_copy' )->never();

		$this->expectException( Exception::class );
		$this->expectExceptionMessage( 'The nonce is refused.' );

		$this->instance->rewrite_link_action_handler();
	}

	/**
	 * Tests that the link "Rewrite & Republish" goes to the screen that edits the rewrite copy, in the editor that the request asks for.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Handlers\Link_Handler::rewrite_link_action_handler
	 *
	 * @dataProvider provide_editors_of_the_rewrite_copy
	 *
	 * @param array<string, string> $query            What the address of the link carries besides the post.
	 * @param string                $expected_address The address that WordPress goes to.
	 *
	 * @return void
	 */
	public function test_rewrite_link_goes_to_the_copy( array $query, $expected_address ) {
		foreach ( $query as $name => $value ) {
			$_GET[ $name ] = $value;
		}

		$this->expect_rewrite_link_result( 456, false );

		Monkey\Functions\when( 'is_wp_error' )->justReturn( false );
		Monkey\Functions\when( 'admin_url' )->returnArg();
		Monkey\Functions\when( 'add_query_arg' )->alias(
			static function ( $values, $url ) {
				return $url . '&' . \http_build_query( $values );
			},
		);
		Monkey\Functions\expect( 'wp_die' )->never();
		$address = '';
		Monkey\Functions\when( 'wp_safe_redirect' )->alias(
			static function ( $location ) use ( &$address ) {
				$address = $location;

				throw new Exception( 'wp_safe_redirect called.' );
			},
		);

		try {
			$this->instance->rewrite_link_action_handler();
		} catch ( Exception $exception ) {
			$this->assertSame( 'wp_safe_redirect called.', $exception->getMessage() );
		}

		$this->assertSame( $expected_address, $address );
	}

	/**
	 * Provides requests with and without the classic editor, each with the address that WordPress goes to.
	 *
	 * @return array<string, array{0: array<string, string>, 1: string}>
	 */
	public static function provide_editors_of_the_rewrite_copy() {
		return [
			'the editor of the site' => [ [], 'post.php?action=edit&post=456&rewriting=1&ids=123' ],
			'the classic editor'     => [ [ 'classic-editor' => '' ], 'post.php?action=edit&post=456&classic-editor&rewriting=1&ids=123' ],
		];
	}

	/**
	 * Expects one valid request of the link "Rewrite & Republish" for the post with the ID 123, from a user who may copy posts.
	 *
	 * @param int|WP_Error $result     What create_rewrite_copy() answers.
	 * @param bool         $is_refusal Whether the answer is a refusal.
	 *
	 * @return void
	 */
	private function expect_rewrite_link_result( $result, $is_refusal ) {
		$this->copy_permissions->allows( 'can_user_copy' )->andReturnTrue();

		Monkey\Functions\expect( 'check_admin_referer' )
			->once()
			->with( 'duplicate_post_rewrite_123' );

		$this->post_duplicator
			->expects( 'create_rewrite_copy' )
			->once()
			->with( $this->post )
			->andReturn( $result );
		$this->post_duplicator
			->expects( 'is_refusal' )
			->once()
			->with( $result )
			->andReturn( $is_refusal );
	}

	/**
	 * Tests that each link refuses a user who may not copy posts, before it reads the request.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Handlers\Link_Handler::new_draft_link_action_handler
	 * @covers \Yoast\WP\Duplicate_Post\Handlers\Link_Handler::clone_link_action_handler
	 * @covers \Yoast\WP\Duplicate_Post\Handlers\Link_Handler::rewrite_link_action_handler
	 *
	 * @dataProvider provide_links
	 *
	 * @param string $method The method that handles the link.
	 *
	 * @return void
	 */
	public function test_link_refuses_a_user_who_may_not_copy( $method ) {
		$this->copy_permissions
			->expects( 'can_user_copy' )
			->once()
			->andReturnFalse();

		Monkey\Functions\expect( 'check_admin_referer' )->never();
		Monkey\Functions\expect( 'get_post' )->never();

		$this->post_duplicator->expects( 'create_copy' )->never();
		$this->post_duplicator->expects( 'create_rewrite_copy' )->never();

		Monkey\Functions\expect( 'wp_die' )
			->once()
			->with( 'Current user is not allowed to copy posts.' )
			->andThrow( Exception::class, 'wp_die called.' );

		$this->expectException( Exception::class );
		$this->expectExceptionMessage( 'wp_die called.' );

		$this->instance->$method();
	}

	/**
	 * Provides the three links.
	 *
	 * @return array<string, array<string>> The method that handles the link.
	 */
	public static function provide_links() {
		return [
			'New Draft'           => [ 'new_draft_link_action_handler' ],
			'Clone'               => [ 'clone_link_action_handler' ],
			'Rewrite & Republish' => [ 'rewrite_link_action_handler' ],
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
		$this->post_duplicator->expects( 'create_copy' )->with( $this->post )->andReturn( 456 );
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
		$this->post_duplicator->expects( 'create_copy' )->with( $this->post )->andReturn( 456 );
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
