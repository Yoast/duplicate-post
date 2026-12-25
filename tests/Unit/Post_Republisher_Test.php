<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit;

use Brain\Monkey;
use Exception;
use Mockery;
use WP_Post;
use Yoast\WP\Duplicate_Post\Copy_Permissions;
use Yoast\WP\Duplicate_Post\Post_Duplicator;
use Yoast\WP\Duplicate_Post\Post_Republisher;
use Yoast\WP\Duplicate_Post\Post_Types;
use Yoast\WP\Duplicate_Post\Rewrite_Copies;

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
	 * Sets the instance.
	 *
	 * @return void
	 */
	protected function set_up() {
		parent::set_up();

		$this->post_duplicator  = Mockery::mock( Post_Duplicator::class );
		$this->post_types       = Mockery::mock( Post_Types::class );
		$this->rewrite_copies   = Mockery::mock( Rewrite_Copies::class );
		$this->copy_permissions = Mockery::mock( Copy_Permissions::class );

		$this->instance = Mockery::mock(
			Post_Republisher::class,
			[ $this->post_duplicator, $this->post_types, $this->rewrite_copies, $this->copy_permissions ],
		)->makePartial();
	}

	/**
	 * Cleans up after each test.
	 *
	 * @return void
	 */
	protected function tear_down() {
		unset( $_GET['post'], $_GET['action'], $_GET['meta-box-loader'] );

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
			Rewrite_Copies::class,
			$this->getPropertyValue( $this->instance, 'rewrite_copies' ),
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
			->with( [ $this->instance, 'clean_up_when_copy_manually_deleted' ] );

		$this->instance->register_hooks();
	}

	/**
	 * Tests is_classic_editor_post_request when the request is the Block Editor REST API request.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::is_classic_editor_post_request
	 * @runInSeparateProcess
	 *
	 * @return void
	 */
	public function test_is_classic_editor_post_request_when_rest_request() {
		\define( 'REST_REQUEST', true );
		$this->assertFalse( $this->instance->is_classic_editor_post_request() );
	}

	/**
	 * Tests is_classic_editor_post_request when the request is the Block Editor POST request to save custom meta.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::is_classic_editor_post_request
	 *
	 * @return void
	 */
	public function test_is_classic_editor_post_request_when_block_editor_saving_custom_meta_boxes() {
		$_GET['meta-box-loader'] = '1';

		Monkey\Functions\expect( '\wp_doing_ajax' )
			->andReturnFalse();

		$this->assertFalse( $this->instance->is_classic_editor_post_request() );
	}

	/**
	 * Tests is_classic_editor_post_request when the request is the Classic Editor POST request.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::is_classic_editor_post_request
	 *
	 * @return void
	 */
	public function test_is_classic_editor_post_request() {
		Monkey\Functions\expect( '\wp_doing_ajax' )
			->andReturnFalse();

		$this->assertTrue( $this->instance->is_classic_editor_post_request() );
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

		$this->rewrite_copies
			->expects( 'is_copy' )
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
	 * Tests that republish_request returns early when the post is not a Rewrite & Republish copy.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish_request
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::is_copy_allowed_to_be_republished
	 *
	 * @return void
	 */
	public function test_republish_request_returns_early_when_not_a_copy() {
		$copy              = Mockery::mock( WP_Post::class );
		$copy->ID          = 123;
		$copy->post_status = 'dp-rewrite-republish';

		$this->rewrite_copies
			->expects( 'is_copy' )
			->with( $copy )
			->andReturnFalse();

		$this->instance->expects( 'republish' )->never();

		$this->instance->republish_request( $copy );
	}

	/**
	 * Tests that republish_request returns early when the copy is neither being republished nor scheduled.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish_request
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::is_copy_allowed_to_be_republished
	 *
	 * @return void
	 */
	public function test_republish_request_returns_early_when_status_is_not_actionable() {
		$copy              = Mockery::mock( WP_Post::class );
		$copy->ID          = 123;
		$copy->post_status = 'draft';

		$this->rewrite_copies
			->expects( 'is_copy' )
			->with( $copy )
			->andReturnTrue();

		$this->instance->expects( 'republish' )->never();

		$this->instance->republish_request( $copy );
	}

	/**
	 * Tests that republish_request republishes the copy when the user is allowed to edit the original.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish_request
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::is_copy_allowed_to_be_republished
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	public function test_republish_request_republishes_when_user_is_allowed() {
		$original     = Mockery::mock( WP_Post::class );
		$original->ID = 1;

		$copy              = Mockery::mock( WP_Post::class );
		$copy->ID          = 123;
		$copy->post_status = 'dp-rewrite-republish';

		$this->rewrite_copies
			->expects( 'is_copy' )
			->with( $copy )
			->andReturnTrue();

		$utils = Mockery::mock( 'alias:\Yoast\WP\Duplicate_Post\Utils' );
		$utils
			->expects( 'get_original' )
			->with( $copy->ID )
			->andReturn( $original );

		$this->copy_permissions
			->expects( 'can_user_republish' )
			->once()
			->with( $original )
			->andReturnTrue();

		$this->instance->expects( 'republish' )->with( $copy, $original )->once();
		$this->instance->expects( 'is_classic_editor_post_request' )->andReturnFalse();

		$this->instance->republish_request( $copy );
	}

	/**
	 * Tests that republish_request republishes a copy with the status private.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish_request
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::is_copy_allowed_to_be_republished
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	public function test_republish_request_republishes_a_private_copy() {
		$original     = Mockery::mock( WP_Post::class );
		$original->ID = 1;

		$copy              = Mockery::mock( WP_Post::class );
		$copy->ID          = 123;
		$copy->post_status = 'private';

		$this->rewrite_copies
			->expects( 'is_copy' )
			->with( $copy )
			->andReturnTrue();

		$utils = Mockery::mock( 'alias:\Yoast\WP\Duplicate_Post\Utils' );
		$utils
			->expects( 'get_original' )
			->with( $copy->ID )
			->andReturn( $original );

		$this->copy_permissions
			->expects( 'can_user_republish' )
			->once()
			->with( $original )
			->andReturnTrue();

		$this->instance->expects( 'republish' )->with( $copy, $original )->once();
		$this->instance->expects( 'is_classic_editor_post_request' )->andReturnFalse();

		$this->instance->republish_request( $copy );
	}

	/**
	 * Tests that republish_request does not republish a scheduled copy when the user is allowed.
	 *
	 * The scheduled copy is republished later by cron, not at scheduling time.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish_request
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::is_copy_allowed_to_be_republished
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	public function test_republish_request_does_not_republish_scheduled_copy_when_user_is_allowed() {
		$original     = Mockery::mock( WP_Post::class );
		$original->ID = 1;

		$copy              = Mockery::mock( WP_Post::class );
		$copy->ID          = 123;
		$copy->post_status = 'future';

		$this->rewrite_copies
			->expects( 'is_copy' )
			->with( $copy )
			->andReturnTrue();

		$utils = Mockery::mock( 'alias:\Yoast\WP\Duplicate_Post\Utils' );
		$utils
			->expects( 'get_original' )
			->with( $copy->ID )
			->andReturn( $original );

		$this->copy_permissions
			->expects( 'can_user_republish' )
			->once()
			->with( $original )
			->andReturnTrue();

		$this->instance->expects( 'republish' )->never();

		$this->instance->republish_request( $copy );
	}

	/**
	 * Tests that republish_request reverts the copy to draft and stops when the user may not republish.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish_request
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::is_copy_allowed_to_be_republished
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::revert_unauthorized_copy
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	public function test_republish_request_reverts_to_draft_and_dies_when_user_is_not_allowed() {
		$this->stubEscapeFunctions();
		$this->stubTranslationFunctions();

		$original     = Mockery::mock( WP_Post::class );
		$original->ID = 1;

		$copy              = Mockery::mock( WP_Post::class );
		$copy->ID          = 123;
		$copy->post_status = 'dp-rewrite-republish';

		$this->rewrite_copies
			->expects( 'is_copy' )
			->with( $copy )
			->andReturnTrue();

		$utils = Mockery::mock( 'alias:\Yoast\WP\Duplicate_Post\Utils' );
		$utils
			->expects( 'get_original' )
			->with( $copy->ID )
			->andReturn( $original );

		$this->copy_permissions
			->expects( 'can_user_republish' )
			->once()
			->with( $original )
			->andReturnFalse();

		Monkey\Functions\expect( '\wp_update_post' )
			->once()
			->with(
				[
					'ID'          => $copy->ID,
					'post_status' => 'draft',
				],
			);

		Monkey\Functions\expect( '\wp_die' )
			->once()
			->andThrow( Exception::class, 'wp_die called.' );

		$this->instance->expects( 'republish' )->never();

		$this->expectException( Exception::class );
		$this->expectExceptionMessage( 'wp_die called.' );

		$this->instance->republish_request( $copy );
	}

	/**
	 * Tests that republish_request reverts a scheduled copy to draft and stops when the user may not republish.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish_request
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::is_copy_allowed_to_be_republished
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::revert_unauthorized_copy
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	public function test_republish_request_reverts_scheduled_copy_to_draft_and_dies_when_user_is_not_allowed() {
		$this->stubEscapeFunctions();
		$this->stubTranslationFunctions();

		$original     = Mockery::mock( WP_Post::class );
		$original->ID = 1;

		$copy              = Mockery::mock( WP_Post::class );
		$copy->ID          = 123;
		$copy->post_status = 'future';

		$this->rewrite_copies
			->expects( 'is_copy' )
			->with( $copy )
			->andReturnTrue();

		$utils = Mockery::mock( 'alias:\Yoast\WP\Duplicate_Post\Utils' );
		$utils
			->expects( 'get_original' )
			->with( $copy->ID )
			->andReturn( $original );

		$this->copy_permissions
			->expects( 'can_user_republish' )
			->once()
			->with( $original )
			->andReturnFalse();

		Monkey\Functions\expect( '\wp_update_post' )
			->once()
			->with(
				[
					'ID'          => $copy->ID,
					'post_status' => 'draft',
				],
			);

		Monkey\Functions\expect( '\wp_die' )
			->once()
			->andThrow( Exception::class, 'wp_die called.' );

		$this->instance->expects( 'republish' )->never();

		$this->expectException( Exception::class );
		$this->expectExceptionMessage( 'wp_die called.' );

		$this->instance->republish_request( $copy );
	}

	/**
	 * Tests the republish_scheduled_post function when a valid copy is passed.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish_scheduled_post
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	public function test_republish_scheduled_post() {
		$original              = Mockery::mock( WP_Post::class );
		$original->ID          = 1;
		$original->post_status = 'publish';

		$copy              = Mockery::mock( WP_Post::class );
		$copy->ID          = 123;
		$copy->post_status = 'future';

		$this->rewrite_copies
			->expects( 'is_copy' )
			->with( $copy )
			->once()
			->andReturnTrue();

		$utils = Mockery::mock( 'alias:\Yoast\WP\Duplicate_Post\Utils' );
		$utils
			->expects( 'get_original' )
			->with( $copy->ID )
			->once()
			->andReturn( $original );

		Monkey\Functions\expect( 'kses_remove_filters' );
		Monkey\Functions\expect( 'kses_init_filters' );

		$this->instance->expects( 'republish' )->with( $copy, $original )->once();
		$this->instance->expects( 'delete_copy' )->with( $copy->ID, $original->ID )->once();

		$this->instance->republish_scheduled_post( $copy );
	}

	/**
	 * Tests the republish_scheduled_post function when an invalid copy is passed.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish_scheduled_post
	 *
	 * @return void
	 */
	public function test_republish_scheduled_post_invalid_copy() {
		$copy              = Mockery::mock( WP_Post::class );
		$copy->ID          = 123;
		$copy->post_status = 'publish';

		$this->rewrite_copies
			->expects( 'is_copy' )
			->with( $copy )
			->once()
			->andReturnFalse();

		$this->instance->expects( 'republish' )->never();
		$this->instance->expects( 'delete_copy' )->never();

		$this->instance->republish_scheduled_post( $copy );
	}

	/**
	 * Tests the republish_scheduled_post function when the original copy has been permanently deleted.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::republish_scheduled_post
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	public function test_republish_scheduled_post_original_deleted() {
		$copy              = Mockery::mock( WP_Post::class );
		$copy->ID          = 123;
		$copy->post_status = 'publish';

		$this->rewrite_copies
			->expects( 'is_copy' )
			->with( $copy )
			->once()
			->andReturnTrue();

		$utils = Mockery::mock( 'alias:\Yoast\WP\Duplicate_Post\Utils' );
		$utils
			->expects( 'get_original' )
			->with( $copy->ID )
			->once()
			->andReturnNull();

		$this->instance
			->expects( 'republish' )
			->never();

		$this->instance
			->expects( 'delete_copy' )
			->with( $copy->ID, null, false )
			->once();

		$this->instance->republish_scheduled_post( $copy );
	}

	/**
	 * Tests that clean_up_orphaned_copy deletes an orphaned copy in dp-rewrite-republish status.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::clean_up_orphaned_copy
	 *
	 * @return void
	 */
	public function test_clean_up_orphaned_copy_deletes_orphaned_copy() {
		$_GET['post']   = '1';
		$_GET['action'] = 'edit';

		$original              = Mockery::mock( WP_Post::class );
		$original->ID          = 1;
		$original->post_status = 'publish';

		$orphaned_copy              = Mockery::mock( WP_Post::class );
		$orphaned_copy->ID          = 123;
		$orphaned_copy->post_status = 'dp-rewrite-republish';

		Monkey\Functions\stubs(
			[
				'wp_unslash' => static function ( $value ) {
					return $value;
				},
			],
		);

		Monkey\Functions\expect( 'get_post' )
			->once()
			->with( 1 )
			->andReturn( $original );

		$this->rewrite_copies
			->expects( 'is_copy' )
			->once()
			->with( $original )
			->andReturnFalse();

		$this->rewrite_copies
			->expects( 'get_copy' )
			->once()
			->with( $original )
			->andReturn( $orphaned_copy );

		$this->instance
			->expects( 'delete_copy' )
			->once()
			->with( $orphaned_copy->ID, $original->ID );

		$this->instance->clean_up_orphaned_copy();
	}

	/**
	 * Tests that clean_up_orphaned_copy does not delete a copy that is not in dp-rewrite-republish status.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::clean_up_orphaned_copy
	 *
	 * @return void
	 */
	public function test_clean_up_orphaned_copy_does_not_delete_non_orphaned_copy() {
		$_GET['post']   = '1';
		$_GET['action'] = 'edit';

		$original              = Mockery::mock( WP_Post::class );
		$original->ID          = 1;
		$original->post_status = 'publish';

		$copy              = Mockery::mock( WP_Post::class );
		$copy->ID          = 123;
		$copy->post_status = 'draft';

		Monkey\Functions\stubs(
			[
				'wp_unslash' => static function ( $value ) {
					return $value;
				},
			],
		);

		Monkey\Functions\expect( 'get_post' )
			->once()
			->with( 1 )
			->andReturn( $original );

		$this->rewrite_copies
			->expects( 'is_copy' )
			->once()
			->with( $original )
			->andReturnFalse();

		$this->rewrite_copies
			->expects( 'get_copy' )
			->once()
			->with( $original )
			->andReturn( $copy );

		$this->instance
			->expects( 'delete_copy' )
			->never();

		$this->instance->clean_up_orphaned_copy();
	}

	/**
	 * Tests that clean_up_orphaned_copy returns early when no copy exists.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::clean_up_orphaned_copy
	 *
	 * @return void
	 */
	public function test_clean_up_orphaned_copy_returns_early_when_no_copy() {
		$_GET['post']   = '1';
		$_GET['action'] = 'edit';

		$original              = Mockery::mock( WP_Post::class );
		$original->ID          = 1;
		$original->post_status = 'publish';

		Monkey\Functions\stubs(
			[
				'wp_unslash' => static function ( $value ) {
					return $value;
				},
			],
		);

		Monkey\Functions\expect( 'get_post' )
			->once()
			->with( 1 )
			->andReturn( $original );

		$this->rewrite_copies
			->expects( 'is_copy' )
			->once()
			->with( $original )
			->andReturnFalse();

		$this->rewrite_copies
			->expects( 'get_copy' )
			->once()
			->with( $original )
			->andReturnNull();

		$this->instance
			->expects( 'delete_copy' )
			->never();

		$this->instance->clean_up_orphaned_copy();
	}

	/**
	 * Tests that clean_up_orphaned_copy returns early when $_GET parameters are missing.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Republisher::clean_up_orphaned_copy
	 *
	 * @return void
	 */
	public function test_clean_up_orphaned_copy_returns_early_when_get_params_missing() {
		// Ensure no $_GET parameters are set.
		unset( $_GET['post'], $_GET['action'] );

		// Verify that get_post is never called (early return before any DB operations).
		Monkey\Functions\expect( 'get_post' )
			->never();

		// Verify that is_rewrite_and_republish_copy is never called.
		$this->rewrite_copies
			->expects( 'is_copy' )
			->never();

		// Verify that delete_copy is never called.
		$this->instance
			->expects( 'delete_copy' )
			->never();

		$this->instance->clean_up_orphaned_copy();
	}
}
