<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit\Abilities\User_Interface;

use Brain\Monkey\Functions;
use Mockery;
use WP_Error;
use Yoast\WP\Duplicate_Post\Abilities\User_Interface\Clone_Ability;
use Yoast\WP\Duplicate_Post\Admin\Plugin_Upgrade;
use Yoast\WP\Duplicate_Post\Copy_Permissions;
use Yoast\WP\Duplicate_Post\Tasks\Clone_Task;
use Yoast\WP\Duplicate_Post\Tests\Unit\TestCase;

/**
 * Test the Clone_Ability class.
 */
final class Clone_Ability_Test extends TestCase {

	/**
	 * The yes or no choices that the task describes in these tests.
	 *
	 * @var array<string, array<string, string>>
	 */
	private const YES_OR_NO_CHOICES = [
		'copy_title'    => [
			'type'        => 'boolean',
			'description' => 'Whether the title is copied.',
		],
		'copy_comments' => [
			'type'        => 'boolean',
			'description' => 'Whether the comments are copied.',
		],
	];

	/**
	 * The other choices that the task describes in these tests.
	 *
	 * @var array<string, array<string, string|array<string, string>>>
	 */
	private const OTHER_CHOICES = [
		'title_prefix'           => [
			'type'        => 'string',
			'description' => 'A text before the title.',
		],
		'increase_menu_order_by' => [
			'type'        => 'integer',
			'description' => 'A number to add to the menu order.',
		],
		'meta_excludelist'       => [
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
	 * @var Clone_Ability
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
		$this->instance         = new Clone_Ability( $this->clone_task, $this->plugin_upgrade, $this->copy_permissions );

		$this->clone_task->allows( 'get_choices' )->andReturn( \array_merge( self::YES_OR_NO_CHOICES, self::OTHER_CHOICES ) );
	}

	/**
	 * Tests the name of the ability.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Abilities\User_Interface\Clone_Ability::__construct
	 * @covers \Yoast\WP\Duplicate_Post\Abilities\User_Interface\Clone_Ability::get_name
	 *
	 * @return void
	 */
	public function test_get_name() {
		$this->assertSame( 'duplicate-post/clone', $this->instance->get_name() );
	}

	/**
	 * Tests that the ability is described as one that adds something each time it runs, that takes the ID of a post,
	 * the wish for a draft and only the yes or no choices of the task, that answers with the four fields of the task,
	 * and that other software can see.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Abilities\User_Interface\Clone_Ability::get_args
	 * @covers \Yoast\WP\Duplicate_Post\Abilities\User_Interface\Clone_Ability::get_yes_or_no_choices
	 *
	 * @return void
	 */
	public function test_get_args() {
		$this->stub_translations_of_the_plugin();

		$this->assertSame(
			[
				'label'               => 'translated: Clone a post',
				'description'         => 'translated: Makes a copy of a post. The copy follows the settings of the site, so it can be published right away: set "draft" to true to always get a draft. Each call makes another copy. A copy of a post with many files or child pages can take long: the WP-CLI command "wp duplicate-post clone" is the better way for such a post.',
				'category'            => 'duplicate-post',
				'input_schema'        => [
					'type'                 => 'object',
					'properties'           => \array_merge(
						[
							'post_id' => [
								'type'        => 'integer',
								'minimum'     => 1,
								'description' => 'translated: The ID of the post to copy.',
							],
							'draft'   => [
								'type'        => 'boolean',
								'description' => 'translated: Whether the copy is a draft, whatever the settings of the site say about the status.',
							],
						],
						self::YES_OR_NO_CHOICES,
					),
					'required'             => [ 'post_id' ],
					'additionalProperties' => false,
				],
				'output_schema'       => [
					'type'                 => 'object',
					'properties'           => [
						'id'          => [
							'type'        => 'integer',
							'description' => 'translated: The ID of the copy.',
						],
						'original_id' => [
							'type'        => 'integer',
							'description' => 'translated: The ID of the post that was copied.',
						],
						'status'      => [
							'type'        => 'string',
							'description' => 'translated: The status of the copy.',
						],
						'edit_link'   => [
							'type'        => [ 'string', 'null' ],
							'description' => 'translated: The link to edit the copy. Null when WordPress has no edit link for the user.',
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
	 * @covers \Yoast\WP\Duplicate_Post\Abilities\User_Interface\Clone_Ability::can_run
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
	 * @covers \Yoast\WP\Duplicate_Post\Abilities\User_Interface\Clone_Ability::can_run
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
	 * Tests that the ability hands the post, the wish for a draft and only the choices of the input to the task,
	 * each yes or no as a real true or false, and answers with what the task returns.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Abilities\User_Interface\Clone_Ability::run
	 * @covers \Yoast\WP\Duplicate_Post\Abilities\User_Interface\Clone_Ability::get_yes_or_no_choices
	 *
	 * @dataProvider provide_inputs
	 *
	 * @param array<string, bool|int|string>|object $input            The input of the ability.
	 * @param bool                                  $expected_draft   Whether the task is asked for a draft.
	 * @param array<string, bool>                   $expected_choices The choices that the task receives.
	 *
	 * @return void
	 */
	public function test_run( $input, $expected_draft, array $expected_choices ) {
		$copy = [
			'id'          => 456,
			'original_id' => 123,
			'status'      => 'draft',
			'edit_link'   => null,
		];

		$this->stub_sanitization( $input );

		$this->clone_task->expects( 'run' )
			->once()
			->withArgs(
				static function ( $post_id, $draft, $choices ) use ( $expected_draft, $expected_choices ) {
					return ( $post_id === 123 && $draft === $expected_draft && $choices === $expected_choices );
				},
			)
			->andReturn( $copy );

		$this->assertSame( $copy, $this->instance->run( $input ) );
	}

	/**
	 * Provides inputs of the ability, with what the task receives for each.
	 *
	 * @return array<string, array{0: array<string, bool|int|string>|object, 1: bool, 2: array<string, bool>}>
	 */
	public static function provide_inputs() {
		$both_switched_off = [
			'copy_title'    => false,
			'copy_comments' => false,
		];

		return [
			'nothing more than the post'            => [ [ 'post_id' => 123 ], false, [] ],
			'the ID as a text'                      => [ [ 'post_id' => '123' ], false, [] ],
			'a draft'                               => [ self::get_input( [ 'draft' => true ] ), true, [] ],
			'no draft'                              => [ self::get_input( [ 'draft' => false ] ), false, [] ],
			'the text "true" for a draft'           => [ self::get_input( [ 'draft' => 'true' ] ), true, [] ],
			'the text "false" for a draft'          => [ self::get_input( [ 'draft' => 'false' ] ), false, [] ],
			'the text "0" for a draft'              => [ self::get_input( [ 'draft' => '0' ] ), false, [] ],
			'a choice that is switched on'          => [ self::get_input( [ 'copy_comments' => true ] ), false, [ 'copy_comments' => true ] ],
			'the text "1" for a choice'             => [ self::get_input( [ 'copy_comments' => '1' ] ), false, [ 'copy_comments' => true ] ],
			'choices that are switched off'         => [ self::get_input( $both_switched_off ), false, $both_switched_off ],
			'the texts "false" and "0" for choices' => [
				self::get_input(
					[
						'copy_title'    => 'false',
						'copy_comments' => '0',
					],
				),
				false,
				$both_switched_off,
			],
			'an object with a draft and a choice'   => [
				(object) self::get_input(
					[
						'draft'         => true,
						'copy_comments' => false,
					],
				),
				true,
				[ 'copy_comments' => false ],
			],
		];
	}

	/**
	 * Tests that the ability answers with the refusal of the task as it is.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Abilities\User_Interface\Clone_Ability::run
	 *
	 * @return void
	 */
	public function test_run_that_is_refused() {
		$input   = [ 'post_id' => 123 ];
		$refusal = new WP_Error( 'duplicate_post_cannot_edit', 'A message.', [ 'status' => 403 ] );

		$this->stub_sanitization( $input );

		$this->clone_task->expects( 'run' )
			->once()
			->withArgs(
				static function ( $post_id, $draft, $choices ) {
					return ( $post_id === 123 && $draft === false && $choices === [] );
				},
			)
			->andReturn( $refusal );

		$this->assertSame( $refusal, $this->instance->run( $input ) );
	}

	/**
	 * Creates an input for the post 123.
	 *
	 * @param array<string, bool|string> $values What the input gives besides the post.
	 *
	 * @return array<string, bool|int|string> The input.
	 */
	private static function get_input( array $values ) {
		return \array_merge( [ 'post_id' => 123 ], $values );
	}

	/**
	 * Stubs the functions of WordPress that turn the input into an array, and a text into true or false.
	 *
	 * @param array<string, bool|int|string>|object $input The input that the ability has to turn into an array.
	 *
	 * @return void
	 */
	private function stub_sanitization( $input ) {
		Functions\expect( 'rest_sanitize_object' )
			->once()
			->with( $input )
			->andReturnUsing(
				static function ( $value ) {
					return ( \is_object( $value ) ) ? \get_object_vars( $value ) : $value;
				},
			);

		Functions\when( 'rest_sanitize_boolean' )->alias(
			static function ( $value ) {
				return ( $value !== 'false' && (bool) $value );
			},
		);
	}
}
