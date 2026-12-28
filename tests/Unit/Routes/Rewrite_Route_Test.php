<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit\Routes;

use Brain\Monkey\Functions;
use Mockery;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use Yoast\WP\Duplicate_Post\Admin\Plugin_Upgrade;
use Yoast\WP\Duplicate_Post\Copy_Permissions;
use Yoast\WP\Duplicate_Post\Routes\Rewrite_Route;
use Yoast\WP\Duplicate_Post\Tasks\Rewrite_Task;
use Yoast\WP\Duplicate_Post\Tests\Unit\TestCase;

/**
 * Test the Rewrite_Route class.
 */
final class Rewrite_Route_Test extends TestCase {

	/**
	 * The task that starts a rewrite of a post.
	 *
	 * @var Rewrite_Task|Mockery\MockInterface
	 */
	private $rewrite_task;

	/**
	 * The install step of the plugin.
	 *
	 * @var Plugin_Upgrade|Mockery\MockInterface
	 */
	private $plugin_upgrade;

	/**
	 * What the user may copy.
	 *
	 * @var Copy_Permissions|Mockery\MockInterface
	 */
	private $copy_permissions;

	/**
	 * The instance.
	 *
	 * @var Rewrite_Route
	 */
	private $instance;

	/**
	 * Sets the instance.
	 *
	 * @return void
	 */
	protected function set_up() {
		parent::set_up();

		$this->rewrite_task     = Mockery::mock( Rewrite_Task::class );
		$this->plugin_upgrade   = Mockery::mock( Plugin_Upgrade::class );
		$this->copy_permissions = Mockery::mock( Copy_Permissions::class );
		$this->instance         = new Rewrite_Route( $this->rewrite_task, $this->plugin_upgrade, $this->copy_permissions );
	}

	/**
	 * Tests that the route is registered for a request that creates, with a post ID that is a number above 0 and nothing else.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Routes\Rewrite_Route::__construct
	 * @covers \Yoast\WP\Duplicate_Post\Routes\Rewrite_Route::register_routes
	 *
	 * @return void
	 */
	public function test_register_routes() {
		$this->stub_translations_of_the_plugin();

		$registered = [];
		Functions\expect( 'register_rest_route' )
			->once()
			->andReturnUsing(
				static function ( ...$arguments ) use ( &$registered ) {
					$registered = $arguments;

					return true;
				},
			);

		$this->instance->register_routes();

		$this->assertSame( 'duplicate-post/v1', $registered[0] );
		$this->assertSame( '/rewrite/(?P<post_id>\d+)', $registered[1] );

		$validate = $registered[2]['args']['post_id']['validate_callback'];
		unset( $registered[2]['args']['post_id']['validate_callback'] );

		$this->assertSame(
			[
				'methods'             => 'POST',
				'callback'            => [ $this->instance, 'rewrite_post' ],
				'permission_callback' => [ $this->instance, 'can_rewrite' ],
				'args'                => [
					'post_id' => [
						'description'       => 'translated: The ID of the post to rewrite.',
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					],
				],
			],
			$registered[2],
		);

		Functions\when( 'rest_is_integer' )->alias(
			static function ( $maybe_integer ) {
				return ( \is_numeric( $maybe_integer ) && \round( (float) $maybe_integer ) === (float) $maybe_integer );
			},
		);
		foreach ( [ '123', 123 ] as $accepted ) {
			$this->assertTrue( $validate( $accepted ), \gettype( $accepted ) . ' ' . $accepted );
		}
		foreach ( [ '123.7', 123.7, '0', 0, '-1', 'abc', '12abc' ] as $refused ) {
			$this->assertFalse( $validate( $refused ), \gettype( $refused ) . ' ' . $refused );
		}
	}

	/**
	 * Tests that a request without a logged-in user is refused, and that it does not run the install step.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Routes\Rewrite_Route::can_rewrite
	 *
	 * @return void
	 */
	public function test_can_rewrite_without_a_user() {
		Functions\expect( 'is_user_logged_in' )
			->once()
			->andReturn( false );

		$this->plugin_upgrade->expects( 'upgrade' )->never();
		$this->copy_permissions->expects( 'can_user_copy' )->never();

		$this->assertFalse( $this->instance->can_rewrite() );
	}

	/**
	 * Tests that a request of a logged-in user is let through when the user may copy posts,
	 * and that the install step runs before that question: it is what gives the roles the right to copy.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Routes\Rewrite_Route::can_rewrite
	 *
	 * @dataProvider provide_whether_the_user_may_copy
	 *
	 * @param bool $can_copy Whether the user may copy posts.
	 *
	 * @return void
	 */
	public function test_can_rewrite_with_a_user( $can_copy ) {
		Functions\expect( 'is_user_logged_in' )
			->once()
			->andReturn( true );

		$this->plugin_upgrade->expects( 'upgrade' )
			->once()
			->globally()
			->ordered();
		$this->copy_permissions->expects( 'can_user_copy' )
			->once()
			->globally()
			->ordered()
			->andReturn( $can_copy );

		$this->assertSame( $can_copy, $this->instance->can_rewrite() );
	}

	/**
	 * Provides whether the user may copy posts.
	 *
	 * @return array<string, array<bool>>
	 */
	public static function provide_whether_the_user_may_copy() {
		return [
			'the user may copy posts'     => [ true ],
			'the user may not copy posts' => [ false ],
		];
	}

	/**
	 * Tests that the route hands the post to the task, and answers with the rewrite copy and the status 201.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Routes\Rewrite_Route::rewrite_post
	 *
	 * @return void
	 */
	public function test_rewrite_post() {
		$copy = [
			'id'          => 456,
			'original_id' => 123,
		];

		$this->expect_the_task_to_answer( $copy, false );

		$answer = $this->instance->rewrite_post( $this->get_request() );

		$this->assertInstanceOf( WP_REST_Response::class, $answer );
		$this->assertSame( 201, $answer->get_status() );
		$this->assertSame( $copy, $answer->get_data() );
	}

	/**
	 * Tests that the route answers with the refusal of the task as it is.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Routes\Rewrite_Route::rewrite_post
	 *
	 * @return void
	 */
	public function test_rewrite_post_that_is_refused() {
		$refusal = new WP_Error( 'duplicate_post_cannot_edit', 'A message.', [ 'status' => 403 ] );

		$this->expect_the_task_to_answer( $refusal, true );

		$this->assertSame( $refusal, $this->instance->rewrite_post( $this->get_request() ) );
	}

	/**
	 * Expects that the task is asked once to rewrite the post 123.
	 *
	 * @param array<string, int>|WP_Error $answer     What the task returns.
	 * @param bool                        $is_refusal Whether that is a refusal.
	 *
	 * @return void
	 */
	private function expect_the_task_to_answer( $answer, $is_refusal ) {
		Functions\expect( 'is_wp_error' )
			->once()
			->with( $answer )
			->andReturn( $is_refusal );

		$this->rewrite_task->expects( 'run' )
			->once()
			->withArgs(
				static function ( $post_id ) {
					return $post_id === 123;
				},
			)
			->andReturn( $answer );
	}

	/**
	 * Creates a request for the post 123.
	 *
	 * @return WP_REST_Request|Mockery\MockInterface
	 */
	private function get_request() {
		$request = Mockery::mock( WP_REST_Request::class );
		$request->expects( 'get_param' )
			->once()
			->with( 'post_id' )
			->andReturn( '123' );

		return $request;
	}
}
