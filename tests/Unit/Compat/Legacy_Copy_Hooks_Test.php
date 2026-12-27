<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit\Compat;

use Brain\Monkey;
use Mockery;
use Yoast\WP\Duplicate_Post\Compat\Legacy_Copy_Hooks;
use Yoast\WP\Duplicate_Post\Plugin_Options;
use Yoast\WP\Duplicate_Post\Tests\Unit\TestCase;

/**
 * Test the Legacy_Copy_Hooks class.
 */
final class Legacy_Copy_Hooks_Test extends TestCase {

	/**
	 * The options of a copy, with every part on.
	 *
	 * @var array<string, bool>
	 */
	private const OPTIONS = [
		'copy_title'       => false,
		'copy_meta'        => true,
		'copy_children'    => true,
		'copy_attachments' => true,
		'copy_comments'    => true,
		'copy_taxonomies'  => true,
	];

	/**
	 * The priority and the number of arguments of each function that the class attaches on the site of these tests.
	 *
	 * @var array<string, array{0: int, 1: int}>
	 */
	private const ATTACHED_BY_THE_CLASS = [
		'duplicate_post_copy_post_meta_info'  => [ 10, 0 ],
		'duplicate_post_copy_children'        => [ 20, 0 ],
		'duplicate_post_copy_comments'        => [ 40, 0 ],
		'duplicate_post_copy_post_taxonomies' => [ 50, 0 ],
	];

	/**
	 * The options of the plugin.
	 *
	 * @var Plugin_Options|Mockery\MockInterface
	 */
	protected $plugin_options;

	/**
	 * The instance.
	 *
	 * @var Legacy_Copy_Hooks
	 */
	protected $instance;

	/**
	 * Sets the instance, on a site that copies child posts and comments, but no attachments.
	 *
	 * @return void
	 */
	protected function set_up() {
		parent::set_up();

		$this->stubEscapeFunctions();

		$this->plugin_options = Mockery::mock( Plugin_Options::class );
		$this->plugin_options->allows( 'get' )->with( 'duplicate_post_copychildren' )->andReturn( '1' );
		$this->plugin_options->allows( 'get' )->with( 'duplicate_post_copyattachments' )->andReturn( '0' );
		$this->plugin_options->allows( 'get' )->with( 'duplicate_post_copycomments' )->andReturn( 1 );

		$this->instance = new Legacy_Copy_Hooks( $this->plugin_options );
	}

	/**
	 * Removes the list of attached functions.
	 *
	 * @return void
	 */
	protected function tear_down() {
		unset( $GLOBALS['wp_filter'] );

		parent::tear_down();
	}

	/**
	 * Tests that each function is attached without arguments at its priority, only when its setting is on,
	 * and that the check is attached to the filter.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Compat\Legacy_Copy_Hooks::register_hooks
	 *
	 * @return void
	 */
	public function test_register_hooks() {
		$this->instance->register_hooks();

		$attached = [];
		foreach ( [ 'post_meta_info', 'children', 'attachments', 'comments', 'post_taxonomies' ] as $part ) {
			$attached[ $part ] = \has_action( 'duplicate_post_after_duplicated', 'duplicate_post_copy_' . $part );
		}

		$this->assertSame(
			[
				'post_meta_info'  => 10,
				'children'        => 20,
				'attachments'     => false,
				'comments'        => 40,
				'post_taxonomies' => 50,
			],
			$attached,
		);
		$this->assertSame( 1, \has_filter( 'duplicate_post_copy_options', [ $this->instance, 'apply_removed_functions' ] ) );
	}

	/**
	 * Tests that the functions are attached without arguments.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Compat\Legacy_Copy_Hooks::register_hooks
	 *
	 * @return void
	 */
	public function test_register_hooks_attaches_the_functions_without_arguments() {
		Monkey\Actions\expectAdded( 'duplicate_post_after_duplicated' )
			->once()
			->with( 'duplicate_post_copy_post_meta_info', 10, 0 );

		Monkey\Actions\expectAdded( 'duplicate_post_after_duplicated' )
			->once()
			->with( 'duplicate_post_copy_children', 20, 0 );

		Monkey\Actions\expectAdded( 'duplicate_post_after_duplicated' )
			->once()
			->with( 'duplicate_post_copy_comments', 40, 0 );

		Monkey\Actions\expectAdded( 'duplicate_post_after_duplicated' )
			->once()
			->with( 'duplicate_post_copy_post_taxonomies', 50, 0 );

		$this->instance->register_hooks();
	}

