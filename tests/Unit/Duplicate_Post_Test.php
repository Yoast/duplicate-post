<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit;

use Mockery;
use Yoast\WP\Duplicate_Post\Admin\Options_Page;
use Yoast\WP\Duplicate_Post\Duplicate_Post;
use Yoast\WP\Duplicate_Post\Handlers\Handler;
use Yoast\WP\Duplicate_Post\Post_Republisher;
use Yoast\WP\Duplicate_Post\Revisions_Migrator;
use Yoast\WP\Duplicate_Post\UI\User_Interface;
use Yoast\WP\Duplicate_Post\Watchers\Watchers;

/**
 * Test the Duplicate_Post class.
 */
final class Duplicate_Post_Test extends TestCase {

	/**
	 * The parts of the plugin that were started, in the order in which they were started.
	 *
	 * @var array<int, string>
	 */
	private $started = [];

	/**
	 * The instance.
	 *
	 * @var Duplicate_Post
	 */
	protected $instance;

	/**
	 * Sets the instance.
	 *
	 * @return void
	 */
	protected function set_up() {
		parent::set_up();

		$this->instance = new Duplicate_Post(
			$this->mock_part( User_Interface::class, 'the user interface' ),
			$this->mock_part( Handler::class, 'the handlers' ),
			$this->mock_part( Watchers::class, 'the watchers' ),
			$this->mock_part( Post_Republisher::class, 'the republisher' ),
			$this->mock_part( Revisions_Migrator::class, 'the revisions migrator' ),
			$this->mock_part( Options_Page::class, 'the settings page' ),
		);
	}

	/**
	 * Tests that the settings page is started before the other parts of the plugin.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Duplicate_Post::__construct
	 * @covers \Yoast\WP\Duplicate_Post\Duplicate_Post::register_hooks
	 *
	 * @return void
	 */
	public function test_register_hooks() {
		$this->instance->register_hooks();

		$this->assertSame(
			[
				'the settings page',
				'the user interface',
				'the handlers',
				'the watchers',
				'the republisher',
				'the revisions migrator',
			],
			$this->started,
		);
	}

	/**
	 * Creates a stand-in for a part of the plugin that remembers when it is started.
	 *
	 * @param class-string $class_name The class of the part.
	 * @param string       $part       What the part is called in the list of started parts.
	 *
	 * @return Mockery\MockInterface The stand-in.
	 */
	private function mock_part( $class_name, $part ) {
		$mock = Mockery::mock( $class_name );
		$mock->allows( 'register_hooks' )->andReturnUsing(
			function () use ( $part ) {
				$this->started[] = $part;
			},
		);

		return $mock;
	}
}
