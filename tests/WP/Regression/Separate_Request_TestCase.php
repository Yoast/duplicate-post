<?php

namespace Yoast\WP\Duplicate_Post\Tests\WP\Regression;

use PHPUnit\Framework\TestResult;
use WP_Post;
use Yoast\WPTestUtils\WPIntegration\TestCase;

/**
 * Base class for the regression tests: every test is one request to a site that is already in a known state.
 *
 * A test class says what the site looks like before the request and what kind of request
 * it is, by overriding the `get_...()` and `is_...()` methods below. Right before a test,
 * the main process stores that state. PHPUnit then starts a process for the test, in which
 * WordPress and the plugin start from zero, the way they do for such a request on a real
 * site. The test does what a user, WordPress or other code does in that request, and
 * checks what is stored or handed back. Afterwards the main process puts the site back.
 *
 * So no test depends on a test that ran before it, and a setting is always stored before
 * the plugin starts. A test names no class of the plugin and attaches nothing of the
 * plugin to WordPress by hand.
 *
 * A test creates its posts, users and comments itself, inside the test: the test tools of
 * WordPress delete all posts whenever a process starts, so nothing of that kind can be
 * prepared in the main process. `Site_State` lists what is put back after a test.
 *
 * A child class needs these two lines in its documentation block:
 *
 *     @runTestsInSeparateProcesses
 *     @preserveGlobalState disabled
 */
abstract class Separate_Request_TestCase extends TestCase {

	use Plugin_Entry_Points;

	/**
	 * The kind of request: one of the constants of `Test_Request`.
	 *
	 * @return string
	 */
	protected function get_request_kind() {
		return Test_Request::WP_ADMIN;
	}

	/**
	 * The role of the user who makes the request, or an empty text when nobody is logged in.
	 *
	 * @return string
	 */
	protected function get_user_role() {
		return 'administrator';
	}

	/**
	 * The other plugins that are active on the site: `wpml`, `jetpack-markdown`, `elementor`.
	 *
	 * @return array<int, string>
	 */
	protected function get_other_plugins() {
		return [];
	}

	/**
	 * Whether the plugin was installed in an earlier request.
	 *
	 * @return bool
	 */
	protected function is_plugin_installed() {
		return true;
	}

	/**
	 * The settings that differ from the ones the plugin stores when it is installed, by name.
	 * Null for a setting that is not stored at all.
	 *
	 * @return array<string, mixed>
	 */
	protected function get_stored_settings() {
		return [];
	}

	/**
	 * The rights that differ from the ones the roles have after the plugin is installed, by role and by name.
	 *
	 * @return array<string, array<string, bool>>
	 */
	protected function get_changed_rights() {
		return [];
	}

	/**
	 * The settings of the network, by name. Only used on a site that is part of a network.
	 *
	 * @return array<string, mixed>
	 */
	protected function get_network_settings() {
		return [];
	}

	/**
	 * The way in which the tests of the class make a copy: "the documented function", "the bulk action" or "the REST route".
	 *
	 * @return string
	 */
	protected function get_way_to_copy() {
		return 'the documented function';
	}

	/**
	 * The way to copy whose results the tests of the class expect, where the ways differ:
	 * a copy through the REST route follows the same rules as a copy by the bulk action.
	 *
	 * @return string "the documented function" or "the bulk action".
	 */
	protected function get_way_with_the_same_results() {
		return ( $this->get_way_to_copy() === 'the REST route' ) ? 'the bulk action' : $this->get_way_to_copy();
	}

	/**
	 * Stores the state of the site before PHPUnit starts the process of the test, and puts the site back afterwards.
	 *
	 * PHPUnit calls this method in the main process, and again inside the process of the test.
	 *
	 * @param TestResult|null $result The object that collects the results.
	 *
	 * @return TestResult
	 */
	public function run( ?TestResult $result = null ): TestResult {
		if ( $this->isInIsolation() ) {
			return parent::run( $result );
		}

		$site    = new Site_State();
		$request = new Test_Request( $this->get_request_kind(), ( $this->get_user_role() !== '' ), $this->get_other_plugins() );
		$before  = $request->announce();

		try {
			$site->prepare(
				$this->is_plugin_installed(),
				$this->get_stored_settings(),
				$this->get_changed_rights(),
				$this->get_user_role(),
				$this->get_network_settings(),
			);

			return parent::run( $result );
		} finally {
			Test_Request::withdraw( $before );
			$site->restore();
		}
	}

	/**
	 * Checks that the process started as the request the test asks for, and finishes the start of that request.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		$request = Test_Request::get_current();

		$this->assertTrue( $this->isInIsolation(), 'The test does not run in a process of its own. Its class misses the two lines that the base class asks for.' );
		$this->assertSame( $this->get_kind_at_the_start( $request->kind ), $this->get_started_kind(), 'The process did not start as the kind of request the test asks for.' );
		$this->assertSame( ( $request->is_logged_in ) ? Test_Request::USER_ID : 0, \get_current_user_id(), 'The process did not start with the user the test asks for.' );

		\add_filter( 'pre_http_request', [ $this, 'answer_without_the_internet' ], 1 );

		if ( $request->kind === Test_Request::WP_ADMIN ) {
			$this->finish_wp_admin_start();
		}
	}

	/**
	 * Deletes the files that the test added to the uploads folder.
	 *
	 * @return void
	 */
	public function tear_down() {
		$this->remove_added_uploads();

		parent::tear_down();
	}

	/**
	 * Answers a request to another server without sending it, so that no test waits for the internet.
	 *
	 * @return array<string, mixed> The answer: the other server is not available.
	 */
	public function answer_without_the_internet() {
		return [
			'headers'  => [],
			'body'     => '',
			'response' => [
				'code'    => 503,
				'message' => 'Service Unavailable',
			],
			'cookies'  => [],
			'filename' => null,
		];
	}

	/**
	 * Keeps this object out of what the process of the test hands back to the main process.
	 *
	 * A failed comparison remembers the objects that took part in it, this one included. The
	 * test tools of WordPress keep copies of attached functions in it, which cannot be handed
	 * back, so that the difference would be lost.
	 *
	 * @return array<string, mixed>
	 */
	public function __serialize(): array {
		return [];
	}

	/**
	 * Copies a post and reads the copy from the database.
	 *
	 * @param WP_Post $post The post to copy.
	 *
	 * @return WP_Post The copy.
	 */
	protected function copy( WP_Post $post ) {
		$copy_id = $this->copy_post( $post );

		$this->assertIsInt( $copy_id, 'No copy was made.' );

		\clean_post_cache( $copy_id );

		return \get_post( $copy_id );
	}

	/**
	 * Tells as which kind of request WordPress starts for a kind of request.
	 *
	 * A request to the REST API starts like a page of the site: WordPress finds out what
	 * it is when it handles the request, after the plugins are loaded.
	 *
	 * @param string $kind One of the constants of `Test_Request`.
	 *
	 * @return string One of the constants of `Test_Request`.
	 */
	private function get_kind_at_the_start( $kind ) {
		return ( $kind === Test_Request::REST_API ) ? Test_Request::FRONT_END : $kind;
	}

	/**
	 * Tells which kind of request WordPress started as.
	 *
	 * @return string One of the constants of `Test_Request`.
	 */
	private function get_started_kind() {
		if ( \is_admin() ) {
			return Test_Request::WP_ADMIN;
		}

		return ( \wp_doing_cron() ) ? Test_Request::SCHEDULER : Test_Request::FRONT_END;
	}
}
