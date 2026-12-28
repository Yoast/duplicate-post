<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit\Routes;

use Brain\Monkey\Functions;
use Mockery;
use WP_Error;
use WP_REST_Request;
use Yoast\WP\Duplicate_Post\Admin\Plugin_Upgrade;
use Yoast\WP\Duplicate_Post\Routes\Info_Route;
use Yoast\WP\Duplicate_Post\Tasks\Info_Task;
use Yoast\WP\Duplicate_Post\Tests\Unit\TestCase;

/**
 * Test the Info_Route class.
 */
final class Info_Route_Test extends TestCase {

	/**
	 * The task that tells whether a post is a copy.
	 *
	 * @var Info_Task|Mockery\MockInterface
	 */
	private $info_task;

	/**
	 * The install step of the plugin.
	 *
	 * @var Plugin_Upgrade|Mockery\MockInterface
	 */
	private $plugin_upgrade;

	/**
	 * The instance.
	 *
	 * @var Info_Route
	 */
	private $instance;

	/**
	 * Sets the instance.
	 *
	 * @return void
	 */
	protected function set_up() {
		parent::set_up();

		$this->info_task      = Mockery::mock( Info_Task::class );
		$this->plugin_upgrade = Mockery::mock( Plugin_Upgrade::class );
		$this->instance       = new Info_Route( $this->info_task, $this->plugin_upgrade );
	}

	/**
	 * Tests that the route is registered for a request that reads, with a post ID that is a number above 0.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Routes\Info_Route::__construct
	 * @covers \Yoast\WP\Duplicate_Post\Routes\Info_Route::register_routes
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
		$this->assertSame( '/info/(?P<post_id>\d+)', $registered[1] );

		$post_id  = $registered[2]['args']['post_id'];
		$validate = $post_id['validate_callback'];
		unset( $post_id['validate_callback'] );

		$this->assertSame(
			[
				'methods'             => 'GET',
				'callback'            => [ $this->instance, 'get_info' ],
				'permission_callback' => [ $this->instance, 'can_get_info' ],
			],
			\array_diff_key( $registered[2], [ 'args' => true ] ),
		);
		$this->assertSame(
			[
				'description'       => 'translated: The ID of the post.',
				'type'              => 'integer',
				'required'          => true,
				'sanitize_callback' => 'absint',
			],
			$post_id,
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
	 * @covers \Yoast\WP\Duplicate_Post\Routes\Info_Route::can_get_info
	 *
	 * @return void
	 */
	public function test_can_get_info_without_a_user() {
		Functions\expect( 'is_user_logged_in' )
			->once()
			->andReturn( false );

		$this->plugin_upgrade->expects( 'upgrade' )->never();

		$this->assertFalse( $this->instance->can_get_info() );
	}

	/**
	 * Tests that a request of a logged-in user is let through, after the install step.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Routes\Info_Route::can_get_info
	 *
	 * @return void
	 */
	public function test_can_get_info_with_a_user() {
		Functions\expect( 'is_user_logged_in' )
			->once()
			->andReturn( true );

		$this->plugin_upgrade->expects( 'upgrade' )->once();

		$this->assertTrue( $this->instance->can_get_info() );
	}

	/**
	 * Tests that the route answers with what the task returns for the post of the request: the information or a refusal.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Routes\Info_Route::get_info
	 *
	 * @dataProvider provide_answers_of_the_task
	 *
	 * @param array<string, int>|WP_Error $answer What the task returns.
	 *
	 * @return void
	 */
	public function test_get_info( $answer ) {
		$request = Mockery::mock( WP_REST_Request::class );
		$request->expects( 'get_param' )
			->once()
			->with( 'post_id' )
			->andReturn( '123' );

		$this->info_task->expects( 'run' )
			->once()
			->withArgs(
				static function ( $post_id ) {
					return $post_id === 123;
				},
			)
			->andReturn( $answer );

		$this->assertSame( $answer, $this->instance->get_info( $request ) );
	}

	/**
	 * Provides what the task can return.
	 *
	 * @return array<string, array<array<string, int>|WP_Error>>
	 */
	public static function provide_answers_of_the_task() {
		return [
			'the information' => [ [ 'id' => 123 ] ],
			'a refusal'       => [ new WP_Error( 'duplicate_post_cannot_edit', 'A message.', [ 'status' => 403 ] ) ],
		];
	}
}
