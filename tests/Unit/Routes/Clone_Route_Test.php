<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit\Routes;

use Brain\Monkey\Functions;
use Mockery;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use Yoast\WP\Duplicate_Post\Admin\Plugin_Upgrade;
use Yoast\WP\Duplicate_Post\Copy_Permissions;
use Yoast\WP\Duplicate_Post\Routes\Clone_Route;
use Yoast\WP\Duplicate_Post\Tasks\Clone_Task;
use Yoast\WP\Duplicate_Post\Tests\Unit\TestCase;

/**
 * Test the Clone_Route class.
 */
final class Clone_Route_Test extends TestCase {

	/**
	 * The choices that the task describes in these tests.
	 *
	 * @var array<string, array<string, string|array<string, string>>>
	 */
	private const CHOICES = [
		'copy_comments'    => [
			'type'        => 'boolean',
			'description' => 'Whether the comments are copied.',
		],
		'title_prefix'     => [
			'type'        => 'string',
			'description' => 'A text before the title.',
		],
		'meta_excludelist' => [
			'type'        => 'array',
			'items'       => [ 'type' => 'string' ],
			'description' => 'The custom fields that are not copied.',
		],
	];

	/**
	 * The task that makes a copy of a post.
	 *
	 * @var Clone_Task|Mockery\MockInterface
	 */
	private $clone_task;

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
	 * @var Clone_Route
	 */
	private $instance;

	/**
	 * Sets the instance.
	 *
	 * @return void
	 */
	protected function set_up() {
		parent::set_up();

		$this->clone_task       = Mockery::mock( Clone_Task::class );
		$this->plugin_upgrade   = Mockery::mock( Plugin_Upgrade::class );
		$this->copy_permissions = Mockery::mock( Copy_Permissions::class );
		$this->instance         = new Clone_Route( $this->clone_task, $this->plugin_upgrade, $this->copy_permissions );

		$this->clone_task->allows( 'get_choices' )->andReturn( self::CHOICES );
	}

	/**
	 * Tests that the route is registered for a request that creates, with a post ID that is a number above 0,
	 * the wish for a draft and every choice that the task describes.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Routes\Clone_Route::__construct
	 * @covers \Yoast\WP\Duplicate_Post\Routes\Clone_Route::register_routes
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
		$this->assertSame( '/clone/(?P<post_id>\d+)', $registered[1] );

		$arguments = $registered[2]['args'];
		$validate  = $arguments['post_id']['validate_callback'];
		unset( $arguments['post_id']['validate_callback'] );

		$this->assertSame(
			[
				'methods'             => 'POST',
				'callback'            => [ $this->instance, 'clone_post' ],
				'permission_callback' => [ $this->instance, 'can_clone' ],
			],
			\array_diff_key( $registered[2], [ 'args' => true ] ),
		);
		$this->assertSame(
			\array_merge(
				[
					'post_id' => [
						'description'       => 'translated: The ID of the post to copy.',
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					],
					'draft'   => [
						'description' => 'translated: Whether the copy is a draft, whatever the settings of the site say about the status.',
						'type'        => 'boolean',
					],
				],
				self::CHOICES,
			),
			$arguments,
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
	 * @covers \Yoast\WP\Duplicate_Post\Routes\Clone_Route::can_clone
	 *
	 * @return void
	 */
	public function test_can_clone_without_a_user() {
		Functions\expect( 'is_user_logged_in' )
			->once()
			->andReturn( false );

		$this->plugin_upgrade->expects( 'upgrade' )->never();
		$this->copy_permissions->expects( 'can_user_copy' )->never();

		$this->assertFalse( $this->instance->can_clone() );
	}

