<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit\Abilities\User_Interface;

use Brain\Monkey\Functions;
use Mockery;
use WP_Error;
use Yoast\WP\Duplicate_Post\Abilities\User_Interface\Rewrite_Ability;
use Yoast\WP\Duplicate_Post\Admin\Plugin_Upgrade;
use Yoast\WP\Duplicate_Post\Copy_Permissions;
use Yoast\WP\Duplicate_Post\Tasks\Rewrite_Task;
use Yoast\WP\Duplicate_Post\Tests\Unit\TestCase;

/**
 * Test the Rewrite_Ability class.
 */
final class Rewrite_Ability_Test extends TestCase {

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
	 * @var Rewrite_Ability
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
		$this->instance         = new Rewrite_Ability( $this->rewrite_task, $this->plugin_upgrade, $this->copy_permissions );
	}

	/**
	 * Tests the name of the ability.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Abilities\User_Interface\Rewrite_Ability::__construct
	 * @covers \Yoast\WP\Duplicate_Post\Abilities\User_Interface\Rewrite_Ability::get_name
	 *
	 * @return void
	 */
	public function test_get_name() {
		$this->assertSame( 'duplicate-post/rewrite', $this->instance->get_name() );
	}

	/**
	 * Tests that the ability is described as one that adds something, that takes only the ID of a post,
	 * that answers with the four fields of the task, and that other software can see.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Abilities\User_Interface\Rewrite_Ability::get_args
	 *
	 * @return void
	 */
	public function test_get_args() {
		$this->stub_translations_of_the_plugin();

		$this->assertSame(
			[
				'label'               => 'translated: Start a Rewrite & Republish',
				'description'         => 'translated: Starts a Rewrite & Republish of a published post: makes a rewrite copy, a draft with the content of the post, that can be changed while the post stays as it is. When the rewrite copy is saved with the status "publish", its content replaces the post, and the post can be rewritten again. A post can have one rewrite copy at a time. This plugin has no ability that changes or publishes the rewrite copy: that is done in the editor of WordPress, or with another tool that saves posts.',
				'category'            => 'duplicate-post',
				'input_schema'        => [
					'type'                 => 'object',
					'properties'           => [
						'post_id' => [
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'translated: The ID of the post to rewrite.',
						],
					],
					'required'             => [ 'post_id' ],
					'additionalProperties' => false,
				],
				'output_schema'       => [
					'type'                 => 'object',
					'properties'           => [
						'id'          => [
							'type'        => 'integer',
							'description' => 'translated: The ID of the rewrite copy.',
						],
						'original_id' => [
							'type'        => 'integer',
							'description' => 'translated: The ID of the post that is being rewritten.',
						],
						'status'      => [
							'type'        => 'string',
							'description' => 'translated: The status of the rewrite copy.',
						],
						'edit_link'   => [
							'type'        => [ 'string', 'null' ],
							'description' => 'translated: The link to edit the rewrite copy. Null when WordPress has no edit link for the user.',
						],
					],
					'required'             => [ 'id', 'original_id', 'status', 'edit_link' ],
					'additionalProperties' => false,
				],
				'execute_callback'    => [ $this->instance, 'run' ],
				'permission_callback' => [ $this->instance, 'can_run' ],
				'meta'                => [
					'annotations'  => [
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => false,
					],
					'public'       => true,
					'show_in_rest' => true,
					'mcp'          => [ 'public' => true ],
				],
			],
			$this->instance->get_args(),
		);
	}

	/**
	 * Tests that the ability does not run without a logged-in user, and that it does not run the install step then.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Abilities\User_Interface\Rewrite_Ability::can_run
	 *
	 * @return void
	 */
	public function test_can_run_without_a_user() {
		Functions\expect( 'is_user_logged_in' )
			->once()
			->andReturn( false );

		$this->plugin_upgrade->expects( 'upgrade' )->never();
		$this->copy_permissions->expects( 'can_user_copy' )->never();

		$this->assertFalse( $this->instance->can_run() );
	}

	/**
	 * Tests that the ability runs for a logged-in user who may copy posts, and that the install step runs
	 * before that question: it is what gives the roles the right to copy.
	 *
	 * WordPress passes the input to the function that gives the permission.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Abilities\User_Interface\Rewrite_Ability::can_run
	 *
	 * @dataProvider provide_whether_the_user_may_copy
	 *
	 * @param bool $can_copy Whether the user may copy posts.
	 *
	 * @return void
	 */
	public function test_can_run_with_a_user( $can_copy ) {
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

		$this->assertSame( $can_copy, $this->instance->can_run( [ 'post_id' => 123 ] ) );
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
	 * Tests that the ability hands the post of the input to the task, and answers with what the task returns,
	 * whether the input is an array or an object, and whether the ID is a number or a text.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Abilities\User_Interface\Rewrite_Ability::run
	 *
	 * @dataProvider provide_inputs
	 *
	 * @param array<string, int|string>|object        $input  The input of the ability.
	 * @param array<string, int|string|null>|WP_Error $answer What the task returns.
	 *
	 * @return void
	 */
	public function test_run( $input, $answer ) {
		Functions\expect( 'rest_sanitize_object' )
			->once()
			->with( $input )
			->andReturnUsing(
				static function ( $value ) {
					return ( \is_object( $value ) ) ? \get_object_vars( $value ) : $value;
				},
			);

		$this->rewrite_task->expects( 'run' )
			->once()
			->withArgs(
				static function ( $post_id ) {
					return $post_id === 123;
				},
			)
			->andReturn( $answer );

		$this->assertSame( $answer, $this->instance->run( $input ) );
	}

	/**
	 * Provides inputs of the ability, and what the task returns.
	 *
	 * @return array<string, array{0: array<string, int|string>|object, 1: array<string, int|string|null>|WP_Error}>
	 */
	public static function provide_inputs() {
		$copy = [
			'id'          => 456,
			'original_id' => 123,
			'status'      => 'draft',
			'edit_link'   => null,
		];

		return [
			'an array with a number' => [ [ 'post_id' => 123 ], $copy ],
			'an array with a text'   => [ [ 'post_id' => '123' ], $copy ],
			'an object'              => [ (object) [ 'post_id' => 123 ], $copy ],
			'a refusal of the task'  => [
				[ 'post_id' => 123 ],
				new WP_Error( 'duplicate_post_cannot_edit', 'A message.', [ 'status' => 403 ] ),
			],
		];
	}
}
