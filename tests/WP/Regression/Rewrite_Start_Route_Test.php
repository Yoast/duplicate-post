<?php

namespace Yoast\WP\Duplicate_Post\Tests\WP\Regression;

use WP_Post;

/**
 * Runs the tests of `Rewrite_Start_TestCase` with the rewrites started by a request to the REST route of the plugin.
 *
 * Every test is one request to the REST API. In such a request WordPress does not load what
 * it loads for a page of wp-admin.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 *
 * @coversNothing
 */
final class Rewrite_Start_Route_Test extends Rewrite_Start_TestCase {

	/**
	 * The kind of request.
	 *
	 * @return string
	 */
	protected function get_request_kind() {
		return Test_Request::REST_API;
	}

	/**
	 * Sends a request to the REST route that starts a rewrite, and checks that the answer names the rewrite copy or is a refusal of the plugin.
	 *
	 * @param WP_Post $post The post.
	 *
	 * @return bool Whether the answer says that the rewrite was started.
	 */
	protected function ask_to_start_rewrite( WP_Post $post ) {
		$answer = $this->ask_for_rewrite( 'the REST route', $post->ID );

		if ( $answer['status'] === 201 ) {
			$this->assertSame( (int) \get_post_meta( $post->ID, '_dp_has_rewrite_republish_copy', true ), $answer['data']['id'] );

			return true;
		}

		$this->assertStringStartsWith( 'duplicate_post_', $answer['data']['code'] );

		return false;
	}
}
