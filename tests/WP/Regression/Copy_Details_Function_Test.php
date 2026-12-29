<?php

namespace Yoast\WP\Duplicate_Post\Tests\WP\Regression;

use WP_Error;
use WPDieException;

/**
 * Runs the tests of `Copy_Details_TestCase` with the copies made by the documented function.
 *
 * The tests of this class itself are about what only the documented function has: a status and
 * a parent that other code asks for, what it hands back, and how it refuses.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 *
 * @coversNothing
 */
final class Copy_Details_Function_Test extends Copy_Details_TestCase {

	/**
	 * Tests that the custom fields that belong to one post only are never copied.
	 *
	 * @return void
	 */
	public function test_fields_that_belong_to_one_post_are_left_out() {
		$original = self::factory()->post->create_and_get( [ 'post_status' => 'draft' ] );
		\update_post_meta( $original->ID, '_edit_lock', '1700000000:1' );
		\update_post_meta( $original->ID, '_edit_last', '1' );
		\update_post_meta( $original->ID, '_wp_desired_post_slug', '' );
		\update_post_meta( $original->ID, '_dp_is_rewrite_republish_copy', '1' );
		\update_post_meta( $original->ID, '_dp_has_rewrite_republish_copy', '999' );
		\update_post_meta( $original->ID, '_dp_original', '998' );
		\update_post_meta( $original->ID, '_other_plugin_field', 'kept' );

		$copy = \get_post( $this->copy_post_with_documented_function( $original ) );

		$this->assertSame(
			[
				'_dp_original'        => [ (string) $original->ID ],
				'_other_plugin_field' => [ 'kept' ],
			],
			$this->get_fields( $copy->ID ),
		);
	}

	/**
	 * Tests that a logged-in user gets no copy of a post that the user may not edit.
	 *
	 * @dataProvider provide_users_who_may_not_edit_the_post
	 *
	 * @param array<string, mixed> $request   The request: who makes it and what is stored.
	 * @param string               $post_type The post type of the published post. Someone else wrote it.
	 *
	 * @return void
	 */
	public function test_post_that_the_user_may_not_edit_is_not_copied( array $request, $post_type ) {
		$original = self::factory()->post->create_and_get(
			[
				'post_type'   => $post_type,
				'post_status' => 'publish',
				'post_author' => self::factory()->user->create( [ 'role' => 'editor' ] ),
			],
		);

		$this->assertFalse( \current_user_can( 'edit_post', $original->ID ) );

		$posts_before = $this->count_all_posts();

		$refusal = '';
		try {
			$this->copy_post_with_documented_function( $original );
		} catch ( WPDieException $exception ) {
			$refusal = $exception->getMessage();
		}

		$this->assertSame( 'You aren&#039;t allowed to duplicate this post', $refusal );
		$this->assertSame( $posts_before, $this->count_all_posts() );
	}

	/**
	 * Provides users who may copy, and a post type of which they may not edit the posts of others.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function provide_users_who_may_not_edit_the_post() {
		return [
			'a user who may edit posts of others but not pages, a page' => [
				[
					'role of the user' => 'author',
					'rights'           => [
						'author' => [
							'copy_posts'        => true,
							'edit_others_posts' => true,
						],
					],
				],
				'page',
			],
			'a user who may edit only their own posts, a post' => [
				[
					'role of the user' => 'contributor',
					'rights'           => [
						'contributor' => [ 'copy_posts' => true ],
					],
				],
				'post',
			],
		];
	}

	/**
	 * Tests that the copies of the pages under a page get the status that other code asks for the copy.
	 *
	 * @dataProvider provide_statuses_that_other_code_asks_for
	 *
	 * @param array<string, mixed> $request         The request: what is stored.
	 * @param string               $status          The status that the other code asks for, or an empty text.
	 * @param string               $expected_status The status of the copy and of the copy of the page under it.
	 *
	 * @return void
	 */
	public function test_copied_children_get_the_status_that_other_code_asks_for( array $request, $status, $expected_status ) {
		$parent = self::factory()->post->create_and_get( [ 'post_type' => 'page' ] );
		self::factory()->post->create(
			[
				'post_type'   => 'page',
				'post_parent' => $parent->ID,
			],
		);

		$copy_id = $this->copy_post( $parent, $status );

		$this->assertIsInt( $copy_id );

		$children = \get_posts(
			[
				'post_type'   => 'page',
				'post_status' => 'any',
				'post_parent' => $copy_id,
			],
		);

		$this->assertCount( 1, $children );
		$this->assertSame( $expected_status, \get_post( $copy_id )->post_status );
		$this->assertSame( $expected_status, $children[0]->post_status );
	}