	/**
	 * Tests that the options stay as they are while every function is attached the way the class attached it.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Compat\Legacy_Copy_Hooks::apply_removed_functions
	 * @covers \Yoast\WP\Duplicate_Post\Compat\Legacy_Copy_Hooks::is_still_attached
	 *
	 * @return void
	 */
	public function test_apply_removed_functions_while_nothing_is_removed() {
		Monkey\Functions\expect( '_deprecated_function' )
			->never();

		$this->instance->register_hooks();
		$this->let_wordpress_have_attached( self::ATTACHED_BY_THE_CLASS );

		$this->assertSame( self::OPTIONS, $this->instance->apply_removed_functions( self::OPTIONS ) );
	}

	/**
	 * Tests that the part of a function is switched off for every copy when other code changed how the function is attached,
	 * and that this is reported once. The part of a function that was not attached, because its setting is off, stays as it is.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Compat\Legacy_Copy_Hooks::apply_removed_functions
	 * @covers \Yoast\WP\Duplicate_Post\Compat\Legacy_Copy_Hooks::is_still_attached
	 *
	 * @dataProvider provide_changes_by_other_code
	 *
	 * @param array{0: int, 1: int}|null $attached The priority and the number of arguments of the comments function, or null when it is removed.
	 *
	 * @return void
	 */
	public function test_apply_removed_functions( $attached ) {
		Monkey\Functions\expect( '_deprecated_function' )
			->once()
			->with(
				"remove_action( 'duplicate_post_after_duplicated', 'duplicate_post_copy_comments' )",
				'Yoast Duplicate Post 4.8',
				'the duplicate_post_copy_options filter',
			);

		$this->instance->register_hooks();

		$functions = self::ATTACHED_BY_THE_CLASS;
		unset( $functions['duplicate_post_copy_comments'] );
		if ( $attached !== null ) {
			$functions['duplicate_post_copy_comments'] = $attached;
		}
		$this->let_wordpress_have_attached( $functions );

		$expected                  = self::OPTIONS;
		$expected['copy_comments'] = false;

		$this->assertSame( $expected, $this->instance->apply_removed_functions( self::OPTIONS ) );
		$this->assertSame( $expected, $this->instance->apply_removed_functions( self::OPTIONS ) );
	}

	/**
	 * Provides what other code did to the function that copies the comments.
	 *
	 * @return array<string, array{0: array{0: int, 1: int}|null}>
	 */
	public static function provide_changes_by_other_code() {
		return [
			'removed'                   => [ null ],
			'moved to another priority' => [ [ 60, 2 ] ],
			'attached again at the same priority, with arguments' => [ [ 40, 2 ] ],
		];
	}

	/**
	 * Tests that functions that were attached during an earlier call are forgotten when the functions are attached again.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Compat\Legacy_Copy_Hooks::register_hooks
	 *
	 * @return void
	 */
	public function test_register_hooks_twice() {
		Monkey\Functions\expect( '_deprecated_function' )
			->never();

		$plugin_options = Mockery::mock( Plugin_Options::class );
		$plugin_options->allows( 'get' )->with( 'duplicate_post_copychildren' )->andReturn( '1', '0' );
		$plugin_options->allows( 'get' )->with( 'duplicate_post_copyattachments' )->andReturn( '0' );
		$plugin_options->allows( 'get' )->with( 'duplicate_post_copycomments' )->andReturn( '0' );

		$instance = new Legacy_Copy_Hooks( $plugin_options );
		$instance->register_hooks();
		$instance->register_hooks();

		$this->let_wordpress_have_attached(
			[
				'duplicate_post_copy_post_meta_info'  => [ 10, 0 ],
				'duplicate_post_copy_post_taxonomies' => [ 50, 0 ],
			],
		);

		$this->assertSame( self::OPTIONS, $instance->apply_removed_functions( self::OPTIONS ) );
	}

	/**
	 * Fills the list in which WordPress keeps the functions that are attached to the action.
	 *
	 * @param array<string, array{0: int, 1: int}> $functions The priority and the number of arguments of each function, by name.
	 *
	 * @return void
	 */
	private function let_wordpress_have_attached( array $functions ) {
		$callbacks = [];
		foreach ( $functions as $function => $details ) {
			$callbacks[ $details[0] ][ $function ] = [
				'function'      => $function,
				'accepted_args' => $details[1],
			];
		}

		$GLOBALS['wp_filter'] = [ 'duplicate_post_after_duplicated' => (object) [ 'callbacks' => $callbacks ] ];
	}
}
