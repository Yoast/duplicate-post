<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit\Abilities\User_Interface;

use Brain\Monkey\Functions;
use Mockery;
use WP_Error;
use Yoast\WP\Duplicate_Post\Abilities\User_Interface\Get_Info_Ability;
use Yoast\WP\Duplicate_Post\Admin\Plugin_Upgrade;
use Yoast\WP\Duplicate_Post\Tasks\Info_Task;
use Yoast\WP\Duplicate_Post\Tests\Unit\TestCase;

/**
 * Test the Get_Info_Ability class.
 */
final class Get_Info_Ability_Test extends TestCase {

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
	 * @var Get_Info_Ability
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
		$this->instance       = new Get_Info_Ability( $this->info_task, $this->plugin_upgrade );
	}

	/**
	 * Tests the name of the ability.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Abilities\User_Interface\Get_Info_Ability::__construct
	 * @covers \Yoast\WP\Duplicate_Post\Abilities\User_Interface\Get_Info_Ability::get_name
	 *
	 * @return void
	 */
	public function test_get_name() {
		$this->assertSame( 'duplicate-post/get-info', $this->instance->get_name() );
	}

	/**
	 * Tests that the ability is described as one that only reads, that takes the ID of a post,
	 * and that other software can see.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Abilities\User_Interface\Get_Info_Ability::get_args
	 * @covers \Yoast\WP\Duplicate_Post\Abilities\User_Interface\Get_Info_Ability::get_output_schema
	 *
	 * @return void
	 */
	public function test_get_args() {
		$this->stub_translations_of_the_plugin();

		$arguments     = $this->instance->get_args();
		$output_schema = $arguments['output_schema'];
		unset( $arguments['output_schema'] );

		$this->assertSame(
			[
				'label'               => 'translated: Get copy information',
				'description'         => 'translated: Tells whether a post is a copy, of which post, and whether it has a Rewrite & Republish copy.',
				'category'            => 'duplicate-post',
				'input_schema'        => [
					'type'                 => 'object',
					'properties'           => [
						'post_id' => [
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'translated: The ID of the post.',
						],
					],
					'required'             => [ 'post_id' ],
					'additionalProperties' => false,
				],
				'execute_callback'    => [ $this->instance, 'run' ],
				'permission_callback' => [ $this->instance, 'can_run' ],
				'meta'                => [
					'annotations'  => [
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					],
					'public'       => true,
					'show_in_rest' => true,
					'mcp'          => [ 'public' => true ],
				],
			],
			$arguments,
		);

		$this->assertSame(
			[
				'id'               => 'integer',
				'type'             => 'string',
				'status'           => 'string',
				'is_copy'          => 'boolean',
				'is_rewrite_copy'  => 'boolean',
				'original'         => [
					'id'       => [ 'integer', 'null' ],
					'title'    => 'string',
					'can_edit' => 'boolean',
				],
				'has_rewrite_copy' => 'boolean',
				'rewrite_copy'     => [
					'id'                 => [ 'integer', 'null' ],
					'title'              => [ 'string', 'null' ],
					'status'             => 'string',
					'scheduled_date'     => [ 'string', 'null' ],
					'scheduled_date_gmt' => [ 'string', 'null' ],
					'can_edit'           => 'boolean',
				],
				'can_be_rewritten' => 'boolean',
			],
			$this->get_types( $output_schema ),
		);
		$this->assert_describes_a_closed_list_of_fields( $output_schema );
		$this->assertSame( [ 'object', 'null' ], $output_schema['properties']['original']['type'] );
		$this->assert_describes_a_closed_list_of_fields( $output_schema['properties']['original'] );
		$this->assertSame( [ 'object', 'null' ], $output_schema['properties']['rewrite_copy']['type'] );
		$this->assert_describes_a_closed_list_of_fields( $output_schema['properties']['rewrite_copy'] );
		$this->assertSame( 'date-time', $output_schema['properties']['rewrite_copy']['properties']['scheduled_date']['format'] );
		$this->assertSame( 'date-time', $output_schema['properties']['rewrite_copy']['properties']['scheduled_date_gmt']['format'] );
	}

	/**
	 * Tests that the ability does not run without a logged-in user, and that it does not run the install step then.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Abilities\User_Interface\Get_Info_Ability::can_run
	 *
	 * @return void
	 */
	public function test_can_run_without_a_user() {
		Functions\expect( 'is_user_logged_in' )
			->once()
			->andReturn( false );

		$this->plugin_upgrade->expects( 'upgrade' )->never();

		$this->assertFalse( $this->instance->can_run() );
	}

	/**
	 * Tests that the ability runs for a logged-in user, after the install step.
	 *
	 * WordPress passes the input to the function that gives the permission.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Abilities\User_Interface\Get_Info_Ability::can_run
	 *
	 * @return void
	 */
	public function test_can_run_with_a_user() {
		Functions\expect( 'is_user_logged_in' )
			->once()
			->andReturn( true );

		$this->plugin_upgrade->expects( 'upgrade' )->once();

		$this->assertTrue( $this->instance->can_run( [ 'post_id' => 123 ] ) );
	}

	/**
	 * Tests that the ability answers with what the task returns for the post of the input,
	 * whether the input is an array or an object, and whether the ID is a number or a text.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Abilities\User_Interface\Get_Info_Ability::run
	 *
	 * @dataProvider provide_inputs
	 *
	 * @param array<string, int|string>|object $input  The input of the ability.
	 * @param array<string, int>|WP_Error      $answer What the task returns.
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

		$this->info_task->expects( 'run' )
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
	 * @return array<string, array{0: array<string, int|string>|object, 1: array<string, int>|WP_Error}>
	 */
	public static function provide_inputs() {
		$information = [ 'id' => 123 ];

		return [
			'an array with a number'                 => [ [ 'post_id' => 123 ], $information ],
			'an array with a text, as a GET request sends it' => [ [ 'post_id' => '123' ], $information ],
			'an object'                              => [ (object) [ 'post_id' => 123 ], $information ],
			'a refusal of the task'                  => [
				[ 'post_id' => 123 ],
				new WP_Error( 'duplicate_post_cannot_edit', 'A message.', [ 'status' => 403 ] ),
			],
		];
	}

	/**
	 * Reduces the description of an object to the types of its fields.
	 *
	 * @param array<string, mixed> $schema The description of an object.
	 *
	 * @return array<string, mixed> The type of each field. For a field that is an object: the types of its fields.
	 */
	private function get_types( array $schema ) {
		$types = [];
		foreach ( $schema['properties'] as $name => $field ) {
			$types[ $name ] = ( isset( $field['properties'] ) ) ? $this->get_types( $field ) : $field['type'];
		}

		return $types;
	}

	/**
	 * Checks that the description of an object asks for every field it lists, describes each one, and allows no other field.
	 *
	 * @param array<string, mixed> $schema The description of an object.
	 *
	 * @return void
	 */
	private function assert_describes_a_closed_list_of_fields( array $schema ) {
		$this->assertSame( \array_keys( $schema['properties'] ), $schema['required'] );
		$this->assertFalse( $schema['additionalProperties'] );

		foreach ( $schema['properties'] as $name => $field ) {
			$this->assertStringStartsWith( 'translated: ', $field['description'], 'The field ' . $name . ' has no description.' );
		}
	}
}
