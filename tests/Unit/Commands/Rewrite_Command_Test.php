<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit\Commands;

use Brain\Monkey\Functions;
use Mockery;
use ReflectionMethod;
use RuntimeException;
use WP_Error;
use Yoast\WP\Duplicate_Post\Admin\Plugin_Upgrade;
use Yoast\WP\Duplicate_Post\Commands\Rewrite_Command;
use Yoast\WP\Duplicate_Post\Tasks\Rewrite_Task;
use Yoast\WP\Duplicate_Post\Tests\Unit\Doubles\WP_CLI_Double;
use Yoast\WP\Duplicate_Post\Tests\Unit\TestCase;

/**
 * Test the Rewrite_Command class.
 */
final class Rewrite_Command_Test extends TestCase {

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
	 * The instance.
	 *
	 * @var Rewrite_Command
	 */
	private $instance;

	/**
	 * Sets the instance.
	 *
	 * @return void
	 */
	protected function set_up() {
		parent::set_up();

		$this->rewrite_task   = Mockery::mock( Rewrite_Task::class );
		$this->plugin_upgrade = Mockery::mock( Plugin_Upgrade::class );
		$this->instance       = new Rewrite_Command( $this->rewrite_task, $this->plugin_upgrade );

		WP_CLI_Double::$errors  = [];
		WP_CLI_Double::$printed = [];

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
	 * @covers \Yoast\WP\Duplicate_Post\Commands\Rewrite_Command::__construct
	 * @covers \Yoast\WP\Duplicate_Post\Commands\Rewrite_Command::__invoke
	 *
	 * @return void
	 */
	public function test_invoke_without_a_user() {
		$this->expect_a_logged_in_user( false );

		$this->plugin_upgrade->expects( 'upgrade' )->never();
		$this->rewrite_task->expects( 'run' )->never();

		$this->assertSame(
			[ 'translated: Pass the user to act as with --user=<login>.' ],
			$this->get_errors_of_the_command( [ '123' ], [] ),
		);
	}

	/**
	 * Tests that the command stops for an ID that is not a whole number above 0, before the install step and the task.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Commands\Rewrite_Command::__invoke
	 *
	 * @dataProvider provide_wrong_ids
	 *
	 * @param string $post_id What was typed as the ID of the post.
	 *
	 * @return void
	 */
	public function test_invoke_with_a_wrong_id( $post_id ) {
		$this->expect_a_logged_in_user( true );

		$this->plugin_upgrade->expects( 'upgrade' )->never();
		$this->rewrite_task->expects( 'run' )->never();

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
	 * Tests that the command runs the install step, hands the post to the task, and prints one line about the rewrite,
	 * or only the ID of the rewrite copy with --porcelain.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Commands\Rewrite_Command::__invoke
	 * @covers \Yoast\WP\Duplicate_Post\Commands\Rewrite_Command::get_yes_or_no
	 *
	 * @dataProvider provide_options
	 *
	 * @param array<string, bool|string> $assoc_args       The named arguments, as WP-CLI hands them on.
	 * @param array<int, string>         $expected_printed What the command is expected to print.
	 *
	 * @return void
	 */
	public function test_invoke_starts_a_rewrite( array $assoc_args, array $expected_printed ) {
		$this->expect_a_logged_in_user( true );

		$this->plugin_upgrade->expects( 'upgrade' )
			->once()
			->globally()
			->ordered();
		$this->rewrite_task->expects( 'run' )
			->once()
			->globally()
			->ordered()
			->withArgs(
				static function ( $post_id ) {
					return $post_id === 123;
				},
			)
			->andReturn(
				[
					'id'          => 456,
					'original_id' => 123,
					'status'      => 'draft',
					'edit_link'   => null,
				],
			);

		$this->assertSame( [], $this->get_errors_of_the_command( [ '123' ], $assoc_args ) );
		$this->assertSame( [ $expected_printed ], WP_CLI_Double::$printed );
	}

	/**
	 * Provides named arguments, with what the command prints for each.
	 *
	 * @return array<string, array{0: array<string, bool|string>, 1: array<int, string>}>
	 */
	public static function provide_options() {
		$sentence    = [ 'success', 'translated: Started the rewrite 456 of the post 123.' ];
		$only_the_id = [ 'line', '456' ];

		$options = [
			'nothing more than the post' => [ [], $sentence ],
			'--porcelain'                => [ [ 'porcelain' => true ], $only_the_id ],
			'--no-porcelain'             => [ [ 'porcelain' => false ], $sentence ],
		];
		foreach ( [ 'true', '1', 'yes' ] as $yes ) {
			$options[ '--porcelain=' . $yes ] = [ [ 'porcelain' => $yes ], $only_the_id ];
		}
		foreach ( [ 'false', '0', 'no' ] as $no ) {
			$options[ '--porcelain=' . $no ] = [ [ 'porcelain' => $no ], $sentence ];
		}

		return $options;
	}

	/**
	 * Tests that the command stops for a value that --porcelain does not take, and starts no rewrite.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Commands\Rewrite_Command::__invoke
	 * @covers \Yoast\WP\Duplicate_Post\Commands\Rewrite_Command::get_yes_or_no
	 *
	 * @dataProvider provide_wrong_values
	 *
	 * @param string $value The value of the option.
	 *
	 * @return void
	 */
	public function test_invoke_with_a_wrong_value( $value ) {
		$this->expect_a_logged_in_user( true );

		$this->plugin_upgrade->expects( 'upgrade' )->once();
		$this->rewrite_task->expects( 'run' )->never();

		$this->assertSame(
			[ 'translated: The value of --porcelain must be true, false, 1, 0, yes or no.' ],
			$this->get_errors_of_the_command( [ '123' ], [ 'porcelain' => $value ] ),
		);
		$this->assertSame( [], WP_CLI_Double::$printed );
	}

	/**
	 * Provides values that --porcelain does not take.
	 *
	 * @return array<string, array<string>>
	 */
	public static function provide_wrong_values() {
		return [
			'another word'   => [ 'maybe' ],
			'another number' => [ '2' ],
			'an empty value' => [ '' ],
		];
	}

	/**
	 * Tests that the command stops with the message of the task when the task refuses, and prints nothing else.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Commands\Rewrite_Command::__invoke
	 *
	 * @return void
	 */
	public function test_invoke_with_a_refusal() {
		$this->expect_a_logged_in_user( true );

		$this->plugin_upgrade->expects( 'upgrade' )->once();
		$this->rewrite_task->expects( 'run' )
			->once()
			->with( 456 )
			->andReturn( new WP_Error( 'duplicate_post_cannot_edit', 'The message of the task.', [ 'status' => 403 ] ) );

		$this->assertSame( [ 'The message of the task.' ], $this->get_errors_of_the_command( [ '456' ], [ 'porcelain' => true ] ) );
		$this->assertSame( [], WP_CLI_Double::$printed );
	}

	/**
	 * Tests that the help text of the command lists the ID and the option --porcelain.
	 *
	 * WP-CLI reads the options of the command from this text and refuses an option that is not in it.
	 *
	 * @coversNothing
	 *
	 * @return void
	 */
	public function test_help_text_lists_every_option() {
		$help_text = ( new ReflectionMethod( Rewrite_Command::class, '__invoke' ) )->getDocComment();
		\preg_match_all( '/^\s*\* (\S+)\R\s*\* : \S/m', $help_text, $matches );

		$this->assertSame( [ '<id>', '[--porcelain]' ], $matches[1] );
	}

	/**
	 * Expects that the command asks once whether a user is logged in.
	 *
	 * @param bool $is_logged_in Whether a user is logged in.
	 *
	 * @return void
	 */
	private function expect_a_logged_in_user( $is_logged_in ) {
		Functions\expect( 'is_user_logged_in' )
			->once()
			->andReturn( $is_logged_in );
	}

	/**
	 * Runs the command and returns the errors that it stopped with.
	 *
	 * @param array<int, string>         $args       The positional arguments.
	 * @param array<string, bool|string> $assoc_args The named arguments.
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
