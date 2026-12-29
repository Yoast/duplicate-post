<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit;

use Brain\Monkey;
use Exception;
use Mockery;
use WP_Error;
use WP_Post;
use WP_REST_Request;
use Yoast\WP\Duplicate_Post\Copy_Links;
use Yoast\WP\Duplicate_Post\Copy_Permissions;
use Yoast\WP\Duplicate_Post\Post_Duplicator;
use Yoast\WP\Duplicate_Post\Post_Republisher;
use Yoast\WP\Duplicate_Post\Post_Types;
use Yoast\WP\Duplicate_Post\Tests\Unit\Doubles\WP_CLI_Double;

/**
 * Test the Post_Republisher class.
 */
final class Post_Republisher_Test extends TestCase {

	/**
	 * The instance.
	 *
	 * @var Post_Republisher|Mockery\Mock
	 */
	protected $instance;

	/**
	 * The Post_Duplicator object.
	 *
	 * @var Post_Duplicator
	 */
	protected $post_duplicator;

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
	 * What the user may copy.
	 *
	 * @var Copy_Permissions|Mockery\MockInterface
	 */
	protected $copy_permissions;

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

		$this->instance = new Post_Republisher(
			$this->post_duplicator,
			$this->post_types,
			$this->copy_links,
			$this->copy_permissions,
		);
	}

	/**
	 * Cleans up after each test.
	 *
	 * @return void
	 */
	protected function tear_down() {
		unset(
			$_GET['post'],
			$_GET['action'],
			$_GET['meta-box-loader'],
			$_GET['dprepublished'],
			$_GET['dpcopy'],
			$_POST['ID'],
		);

		parent::tear_down();
	}

	/**
	 * Tests the constructor.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::__construct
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
	 * Tests the registration of the hooks.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::register_hooks
	 *
	 * @return void
	 */
	public function test_register_hooks() {
		$this->post_types
			->expects( 'get_enabled' )
			->once()
			->andReturn( [ 'post', 'page' ] );

		$this->instance->register_hooks();

		$expected_actions = [
			[ 'init', 'register_post_statuses', 10 ],
			[ 'pre_post_update', 'remove_mark_of_republish', 10 ],
			[ 'wp_after_insert_post', 'republish_after_save', \PHP_INT_MAX ],
			[ 'rest_api_init', 'register_rest_fields', 10 ],
			[ 'wp_before_execute_ability', 'start_ability', 10 ],
			[ 'wp_after_execute_ability', 'delete_copies_after_ability', 10 ],
			[ 'shutdown', 'delete_copies_after_request', 0 ],
			[ 'load-post.php', 'clean_up_after_redirect', 10 ],
			[ 'load-post.php', 'clean_up_orphaned_copy', 11 ],
			[ 'before_delete_post', 'clean_up_when_copy_manually_deleted', 10 ],
			[ 'publish_future_post', 'republish_due_copy', 5 ],
			[ 'future_to_publish', 'republish_scheduled_post', 10 ],
		];
		foreach ( $expected_actions as list( $hook_name, $method, $priority ) ) {
			$this->assertSame( $priority, \has_action( $hook_name, [ $this->instance, $method ] ), $hook_name );
		}

		$expected_filters = [
			[ 'wp_insert_post_data', 'change_post_copy_status', 1 ],
			[ 'rest_pre_insert_post', 'check_rest_save', 10 ],
			[ 'rest_pre_insert_page', 'check_rest_save', 10 ],
			[ 'rest_request_after_callbacks', 'finish_rest_save', 10 ],
			[ 'redirect_post_location', 'change_redirect_after_save', \PHP_INT_MAX ],
		];
		foreach ( $expected_filters as list( $hook_name, $method, $priority ) ) {
			$this->assertSame( $priority, \has_filter( $hook_name, [ $this->instance, $method ] ), $hook_name );
		}

		foreach ( [ 'wp_insert_post', 'rest_after_insert_post', 'rest_after_insert_page' ] as $hook_name ) {
			$this->assertFalse( \has_action( $hook_name ), $hook_name );
		}
	}

	/**
	 * Stubs a Rewrite & Republish copy with the ID 123 and its original with the ID 1.
	 *
	 * Without changes, the copy has the republish status and the user is allowed to republish it.
	 *
	 * @param array<string, string|bool> $changes What differs from that.
	 *
	 * @return array<WP_Post|Mockery\MockInterface> The copy and the original.
	 */
	private function stub_copy( array $changes = [] ) {
		$state = \array_merge(
			[
				'copy_status'     => 'dp-rewrite-republish',
				'copy_date_gmt'   => '2030-01-01 09:00:00',
				'is_copy'         => true,
				'has_original'    => true,
				'original_status' => 'publish',
				'can_republish'   => true,
				'was_republished' => true,
			],
			$changes,
		);

		$original              = Mockery::mock( WP_Post::class );
		$original->ID          = 1;
		$original->post_name   = 'the-original';
		$original->post_status = $state['original_status'];
		$original->post_date   = '2020-01-01 10:00:00';

		$copy                = Mockery::mock( WP_Post::class );
		$copy->ID            = 123;
		$copy->post_name     = 'the-copy';
		$copy->post_status   = $state['copy_status'];
		$copy->post_date     = '2030-01-01 10:00:00';
		$copy->post_date_gmt = $state['copy_date_gmt'];

		$this->copy_links
			->allows( 'is_rewrite_copy' )
			->with( $copy )
			->andReturn( $state['is_copy'] );

		$this->copy_links
			->allows( 'get_original' )
			->with( 123 )
			->andReturn( ( $state['has_original'] ) ? $original : null );
		$this->copy_links
			->allows( 'get_original_id' )
			->with( 123 )
			->andReturn( ( $state['has_original'] ) ? 1 : 0 );

		Monkey\Functions\when( '\get_post' )->alias(
			static function ( $post_or_id ) use ( $copy, $original ) {
				return ( $post_or_id === 1 ) ? $original : $copy;
			},
		);

		$this->copy_permissions
			->allows( 'can_user_republish' )
			->with( $original )
			->andReturn( $state['can_republish'] );

		$this->copy_links
			->allows( 'was_republished' )
			->with( 123 )
			->andReturn( $state['was_republished'] );

		return [ $copy, $original ];
	}

	/**
	 * Expects that the copy overwrites its original, one time.
	 *
	 * @param WP_Post|Mockery\MockInterface $copy            The copy.
	 * @param WP_Post|Mockery\MockInterface $original        The original.
	 * @param string                        $expected_status The status that the original gets.
	 * @param bool                          $preserve_date   Whether the copy must leave the original dates alone.
	 *
	 * @return void
	 */
	private function expect_republish( $copy, $original, $expected_status = 'publish', $preserve_date = false ) {
		Monkey\Actions\expectDone( 'duplicate_post_before_republish' )
			->once()
			->with( $copy, $original );

		$this->post_duplicator
			->expects( 'copy_to_original' )
			->once()
			->with( $copy, $original );

		Monkey\Functions\expect( '\wp_update_post' )
			->once()
			->with(
				Mockery::on(
					static function ( $post ) use ( $expected_status, $preserve_date ) {
						if ( $post->ID !== 1 || $post->post_name !== 'the-original' || $post->post_status !== $expected_status ) {
							return false;
						}

						if ( ! $preserve_date ) {
							return true;
						}

						return empty( $post->post_date )
							&& empty( $post->post_date_gmt )
							&& empty( $post->post_modified )
							&& empty( $post->post_modified_gmt );
					},
				),
			)
			->andReturn( 1 );

		Monkey\Functions\expect( '\update_post_meta' )
			->once()
			->with( 123, '_dp_has_been_republished', '1' );

		Monkey\Actions\expectAdded( 'post_updated' )
			->once()
			->with( 'wp_save_post_revision', 10, 1 );

		Monkey\Actions\expectDone( 'duplicate_post_after_republish' )
			->once()
			->with( $copy, $original );
	}

	/**
	 * Expects that no copy overwrites its original.
	 *
	 * @return void
	 */
	private function expect_no_republish() {
		$this->post_duplicator
			->expects( 'copy_to_original' )
			->never();

		Monkey\Functions\expect( '\update_post_meta' )
			->never();

		Monkey\Actions\expectDone( 'duplicate_post_before_republish' )
			->never();
	}

	/**
	 * Expects that the copy is set back to a draft without the mark of a republish, one time.
	 *
	 * @return void
	 */
	private function expect_draft() {
		Monkey\Functions\expect( '\delete_post_meta' )
			->once()
			->with( 123, '_dp_has_been_republished' );

		Monkey\Functions\expect( '\wp_update_post' )
			->once()
			->with(
				[
					'ID'          => 123,
					'post_status' => 'draft',
				],
			);
	}

	/**
	 * Returns a request to the REST route of a post.
	 *
	 * @param bool|null $has_parameter The value of the parameter that asks to delete the copy. Null when the request does not carry it.
	 * @param string    $route         The route.
	 *
	 * @return WP_REST_Request|Mockery\MockInterface The request.
	 */
	private function mock_rest_request( $has_parameter = null, $route = '/wp/v2/posts/123' ) {
		$request = Mockery::mock( WP_REST_Request::class );
		$request->allows( 'get_route' )->andReturn( $route );
		$request->allows( 'get_param' )->with( 'duplicate_post_delete_copy' )->andReturn( $has_parameter );

		return $request;
	}

	/**
	 * Expects that a copy is deleted, one time.
	 *
	 * @param int      $copy_id            The ID of the copy.
	 * @param int|null $post_id            The ID of the original, or null when the original is gone.
	 * @param bool     $permanently_delete Whether the copy skips the trash.
	 *
	 * @return void
	 */
	private function expect_deleted_copy( $copy_id, $post_id, $permanently_delete = true ) {
		Monkey\Actions\expectDone( 'duplicate_post_after_rewriting' )
			->once()
			->with( $copy_id, $post_id );

		Monkey\Functions\expect( '\wp_delete_post' )
			->once()
			->with( $copy_id, $permanently_delete );

		if ( $post_id === null ) {
			Monkey\Functions\expect( '\delete_post_meta' )
				->never();

			return;
		}

		Monkey\Functions\expect( '\delete_post_meta' )
			->once()
			->with( $post_id, '_dp_has_rewrite_republish_copy', $copy_id );
	}

	/**
	 * Expects that no copy is deleted.
	 *
	 * @return void
	 */
	private function expect_no_deleted_copy() {
		Monkey\Functions\expect( '\wp_delete_post' )
			->never();

		Monkey\Actions\expectDone( 'duplicate_post_after_rewriting' )
			->never();
	}

	/**
	 * Tests that a republish from the Classic Editor changes the address to that of the original and keeps the copy.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish_after_save
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::handle_republish_request
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::remember_republished_copy
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::change_redirect_after_save
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::delete_copies_after_request
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::delete_republished_copies
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish_post_elements
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::determine_post_status
	 *
	 * @return void
	 */
	public function test_classic_editor_goes_to_the_original_and_the_copy_is_kept() {
		list( $copy, $original ) = $this->stub_copy();

		$this->expect_republish( $copy, $original );
		$this->expect_no_deleted_copy();

		Monkey\Functions\when( '\wp_create_nonce' )->justReturn( '12345678' );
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

		$this->instance->republish_after_save( 123, $copy );

		$this->assertSame( 'the-address-of-a-post', $this->instance->change_redirect_after_save( 'the-address-of-a-post', 124 ) );
		$this->assertSame(
			'http://basic.wordpress.test/wp-admin/post.php?action=edit&post=1&dprepublished=1&dpcopy=123&dpnonce=12345678',
			$this->instance->change_redirect_after_save( 'the-address-of-wordpress', 123 ),
		);

		$this->instance->delete_copies_after_request();
	}

	/**
	 * Tests that the second request of the Block Editor keeps its address and the copy.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::change_redirect_after_save
	 *
	 * @return void
	 */
	public function test_second_request_of_the_block_editor_keeps_its_address_and_the_copy() {
		$_GET['meta-box-loader'] = '1';

		list( $copy, $original ) = $this->stub_copy();

		$this->expect_republish( $copy, $original );
		$this->expect_no_deleted_copy();

		$this->instance->republish_after_save( 123, $copy );

		$this->assertSame( 'the-address-of-wordpress', $this->instance->change_redirect_after_save( 'the-address-of-wordpress', 123 ) );

		$this->instance->delete_copies_after_request();
	}

	/**
	 * Tests that a copy that other code republishes is deleted when the request ends, if it still carries the mark of a republish.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish_after_save
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::remember_republished_copy
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::delete_copies_after_request
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::delete_republished_copies
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::delete_copy
	 *
	 * @dataProvider provide_marks_at_the_end_of_the_request
	 *
	 * @param bool $was_republished Whether the copy carries the mark when the request ends.
	 *
	 * @return void
	 */
	public function test_copy_is_deleted_when_the_request_ends( $was_republished ) {
		list( $copy, $original ) = $this->stub_copy( [ 'was_republished' => $was_republished ] );

		$this->expect_republish( $copy, $original );

		if ( $was_republished ) {
			$this->expect_deleted_copy( 123, 1 );
		}
		else {
			$this->expect_no_deleted_copy();
		}

		$this->instance->republish_after_save( 123, $copy );
		$this->instance->delete_copies_after_request();
		$this->instance->delete_copies_after_request();
	}

	/**
	 * Provides whether a copy carries the mark of a republish when the request ends.
	 *
	 * @return array<string, array<bool>>
	 */
	public static function provide_marks_at_the_end_of_the_request() {
		return [
			'the copy still carries the mark'  => [ true ],
			'the copy was deleted before that' => [ false ],
		];
	}

	/**
	 * Tests that a copy that is saved over the REST routes for posts is kept, unless the request shows that a program sends it.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::check_rest_save
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::finish_rest_save
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::remember_republished_copy
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::is_request_of_a_program
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::delete_copies_after_request
	 *
	 * @dataProvider provide_rest_saves
	 *
	 * @param bool|null   $has_parameter        The value of the parameter that asks to delete the copy.
	 * @param string|null $application_password The application password that the user logged in with.
	 * @param bool        $is_deleted           Whether the copy is deleted when the request ends.
	 *
	 * @return void
	 */
	public function test_copy_of_a_rest_save( $has_parameter, $application_password, $is_deleted ) {
		list( $copy, $original ) = $this->stub_copy();

		Monkey\Functions\when( '\rest_get_authenticated_app_password' )->justReturn( $application_password );

		$request  = $this->mock_rest_request( $has_parameter );
		$prepared = (object) [
			'ID'          => 123,
			'post_status' => 'publish',
		];

		$this->expect_republish( $copy, $original );

		if ( $is_deleted ) {
			$this->expect_deleted_copy( 123, 1 );
		}
		else {
			$this->expect_no_deleted_copy();
		}

		$this->assertSame( $prepared, $this->instance->check_rest_save( $prepared, $request ) );
		$this->instance->republish_after_save( 123, $copy );
		$this->assertSame( $copy, $this->instance->finish_rest_save( $copy, [], $request ) );
		$this->instance->delete_copies_after_request();
	}

	/**
	 * Provides requests to the REST routes for posts.
	 *
	 * @return array<string, array<bool|string|null>>
	 */
	public static function provide_rest_saves() {
		return [
			'no sign of a program'               => [ null, null, false ],
			'the parameter with the value false' => [ false, null, false ],
			'the parameter with the value true'  => [ true, null, true ],
			'an application password'            => [ null, 'the-uuid', true ],
		];
	}

	/**
	 * Tests that a copy that other code republishes after a REST save has ended is deleted when the request ends.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::finish_rest_save
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::remember_republished_copy
	 *
	 * @return void
	 */
	public function test_rest_save_that_has_ended_keeps_nothing() {
		list( $copy, $original ) = $this->stub_copy();

		$request = $this->mock_rest_request();

		$this->expect_republish( $copy, $original );
		$this->expect_deleted_copy( 123, 1 );

		$this->instance->check_rest_save( (object) [ 'ID' => 123 ], $request );
		$this->instance->finish_rest_save( $copy, [], $request );
		$this->instance->republish_after_save( 123, $copy );
		$this->instance->delete_copies_after_request();
	}

	/**
	 * Tests that a REST save is refused before it is stored when it would replace the original, now or later, and the user may not do that.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::check_rest_save
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::create_refusal
	 *
	 * @dataProvider provide_refused_rest_saves
	 *
	 * @param string|null $sent_status The status that the request sends. Null when it sends none.
	 * @param string      $copy_status The stored status of the copy.
	 *
	 * @return void
	 */
	public function test_rest_save_is_refused( $sent_status, $copy_status ) {
		$this->stubTranslationFunctions();
		$this->stub_copy(
			[
				'copy_status'   => $copy_status,
				'can_republish' => false,
			],
		);

		$prepared = (object) [ 'ID' => 123 ];
		if ( $sent_status !== null ) {
			$prepared->post_status = $sent_status;
		}

		$result = $this->instance->check_rest_save( $prepared, $this->mock_rest_request() );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'duplicate_post_cannot_republish', $result->get_error_code() );
		$this->assertSame( 'You are not allowed to republish this post.', $result->get_error_message() );
		$this->assertSame( [ 'status' => 403 ], $result->get_error_data() );
	}

	/**
	 * Provides REST saves that would replace the original, now or later.
	 *
	 * @return array<string, array<string|null>>
	 */
	public static function provide_refused_rest_saves() {
		return [
			'the copy is published'               => [ 'publish', 'draft' ],
			'the copy is saved with our status'   => [ 'dp-rewrite-republish', 'draft' ],
			'the copy is published as private'    => [ 'private', 'draft' ],
			'the copy is scheduled'               => [ 'future', 'draft' ],
			'a scheduled copy without a status'   => [ null, 'future' ],
			'a private copy without a status'     => [ null, 'private' ],
		];
	}

	/**
	 * Tests that a REST save goes on when it does not replace an original, or is not the save of a copy.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::check_rest_save
	 *
	 * @dataProvider provide_rest_saves_that_go_on
	 *
	 * @param array<string, string|bool> $changes  How the post differs from a copy that the user may not republish.
	 * @param array<string, string|int>  $prepared The post that WordPress is about to save.
	 * @param string                     $route    The route.
	 *
	 * @return void
	 */
	public function test_rest_save_goes_on( array $changes, array $prepared, $route ) {
		$this->stub_copy( ( $changes + [ 'can_republish' => false ] ) );

		$prepared = (object) $prepared;

		$this->assertSame( $prepared, $this->instance->check_rest_save( $prepared, $this->mock_rest_request( null, $route ) ) );
	}

	/**
	 * Provides REST saves that go on.
	 *
	 * @return array<string, array<string|array<string, string|int|bool>>>
	 */
	public static function provide_rest_saves_that_go_on() {
		$published = [
			'ID'          => 123,
			'post_status' => 'publish',
		];

		return [
			'a new post'                             => [ [], [ 'post_status' => 'publish' ], '/wp/v2/posts' ],
			'a post that is not a copy'              => [ [ 'is_copy' => false ], $published, '/wp/v2/posts/123' ],
			'a copy without an original'             => [ [ 'has_original' => false ], $published, '/wp/v2/posts/123' ],
			'a scheduled copy that is a draft again' => [
				[ 'copy_status' => 'future' ],
				[
					'ID'          => 123,
					'post_status' => 'draft',
				],
				'/wp/v2/posts/123',
			],
			'a draft copy without a status'          => [ [ 'copy_status' => 'draft' ], [ 'ID' => 123 ], '/wp/v2/posts/123' ],
			'an autosave of a scheduled copy'        => [ [ 'copy_status' => 'future' ], [ 'ID' => 123 ], '/wp/v2/posts/123/autosaves' ],
		];
	}

	/**
	 * Tests that the error of an earlier check stays.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::check_rest_save
	 *
	 * @return void
	 */
	public function test_error_of_an_earlier_check_stays() {
		$error = new WP_Error( 'another_error', 'The reason' );

		Monkey\Functions\expect( '\get_post' )->never();

		$this->assertSame( $error, $this->instance->check_rest_save( $error, $this->mock_rest_request() ) );
	}

	/**
	 * Tests that a REST save answers with an error when WordPress does not store the original, and that a later save does not.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::finish_rest_save
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::handle_republish_request
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::set_copy_to_draft
	 *
	 * @return void
	 */
	public function test_failed_republish_of_a_rest_save_answers_with_an_error() {
		$this->stubTranslationFunctions();

		list( $copy, $original ) = $this->stub_copy();

		$request = $this->mock_rest_request();

		$this->expect_failed_republish( $copy, $original );
		$this->expect_no_deleted_copy();

		$this->instance->check_rest_save( (object) [ 'ID' => 123 ], $request );
		$this->instance->republish_after_save( 123, $copy );

		$this->assertSame( $copy, $this->instance->finish_rest_save( $copy, [], $this->mock_rest_request() ), 'Another request got the error.' );

		$answer = $this->instance->finish_rest_save( $copy, [], $request );

		$this->assertInstanceOf( WP_Error::class, $answer );
		$this->assertSame( 'An error occurred while republishing the post.', $answer->get_error_message() );
		$this->assertSame( [ 'status' => 500 ], $answer->get_error_data() );

		$this->instance->check_rest_save( (object) [ 'ID' => 123 ], $request );
		$this->assertSame( $copy, $this->instance->finish_rest_save( $copy, [], $request ), 'A later save got the error of an earlier one.' );

		$this->instance->delete_copies_after_request();
	}

	/**
	 * Tests that a REST save that already answers with an error keeps that error when WordPress does not store the original.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::finish_rest_save
	 *
	 * @return void
	 */
	public function test_failed_republish_leaves_the_error_of_a_rest_save() {
		$this->stubTranslationFunctions();

		list( $copy, $original ) = $this->stub_copy();

		$request = $this->mock_rest_request();
		$error   = new WP_Error( 'another_error', 'The reason' );

		$this->expect_failed_republish( $copy, $original );

		$this->instance->check_rest_save( (object) [ 'ID' => 123 ], $request );
		$this->instance->republish_after_save( 123, $copy );

		$this->assertSame( $error, $this->instance->finish_rest_save( $error, [], $request ) );
	}

	/**
	 * Tests that a failed republish ends in the error page in the Classic Editor.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::change_redirect_after_save
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::show_error_page
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::set_copy_to_draft
	 *
	 * @return void
	 */
	public function test_failed_republish_shows_an_error_page_in_the_classic_editor() {
		$this->stubEscapeFunctions();
		$this->stubTranslationFunctions();

		list( $copy, $original ) = $this->stub_copy();

		$this->expect_failed_republish( $copy, $original );

		Monkey\Functions\expect( '\wp_die' )
			->once()
			->with( 'An error occurred while republishing the post.' )
			->andThrow( Exception::class, 'wp_die called.' );

		$this->instance->republish_after_save( 123, $copy );

		$this->expectException( Exception::class );
		$this->expectExceptionMessage( 'wp_die called.' );

		$this->instance->change_redirect_after_save( 'the-address-of-wordpress', 123 );
	}

	/**
	 * Expects that WordPress does not store the original, and that the copy is set back to a draft.
	 *
	 * @param WP_Post|Mockery\MockInterface $copy     The copy.
	 * @param WP_Post|Mockery\MockInterface $original The original.
	 *
	 * @return void
	 */
	private function expect_failed_republish( $copy, $original ) {
		Monkey\Functions\when( '\is_wp_error' )->alias(
			static function ( $value ) {
				return $value instanceof WP_Error;
			},
		);

		Monkey\Actions\expectDone( 'duplicate_post_before_republish' )
			->once()
			->with( $copy, $original );
		Monkey\Actions\expectDone( 'duplicate_post_after_republish' )->never();

		$this->post_duplicator->expects( 'copy_to_original' )->once()->with( $copy, $original );

		Monkey\Functions\expect( '\update_post_meta' )->never();

		$this->expect_draft();

		Monkey\Functions\expect( '\wp_update_post' )
			->once()
			->with( Mockery::type( WP_Post::class ) )
			->andReturn( 0 );

		Monkey\Actions\expectAdded( 'post_updated' )
			->once()
			->with( 'wp_save_post_revision', 10, 1 );
	}

	/**
	 * Tests that the republish names the original in the data of the form while WordPress stores it, and puts the old value back.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish_post_elements
	 *
	 * @dataProvider provide_ids_in_the_form
	 *
	 * @param array<string, string> $form The data of the form.
	 *
	 * @return void
	 */
	public function test_republish_puts_the_id_in_the_form_back( array $form ) {
		list( $copy, $original ) = $this->stub_copy();

		$sent_form    = $form;
		$_POST        = &$sent_form;
		$id_in_a_save = null;

		$this->post_duplicator->allows( 'copy_to_original' );
		Monkey\Functions\when( '\update_post_meta' )->justReturn( true );
		Monkey\Functions\when( '\wp_update_post' )->alias(
			static function () use ( &$id_in_a_save, &$sent_form ) {
				$id_in_a_save = $sent_form['ID'];

				return 1;
			},
		);

		$this->assertTrue( $this->instance->republish( $copy, $original ) );
		$this->assertSame( 1, $id_in_a_save );
		$this->assertSame( $form, $sent_form );
	}

	/**
	 * Provides the data of a form.
	 *
	 * @return array<string, array<array<string, string>>>
	 */
	public static function provide_ids_in_the_form() {
		return [
			'the form names the copy' => [ [ 'ID' => '123' ] ],
			'there is no form'        => [ [] ],
		];
	}

	/**
	 * Tests that an ability deletes the copies that were republished while it ran, and no other copy.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::start_ability
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::delete_copies_after_ability
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::remember_republished_copy
	 *
	 * @dataProvider provide_abilities
	 *
	 * @param array<string> $steps      What happens, in this order. A step with a "+" starts an ability, one with a "-" ends it.
	 * @param bool          $is_deleted Whether the copy is deleted before the request ends.
	 *
	 * @return void
	 */
	public function test_copies_after_an_ability( array $steps, $is_deleted ) {
		list( $copy, $original ) = $this->stub_copy();

		Monkey\Functions\when( '\rest_get_authenticated_app_password' )->justReturn( null );
		$request = $this->mock_rest_request();

		$this->expect_republish( $copy, $original );

		if ( $is_deleted ) {
			$this->expect_deleted_copy( 123, 1 );
		}
		else {
			$this->expect_no_deleted_copy();
		}

		foreach ( $steps as $step ) {
			if ( $step === 'republish' ) {
				$this->instance->republish_after_save( 123, $copy );
			}
			elseif ( $step === 'start of a REST save' ) {
				$this->instance->check_rest_save( (object) [ 'ID' => 123 ], $request );
			}
			elseif ( $step === 'end of a REST save' ) {
				$this->instance->finish_rest_save( $copy, [], $request );
			}
			elseif ( $step[0] === '+' ) {
				$this->instance->start_ability( \substr( $step, 1 ) );
			}
			else {
				$this->instance->delete_copies_after_ability( \substr( $step, 1 ) );
			}
		}
	}

	/**
	 * Provides abilities that run around a republish.
	 *
	 * @return array<string, array<bool|array<string>>>
	 */
	public static function provide_abilities() {
		return [
			'the ability republishes the copy'          => [ [ '+outer', 'republish', '-outer' ], true ],
			'an ability inside it republishes the copy' => [ [ '+outer', '+inner', 'republish', '-inner' ], true ],
			'an ability inside it ends with an error'   => [ [ '+outer', 'republish', '+inner', '-outer' ], true ],
			'an ability inside it republishes the copy and ends with an error' => [ [ '+outer', '+inner', 'republish', '-outer' ], true ],
			'the ability starts after the republish'    => [ [ 'republish', '+outer', '-outer' ], false ],
			'an ability inside it starts after the republish' => [ [ '+outer', 'republish', '+inner', '-inner' ], false ],
			'an ability that was not announced ends'    => [ [ '+outer', 'republish', '-another' ], false ],
			'the ability sends a REST request that saves the copy' => [ [ '+outer', 'start of a REST save', 'republish', 'end of a REST save', '-outer' ], true ],
			'the ability runs inside a REST save of the copy' => [ [ 'start of a REST save', '+outer', 'republish', '-outer', 'end of a REST save' ], false ],
		];
	}

	/**
	 * Tests that the parameter that asks to delete the copy is registered as a boolean for the enabled post types.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::register_rest_fields
	 *
	 * @return void
	 */
	public function test_register_rest_fields() {
		$this->stubTranslationFunctions();

		$this->post_types
			->expects( 'get_enabled' )
			->once()
			->andReturn( [ 'post', 'page' ] );

		Monkey\Functions\expect( '\register_rest_field' )
			->once()
			->with(
				[ 'post', 'page' ],
				'duplicate_post_delete_copy',
				Mockery::on(
					static function ( $arguments ) {
						return $arguments['schema']['type'] === 'boolean';
					},
				),
			);

		$this->instance->register_rest_fields();
	}

	/**
	 * Tests register_post_statuses is called with expected arguments.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::register_post_statuses
	 *
	 * @return void
	 */
	public function test_register_post_statuses() {
		$this->stubTranslationFunctions();

		$options = [
			'label'                     => 'Republish',
			'exclude_from_search'       => false,
			'show_in_admin_all_list'    => false,
			'show_in_admin_status_list' => false,
		];

		Monkey\Functions\expect( '\register_post_status' )
			->once()
			->with( 'dp-rewrite-republish', $options );

		$this->instance->register_post_statuses();
	}

	/**
	 * Tests the change_post_copy_status function.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::change_post_copy_status
	 * @dataProvider change_post_copy_status_provider
	 *
	 * @param array<string, string|bool> $input    Input values.
	 * @param array<string, string>      $expected Expected output.
	 *
	 * @return void
	 */
	public function test_change_post_copy_status( $input, $expected ) {
		$post              = Mockery::mock( WP_Post::class );
		$post->ID          = 123;
		$post->post_status = $input['post_status'];
		$postarr           = [];
		$postarr['ID']     = 123;

		Monkey\Functions\expect( '\get_post' )
			->once()
			->with( $post->ID )
			->andReturn( $post );

		$this->copy_links
			->expects( 'is_rewrite_copy' )
			->with( $post )
			->andReturn( $input['is_copy'] );

		$returned_post_data = $this->instance->change_post_copy_status( (array) $post, $postarr );
		$this->assertSame( $expected['post_status'], $returned_post_data['post_status'] );
	}

	/**
	 * Data provider for test_change_post_copy_status.
	 *
	 * @return array<array<array<string, string|bool>>>
	 */
	public static function change_post_copy_status_provider() {
		return [
			[
				[
					'post_status' => 'publish',
					'is_copy'     => false,
				],
				[
					'post_status' => 'publish',
				],
			],
			[
				[
					'post_status' => 'publish',
					'is_copy'     => true,
				],
				[
					'post_status' => 'dp-rewrite-republish',
				],
			],
		];
	}

	/**
	 * Tests that a republish request makes the copy overwrite its original.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish_after_save
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::handle_republish_request
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::is_copy_allowed_to_be_republished
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish_post_elements
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::determine_post_status
	 *
	 * @dataProvider provide_copies_to_republish
	 *
	 * @param array<string, string> $changes         How the copy and the original differ from the default ones.
	 * @param string                $expected_status The status that the original gets.
	 *
	 * @return void
	 */
	public function test_republish_request( array $changes, $expected_status ) {
		list( $copy, $original ) = $this->stub_copy( $changes );

		$this->expect_republish( $copy, $original, $expected_status );

		$this->instance->republish_after_save( 123, $copy );

		$this->assertSame( 123, $copy->ID );
	}

	/**
	 * Provides copies that are republished, with the status that the original gets.
	 *
	 * @return array<string, array<string|array<string, string>>>
	 */
	public static function provide_copies_to_republish() {
		return [
			'a copy with the republish status'   => [ [], 'publish' ],
			'a private copy'                     => [ [ 'copy_status' => 'private' ], 'private' ],
			'a copy of an original in the trash' => [ [ 'original_status' => 'trash' ], 'trash' ],
		];
	}

	/**
	 * Tests that the original gets the stored values of the copy when the post of the hook has older ones.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish_after_save
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::handle_republish_request
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish_post_elements
	 *
	 * @return void
	 */
	public function test_republish_uses_the_stored_copy() {
		list( $stored_copy )     = $this->stub_copy();
		$stored_copy->post_title = 'The new title';

		$older_copy             = clone $stored_copy;
		$older_copy->post_title = 'The old title';
		$this->copy_links
			->allows( 'is_rewrite_copy' )
			->with( $older_copy )
			->andReturn( true );

		$this->post_duplicator->allows( 'copy_to_original' );
		Monkey\Functions\when( '\update_post_meta' )->justReturn( true );

		Monkey\Functions\expect( '\wp_update_post' )
			->once()
			->with(
				Mockery::on(
					static function ( $post ) {
						return $post->ID === 1 && $post->post_title === 'The new title';
					},
				),
			)
			->andReturn( 1 );

		$this->instance->republish_after_save( 123, $older_copy );
	}

	/**
	 * Tests that a republish request does nothing when there is nothing to republish at this moment.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish_after_save
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::handle_republish_request
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::is_copy_allowed_to_be_republished
	 *
	 * @dataProvider provide_posts_that_are_not_republished
	 *
	 * @param array<string, string|bool> $changes How the post differs from a copy that is republished.
	 *
	 * @return void
	 */
	public function test_republish_request_does_nothing( array $changes ) {
		list( $copy ) = $this->stub_copy( $changes );

		$this->expect_no_republish();

		Monkey\Functions\expect( '\wp_update_post' )
			->never();

		$this->instance->republish_after_save( 123, $copy );
	}

	/**
	 * Provides posts that a republish request leaves alone.
	 *
	 * A scheduled copy is republished later, at the scheduled time.
	 *
	 * @return array<string, array<array<string, string|bool>>>
	 */
	public static function provide_posts_that_are_not_republished() {
		return [
			'a post that is not a copy'  => [ [ 'is_copy' => false ] ],
			'a draft copy'               => [ [ 'copy_status' => 'draft' ] ],
			'a copy without an original' => [ [ 'has_original' => false ] ],
			'a scheduled copy'           => [ [ 'copy_status' => 'future' ] ],
		];
	}

	/**
	 * Tests that a republish request does nothing for something that is not a post.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish_after_save
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::handle_republish_request
	 *
	 * @return void
	 */
	public function test_republish_request_without_a_post() {
		$this->copy_links
			->expects( 'is_rewrite_copy' )
			->never();

		$this->expect_no_republish();

		$this->instance->republish_after_save( 123, null );
	}

	/**
	 * Tests that a republish request does nothing for a copy that is gone when the save ends.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish_after_save
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::handle_republish_request
	 *
	 * @return void
	 */
	public function test_republish_request_for_a_copy_that_is_gone() {
		list( $copy ) = $this->stub_copy();

		Monkey\Functions\when( '\get_post' )->justReturn( null );

		$this->expect_no_republish();

		$this->instance->republish_after_save( 123, $copy );
	}

	/**
	 * Tests that a republish request sets the copy back to a draft and goes on when the user may not republish,
	 * and that the Classic Editor ends in the error page.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish_after_save
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::handle_republish_request
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::is_copy_allowed_to_be_republished
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::set_copy_to_draft
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::create_refusal
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::change_redirect_after_save
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::show_error_page
	 *
	 * @dataProvider provide_statuses_of_a_refused_copy
	 *
	 * @param string $copy_status The status of the copy.
	 *
	 * @return void
	 */
	public function test_republish_request_refuses_a_user_who_may_not_republish( $copy_status ) {
		$this->stubEscapeFunctions();
		$this->stubTranslationFunctions();

		list( $copy ) = $this->stub_copy(
			[
				'copy_status'   => $copy_status,
				'can_republish' => false,
			],
		);

		$this->expect_no_republish();
		$this->expect_draft();

		Monkey\Functions\expect( '\wp_die' )
			->once()
			->with( 'You are not allowed to republish this post.', 'Permission denied', [ 'response' => 403 ] )
			->andThrow( Exception::class, 'wp_die called.' );

		$this->instance->republish_after_save( 123, $copy );

		$this->expectException( Exception::class );
		$this->expectExceptionMessage( 'wp_die called.' );

		$this->instance->change_redirect_after_save( 'the-address-of-wordpress', 123 );
	}

	/**
	 * Provides the statuses of a copy that a user tries to republish or to schedule.
	 *
	 * @return array<string, array<string>>
	 */
	public static function provide_statuses_of_a_refused_copy() {
		return [
			'a republish'           => [ 'dp-rewrite-republish' ],
			'a private republish'   => [ 'private' ],
			'a scheduled republish' => [ 'future' ],
		];
	}

	/**
	 * Tests that a republish under WP-CLI prints one line that names the original and the copy.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::handle_republish_request
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::tell_wp_cli_republished
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::is_wp_cli
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	public function test_republish_under_wp_cli_names_the_original_and_the_copy() {
		$this->stubTranslationFunctions();
		\define( 'WP_CLI', true );

		list( $copy, $original ) = $this->stub_copy();

		$this->expect_republish( $copy, $original );

		$this->instance->republish_after_save( 123, $copy );

		$this->assertSame(
			[ [ 'log', 'The post 1 was replaced with its rewrite copy 123.' ] ],
			WP_CLI_Double::$printed,
		);
	}

	/**
	 * Tests that a republish outside WP-CLI prints nothing.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::handle_republish_request
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::tell_wp_cli_republished
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::is_wp_cli
	 *
	 * @dataProvider provide_requests_outside_wp_cli
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @param bool $is_defined Whether the constant of WP-CLI exists, with the value false.
	 *
	 * @return void
	 */
	public function test_republish_outside_wp_cli_prints_nothing( $is_defined ) {
		$this->stubTranslationFunctions();
		if ( $is_defined ) {
			\define( 'WP_CLI', false );
		}

		list( $copy, $original ) = $this->stub_copy();

		$this->expect_republish( $copy, $original );

		$this->instance->republish_after_save( 123, $copy );

		$this->assertSame( [], WP_CLI_Double::$printed );
	}

	/**
	 * Provides the two ways in which a request shows that it does not run under WP-CLI.
	 *
	 * @return array<string, array<bool>>
	 */
	public static function provide_requests_outside_wp_cli() {
		return [
			'the constant does not exist' => [ false ],
			'the constant is false'       => [ true ],
		];
	}

	/**
	 * Tests that the republish of a private copy under WP-CLI prints the same line.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::handle_republish_request
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::tell_wp_cli_republished
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::is_wp_cli
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	public function test_private_republish_under_wp_cli_names_the_original_and_the_copy() {
		$this->stubTranslationFunctions();
		\define( 'WP_CLI', true );

		list( $copy, $original ) = $this->stub_copy( [ 'copy_status' => 'private' ] );

		$this->expect_republish( $copy, $original, 'private' );

		$this->instance->republish_after_save( 123, $copy );

		$this->assertSame(
			[ [ 'log', 'The post 1 was replaced with its rewrite copy 123.' ] ],
			WP_CLI_Double::$printed,
		);
	}

	/**
	 * Tests that a refused republish or scheduling under WP-CLI prints a warning.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::handle_republish_request
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::tell_wp_cli_not_republished
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::is_wp_cli
	 *
	 * @dataProvider provide_statuses_of_a_refused_copy
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @param string $copy_status The status of the copy.
	 *
	 * @return void
	 */
	public function test_refused_republish_under_wp_cli_prints_a_warning( $copy_status ) {
		$this->stubTranslationFunctions();
		\define( 'WP_CLI', true );

		list( $copy ) = $this->stub_copy(
			[
				'copy_status'   => $copy_status,
				'can_republish' => false,
			],
		);

		$this->expect_no_republish();
		$this->expect_draft();

		$this->instance->republish_after_save( 123, $copy );

		$this->assertSame(
			[ [ 'warning', 'You are not allowed to republish this post. The rewrite copy 123 is a draft again.' ] ],
			WP_CLI_Double::$printed,
		);
	}

	/**
	 * Tests that a refused republish outside WP-CLI prints nothing.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::handle_republish_request
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::tell_wp_cli_not_republished
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::is_wp_cli
	 *
	 * @dataProvider provide_requests_outside_wp_cli
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @param bool $is_defined Whether the constant of WP-CLI exists, with the value false.
	 *
	 * @return void
	 */
	public function test_refused_republish_outside_wp_cli_prints_nothing( $is_defined ) {
		$this->stubTranslationFunctions();
		if ( $is_defined ) {
			\define( 'WP_CLI', false );
		}

		list( $copy ) = $this->stub_copy( [ 'can_republish' => false ] );

		$this->expect_no_republish();
		$this->expect_draft();

		$this->instance->republish_after_save( 123, $copy );

		$this->assertSame( [], WP_CLI_Double::$printed );
	}

	/**
	 * Tests that a failed republish under WP-CLI prints a warning.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::handle_republish_request
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::tell_wp_cli_not_republished
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::is_wp_cli
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	public function test_failed_republish_under_wp_cli_prints_a_warning() {
		$this->stubTranslationFunctions();
		\define( 'WP_CLI', true );

		list( $copy, $original ) = $this->stub_copy();

		$this->expect_failed_republish( $copy, $original );

		$this->instance->republish_after_save( 123, $copy );

		$this->assertSame(
			[ [ 'warning', 'An error occurred while republishing the post. The rewrite copy 123 is a draft again.' ] ],
			WP_CLI_Double::$printed,
		);
	}

	/**
	 * Tests that a failed republish outside WP-CLI prints nothing.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::handle_republish_request
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::tell_wp_cli_not_republished
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::is_wp_cli
	 *
	 * @dataProvider provide_requests_outside_wp_cli
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @param bool $is_defined Whether the constant of WP-CLI exists, with the value false.
	 *
	 * @return void
	 */
	public function test_failed_republish_outside_wp_cli_prints_nothing( $is_defined ) {
		$this->stubTranslationFunctions();
		if ( $is_defined ) {
			\define( 'WP_CLI', false );
		}

		list( $copy, $original ) = $this->stub_copy();

		$this->expect_failed_republish( $copy, $original );

		$this->instance->republish_after_save( 123, $copy );

		$this->assertSame( [], WP_CLI_Double::$printed );
	}

	/**
	 * Tests that the scheduling of a republish under WP-CLI prints one line that names the copy, the original and the date.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::handle_republish_request
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::tell_wp_cli_scheduled
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::is_wp_cli
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	public function test_scheduling_under_wp_cli_names_the_copy_the_original_and_the_date() {
		$this->stubTranslationFunctions();
		\define( 'WP_CLI', true );

		list( $copy ) = $this->stub_copy( [ 'copy_status' => 'future' ] );

		$this->expect_no_republish();

		$this->instance->republish_after_save( 123, $copy );

		$this->assertSame(
			[ [ 'log', 'The rewrite copy 123 is scheduled to replace the post 1 on 2030-01-01 10:00:00.' ] ],
			WP_CLI_Double::$printed,
		);
	}

	/**
	 * Tests that the scheduling of a republish outside WP-CLI prints nothing.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::handle_republish_request
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::tell_wp_cli_scheduled
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::is_wp_cli
	 *
	 * @dataProvider provide_requests_outside_wp_cli
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @param bool $is_defined Whether the constant of WP-CLI exists, with the value false.
	 *
	 * @return void
	 */
	public function test_scheduling_outside_wp_cli_prints_nothing( $is_defined ) {
		$this->stubTranslationFunctions();
		if ( $is_defined ) {
			\define( 'WP_CLI', false );
		}

		list( $copy ) = $this->stub_copy( [ 'copy_status' => 'future' ] );

		$this->expect_no_republish();

		$this->instance->republish_after_save( 123, $copy );

		$this->assertSame( [], WP_CLI_Double::$printed );
	}

	/**
	 * Tests that a scheduled copy overwrites its original at the scheduled time and is deleted afterwards.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish_scheduled_post
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish_post_elements
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::determine_post_status
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::delete_copy
	 *
	 * @return void
	 */
	public function test_republish_scheduled_post() {
		list( $copy, $original ) = $this->stub_copy( [ 'was_republished' => false ] );

		Monkey\Functions\expect( '\kses_remove_filters' )
			->once();

		Monkey\Functions\expect( '\kses_init_filters' )
			->once();

		Monkey\Functions\expect( 'get_option' )
			->with( 'duplicate_post_preserve_date_on_scheduled_republish' )
			->once()
			->andReturn( '0' );

		$this->expect_republish( $copy, $original );
		$this->expect_deleted_copy( 123, 1 );

		$this->instance->republish_scheduled_post( $copy );
	}

	/**
	 * Tests that a scheduled copy keeps the publish date of its original when the option is enabled.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish_scheduled_post
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish_post_elements
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::delete_copy
	 *
	 * @return void
	 */
	public function test_republish_scheduled_post_preserves_original_date_when_enabled() {
		list( $copy, $original ) = $this->stub_copy();

		$copy->post_date         = '2020-06-06 12:00:00';
		$copy->post_date_gmt     = '2020-06-06 10:00:00';
		$copy->post_modified     = '2020-06-06 12:00:00';
		$copy->post_modified_gmt = '2020-06-06 10:00:00';

		Monkey\Functions\expect( '\kses_remove_filters' )
			->once();

		Monkey\Functions\expect( '\kses_init_filters' )
			->once();

		Monkey\Functions\expect( 'get_option' )
			->with( 'duplicate_post_preserve_date_on_scheduled_republish' )
			->once()
			->andReturn( '1' );

		$this->expect_republish( $copy, $original, 'publish', true );
		$this->expect_deleted_copy( 123, 1 );

		$this->instance->republish_scheduled_post( $copy );
	}

	/**
	 * Tests that a scheduled copy is a draft again and is not deleted when WordPress does not store the original.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish_scheduled_post
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::set_copy_to_draft
	 *
	 * @return void
	 */
	public function test_republish_scheduled_post_that_fails() {
		list( $copy, $original ) = $this->stub_copy( [ 'was_republished' => false ] );

		Monkey\Functions\expect( '\kses_remove_filters' )->once();
		Monkey\Functions\expect( '\kses_init_filters' )->once();

		Monkey\Functions\expect( 'get_option' )
			->with( 'duplicate_post_preserve_date_on_scheduled_republish' )
			->once()
			->andReturn( '0' );

		$this->expect_failed_republish( $copy, $original );
		$this->expect_no_deleted_copy();

		$this->instance->republish_scheduled_post( $copy );
	}

	/**
	 * Tests that a scheduled post that is not a copy is left alone.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish_scheduled_post
	 *
	 * @return void
	 */
	public function test_republish_scheduled_post_invalid_copy() {
		list( $copy ) = $this->stub_copy(
			[
				'is_copy'         => false,
				'was_republished' => false,
			],
		);

		$this->expect_no_republish();
		$this->expect_no_deleted_copy();

		$this->instance->republish_scheduled_post( $copy );
	}

	/**
	 * Tests that a scheduled copy goes to the trash when its original is gone.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish_scheduled_post
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::delete_copy
	 *
	 * @return void
	 */
	public function test_republish_scheduled_post_original_deleted() {
		list( $copy ) = $this->stub_copy(
			[
				'has_original'    => false,
				'was_republished' => false,
			],
		);

		$this->expect_no_republish();
		$this->expect_deleted_copy( 123, null, false );

		$this->instance->republish_scheduled_post( $copy );
	}

	/**
	 * Tests that a scheduled copy that was republished already is left alone.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish_scheduled_post
	 *
	 * @return void
	 */
	public function test_republish_scheduled_post_that_was_republished() {
		list( $copy ) = $this->stub_copy( [ 'was_republished' => true ] );

		$this->expect_no_republish();
		$this->expect_no_deleted_copy();

		$this->instance->republish_scheduled_post( $copy );
	}

	/**
	 * Tests that a scheduled copy whose moment has come overwrites its original and is deleted afterwards.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish_due_copy
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish_scheduled_post
	 *
	 * @dataProvider provide_moments_that_have_come
	 *
	 * @param int $seconds_ago How many seconds ago the moment was.
	 *
	 * @return void
	 */
	public function test_republish_due_copy( $seconds_ago ) {
		list( $copy, $original ) = $this->stub_copy(
			[
				'copy_status'     => 'future',
				'copy_date_gmt'   => \gmdate( 'Y-m-d H:i:s', ( \time() - $seconds_ago ) ),
				'was_republished' => false,
			],
		);

		Monkey\Functions\expect( '\kses_remove_filters' )->once();
		Monkey\Functions\expect( '\kses_init_filters' )->once();

		$this->expect_republish( $copy, $original );
		$this->expect_deleted_copy( 123, 1 );

		$this->instance->republish_due_copy( 123 );
	}

	/**
	 * Provides moments that have come.
	 *
	 * @return array<string, array<int>>
	 */
	public static function provide_moments_that_have_come() {
		return [
			'the moment is this second'    => [ 0 ],
			'the moment was a minute ago'  => [ 60 ],
		];
	}

	/**
	 * Tests that a post is left alone when it is not a scheduled copy whose moment has come.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish_due_copy
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish_scheduled_post
	 *
	 * @dataProvider provide_posts_that_are_not_due
	 *
	 * @param array<string, string|bool> $changes         What differs from a scheduled copy.
	 * @param int                        $seconds_to_wait How many seconds from now the moment is.
	 *
	 * @return void
	 */
	public function test_republish_due_copy_leaves_other_posts_alone( array $changes, $seconds_to_wait ) {
		$this->stub_copy(
			\array_merge(
				[
					'copy_status'     => 'future',
					'copy_date_gmt'   => \gmdate( 'Y-m-d H:i:s', ( \time() + $seconds_to_wait ) ),
					'was_republished' => false,
				],
				$changes,
			),
		);

		$this->expect_no_republish();
		$this->expect_no_deleted_copy();

		$this->instance->republish_due_copy( 123 );
	}

	/**
	 * Provides posts that are not a scheduled copy whose moment has come.
	 *
	 * @return array<string, array{0: array<string, string|bool>, 1: int}>
	 */
	public static function provide_posts_that_are_not_due() {
		return [
			'a copy that is a draft'               => [ [ 'copy_status' => 'draft' ], -60 ],
			'a scheduled post that is not a copy'  => [ [ 'is_copy' => false ], -60 ],
			'a copy whose moment has not come yet' => [ [], 60 ],
		];
	}

	/**
	 * Tests that nothing happens when the post is gone at its moment.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish_due_copy
	 *
	 * @return void
	 */
	public function test_republish_due_copy_without_a_post() {
		Monkey\Functions\expect( '\get_post' )
			->once()
			->with( 123 )
			->andReturn( null );

		$this->expect_no_republish();
		$this->expect_no_deleted_copy();

		$this->instance->republish_due_copy( 123 );
	}

	/**
	 * Tests that the mark of a republish is removed before WordPress stores a copy that has it, and that other posts are left alone.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::remove_mark_of_republish
	 *
	 * @dataProvider provide_posts_that_wordpress_stores
	 *
	 * @param bool $is_copy         Whether the post is a rewrite copy.
	 * @param bool $was_republished Whether the post has the mark.
	 * @param bool $is_removed      Whether the mark is removed.
	 *
	 * @return void
	 */
	public function test_remove_mark_of_republish( $is_copy, $was_republished, $is_removed ) {
		$this->stub_copy(
			[
				'is_copy'         => $is_copy,
				'was_republished' => $was_republished,
			],
		);

		if ( $is_removed ) {
			Monkey\Functions\expect( '\delete_post_meta' )->once()->with( 123, '_dp_has_been_republished' );
		}
		else {
			Monkey\Functions\expect( '\delete_post_meta' )->never();
		}

		$this->instance->remove_mark_of_republish( 123 );
	}

	/**
	 * Provides posts that WordPress is about to store.
	 *
	 * @return array<string, array<bool>>
	 */
	public static function provide_posts_that_wordpress_stores() {
		return [
			'a copy that was republished'      => [ true, true, true ],
			'a copy that was not republished'  => [ true, false, false ],
			'another post that has the mark'   => [ false, true, false ],
			'another post'                     => [ false, false, false ],
		];
	}

	/**
	 * Tests that opening an original changes nothing for a user who may not edit it.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::clean_up_orphaned_copy
	 *
	 * @return void
	 */
	public function test_clean_up_orphaned_copy_by_a_user_who_may_not_edit_the_original() {
		$_GET['post']   = '1';
		$_GET['action'] = 'edit';

		list( $copy, $original ) = $this->stub_copy();

		$this->copy_links->allows( 'is_rewrite_copy' )->with( $original )->andReturnFalse();
		$this->copy_links->allows( 'get_rewrite_copy' )->with( $original )->andReturn( $copy );
		$this->copy_links->expects( 'delete_republished_copy' )->never();

		Monkey\Functions\when( '\wp_unslash' )->returnArg();
		Monkey\Functions\expect( '\current_user_can' )->once()->with( 'edit_post', 1 )->andReturnFalse();
		Monkey\Functions\expect( '\delete_post_meta' )->never();
		Monkey\Functions\expect( '\wp_update_post' )->never();

		$this->instance->clean_up_orphaned_copy();
	}

	/**
	 * Tests the clean-up when an original is opened for editing: a republished copy is deleted, and a copy
	 * that got stuck before that is a draft again.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::clean_up_orphaned_copy
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::set_copy_to_draft
	 *
	 * @dataProvider provide_copies_of_an_edited_post
	 *
	 * @param string|null $copy_status The status of the copy that is there after the republished one is deleted. Null when there is none.
	 * @param bool        $is_draft    Whether the copy is set back to a draft.
	 *
	 * @return void
	 */
	public function test_clean_up_orphaned_copy( $copy_status, $is_draft ) {
		$_GET['post']   = '1';
		$_GET['action'] = 'edit';

		$original     = Mockery::mock( WP_Post::class );
		$original->ID = 1;

		$copy = null;
		if ( $copy_status !== null ) {
			$copy              = Mockery::mock( WP_Post::class );
			$copy->ID          = 123;
			$copy->post_status = $copy_status;
		}

		Monkey\Functions\when( '\wp_unslash' )->returnArg();
		Monkey\Functions\when( '\get_post_meta' )->justReturn( '' );

		Monkey\Functions\expect( '\get_post' )
			->once()
			->with( 1 )
			->andReturn( $original );

		Monkey\Functions\expect( '\current_user_can' )
			->once()
			->with( 'edit_post', 1 )
			->andReturnTrue();

		$this->copy_links
			->expects( 'is_rewrite_copy' )
			->once()
			->with( $original )
			->andReturnFalse();

		$this->copy_links
			->expects( 'delete_republished_copy' )
			->once()
			->with( $original )
			->ordered();

		$this->copy_links
			->expects( 'get_rewrite_copy' )
			->once()
			->with( $original )
			->ordered()
			->andReturn( $copy );

		if ( $is_draft ) {
			$this->expect_draft();
		}
		else {
			Monkey\Functions\expect( '\wp_update_post' )->never();
		}

		$this->instance->clean_up_orphaned_copy();
	}

	/**
	 * Provides the copies that an edited post can have.
	 *
	 * @return array<string, array<string|bool|null>>
	 */
	public static function provide_copies_of_an_edited_post() {
		return [
			'a copy that never reached the original' => [ 'dp-rewrite-republish', true ],
			'a copy that is still a draft'           => [ 'draft', false ],
			'a scheduled copy'                       => [ 'future', false ],
			'no copy'                                => [ null, false ],
		];
	}

	/**
	 * Tests that a stored ID that names no rewrite copy of the opened post is removed.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::clean_up_orphaned_copy
	 *
	 * @dataProvider provide_stored_ids_without_a_copy
	 *
	 * @param string $stored_id  The stored ID of the copy. Empty when there is none.
	 * @param bool   $is_removed Whether the stored ID is removed.
	 *
	 * @return void
	 */
	public function test_clean_up_orphaned_copy_removes_a_stored_id_without_a_copy( $stored_id, $is_removed ) {
		$_GET['post']   = '1';
		$_GET['action'] = 'edit';

		$original     = Mockery::mock( WP_Post::class );
		$original->ID = 1;

		$this->copy_links->allows( 'is_rewrite_copy' )->with( $original )->andReturnFalse();
		$this->copy_links->allows( 'delete_republished_copy' )->with( $original );
		$this->copy_links->allows( 'get_rewrite_copy' )->with( $original )->andReturnNull();

		Monkey\Functions\when( '\wp_unslash' )->returnArg();
		Monkey\Functions\when( '\get_post' )->justReturn( $original );
		Monkey\Functions\when( '\current_user_can' )->justReturn( true );

		Monkey\Functions\expect( '\get_post_meta' )
			->once()
			->with( 1, '_dp_has_rewrite_republish_copy', true )
			->andReturn( $stored_id );

		if ( $is_removed ) {
			Monkey\Functions\expect( '\delete_post_meta' )->once()->with( 1, '_dp_has_rewrite_republish_copy', $stored_id );
		}
		else {
			Monkey\Functions\expect( '\delete_post_meta' )->never();
		}

		$this->instance->clean_up_orphaned_copy();
	}

	/**
	 * Provides what a post without a rewrite copy can have stored as the ID of its copy.
	 *
	 * @return array<string, array<string|bool>>
	 */
	public static function provide_stored_ids_without_a_copy() {
		return [
			'a stored ID'  => [ '123', true ],
			'no stored ID' => [ '', false ],
		];
	}

	/**
	 * Tests when a copy that is opened in the editor goes to the trash.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::clean_up_orphaned_copy
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::trash_extra_copy
	 *
	 * @dataProvider provide_opened_copies
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @param array<string, int|bool|null> $changes    How the situation differs from an extra copy that goes to the trash.
	 * @param bool                         $is_trashed Whether the copy goes to the trash.
	 *
	 * @return void
	 */
	public function test_opened_copy( array $changes, $is_trashed ) {
		$situation = \array_merge(
			[
				'stored_id'          => 124,
				'named_copy'         => 124,
				'status_of_named'    => 'draft',
				'has_original'       => true,
				'can_edit'           => true,
				'can_delete'         => true,
				'days_in_the_trash'  => 30,
				'is_for_meta_boxes'  => false,
			],
			$changes,
		);

		\define( 'EMPTY_TRASH_DAYS', $situation['days_in_the_trash'] );

		$_GET['post']   = '123';
		$_GET['action'] = 'edit';
		if ( $situation['is_for_meta_boxes'] ) {
			$_GET['meta-box-loader'] = '1';
		}

		list( $copy ) = $this->stub_copy(
			[
				'copy_status'  => 'draft',
				'has_original' => $situation['has_original'],
			],
		);

		$named_copy = null;
		if ( $situation['named_copy'] !== null ) {
			$named_copy              = Mockery::mock( WP_Post::class );
			$named_copy->ID          = $situation['named_copy'];
			$named_copy->post_status = $situation['status_of_named'];
		}

		Monkey\Functions\when( '\get_post' )->alias(
			static function ( $post_id ) use ( $copy, $named_copy ) {
				$posts = [
					123 => $copy,
					124 => $named_copy,
				];

				return ( $posts[ $post_id ] ?? null );
			},
		);
		Monkey\Functions\when( '\get_post_meta' )->alias(
			static function ( $post_id, $key ) use ( $situation ) {
				return ( $post_id === 1 && $key === '_dp_has_rewrite_republish_copy' ) ? (string) $situation['stored_id'] : '';
			},
		);
		$this->copy_links->expects( 'delete_republished_copy' )->never();

		Monkey\Functions\when( '\wp_unslash' )->returnArg();
		Monkey\Functions\expect( '\current_user_can' )
			->once()
			->with( 'edit_post', 123 )
			->andReturn( $situation['can_edit'] );
		if ( $is_trashed || ! $situation['can_delete'] ) {
			Monkey\Functions\expect( '\current_user_can' )
				->once()
				->with( 'delete_post', 123 )
				->andReturn( $situation['can_delete'] );
		}
		else {
			Monkey\Functions\expect( '\current_user_can' )->never();
		}

		if ( $is_trashed ) {
			Monkey\Functions\expect( '\wp_trash_post' )->once()->with( 123 );
		}
		else {
			Monkey\Functions\expect( '\wp_trash_post' )->never();
		}

		$this->instance->clean_up_orphaned_copy();
	}

	/**
	 * Provides the situations in which a copy is opened.
	 *
	 * @return array<string, array<bool|array<string, int|bool|null>>>
	 */
	public static function provide_opened_copies() {
		return [
			'the original names another copy'         => [ [], true ],
			'the other copy was republished and stayed behind' => [ [ 'status_of_named' => 'dp-rewrite-republish' ], true ],
			'the other copy is in the trash'          => [ [ 'status_of_named' => 'trash' ], false ],
			'the other copy does not exist any more'  => [ [ 'named_copy' => null ], false ],
			'the original names this copy'            => [ [ 'stored_id' => 123 ], false ],
			'the original names no copy'              => [ [ 'stored_id' => '' ], false ],
			'the original is gone'                    => [ [ 'has_original' => false ], false ],
			'the user may not edit the copy'          => [ [ 'can_edit' => false ], false ],
			'the user may edit the copy but may not delete it' => [ [ 'can_delete' => false ], false ],
			'the trash is switched off'               => [ [ 'days_in_the_trash' => 0 ], false ],
			'the second request of the Block Editor'  => [ [ 'is_for_meta_boxes' => true ], false ],
		];
	}

	/**
	 * Tests the page that opens the original after a republish.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::clean_up_after_redirect
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::delete_copy
	 *
	 * @dataProvider provide_copies_after_a_redirect
	 *
	 * @param array<string, bool|string> $changes    How the situation differs from a republished copy that the user goes back from.
	 * @param bool                       $is_deleted Whether the copy is deleted.
	 * @param bool                       $is_error   Whether the user sees an error page.
	 *
	 * @return void
	 */
	public function test_clean_up_after_redirect( array $changes, $is_deleted, $is_error ) {
		$situation = \array_merge(
			[
				'exists'         => true,
				'can_edit'       => true,
				'opened_post_id' => '1',
			],
			$changes,
		);

		$_GET['dprepublished'] = '1';
		$_GET['dpcopy']        = '123';
		$_GET['post']          = $situation['opened_post_id'];

		$this->stubEscapeFunctions();
		$this->stubTranslationFunctions();
		$this->stub_copy( $changes );

		Monkey\Functions\when( '\current_user_can' )->alias(
			static function ( $capability, $post_id ) use ( $situation ) {
				return $capability === 'edit_post' && $post_id === (int) $situation['opened_post_id'] && $situation['can_edit'];
			},
		);

		Monkey\Functions\when( '\wp_unslash' )->returnArg();
		Monkey\Functions\expect( '\check_admin_referer' )->once()->with( 'dp-republish', 'dpnonce' );

		if ( ! $situation['exists'] ) {
			Monkey\Functions\when( '\get_post' )->justReturn( null );
		}

		if ( $is_deleted ) {
			$this->expect_deleted_copy( 123, 1 );
		}
		else {
			$this->expect_no_deleted_copy();
		}

		if ( $is_error ) {
			Monkey\Functions\expect( '\wp_die' )
				->once()
				->with( 'An error occurred while deleting the Rewrite & Republish copy.' );
		}
		else {
			Monkey\Functions\expect( '\wp_die' )->never();
		}

		$this->instance->clean_up_after_redirect();
	}

	/**
	 * Provides the states of a copy when the browser arrives at the original.
	 *
	 * @return array<string, array<bool|array<string, bool|string>>>
	 */
	public static function provide_copies_after_a_redirect() {
		return [
			'the copy was republished'               => [ [], true, false ],
			'the copy was not republished'           => [ [ 'was_republished' => false ], false, true ],
			'the copy does not exist'                => [ [ 'exists' => false ], false, false ],
			'the post is not a rewrite copy'         => [ [ 'is_copy' => false ], false, false ],
			'the copy belongs to another post'       => [ [ 'opened_post_id' => '2' ], false, false ],
			'the user may not edit the original'     => [ [ 'can_edit' => false ], false, false ],
			'the user may not edit the original of a copy that was not republished' => [
				[
					'can_edit'        => false,
					'was_republished' => false,
				],
				false,
				false,
			],
		];
	}

	/**
	 * Tests that a copy that is deleted by hand removes the mark of the original only when the mark names that copy.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::clean_up_when_copy_manually_deleted
	 *
	 * @return void
	 */
	public function test_clean_up_when_copy_manually_deleted() {
		$this->stub_copy();

		Monkey\Functions\expect( '\delete_post_meta' )
			->once()
			->with( 1, '_dp_has_rewrite_republish_copy', 123 );

		$this->instance->clean_up_when_copy_manually_deleted( 123 );
	}

	/**
	 * Tests that the clean-up does nothing on a screen that does not edit a post.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::clean_up_orphaned_copy
	 *
	 * @return void
	 */
	public function test_clean_up_orphaned_copy_returns_early_when_get_params_missing() {
		Monkey\Functions\expect( '\get_post' )
			->never();

		$this->copy_links
			->expects( 'is_rewrite_copy' )
			->never();

		$this->expect_no_deleted_copy();

		$this->instance->clean_up_orphaned_copy();
	}
}
