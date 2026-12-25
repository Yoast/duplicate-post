<?php

namespace Yoast\WP\Duplicate_Post\Tests\WP\Regression;

use WP_Error;
use Yoast\WP\Duplicate_Post\Tests\WP\Doubles\Jetpack_Markdown_Double;

/**
 * Describes how the plugin works together with the Markdown feature of Jetpack.
 *
 * The stand-in for Jetpack is loaded before the plugins of the site finish loading, the
 * way Jetpack itself is. It remembers whether Markdown is on.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 *
 * @coversNothing
 */
final class Jetpack_Markdown_Test extends Separate_Request_TestCase {

	/**
	 * Whether Markdown was on, each time WordPress stored or refused a post during the copy.
	 *
	 * @var array<int, bool>
	 */
	private $was_on_when_stored = [];

	/**
	 * The other plugins that are active during the request.
	 *
	 * @return array<int, string>
	 */
	protected function get_other_plugins() {
		return [ 'jetpack-markdown' ];
	}

	/**
	 * Remembers whether Markdown is on at the moment WordPress stores a post.
	 *
	 * @param array<string, mixed> $data The post that WordPress is about to store.
	 *
	 * @return array<string, mixed> The same post.
	 */
	public function remember_whether_markdown_is_on( $data ) {
		$this->was_on_when_stored[] = Jetpack_Markdown_Double::$is_on;

		return $data;
	}

	/**
	 * Tests that Markdown is off at the moment the copy is stored, and on again afterwards.
	 *
	 * @return void
	 */
	public function test_markdown_is_off_while_the_copy_is_stored() {
		$original = self::factory()->post->create_and_get();

		$this->assertTrue( Jetpack_Markdown_Double::$is_on );

		\add_filter( 'wp_insert_post_data', [ $this, 'remember_whether_markdown_is_on' ] );
		$this->copy( $original );
		\remove_filter( 'wp_insert_post_data', [ $this, 'remember_whether_markdown_is_on' ] );

		$this->assertSame( [ false ], $this->was_on_when_stored );
		$this->assertTrue( Jetpack_Markdown_Double::$is_on );
	}

	/**
	 * Refuses to store a post, and remembers whether Markdown is on at that moment.
	 *
	 * @return bool True: WordPress treats the post as empty and does not store it.
	 */
	public function refuse_the_post_and_remember_whether_markdown_is_on() {
		$this->was_on_when_stored[] = Jetpack_Markdown_Double::$is_on;

		return true;
	}

	/**
	 * Tests that Markdown is off at the moment WordPress refuses to store the copy, and on again afterwards.
	 *
	 * @return void
	 */
	public function test_markdown_is_on_again_after_a_copy_that_failed() {
		$original = self::factory()->post->create_and_get();

		\add_filter( 'wp_insert_post_empty_content', [ $this, 'refuse_the_post_and_remember_whether_markdown_is_on' ] );

		$this->assertInstanceOf( WP_Error::class, $this->copy_post( $original ) );
		$this->assertSame( [ false ], $this->was_on_when_stored );
		$this->assertTrue( Jetpack_Markdown_Double::$is_on );
	}
}
