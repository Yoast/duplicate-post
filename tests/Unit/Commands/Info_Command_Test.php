<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit\Commands;

use Brain\Monkey\Functions;
use Mockery;
use RuntimeException;
use WP_Error;
use Yoast\WP\Duplicate_Post\Admin\Plugin_Upgrade;
use Yoast\WP\Duplicate_Post\Commands\Info_Command;
use Yoast\WP\Duplicate_Post\Tasks\Info_Task;
use Yoast\WP\Duplicate_Post\Tests\Unit\Doubles\Formatter_Double;
use Yoast\WP\Duplicate_Post\Tests\Unit\Doubles\WP_CLI_Double;
use Yoast\WP\Duplicate_Post\Tests\Unit\TestCase;

/**
 * Test the Info_Command class.
 */
final class Info_Command_Test extends TestCase {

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
	 * @var Info_Command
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
		$this->instance       = new Info_Command( $this->info_task, $this->plugin_upgrade );

		Formatter_Double::$printed = [];
		WP_CLI_Double::$errors     = [];

		$this->stub_translations_of_the_plugin();
		Functions\when( 'is_wp_error' )->alias(
			static function ( $thing ) {
				return ( $thing instanceof WP_Error );
			},
		);
	}

	/**
	 * Tests that the command stops without a user, before anything else happens.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Commands\Info_Command::__construct
	 * @covers \Yoast\WP\Duplicate_Post\Commands\Info_Command::__invoke
	 *
	 * @return void
	 */
	public function test_invoke_without_a_user() {
		Functions\expect( 'is_user_logged_in' )
			->once()
			->andReturn( false );

		$this->plugin_upgrade->expects( 'upgrade' )->never();
		$this->info_task->expects( 'run' )->never();

		$this->assertSame(
			[ 'translated: Pass the user to act as with --user=<login>.' ],
			$this->get_errors_of_the_command( [ '123' ], [] ),
		);
	}

	/**
	 * Tests that the command stops for an ID that is not a whole number above 0, before the install step and the task.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Commands\Info_Command::__invoke
	 *
	 * @dataProvider provide_wrong_ids
	 *
	 * @param string $post_id What was typed as the ID of the post.
	 *
	 * @return void
	 */
	public function test_invoke_with_a_wrong_id( $post_id ) {
		Functions\expect( 'is_user_logged_in' )
			->once()
			->andReturn( true );

		$this->plugin_upgrade->expects( 'upgrade' )->never();
		$this->info_task->expects( 'run' )->never();

		$this->assertSame(
			[ 'translated: The post ID must be a whole number above 0.' ],
			$this->get_errors_of_the_command( [ $post_id ], [] ),
		);
	}

	/**
	 * Provides texts that are not a whole number above 0.
	 *
	 * @return array<string, array<string>>
	 */
	public static function provide_wrong_ids() {
		return [
			'a number followed by letters' => [ '123abc' ],
			'zero'                         => [ '0' ],
			'a negative number'            => [ '-5' ],
			'a number with a fraction'     => [ '12.5' ],
			'no number'                    => [ 'abc' ],
			'an empty text'                => [ '' ],
		];
	}

	/**
	 * Tests that the command runs the install step, and hands the answer of the task and the named arguments
	 * to the class of WP-CLI that prints an item.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Commands\Info_Command::__invoke
	 *
	 * @return void
	 */
	public function test_invoke_prints_the_information() {
		$information = [
			'post_id'  => 123,
			'is_copy'  => true,
			'original' => [
				'id'    => 50,
				'title' => 'Price list',
			],
		];

		Functions\expect( 'is_user_logged_in' )
			->once()
			->andReturn( true );

		$this->plugin_upgrade->expects( 'upgrade' )->once();
		$this->info_task->expects( 'run' )
			->once()
			->withArgs(
				static function ( $post_id ) {
					return $post_id === 123;
				},
			)
			->andReturn( $information );

		$this->assertSame( [], $this->get_errors_of_the_command( [ '123' ], [ 'format' => 'json' ] ) );
		$this->assertSame(
			[
				[
					'arguments' => [ 'format' => 'json' ],
					'fields'    => [ 'post_id', 'is_copy', 'original' ],
					'item'      => $information,
				],
			],
			Formatter_Double::$printed,
		);
	}

	/**
	 * Tests that the command stops with the message of the task when the task refuses, and prints nothing.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Commands\Info_Command::__invoke
	 *
	 * @return void
	 */
	public function test_invoke_with_a_refusal() {
		Functions\expect( 'is_user_logged_in' )
			->once()
			->andReturn( true );

		$this->plugin_upgrade->expects( 'upgrade' )->once();
		$this->info_task->expects( 'run' )
			->once()
			->withArgs(
				static function ( $post_id ) {
					return $post_id === 456;
				},
			)
			->andReturn( new WP_Error( 'duplicate_post_cannot_edit', 'The message of the task.', [ 'status' => 403 ] ) );

		$this->assertSame( [ 'The message of the task.' ], $this->get_errors_of_the_command( [ '456' ], [] ) );
		$this->assertSame( [], Formatter_Double::$printed );
	}

	/**
	 * Runs the command and returns the errors that it stopped with.
	 *
	 * @param array<int, string>    $args       The positional arguments.
	 * @param array<string, string> $assoc_args The named arguments.
	 *
	 * @return array<int, string> The messages of the errors. Empty when the command did not stop.
	 */
	private function get_errors_of_the_command( array $args, array $assoc_args ) {
		try {
			$this->instance->__invoke( $args, $assoc_args );
		} catch ( RuntimeException $stop ) {
			return WP_CLI_Double::$errors;
		}

		return [];
	}
}
