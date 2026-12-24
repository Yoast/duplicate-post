<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit\Compat;

use Mockery;
use Yoast\WP\Duplicate_Post\Compat\Jetpack;
use Yoast\WP\Duplicate_Post\Tests\Unit\TestCase;

/**
 * Test the Jetpack class.
 */
final class Jetpack_Test extends TestCase {

	/**
	 * The instance.
	 *
	 * @var Jetpack
	 */
	protected $instance;

	/**
	 * Sets the instance.
	 *
	 * @return void
	 */
	protected function set_up() {
		parent::set_up();

		$this->instance = new Jetpack();
	}

	/**
	 * Tests that the Jetpack custom fields are added to the end of the excludelist.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Compat\Jetpack::add_to_excludelist
	 *
	 * @return void
	 */
	public function test_add_to_excludelist() {
		$this->assertSame(
			[ 'a_custom_field', '_wpas*', '_publicize*', '_jetpack*' ],
			$this->instance->add_to_excludelist( [ 'a_custom_field' ] ),
		);
	}

	/**
	 * Tests that Markdown is switched off for posts.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Compat\Jetpack::disable_markdown
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	public function test_disable_markdown() {
		$markdown = Mockery::mock( 'alias:WPCom_Markdown' );
		$markdown
			->expects( 'get_instance' )
			->andReturnSelf();
		$markdown
			->expects( 'unload_markdown_for_posts' );
		$markdown
			->expects( 'load_markdown_for_posts' )
			->never();

		$this->instance->disable_markdown();
	}

	/**
	 * Tests that Markdown is switched on for posts.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Compat\Jetpack::enable_markdown
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	public function test_enable_markdown() {
		$markdown = Mockery::mock( 'alias:WPCom_Markdown' );
		$markdown
			->expects( 'get_instance' )
			->andReturnSelf();
		$markdown
			->expects( 'load_markdown_for_posts' );
		$markdown
			->expects( 'unload_markdown_for_posts' )
			->never();

		$this->instance->enable_markdown();
	}
}
