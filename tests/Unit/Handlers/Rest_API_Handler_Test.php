<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit\Handlers;

use Brain\Monkey\Functions;
use Mockery;
use Yoast\WP\Duplicate_Post\Copy_Links;
use Yoast\WP\Duplicate_Post\Handlers\Rest_API_Handler;
use Yoast\WP\Duplicate_Post\Tests\Unit\TestCase;

/**
 * Test the Rest_API_Handler class.
 */
final class Rest_API_Handler_Test extends TestCase {

	/**
	 * The instance.
	 *
	 * @var Rest_API_Handler
	 */
	private $instance;

	/**
	 * Sets the instance.
	 *
	 * @return void
	 */
	protected function set_up() {
		parent::set_up();

		$this->instance = new Rest_API_Handler( Mockery::mock( Copy_Links::class ) );
	}

	/**
	 * Tests that the route is registered for a request that deletes, with a post ID that is a whole number above 0.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Handlers\Rest_API_Handler::__construct
	 * @covers \Yoast\WP\Duplicate_Post\Handlers\Rest_API_Handler::register_routes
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
		$this->assertSame( '/original/(?P<post_id>\d+)', $registered[1] );

		$post_id  = $registered[2]['args']['post_id'];
		$validate = $post_id['validate_callback'];
		unset( $post_id['validate_callback'] );

		$this->assertSame(
			[
				'methods'             => 'DELETE',
				'callback'            => [ $this->instance, 'remove_original' ],
				'permission_callback' => [ $this->instance, 'can_remove_original' ],
			],
			\array_diff_key( $registered[2], [ 'args' => true ] ),
		);
		$this->assertSame(
			[
				'description'       => 'translated: The ID of the post to remove the original reference from.',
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
}