	/**
	 * Tests that a request of a logged-in user is let through when the user may copy posts,
	 * and that the install step runs before that question: it is what gives the roles the right to copy.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Routes\Clone_Route::can_clone
	 *
	 * @dataProvider provide_whether_the_user_may_copy
	 *
	 * @param bool $can_copy Whether the user may copy posts.
	 *
	 * @return void
	 */
	public function test_can_clone_with_a_user( $can_copy ) {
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

		$this->assertSame( $can_copy, $this->instance->can_clone() );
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
	 * Tests that the route hands the post, the wish for a draft and only the choices of the request to the task,
	 * and answers with the copy and the status 201.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Routes\Clone_Route::clone_post
	 *
	 * @dataProvider provide_requests
	 *
	 * @param array<string, mixed> $parameters       The parameters of the request, apart from the ID of the post.
	 * @param bool                 $expected_draft   Whether the task is asked for a draft.
	 * @param array<string, mixed> $expected_choices The choices that the task receives.
	 *
	 * @return void
	 */
	public function test_clone_post( array $parameters, $expected_draft, array $expected_choices ) {
		$copy = [
			'id'          => 456,
			'original_id' => 123,
		];

		Functions\expect( 'is_wp_error' )
			->once()
			->with( $copy )
			->andReturn( false );

		$this->clone_task->expects( 'run' )
			->once()
			->withArgs(
				static function ( $post_id, $draft, $choices ) use ( $expected_draft, $expected_choices ) {
					return ( $post_id === 123 && $draft === $expected_draft && $choices === $expected_choices );
				},
			)
			->andReturn( $copy );

		$answer = $this->instance->clone_post( $this->get_request( $parameters ) );

		$this->assertInstanceOf( WP_REST_Response::class, $answer );
		$this->assertSame( 201, $answer->get_status() );
		$this->assertSame( $copy, $answer->get_data() );
	}

	/**
	 * Provides requests, with what the task receives for each.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: bool, 2: array<string, mixed>}>
	 */
	public static function provide_requests() {
		return [
			'nothing more than the post'          => [ [], false, [] ],
			'a draft'                             => [ [ 'draft' => true ], true, [] ],
			'no draft'                            => [ [ 'draft' => false ], false, [] ],
			'a choice that is switched off'       => [ [ 'copy_comments' => false ], false, [ 'copy_comments' => false ] ],
			'an empty text and an empty list'     => [
				[
					'title_prefix'     => '',
					'meta_excludelist' => [],
				],
				false,
				[
					'title_prefix'     => '',
					'meta_excludelist' => [],
				],
			],
			'a draft, choices and a name that is no choice' => [
				[
					'draft'         => true,
					'copy_comments' => true,
					'title_prefix'  => 'Copy of',
					'_locale'       => 'user',
				],
				true,
				[
					'copy_comments' => true,
					'title_prefix'  => 'Copy of',
				],
			],
		];
	}

	/**
	 * Tests that the route answers with the refusal of the task as it is.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Routes\Clone_Route::clone_post
	 *
	 * @return void
	 */
	public function test_clone_post_that_is_refused() {
		$refusal = new WP_Error( 'duplicate_post_cannot_edit', 'A message.', [ 'status' => 403 ] );

		Functions\expect( 'is_wp_error' )
			->once()
			->with( $refusal )
			->andReturn( true );

		$this->clone_task->expects( 'run' )
			->once()
			->withArgs(
				static function ( $post_id, $draft, $choices ) {
					return ( $post_id === 123 && $draft === false && $choices === [] );
				},
			)
			->andReturn( $refusal );

		$this->assertSame( $refusal, $this->instance->clone_post( $this->get_request( [] ) ) );
	}

	/**
	 * Creates a request for the post 123.
	 *
	 * @param array<string, mixed> $parameters The parameters of the request, apart from the ID of the post.
	 *
	 * @return WP_REST_Request|Mockery\MockInterface
	 */
	private function get_request( array $parameters ) {
		$parameters['post_id'] = '123';

		$request = Mockery::mock( WP_REST_Request::class );
		$request->allows( 'has_param' )->andReturnUsing(
			static function ( $name ) use ( $parameters ) {
				return \array_key_exists( $name, $parameters );
			},
		);
		$request->allows( 'get_param' )->andReturnUsing(
			static function ( $name ) use ( $parameters ) {
				return ( $parameters[ $name ] ?? null );
			},
		);

		return $request;
	}
}