	/**
	 * Provides the statuses that other code asks for, with "Children" and "Status" ticked.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string, 2: string}>
	 */
	public static function provide_statuses_that_other_code_asks_for() {
		$request = [
			'settings' => [
				'duplicate_post_copychildren' => '1',
				'duplicate_post_copystatus'   => '1',
			],
		];

		return [
			'the other code asks for "pending"'  => [ $request, 'pending', 'pending' ],
			'the other code asks for no status'  => [ $request, '', 'publish' ],
		];
	}

	/**
	 * Tests what the plugin tells and asks other code during a copy, in which order, and what it passes along.
	 *
	 * @return void
	 */
	public function test_other_code_is_told_about_every_step_of_a_copy() {
		$original = self::factory()->post->create_and_get( [ 'post_title' => 'The original title' ] );
		$parent   = self::factory()->post->create();

		$this->listen_to_the_copy();
		$this->setExpectedDeprecated( 'dp_duplicate_post' );

		$copy_id = $this->copy_post( $original, 'pending', $parent );

		$this->assertIsInt( $copy_id );
		$this->assertSame(
			[
				[ 'duplicate_post_pre_copy', $original->ID, 'pending', $parent ],
				[ 'duplicate_post_allow', true, $original->ID, 'pending', $parent ],
				[ 'duplicate_post_new_post', 'The original title', $original->ID ],
				[ 'duplicate_post_after_duplicated', $copy_id, $original->ID, 'pending', 'post' ],
				[ 'dp_duplicate_post', $copy_id, $original->ID, 'pending' ],
				[ 'duplicate_post_post_copy', $copy_id, $original->ID, 'pending', $parent ],
			],
			$this->announced,
		);
		$this->assertSame( $parent, \get_post( $copy_id )->post_parent );
	}

	/**
	 * Tests that other code is still told that the copy ended when WordPress refused to store it.
	 *
	 * @return void
	 */
	public function test_other_code_is_told_about_a_copy_that_failed() {
		$original     = self::factory()->post->create_and_get( [ 'post_title' => 'The original title' ] );
		$posts_before = \array_sum( (array) \wp_count_posts( 'post' ) );

		$this->listen_to_the_copy();
		\add_filter( 'wp_insert_post_empty_content', '__return_true' );

		$result = $this->copy_post_with_documented_function( $original );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( $posts_before, \array_sum( (array) \wp_count_posts( 'post' ) ) );
		$this->assertSame(
			[
				[ 'duplicate_post_pre_copy', $original->ID, '', '' ],
				[ 'duplicate_post_allow', true, $original->ID, '', '' ],
				[ 'duplicate_post_new_post', 'The original title', $original->ID ],
				[ 'duplicate_post_post_copy', 'an error', $original->ID, '', '' ],
			],
			$this->announced,
		);
	}

	/**
	 * Tests that no copy is made when other code refuses it, or when the post type is not enabled, and that an attachment is always copied.
	 *
	 * @dataProvider provide_copies_that_can_be_refused
	 *
	 * @param array<string, mixed> $request                  The request: what is stored.
	 * @param string               $post_type                The post type of the post that is copied.
	 * @param bool                 $is_refused_by_other_code Whether other code refuses the copy.
	 * @param bool                 $is_copy_made             Whether a copy is made.
	 *
	 * @return void
	 */
	public function test_copy_is_refused_by_other_code_or_for_a_post_type_that_is_not_enabled( array $request, $post_type, $is_refused_by_other_code, $is_copy_made ) {
		$original     = self::factory()->post->create_and_get( [ 'post_type' => $post_type ] );
		$posts_before = $this->count_all_posts();

		if ( $is_refused_by_other_code ) {
			\add_filter( 'duplicate_post_allow', '__return_false' );
		}

		$was_refused = false;
		try {
			$this->copy_post_with_documented_function( $original );
		} catch ( WPDieException $refusal ) {
			$was_refused = true;
		}

		$this->assertSame( ! $is_copy_made, $was_refused );
		$this->assertSame( ( $is_copy_made ) ? ( $posts_before + 1 ) : $posts_before, $this->count_all_posts() );
	}

	/**
	 * Provides the copies that other code or the settings can refuse.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string, 2: bool, 3: bool}>
	 */
	public static function provide_copies_that_can_be_refused() {
		$only_pages = [
			'settings' => [ 'duplicate_post_types_enabled' => [ 'page' ] ],
		];

		return [
			'a post, nothing refuses'                      => [ [], 'post', false, true ],
			'a post, other code refuses'                   => [ [], 'post', true, false ],
			'a post, on a site that only copies pages'     => [ $only_pages, 'post', false, false ],
			'an attachment, on a site that only copies pages' => [ $only_pages, 'attachment', false, true ],
		];
	}
}
