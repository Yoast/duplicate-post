<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit;

use Brain\Monkey;
use Exception;
use Mockery;
use RuntimeException;
use WP_Post;
use Yoast\WP\Duplicate_Post\Copy_Links;
use Yoast\WP\Duplicate_Post\Copy_Permissions;
use Yoast\WP\Duplicate_Post\Post_Duplicator;
use Yoast\WP\Duplicate_Post\Post_Republisher;
use Yoast\WP\Duplicate_Post\Post_Types;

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
		unset( $_GET['post'], $_GET['action'], $_GET['meta-box-loader'], $_POST['ID'] );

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
		$enabled_post_types = [ 'post', 'page' ];

		$this->post_types
			->expects( 'get_enabled' )
			->andReturn( $enabled_post_types );

		Monkey\Functions\expect( 'get_option' )
			->with( 'duplicate_post_types_enabled' )
			->andReturn( $enabled_post_types );

		Monkey\Filters\expectAdded( 'wp_insert_post_data' )
			->with( [ $this->instance, 'change_post_copy_status' ], 1, 2 );

		Monkey\Actions\expectAdded( 'init' )
			->with( [ $this->instance, 'register_post_statuses' ] );

		Monkey\Actions\expectAdded( 'rest_after_insert_post' )
			->with( [ $this->instance, 'republish_after_rest_api_request' ] );

		Monkey\Actions\expectAdded( 'rest_after_insert_page' )
			->with( [ $this->instance, 'republish_after_rest_api_request' ] );

		Monkey\Actions\expectAdded( 'wp_insert_post' )
			->with( [ $this->instance, 'republish_after_post_request' ], \PHP_INT_MAX, 2 );

		Monkey\Actions\expectAdded( 'load-post.php' )
			->with( [ $this->instance, 'clean_up_after_redirect' ] );

		Monkey\Actions\expectAdded( 'load-post.php' )
			->with( [ $this->instance, 'clean_up_orphaned_copy' ], 11 );

		Monkey\Actions\expectAdded( 'before_delete_post' )
			->with( [ $this->instance, 'clean_up_when_copy_manually_deleted' ], 10, 2 );

		$this->instance->register_hooks();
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
				'is_copy'         => true,
				'has_original'    => true,
				'original_status' => 'publish',
				'can_republish'   => true,
			],
			$changes,
		);

		$original              = Mockery::mock( WP_Post::class );
		$original->ID          = 1;
		$original->post_name   = 'the-original';
		$original->post_status = $state['original_status'];

		$copy              = Mockery::mock( WP_Post::class );
		$copy->ID          = 123;
		$copy->post_name   = 'the-copy';
		$copy->post_status = $state['copy_status'];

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

		return [ $copy, $original ];
	}

	/**
	 * Expects that the copy overwrites its original, one time.
	 *
	 * @param WP_Post|Mockery\MockInterface $copy            The copy.
	 * @param WP_Post|Mockery\MockInterface $original        The original.
	 * @param string                        $expected_status The status that the original gets.
	 *
	 * @return void
	 */
	private function expect_republish( $copy, $original, $expected_status = 'publish' ) {
		Monkey\Actions\expectDone( 'duplicate_post_before_republish' )
			->once()
			->with( $copy, $original );

		$this->post_duplicator
			->expects( 'copy_post_taxonomies' )
			->once()
			->with(
				1,
				$copy,
				[
					'taxonomies_excludelist' => [],
					'use_filters'            => false,
					'copy_format'            => true,
				],
			);

		$this->post_duplicator
			->expects( 'copy_post_meta_info' )
			->once()
			->with(
				1,
				$copy,
				[
					'meta_excludelist' => [],
					'use_filters'      => false,
					'copy_thumbnail'   => true,
					'copy_template'    => true,
				],
			);

		Monkey\Functions\expect( '\wp_update_post' )
			->once()
			->with(
				Mockery::on(
					static function ( $post ) use ( $expected_status ) {
						return $post->ID === 1 && $post->post_name === 'the-original' && $post->post_status === $expected_status;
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
			->expects( 'copy_post_taxonomies' )
			->never();

		$this->post_duplicator
			->expects( 'copy_post_meta_info' )
			->never();

		Monkey\Functions\expect( '\update_post_meta' )
			->never();

		Monkey\Actions\expectDone( 'duplicate_post_before_republish' )
			->never();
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
			->with( $post_id, '_dp_has_rewrite_republish_copy' );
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
	 * Tests that a republish from the Classic Editor redirects to the original.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish_after_post_request
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::handle_republish_request
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::is_classic_editor_request
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::is_rest_api_request
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::redirect
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::is_copy_allowed_to_be_republished
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish_post_taxonomies
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish_post_meta
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish_post_elements
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::determine_post_status
	 *
	 * @return void
	 */
	public function test_republish_from_the_classic_editor_redirects_to_the_original() {
		list( $copy, $original ) = $this->stub_copy();

		$this->expect_republish( $copy, $original );

		Monkey\Functions\when( '\wp_doing_ajax' )->justReturn( false );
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

		$redirected_to = null;

		// The redirect ends the request. The exception stands in for that end.
		Monkey\Functions\when( '\wp_safe_redirect' )->alias(
			static function ( $location ) use ( &$redirected_to ) {
				$redirected_to = $location;

				throw new RuntimeException( 'The request ends with the redirect.' );
			},
		);

		try {
			$this->instance->republish_after_post_request( 123, $copy );
		}
		catch ( RuntimeException $exception ) {
			$this->assertSame( 'The request ends with the redirect.', $exception->getMessage() );
		}

		$this->assertSame(
			'http://basic.wordpress.test/wp-admin/post.php?action=edit&post=1&dprepublished=1&dpcopy=123&dpnonce=12345678',
			$redirected_to,
		);
	}

	/**
	 * Tests that a republish does not redirect when the request does not come from the Classic Editor.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish_after_post_request
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::handle_republish_request
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::is_classic_editor_request
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::is_rest_api_request
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::is_copy_allowed_to_be_republished
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish_post_taxonomies
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish_post_meta
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish_post_elements
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::determine_post_status
	 *
	 * @dataProvider provide_requests_from_outside_the_classic_editor
	 *
	 * @param bool $is_doing_ajax      Whether the request is an AJAX request.
	 * @param bool $is_meta_box_loader Whether the Block Editor saves the meta boxes with this request.
	 *
	 * @return void
	 */
	public function test_republish_from_outside_the_classic_editor_does_not_redirect( $is_doing_ajax, $is_meta_box_loader ) {
		list( $copy, $original ) = $this->stub_copy();

		$this->expect_republish( $copy, $original );

		Monkey\Functions\when( '\wp_doing_ajax' )->justReturn( $is_doing_ajax );

		if ( $is_meta_box_loader ) {
			$_GET['meta-box-loader'] = '1';
		}

		Monkey\Functions\expect( '\wp_safe_redirect' )
			->never();

		$this->instance->republish_after_post_request( 123, $copy );
	}

	/**
	 * Provides requests that do not come from the Classic Editor.
	 *
	 * @return array<string, array<bool>>
	 */
	public static function provide_requests_from_outside_the_classic_editor() {
		return [
			'an AJAX request' => [ true, false ],
			'the Block Editor request that saves the meta boxes' => [ false, true ],
		];
	}

	/**
	 * Tests the two republish hooks during a REST request.
	 *
	 * The hook of the REST API republishes without a redirect. The hook after the save of the post does nothing,
	 * so that the copy is not republished twice.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish_after_post_request
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish_after_rest_api_request
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::handle_republish_request
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::is_classic_editor_request
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::is_rest_api_request
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::is_copy_allowed_to_be_republished
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish_post_taxonomies
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish_post_meta
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish_post_elements
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::determine_post_status
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	public function test_republish_during_a_rest_request() {
		\define( 'REST_REQUEST', true );

		list( $copy, $original ) = $this->stub_copy();

		$this->expect_republish( $copy, $original );

		Monkey\Functions\when( '\wp_doing_ajax' )->justReturn( false );

		Monkey\Functions\expect( '\wp_safe_redirect' )
			->never();

		$this->instance->republish_after_post_request( 123, $copy );
		$this->instance->republish_after_rest_api_request( $copy );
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
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish_after_rest_api_request
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::handle_republish_request
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::is_copy_allowed_to_be_republished
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish_post_taxonomies
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish_post_meta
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

		Monkey\Functions\when( '\wp_doing_ajax' )->justReturn( true );

		$this->expect_republish( $copy, $original, $expected_status );

		$this->instance->republish_after_rest_api_request( $copy );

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
	 * Tests that a republish request does nothing when there is nothing to republish at this moment.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish_after_rest_api_request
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

		$this->instance->republish_after_rest_api_request( $copy );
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
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish_after_rest_api_request
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::handle_republish_request
	 *
	 * @return void
	 */
	public function test_republish_request_without_a_post() {
		$this->copy_links
			->expects( 'is_rewrite_copy' )
			->never();

		$this->expect_no_republish();

		$this->instance->republish_after_rest_api_request( null );
	}

	/**
	 * Tests that a republish request sets the copy back to a draft and stops when the user may not republish.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish_after_rest_api_request
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::handle_republish_request
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::is_copy_allowed_to_be_republished
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::revert_unauthorized_copy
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

		Monkey\Functions\expect( '\wp_update_post' )
			->once()
			->with(
				[
					'ID'          => 123,
					'post_status' => 'draft',
				],
			);

		Monkey\Functions\expect( '\wp_die' )
			->once()
			->with( 'You are not allowed to republish this post.', 'Permission denied', [ 'response' => 403 ] )
			->andThrow( Exception::class, 'wp_die called.' );

		$this->expectException( Exception::class );
		$this->expectExceptionMessage( 'wp_die called.' );

		$this->instance->republish_after_rest_api_request( $copy );
	}

	/**
	 * Provides the statuses of a copy that a user tries to republish or to schedule.
	 *
	 * @return array<string, array<string>>
	 */
	public static function provide_statuses_of_a_refused_copy() {
		return [
			'a republish'           => [ 'dp-rewrite-republish' ],
			'a scheduled republish' => [ 'future' ],
		];
	}

	/**
	 * Tests that a scheduled copy overwrites its original at the scheduled time and is deleted afterwards.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish_scheduled_post
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish_post_taxonomies
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish_post_meta
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish_post_elements
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::determine_post_status
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::delete_copy
	 *
	 * @return void
	 */
	public function test_republish_scheduled_post() {
		list( $copy, $original ) = $this->stub_copy();

		Monkey\Functions\expect( '\kses_remove_filters' )
			->once();

		Monkey\Functions\expect( '\kses_init_filters' )
			->once();

		$this->expect_republish( $copy, $original );
		$this->expect_deleted_copy( 123, 1 );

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
		list( $copy ) = $this->stub_copy( [ 'is_copy' => false ] );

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
		list( $copy ) = $this->stub_copy( [ 'has_original' => false ] );

		$this->expect_no_republish();
		$this->expect_deleted_copy( 123, null, false );

		$this->instance->republish_scheduled_post( $copy );
	}

	/**
	 * Tests the clean-up of a copy that was left behind, when its original is opened for editing.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::clean_up_orphaned_copy
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::delete_copy
	 *
	 * @dataProvider provide_copies_of_an_edited_post
	 *
	 * @param string|null $copy_status     The status of the copy of the edited post. Null when the post has no copy.
	 * @param bool        $is_copy_deleted Whether the copy is deleted.
	 *
	 * @return void
	 */
	public function test_clean_up_orphaned_copy( $copy_status, $is_copy_deleted ) {
		$_GET['post']   = '1';
		$_GET['action'] = 'edit';

		$original              = Mockery::mock( WP_Post::class );
		$original->ID          = 1;
		$original->post_status = 'publish';

		$copy = null;
		if ( $copy_status !== null ) {
			$copy              = Mockery::mock( WP_Post::class );
			$copy->ID          = 123;
			$copy->post_status = $copy_status;
		}

		Monkey\Functions\when( '\wp_unslash' )->returnArg();

		Monkey\Functions\expect( '\get_post' )
			->once()
			->with( 1 )
			->andReturn( $original );

		$this->copy_links
			->expects( 'is_rewrite_copy' )
			->once()
			->with( $original )
			->andReturnFalse();

		$this->copy_links
			->expects( 'get_rewrite_copy' )
			->once()
			->with( $original )
			->andReturn( $copy );

		if ( $is_copy_deleted ) {
			$this->expect_deleted_copy( 123, 1 );
		}
		else {
			$this->expect_no_deleted_copy();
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
			'a copy that was republished and left behind' => [ 'dp-rewrite-republish', true ],
			'a copy that is still a draft'                => [ 'draft', false ],
			'no copy'                                     => [ null, false ],
		];
	}

	/**
	 * Tests that the clean-up does nothing when the edited post is itself a copy.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::clean_up_orphaned_copy
	 *
	 * @return void
	 */
	public function test_clean_up_orphaned_copy_when_the_edited_post_is_a_copy() {
		$_GET['post']   = '123';
		$_GET['action'] = 'edit';

		$copy     = Mockery::mock( WP_Post::class );
		$copy->ID = 123;

		Monkey\Functions\when( '\wp_unslash' )->returnArg();

		Monkey\Functions\expect( '\get_post' )
			->once()
			->with( 123 )
			->andReturn( $copy );

		$this->copy_links
			->expects( 'is_rewrite_copy' )
			->once()
			->with( $copy )
			->andReturnTrue();

		$this->copy_links
			->expects( 'get_rewrite_copy' )
			->never();

		$this->expect_no_deleted_copy();

		$this->instance->clean_up_orphaned_copy();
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

	/**
	 * Tests that clean_up_when_copy_manually_deleted removes the flag from the original using the passed post.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::clean_up_when_copy_manually_deleted
	 *
	 * @return void
	 */
	public function test_clean_up_when_copy_manually_deleted_uses_passed_post() {
		$copy     = Mockery::mock( WP_Post::class );
		$copy->ID = 123;

		Monkey\Functions\expect( 'get_post' )
			->never();

		$this->copy_links
			->expects( 'is_rewrite_copy' )
			->once()
			->with( $copy )
			->andReturnTrue();

		$this->copy_links
			->expects( 'get_original_id' )
			->once()
			->with( 123 )
			->andReturn( 1 );

		Monkey\Functions\expect( 'delete_post_meta' )
			->once()
			->with( 1, '_dp_has_rewrite_republish_copy' );

		$this->instance->clean_up_when_copy_manually_deleted( 123, $copy );
	}

	/**
	 * Tests that clean_up_when_copy_manually_deleted returns early when the post is not a Rewrite & Republish copy.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::clean_up_when_copy_manually_deleted
	 *
	 * @return void
	 */
	public function test_clean_up_when_copy_manually_deleted_returns_early_when_not_a_copy() {
		$post     = Mockery::mock( WP_Post::class );
		$post->ID = 123;

		$this->copy_links
			->expects( 'is_rewrite_copy' )
			->once()
			->with( $post )
			->andReturnFalse();

		Monkey\Functions\expect( 'delete_post_meta' )
			->never();

		$this->instance->clean_up_when_copy_manually_deleted( 123, $post );
	}

	/**
	 * Tests that clean_up_when_copy_manually_deleted returns early when the post no longer exists.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::clean_up_when_copy_manually_deleted
	 *
	 * @return void
	 */
	public function test_clean_up_when_copy_manually_deleted_returns_early_when_post_is_gone() {
		Monkey\Functions\expect( 'get_post' )
			->once()
			->with( 123 )
			->andReturnNull();

		$this->copy_links
			->expects( 'is_rewrite_copy' )
			->never();

		Monkey\Functions\expect( 'delete_post_meta' )
			->never();

		$this->instance->clean_up_when_copy_manually_deleted( 123 );
	}
}
