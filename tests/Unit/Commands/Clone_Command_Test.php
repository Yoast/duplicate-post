<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit\Commands;

use Brain\Monkey\Functions;
use Mockery;
use ReflectionMethod;
use RuntimeException;
use WP_Error;
use Yoast\WP\Duplicate_Post\Admin\Plugin_Upgrade;
use Yoast\WP\Duplicate_Post\Commands\Clone_Command;
use Yoast\WP\Duplicate_Post\Copy_Permissions;
use Yoast\WP\Duplicate_Post\Post_Duplicator;
use Yoast\WP\Duplicate_Post\Tasks\Clone_Task;
use Yoast\WP\Duplicate_Post\Tests\Unit\Doubles\WP_CLI_Double;
use Yoast\WP\Duplicate_Post\Tests\Unit\TestCase;

/**
 * Test the Clone_Command class.
 */
final class Clone_Command_Test extends TestCase {

	/**
	 * The choices that the task describes in these tests.
	 *
	 * @var array<string, array<string, string|array<string, string>>>
	 */
	private const CHOICES = [
		'copy_title'             => [ 'type' => 'boolean' ],
		'copy_comments'          => [ 'type' => 'boolean' ],
		'title_prefix'           => [ 'type' => 'string' ],
		'title_suffix'           => [ 'type' => 'string' ],
		'increase_menu_order_by' => [ 'type' => 'integer' ],
		'meta_excludelist'       => [
			'type'  => 'array',
			'items' => [ 'type' => 'string' ],
		],
		'taxonomies_excludelist' => [
			'type'  => 'array',
			'items' => [ 'type' => 'string' ],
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
	 * The instance.
	 *
	 * @var Clone_Command
	 */
	private $instance;

	/**
	 * Sets the instance.
	 *
	 * @return void
	 */
	protected function set_up() {
		parent::set_up();

		$this->clone_task     = Mockery::mock( Clone_Task::class );
		$this->plugin_upgrade = Mockery::mock( Plugin_Upgrade::class );
		$this->instance       = new Clone_Command( $this->clone_task, $this->plugin_upgrade );

		$this->clone_task->allows( 'get_choices' )->andReturn( self::CHOICES );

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
	 * @covers \Yoast\WP\Duplicate_Post\Commands\Clone_Command::__construct
	 * @covers \Yoast\WP\Duplicate_Post\Commands\Clone_Command::__invoke
	 *
	 * @return void
	 */
	public function test_invoke_without_a_user() {
		Functions\expect( 'is_user_logged_in' )
			->once()
			->andReturn( false );

		$this->plugin_upgrade->expects( 'upgrade' )->never();
		$this->clone_task->expects( 'run' )->never();

		$this->assertSame(
			[ 'translated: Pass the user to act as with --user=<login>.' ],
			$this->get_errors_of_the_command( [ '123' ], [] ),
		);
	}

	/**
	 * Tests that the command stops for an ID that is not a whole number above 0, before the install step and the task.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Commands\Clone_Command::__invoke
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
		$this->clone_task->expects( 'run' )->never();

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
	 * Tests that the command runs the install step, hands the post, the wish for a draft and only the choices
	 * that were given to the task, and prints one line about the copy.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Commands\Clone_Command::__invoke
	 * @covers \Yoast\WP\Duplicate_Post\Commands\Clone_Command::get_choices
	 * @covers \Yoast\WP\Duplicate_Post\Commands\Clone_Command::get_yes_or_no
	 * @covers \Yoast\WP\Duplicate_Post\Commands\Clone_Command::get_whole_number
	 * @covers \Yoast\WP\Duplicate_Post\Commands\Clone_Command::get_names
	 *
	 * @dataProvider provide_options
	 *
	 * @param array<string, bool|string> $assoc_args       The named arguments, as WP-CLI hands them on.
	 * @param bool                       $expected_draft   Whether the task is asked for a draft.
	 * @param array<string, mixed>       $expected_choices The choices that the task receives.
	 *
	 * @return void
	 */
	public function test_invoke_makes_a_copy( array $assoc_args, $expected_draft, array $expected_choices ) {
		$status = ( $expected_draft ) ? 'draft' : 'pending';

		$this->expect_a_copy( $expected_draft, $expected_choices, $status );

		$this->assertSame( [], $this->get_errors_of_the_command( [ '123' ], $assoc_args ) );
		$this->assertSame(
			[ [ 'success', 'translated: Created the copy 456 of the post 123, with the status "' . $status . '".' ] ],
			WP_CLI_Double::$printed,
		);
	}

	/**
	 * Provides named arguments, with what the task receives for each.
	 *
	 * @return array<string, array{0: array<string, bool|string>, 1: bool, 2: array<string, mixed>}>
	 */
	public static function provide_options() {
		$options = [
			'nothing more than the post'             => [ [], false, [] ],
			'--draft'                                => [ [ 'draft' => true ], true, [] ],
			'--no-draft'                             => [ [ 'draft' => false ], false, [] ],
			'--draft=false'                          => [ [ 'draft' => 'false' ], false, [] ],
			'--title_prefix'                         => [ [ 'title_prefix' => 'Copy of' ], false, [ 'title_prefix' => 'Copy of' ] ],
			'--title_prefix with an empty value'     => [ [ 'title_prefix' => '' ], false, [ 'title_prefix' => '' ] ],
			'--title_prefix with a number'           => [ [ 'title_prefix' => '0' ], false, [ 'title_prefix' => '0' ] ],
			'--no-title_prefix'                      => [ [ 'title_prefix' => false ], false, [ 'title_prefix' => '' ] ],
			'--title_suffix'                         => [ [ 'title_suffix' => '(2, new)' ], false, [ 'title_suffix' => '(2, new)' ] ],
			'--meta_excludelist, one name'           => [ [ 'meta_excludelist' => 'colour' ], false, [ 'meta_excludelist' => [ 'colour' ] ] ],
			'--meta_excludelist, several names with spaces' => [
				[ 'meta_excludelist' => ' colour, size* ,the weight' ],
				false,
				[ 'meta_excludelist' => [ 'colour', 'size*', 'the weight' ] ],
			],
			'--meta_excludelist, commas too many'    => [
				[ 'meta_excludelist' => ',colour,, size,' ],
				false,
				[ 'meta_excludelist' => [ 'colour', 'size' ] ],
			],
			'--meta_excludelist with an empty value' => [ [ 'meta_excludelist' => '' ], false, [ 'meta_excludelist' => [] ] ],
			'--taxonomies_excludelist'               => [
				[ 'taxonomies_excludelist' => 'category, post_tag' ],
				false,
				[ 'taxonomies_excludelist' => [ 'category', 'post_tag' ] ],
			],
			'several options, and a name that is no choice' => [
				[
					'draft'         => true,
					'title_prefix'  => 'Copy of',
					'copy_comments' => false,
					'something'     => 'else',
				],
				true,
				[
					'copy_comments' => false,
					'title_prefix'  => 'Copy of',
				],
			],
		];

		$options['--copy_title']    = [ [ 'copy_title' => true ], false, [ 'copy_title' => true ] ];
		$options['--no-copy_title'] = [ [ 'copy_title' => false ], false, [ 'copy_title' => false ] ];
		foreach ( [ 'true', '1', 'yes' ] as $yes ) {
			$options[ '--copy_title=' . $yes ] = [ [ 'copy_title' => $yes ], false, [ 'copy_title' => true ] ];
		}
		foreach ( [ 'false', '0', 'no' ] as $no ) {
			$options[ '--copy_title=' . $no ] = [ [ 'copy_title' => $no ], false, [ 'copy_title' => false ] ];
		}
		foreach ( [ '5', '0', '-1' ] as $number ) {
			$options[ '--increase_menu_order_by=' . $number ] = [
				[ 'increase_menu_order_by' => $number ],
				false,
				[ 'increase_menu_order_by' => (int) $number ],
			];
		}

		return $options;
	}

	/**
	 * Tests that the command prints only the ID of the copy with --porcelain.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Commands\Clone_Command::__invoke
	 *
	 * @return void
	 */
	public function test_invoke_prints_only_the_id() {
		$this->expect_a_copy( false, [], 'pending' );

		$this->assertSame( [], $this->get_errors_of_the_command( [ '123' ], [ 'porcelain' => true ] ) );
		$this->assertSame( [ [ 'line', '456' ] ], WP_CLI_Double::$printed );
	}

	/**
	 * Tests that the command stops for a value that an option does not take, and makes no copy.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Commands\Clone_Command::__invoke
	 * @covers \Yoast\WP\Duplicate_Post\Commands\Clone_Command::get_choices
	 * @covers \Yoast\WP\Duplicate_Post\Commands\Clone_Command::get_yes_or_no
	 * @covers \Yoast\WP\Duplicate_Post\Commands\Clone_Command::get_whole_number
	 *
	 * @dataProvider provide_wrong_values
	 *
	 * @param string      $name           The name of the option.
	 * @param bool|string $value          The value of the option.
	 * @param string      $expected_error The expected message.
	 *
	 * @return void
	 */
	public function test_invoke_with_a_wrong_value( $name, $value, $expected_error ) {
		Functions\expect( 'is_user_logged_in' )
			->once()
			->andReturn( true );

		$this->plugin_upgrade->expects( 'upgrade' )->once();
		$this->clone_task->expects( 'run' )->never();

		$this->assertSame( [ $expected_error ], $this->get_errors_of_the_command( [ '123' ], [ $name => $value ] ) );
		$this->assertSame( [], WP_CLI_Double::$printed );
	}

	/**
	 * Provides options with a value that they do not take.
	 *
	 * @return array<string, array{0: string, 1: bool|string, 2: string}>
	 */
	public static function provide_wrong_values() {
		$not_yes_or_no = 'translated: The value of --%s must be true, false, 1, 0, yes or no.';
		$not_a_number  = 'translated: The value of --increase_menu_order_by must be a whole number.';

		return [
			'another word for a choice'     => [ 'copy_comments', 'maybe', \sprintf( $not_yes_or_no, 'copy_comments' ) ],
			'another number for a choice'   => [ 'copy_comments', '2', \sprintf( $not_yes_or_no, 'copy_comments' ) ],
			'an empty value for a choice'   => [ 'copy_title', '', \sprintf( $not_yes_or_no, 'copy_title' ) ],
			'another word for a draft'      => [ 'draft', 'maybe', \sprintf( $not_yes_or_no, 'draft' ) ],
			'another word for --porcelain'  => [ 'porcelain', 'maybe', \sprintf( $not_yes_or_no, 'porcelain' ) ],
			'letters for a number'          => [ 'increase_menu_order_by', 'abc', $not_a_number ],
			'a number with a fraction'      => [ 'increase_menu_order_by', '2.5', $not_a_number ],
			'a number followed by letters'  => [ 'increase_menu_order_by', '5abc', $not_a_number ],
			'an empty value for a number'   => [ 'increase_menu_order_by', '', $not_a_number ],
			'--no-increase_menu_order_by'   => [ 'increase_menu_order_by', false, $not_a_number ],
		];
	}

	/**
	 * Tests that the command stops with the message of the task when the task refuses, and prints nothing else.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Commands\Clone_Command::__invoke
	 *
	 * @return void
	 */
	public function test_invoke_with_a_refusal() {
		Functions\expect( 'is_user_logged_in' )
			->once()
			->andReturn( true );

		$this->plugin_upgrade->expects( 'upgrade' )->once();
		$this->clone_task->expects( 'run' )
			->once()
			->withArgs(
				static function ( $post_id, $draft, $choices ) {
					return ( $post_id === 456 && $draft === false && $choices === [] );
				},
			)
			->andReturn( new WP_Error( 'duplicate_post_cannot_edit', 'The message of the task.', [ 'status' => 403 ] ) );

		$this->assertSame( [ 'The message of the task.' ], $this->get_errors_of_the_command( [ '456' ], [ 'porcelain' => true ] ) );
		$this->assertSame( [], WP_CLI_Double::$printed );
	}

	/**
	 * Tests that the help text of the command lists every choice of the task, in the form that belongs to its type.
	 *
	 * WP-CLI reads the options of the command from this text and refuses an option that is not in it.
	 *
	 * @coversNothing
	 *
	 * @return void
	 */
	public function test_help_text_lists_every_choice() {
		$task     = new Clone_Task( Mockery::mock( Post_Duplicator::class ), Mockery::mock( Copy_Permissions::class ) );
		$forms    = [
			'boolean' => '[--[no-]%s]',
			'string'  => '[--%s=<text>]',
			'integer' => '[--%s=<number>]',
			'array'   => '[--%s=<names>]',
		];
		$expected = [ '<id>', '[--draft]' ];
		foreach ( $task->get_choices() as $name => $choice ) {
			$expected[] = \sprintf( $forms[ $choice['type'] ], $name );
		}
		$expected[] = '[--porcelain]';

		$help_text = ( new ReflectionMethod( Clone_Command::class, '__invoke' ) )->getDocComment();
		\preg_match_all( '/^\s*\* (\S+)\R\s*\* : \S/m', $help_text, $matches );

		$this->assertSame( $expected, $matches[1] );
	}

	/**
	 * Expects that the install step runs, and that the task is asked once for a copy of the post 123 and makes it.
	 *
	 * @param bool                 $expected_draft   Whether the task is asked for a draft.
	 * @param array<string, mixed> $expected_choices The choices that the task receives.
	 * @param string               $status           The status of the copy that the task returns.
	 *
	 * @return void
	 */
	private function expect_a_copy( $expected_draft, array $expected_choices, $status ) {
		Functions\expect( 'is_user_logged_in' )
			->once()
			->andReturn( true );

		$this->plugin_upgrade->expects( 'upgrade' )
			->once()
			->globally()
			->ordered();
		$this->clone_task->expects( 'run' )
			->once()
			->globally()
			->ordered()
			->withArgs(
				static function ( $post_id, $draft, $choices ) use ( $expected_draft, $expected_choices ) {
					return ( $post_id === 123 && $draft === $expected_draft && $choices === $expected_choices );
				},
			)
			->andReturn(
				[
					'id'          => 456,
					'original_id' => 123,
					'status'      => $status,
					'edit_link'   => null,
				],
			);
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
