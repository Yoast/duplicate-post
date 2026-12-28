<?php

namespace Yoast\WP\Duplicate_Post\Tests\WP\Regression;

use WP_Post;
use WPDieException;

/**
 * Runs the tests of `Rewrite_Start_TestCase` with the rewrites started by the bulk action "Rewrite & Republish".
 *
 * The tests of this class itself are about what the bulk action and the link in wp-admin answer.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 *
 * @coversNothing
 */
final class Rewrite_Start_Bulk_Test extends Rewrite_Start_TestCase {

	/**
	 * The role of the user who makes the request.
	 *
	 * @return string
	 */
	protected function get_user_role() {
		if ( $this->getName( false ) === 'test_post_that_the_user_may_not_edit_is_counted_as_passed_over' ) {
			return 'author';
		}

		return parent::get_user_role();
	}

	/**
	 * Does the bulk action "Rewrite & Republish" for one post, and checks the address that WordPress goes to afterwards.
	 *
	 * @param WP_Post $post The post.
	 *
	 * @return bool Whether the address says that the rewrite was started.
	 */
	protected function ask_to_start_rewrite( WP_Post $post ) {
		$not_started = ( \current_user_can( 'edit_post', $post->ID ) ) ? 'edit.php?bulk_rewriting=0' : 'edit.php?bulk_rewriting=0&bulk_rewriting_skipped=1';
		$address     = $this->do_bulk_action( 'duplicate_post_bulk_rewrite_republish', $post->post_type, [ $post->ID ] );

		$this->assertContains( $address, [ \admin_url( $not_started ), \admin_url( 'edit.php?bulk_rewriting=1' ) ] );

		return ( $address === \admin_url( 'edit.php?bulk_rewriting=1' ) );
	}

	/**
	 * Tests that no rewrite is started for a post that the user may not edit, and that the post is counted as passed over.
	 *
	 * @return void
	 */
	public function test_post_that_the_user_may_not_edit_is_counted_as_passed_over() {
		$own    = self::factory()->post->create_and_get(
			[
				'post_status' => 'publish',
				'post_author' => \get_current_user_id(),
			],
		);
		$others = $this->create_original( 'publish' );

		$this->assertTrue( \current_user_can( 'edit_post', $own->ID ) );
		$this->assertFalse( \current_user_can( 'edit_post', $others->ID ) );

		$posts_before = $this->count_posts();

		$address = $this->do_bulk_action( 'duplicate_post_bulk_rewrite_republish', 'post', [ $own->ID, $others->ID ] );

		$this->assertSame( \admin_url( 'edit.php?bulk_rewriting=1&bulk_rewriting_skipped=1' ), $address );
		$this->assertSame( ( $posts_before + 1 ), $this->count_posts() );
		$this->assertNotSame( '', \get_post_meta( $own->ID, '_dp_has_rewrite_republish_copy', true ) );
		$this->assertSame( [], $this->describe( \get_post( $others->ID ) )['marks'] );
	}

	/**
	 * Tests that other code is told about the start of a rewrite, and not about a rewrite copy, when WordPress does not store the rewrite copy.
	 *
	 * @return void
	 */
	public function test_other_code_is_not_told_about_a_rewrite_copy_that_is_not_stored() {
		$original = $this->create_original( 'publish' );

		\add_filter( 'wp_insert_post_empty_content', '__return_true' );

		$this->assertFalse( $this->ask_to_start_rewrite( $original ) );
		$this->assertSame( 1, \did_action( 'duplicate_post_before_rewriting' ) );
		$this->assertSame( 0, \did_action( 'duplicate_post_rewrite_copy_created' ) );
	}

	/**
	 * Tests that the bulk action starts no rewrite for a published post of a post type that is not enabled,
	 * and that the post is counted as passed over.
	 *
	 * @return void
	 */
	public function test_post_of_a_type_that_is_not_enabled_is_counted_as_passed_over() {
		$original     = $this->create_original_of_a_type_that_is_not_enabled();
		$posts_before = $this->get_all_post_ids();

		$address = $this->do_bulk_action( 'duplicate_post_bulk_rewrite_republish', 'post', [ $original->ID ] );

		$this->assertSame( \admin_url( 'edit.php?bulk_rewriting=0&bulk_rewriting_skipped=1' ), $address );
		$this->assertSame( $posts_before, $this->get_all_post_ids() );
		$this->assertSame( [], $this->get_marks( $original->ID ) );
	}

	/**
	 * Tests that the link "Rewrite & Republish" is refused for a published post of a post type that is not enabled, and stores nothing.
	 *
	 * @return void
	 */
	public function test_link_for_a_post_of_a_type_that_is_not_enabled_is_refused() {
		$original     = $this->create_original_of_a_type_that_is_not_enabled();
		$posts_before = $this->get_all_post_ids();
		$message      = '';

		try {
			$this->follow_rewrite_link( $original );
		} catch ( WPDieException $refusal ) {
			$message = $refusal->getMessage();
		}

		$this->assertSame( 'Copy features for this post type are not enabled in options page: book', $message );
		$this->assertSame( $posts_before, $this->get_all_post_ids() );
		$this->assertSame( [], $this->get_marks( $original->ID ) );
	}

	/**
	 * Creates a published post of a post type that WordPress knows and that is not enabled in the settings of the plugin.
	 *
	 * @return WP_Post The post.
	 */
	private function create_original_of_a_type_that_is_not_enabled() {
		\register_post_type( 'book', [ 'public' => true ] );

		$original = $this->create_original( 'publish', 'book' );

		$this->assertFalse( $this->is_post_type_enabled( 'book' ) );
		$this->assertTrue( \current_user_can( 'edit_post', $original->ID ) );

		return $original;
	}
}
