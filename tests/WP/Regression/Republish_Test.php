<?php

namespace Yoast\WP\Duplicate_Post\Tests\WP\Regression;

use WP_Post;
use WPDieException;

/**
 * Describes what happens when a rewrite copy is published from wp-admin or by other code, outside the REST API.
 *
 * Every test is one wp-admin request.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 *
 * @coversNothing
 */
final class Republish_Test extends Separate_Request_TestCase {

	use Stored_Rewrites;

	/**
	 * What the plugin told other code about a rewrite: the name of each hook, the copy and the original.
	 *
	 * @var array<int, array<int, mixed>>
	 */
	private $announced = [];

	/**
	 * The role of the user who makes the request.
	 *
	 * @return string
	 */
	protected function get_user_role() {
		return ( \strpos( $this->getName( false ), 'may_not_edit_the_original' ) !== false ) ? 'author' : 'administrator';
	}

	/**
	 * Listens to what the plugin tells other code about a rewrite.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		foreach ( [ 'duplicate_post_before_republish', 'duplicate_post_after_republish', 'duplicate_post_after_rewriting' ] as $hook_name ) {
			\add_action(
				$hook_name,
				function ( $copy, $original ) use ( $hook_name ) {
					$this->announced[] = [
						$hook_name,
						( $copy instanceof WP_Post ) ? $copy->ID : $copy,
						( $original instanceof WP_Post ) ? $original->ID : $original,
					];
				},
				10,
				2,
			);
		}
	}

	/**
	 * Tests that the original gets the contents of a rewrite copy that other code publishes, such as WP-CLI, that the
	 * code goes on after it, and that the copy is deleted when the request ends.
	 *
	 * @return void
	 */
	public function test_copy_published_by_other_code_replaces_the_original() {
		$original = $this->create_original();
		$copy     = $this->store_rewrite_copy_of( $original );
		\wp_set_object_terms( $copy->ID, [ 'fresh' ], 'post_tag' );
		\update_post_meta( $copy->ID, 'colour', 'blue' );

		$result = $this->save_from_other_code(
			$copy,
			[
				'post_content' => 'The rewritten text, with a \\ sign.',
				'post_status'  => 'publish',
			],
		);

		$this->assertSame( $copy->ID, $result );
		$this->assert_original_is_replaced( $original, 'The rewritten text, with a \\ sign.' );
		$this->assertSame( [ 'fresh' ], \wp_get_object_terms( $original->ID, 'post_tag', [ 'fields' => 'names' ] ) );
		$this->assertSame( 'blue', \get_post_meta( $original->ID, 'colour', true ) );
		$this->assert_copy_is_kept_as_republished( $copy );

		$this->end_request();

		$this->assert_copy_is_deleted( $copy, $original );
		$this->assertSame(
			[
				[ 'duplicate_post_before_republish', $copy->ID, $original->ID ],
				[ 'duplicate_post_after_republish', $copy->ID, $original->ID ],
				[ 'duplicate_post_after_rewriting', $copy->ID, $original->ID ],
			],
			$this->announced,
		);
	}

	/**
	 * Tests that the original keeps a custom field that the rewrite copy does not have and loses its tags when the rewrite copy has none,
	 * unless other code gives the rewrite copy the tags of the original right before the republish.
	 *
	 * @dataProvider provide_other_code_that_keeps_the_tags
	 *
	 * @param bool               $is_tag_restored Whether other code gives the rewrite copy the tags of the original.
	 * @param array<int, string> $expected_tags   The tags of the original after the republish.
	 *
	 * @return void
	 */
	public function test_republish_of_a_copy_without_a_field_and_without_tags( $is_tag_restored, array $expected_tags ) {
		$original = $this->create_original();
		$copy     = $this->store_rewrite_copy_of( $original );

		$this->assertSame( [], \get_post_meta( $copy->ID, 'colour', false ) );
		$this->assertSame( [], \wp_get_object_terms( $copy->ID, 'post_tag', [ 'fields' => 'names' ] ) );

		if ( $is_tag_restored ) {
			$this->keep_the_tags_of_the_original();
		}

		$this->save_from_other_code(
			$copy,
			[
				'post_content' => 'The rewritten text.',
				'post_status'  => 'publish',
			],
		);

		$this->assert_original_is_replaced( $original, 'The rewritten text.' );
		$this->assertSame( [ 'green' ], \get_post_meta( $original->ID, 'colour', false ) );
		$this->assertSame( $expected_tags, \wp_get_object_terms( $original->ID, 'post_tag', [ 'fields' => 'names' ] ) );
	}

	/**
	 * Provides whether other code gives the rewrite copy the tags of the original, and the tags that the original has afterwards.
	 *
	 * @return array<string, array{0: bool, 1: array<int, string>}>
	 */
	public static function provide_other_code_that_keeps_the_tags() {
		return [
			'no other code'             => [ false, [] ],
			'other code keeps the tags' => [ true, [ 'old' ] ],
		];
	}

	/**
	 * Tests that the copy that was republished is deleted at the end of the request, also when its original names another copy, and
	 * that the original goes on naming that other copy.
	 *
	 * @return void
	 */
	public function test_original_goes_on_naming_the_newer_copy() {
		$original = $this->create_original();
		$older    = $this->store_rewrite_copy_of( $original );
		$newer    = $this->store_rewrite_copy_of( $original );

		$this->save_from_other_code( $older, [ 'post_status' => 'publish' ] );
		$this->end_request();

		$this->assertNull( \get_post( $older->ID ) );
		$this->assertInstanceOf( WP_Post::class, \get_post( $newer->ID ) );
		$this->assertSame( [ '_dp_has_rewrite_republish_copy' => [ (string) $newer->ID ] ], $this->get_marks( $original->ID ) );
	}

	/**
	 * Tests that the classic editor sends the browser to the original, and that the copy is deleted when the browser arrives there.
	 *
	 * @return void
	 */
	public function test_classic_editor_goes_to_the_original() {
		$original = $this->create_original();
		$copy     = $this->store_rewrite_copy_of( $original );

		list( , $address ) = $this->send_edit_form(
			$copy,
			[
				'content'     => 'The rewritten text.',
				'post_status' => 'publish',
			],
		);

		$this->assertSame(
			\admin_url( 'post.php?action=edit&post=' . $original->ID . '&dprepublished=1&dpcopy=' . $copy->ID . '&dpnonce=' . \wp_create_nonce( 'dp-republish' ) ),
			$address,
		);

		$this->end_request();

		$this->assert_original_is_replaced( $original, 'The rewritten text.' );
		$this->assert_copy_is_kept_as_republished( $copy );

		\parse_str( \wp_parse_url( $address, \PHP_URL_QUERY ), $query );
		$this->open_edit_screen( $original, $query );

		$this->assert_copy_is_deleted( $copy, $original );
	}

	/**
	 * Tests that the classic editor stays on a rewrite copy that is saved as a draft, and that the original stays as it is.
	 *
	 * @return void
	 */
	public function test_classic_editor_stays_on_a_draft() {
		$original = $this->create_original();
		$copy     = $this->store_rewrite_copy_of( $original );

		list( $address_of_wordpress, $address ) = $this->send_edit_form(
			$copy,
			[
				'content'     => 'The rewritten text.',
				'post_status' => 'draft',
			],
		);

		$this->end_request();

		$this->assertSame( $address_of_wordpress, $address );
		$this->assertSame( 'The original text.', \get_post( $original->ID )->post_content );
		$this->assertSame( 'draft', \get_post( $copy->ID )->post_status );
		$this->assertSame( [], $this->announced );
	}

	/**
	 * Tests the two requests of the block editor on a site with a box below the editor, one after the other: the original gets the value of the box
	 * that only the second one carries, the address stays as it is and the copy is kept.
	 *
	 * @return void
	 */
	public function test_second_request_of_the_block_editor_brings_the_value_of_the_box() {
		$original = $this->create_original();
		$copy     = $this->store_rewrite_copy_of( $original );

		\add_action(
			'save_post',
			static function ( $post_id ) use ( $copy ) {
				if ( $post_id === $copy->ID && isset( $_GET['meta-box-loader'], $_POST['the_box'] ) ) {
					\check_admin_referer( 'update-post_' . $copy->ID );
					\update_post_meta( $post_id, 'colour', \sanitize_text_field( \wp_unslash( $_POST['the_box'] ) ) );
				}
			},
		);

		$answer = $this->send_to_rest_api(
			'PUT',
			'/wp/v2/posts/' . $copy->ID,
			[
				'content' => 'The rewritten text.',
				'status'  => 'publish',
			],
		);

		$this->assertSame( 200, $answer['status'] );
		$this->assertSame( 'green', \get_post_meta( $original->ID, 'colour', true ) );

		$this->end_request();

		$this->assertInstanceOf( WP_Post::class, \get_post( $copy->ID ) );

		list( $address_of_wordpress, $address ) = $this->send_edit_form( $copy, [ 'the_box' => 'blue' ], true );

		$this->end_request();

		$this->assertSame( $address_of_wordpress, $address );
		$this->assert_original_is_replaced( $original, 'The rewritten text.' );
		$this->assertSame( 'blue', \get_post_meta( $original->ID, 'colour', true ) );
		$this->assert_copy_is_kept_as_republished( $copy );
	}

	/**
	 * Tests that a copy that a program publishes without saying that it is a program is kept, that its original can be rewritten
	 * again at once, and that the new rewrite deletes the copy that stayed behind and moves its earlier versions to the original.
	 *
	 * @return void
	 */
	public function test_copy_that_stayed_behind_does_not_block_a_new_rewrite() {
		$original = $this->create_original();
		$copy     = $this->store_rewrite_copy_of( $original );
		$this->store_revision( $copy, 'An earlier version of the copy.' );

		$answer = $this->send_to_rest_api(
			'POST',
			'/wp/v2/posts/' . $copy->ID,
			[
				'content' => 'The rewritten text.',
				'status'  => 'publish',
			],
		);
		$this->end_request();

		$this->assertSame( 200, $answer['status'] );
		$this->assertInstanceOf( WP_Post::class, \get_post( $copy->ID ) );
		$this->assertSame( '1', \get_post_meta( $copy->ID, '_dp_has_been_republished', true ) );
		$this->assertFalse( $this->get_copy_info( 'the REST route', $original->ID )['data']['has_rewrite_copy'] );

		$this->do_bulk_action( 'duplicate_post_bulk_rewrite_republish', 'post', [ $original->ID ] );

		$new_copy_id = (int) \get_post_meta( $original->ID, '_dp_has_rewrite_republish_copy', true );

		$this->assertNull( \get_post( $copy->ID ) );
		$this->assertNotSame( $copy->ID, $new_copy_id );
		$this->assertSame( 'draft', \get_post( $new_copy_id )->post_status );
		$this->assertSame( 'The rewritten text.', \get_post( $new_copy_id )->post_content );
		$this->assertContains( 'An earlier version of the copy.', \wp_list_pluck( \wp_get_post_revisions( $original->ID ), 'post_content' ) );
	}

	/**
	 * Tests that a copy that is saved as a draft after its republish is a rewrite in progress again: its new text is not deleted
	 * when the original is opened, nor when a user asks for a new rewrite, which is refused.
	 *
	 * @dataProvider provide_ways_to_delete_a_copy_that_stayed_behind
	 *
	 * @param bool $is_opened Whether the original is opened in the editor. If not, a new rewrite is asked for.
	 *
	 * @return void
	 */
	public function test_copy_saved_as_a_draft_after_its_republish_is_kept( $is_opened ) {
		$original = $this->create_original();
		$copy     = $this->store_rewrite_copy_of( $original );
		$this->republish_over_rest_api( $copy );

		$answer = $this->send_to_rest_api(
			'POST',
			'/wp/v2/posts/' . $copy->ID,
			[
				'content' => 'The text after the republish.',
				'status'  => 'draft',
			],
		);
		$this->end_request();

		$this->assertSame( 200, $answer['status'] );

		if ( $is_opened ) {
			$this->open_edit_screen( $original );
		}
		else {
			$this->do_bulk_action( 'duplicate_post_bulk_rewrite_republish', 'post', [ $original->ID ] );
		}

		$this->assertInstanceOf( WP_Post::class, \get_post( $copy->ID ) );
		$this->assertSame( 'draft', \get_post( $copy->ID )->post_status );
		$this->assertSame( 'The text after the republish.', \get_post( $copy->ID )->post_content );
		$this->assertSame( '', \get_post_meta( $copy->ID, '_dp_has_been_republished', true ) );
		$this->assertSame( [ '_dp_has_rewrite_republish_copy' => [ (string) $copy->ID ] ], $this->get_marks( $original->ID ) );
		$this->assertTrue( $this->get_copy_info( 'the REST route', $original->ID )['data']['has_rewrite_copy'] );
		$this->assertSame( 'The rewritten text.', \get_post( $original->ID )->post_content );
	}

	/**
	 * Provides what a user does that deletes a republished copy that stayed behind.
	 *
	 * @return array<string, array{0: bool}>
	 */
	public static function provide_ways_to_delete_a_copy_that_stayed_behind() {
		return [
			'the original is opened in the editor' => [ true ],
			'a new rewrite is asked for'           => [ false ],
		];
	}

	/**
	 * Tests that a copy that is published a second time is not lost when WordPress answers with an error after it stored the copy:
	 * it is a draft with its new text when the original is opened.
	 *
	 * @return void
	 */
	public function test_second_republish_that_wordpress_refused_halfway_keeps_the_copy() {
		$original = $this->create_original();
		$copy     = $this->store_rewrite_copy_of( $original );
		$this->let_wordpress_refuse_a_field();
		$this->republish_over_rest_api( $copy );

		$answer = $this->send_to_rest_api(
			'POST',
			'/wp/v2/posts/' . $copy->ID,
			[
				'content'       => 'The text after the republish.',
				'status'        => 'publish',
				'refused_field' => 'a value',
			],
		);
		$this->end_request();

		$this->assertSame( 403, $answer['status'] );
		$this->assertSame( 'refused_field', $answer['data']['code'] );

		$this->open_edit_screen( $original );

		$this->assertInstanceOf( WP_Post::class, \get_post( $copy->ID ) );
		$this->assertSame( 'draft', \get_post( $copy->ID )->post_status );
		$this->assertSame( 'The text after the republish.', \get_post( $copy->ID )->post_content );
		$this->assertSame( 'The rewritten text.', \get_post( $original->ID )->post_content );
	}

	/**
	 * Tests that the classic editor goes to the original when a republish succeeds after an earlier one of the same copy failed in the same request.
	 *
	 * @return void
	 */
	public function test_republish_that_succeeds_after_a_failed_one_shows_no_error() {
		$original = $this->create_original();
		$copy     = $this->store_rewrite_copy_of( $original );

		$this->let_wordpress_refuse_to_store( $original );
		$this->save_from_other_code(
			$copy,
			[
				'post_content' => 'The rewritten text.',
				'post_status'  => 'publish',
			],
		);

		$this->assert_original_is_not_replaced( $original, $copy );

		\remove_all_filters( 'wp_insert_post_empty_content' );

		list( , $address ) = $this->send_edit_form(
			$copy,
			[
				'content'     => 'The rewritten text.',
				'post_status' => 'publish',
			],
		);

		$this->assertStringContainsString( 'post=' . $original->ID . '&dprepublished=1&dpcopy=' . $copy->ID, $address );
		$this->assert_original_is_replaced( $original, 'The rewritten text.' );
		$this->assert_copy_is_kept_as_republished( $copy );
	}

	/**
	 * Tests that "Quick Edit" replaces the original, gets its row of the list back, and that the copy is deleted when the request ends.
	 *
	 * @return void
	 */
	public function test_quick_edit_replaces_the_original() {
		$original = $this->create_original();
		$copy     = $this->store_rewrite_copy_of( $original, [ 'post_content' => 'The rewritten text.' ] );

		$row = $this->save_from_quick_edit( $copy, 'publish' );

		$this->assertStringContainsString( 'id="post-' . $copy->ID . '"', $row );
		$this->assert_original_is_replaced( $original, 'The rewritten text.' );

		$this->end_request();

		$this->assert_copy_is_deleted( $copy, $original );
	}

	/**
	 * Tests that "Bulk edit" of two rewrite copies replaces both originals, and that both copies are deleted when the request ends.
	 *
	 * @return void
	 */
	public function test_bulk_edit_replaces_every_original() {
		$first_original  = $this->create_original();
		$first_copy      = $this->store_rewrite_copy_of( $first_original, [ 'post_content' => 'The first rewritten text.' ] );
		$second_original = $this->create_original();
		$second_copy     = $this->store_rewrite_copy_of( $second_original, [ 'post_content' => 'The second rewritten text.' ] );

		$result = $this->save_from_bulk_edit( [ $first_copy, $second_copy ], 'publish' );

		$this->assertSame( [ $first_copy->ID, $second_copy->ID ], $result['updated'] );
		$this->assert_original_is_replaced( $first_original, 'The first rewritten text.' );
		$this->assert_original_is_replaced( $second_original, 'The second rewritten text.' );

		$this->end_request();

		$this->assertNull( \get_post( $first_copy->ID ) );
		$this->assertNull( \get_post( $second_copy->ID ) );
		$this->assertSame( [], $this->get_marks( $first_original->ID ) );
		$this->assertSame( [], $this->get_marks( $second_original->ID ) );
	}

	/**
	 * Tests that a copy that an ability publishes is there until the ability has run, and is deleted then, and that a copy that was
	 * published before the ability ran is deleted only when the request ends.
	 *
	 * @return void
	 */
	public function test_copy_published_by_an_ability_is_deleted_after_it() {
		$original       = $this->create_original();
		$copy           = $this->store_rewrite_copy_of( $original );
		$other_original = $this->create_original();
		$other_copy     = $this->store_rewrite_copy_of( $other_original );
		$during_ability = null;

		$this->offer_ability(
			'dp-tests/publish',
			function () use ( $copy, &$during_ability ) {
				$this->save_from_other_code(
					$copy,
					[
						'post_content' => 'The rewritten text.',
						'post_status'  => 'publish',
					],
				);
				$during_ability = \get_post( $copy->ID );

				return true;
			},
		);

		$this->save_from_other_code( $other_copy, [ 'post_status' => 'publish' ] );
		$this->announced = [];

		$this->assertTrue( $this->run_ability_of_another_plugin( 'dp-tests/publish' ) );

		$this->assertInstanceOf( WP_Post::class, $during_ability );
		$this->assert_original_is_replaced( $original, 'The rewritten text.' );
		$this->assert_copy_is_deleted( $copy, $original );
		$this->assert_copy_is_kept_as_republished( $other_copy );

		$this->end_request();

		$this->assertNull( \get_post( $other_copy->ID ) );
	}

	/**
	 * Tests that a copy goes back to a draft when WordPress does not store the original, also when an earlier republish of the same copy succeeded, and
	 * that other code is not told that the original was replaced.
	 *
	 * @dataProvider provide_whether_the_copy_was_republished_before
	 *
	 * @param bool $was_republished Whether the copy carries the mark of an earlier republish.
	 *
	 * @return void
	 */
	public function test_copy_is_a_draft_again_when_the_original_is_not_stored( $was_republished ) {
		$original = $this->create_original();
		$copy     = $this->store_rewrite_copy_of( $original );
		if ( $was_republished ) {
			\update_post_meta( $copy->ID, '_dp_has_been_republished', '1' );
		}
		$this->let_wordpress_refuse_to_store( $original );

		$result = $this->save_from_other_code(
			$copy,
			[
				'post_content' => 'The rewritten text.',
				'post_status'  => 'publish',
			],
		);

		$this->end_request();

		$this->assertSame( $copy->ID, $result );
		$this->assert_original_is_not_replaced( $original, $copy );
		$this->assertSame( [ [ 'duplicate_post_before_republish', $copy->ID, $original->ID ] ], $this->announced );
	}

	/**
	 * Provides whether an earlier request republished the copy.
	 *
	 * @return array<string, array{0: bool}>
	 */
	public static function provide_whether_the_copy_was_republished_before() {
		return [
			'the first republish of the copy'  => [ false ],
			'a later republish of the copy'    => [ true ],
		];
	}

	/**
	 * Tests that the classic editor shows an error page when WordPress does not store the original, and that the copy is a draft with the text of the user.
	 *
	 * @return void
	 */
	public function test_classic_editor_shows_an_error_when_the_original_is_not_stored() {
		$original = $this->create_original();
		$copy     = $this->store_rewrite_copy_of( $original );
		$this->let_wordpress_refuse_to_store( $original );

		$this->assertSame( 'An error occurred while republishing the post.', $this->get_message_of_edit_form( $copy, 'publish' ) );

		$this->end_request();

		$this->assert_original_is_not_replaced( $original, $copy );
	}

	/**
	 * Tests that a scheduled rewrite goes back to a draft when WordPress does not store the original at its moment, and is never announced as published.
	 *
	 * @return void
	 */
	public function test_scheduled_copy_is_a_draft_again_when_the_original_is_not_stored() {
		$moment   = \gmdate( 'Y-m-d H:i:s', ( \time() + \DAY_IN_SECONDS ) );
		$original = $this->create_original();
		$copy     = $this->store_rewrite_copy_of(
			$original,
			[
				'post_content'  => 'The rewritten text.',
				'post_status'   => 'future',
				'post_date'     => \get_date_from_gmt( $moment ),
				'post_date_gmt' => $moment,
			],
		);
		$this->let_wordpress_refuse_to_store( $original );
		$this->listen_to_saves();

		$this->let_scheduled_moment_arrive( $copy->ID );

		$this->assert_original_is_not_replaced( $original, $copy );
		$this->assertSame(
			[
				[ 'transition_post_status', $copy->ID, 'future', 'draft' ],
				[ 'save_post', $copy->ID, null, 'draft' ],
				[ 'wp_after_insert_post', $copy->ID, null, 'draft' ],
			],
			$this->get_announced_saves_of( $copy->ID ),
		);
	}

	/**
	 * Tests that a user who may not edit the original gets the same error page from the classic editor for a copy that is published and for one that is scheduled.
	 *
	 * @dataProvider provide_statuses_that_would_replace_the_original
	 *
	 * @param string $status The status that the user chooses.
	 *
	 * @return void
	 */
	public function test_classic_editor_refuses_a_user_who_may_not_edit_the_original( $status ) {
		$original = $this->create_original();
		$copy     = $this->store_rewrite_copy_of( $original, [ 'post_author' => Test_Request::USER_ID ] );

		$this->assertSame( 'You are not allowed to republish this post.', $this->get_message_of_edit_form( $copy, $status ) );

		$this->end_request();

		$this->assert_original_is_not_replaced( $original, $copy );
		$this->assertSame( [], $this->announced );
	}

	/**
	 * Tests that other code goes on when the user may not edit the original, and that the copy is a draft.
	 *
	 * @dataProvider provide_statuses_that_would_replace_the_original
	 *
	 * @param string $status The status that the code gives the copy.
	 *
	 * @return void
	 */
	public function test_other_code_goes_on_for_a_user_who_may_not_edit_the_original( $status ) {
		$moment   = \gmdate( 'Y-m-d H:i:s', ( \time() + \DAY_IN_SECONDS ) );
		$original = $this->create_original();
		$copy     = $this->store_rewrite_copy_of( $original, [ 'post_author' => Test_Request::USER_ID ] );
		$fields   = [
			'post_content' => 'The rewritten text.',
			'post_status'  => $status,
		];
		if ( $status === 'future' ) {
			$fields += [
				'post_date'     => \get_date_from_gmt( $moment ),
				'post_date_gmt' => $moment,
				'edit_date'     => true,
			];
		}

		$this->assertSame( $copy->ID, $this->save_from_other_code( $copy, $fields ) );

		$this->end_request();

		$this->assert_original_is_not_replaced( $original, $copy );
		$this->assertFalse( \wp_next_scheduled( 'publish_future_post', [ $copy->ID ] ) );
		$this->assertSame( [], $this->announced );
	}

	/**
	 * Provides the statuses with which a copy would replace its original, now or later.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function provide_statuses_that_would_replace_the_original() {
		return [
			'the copy is published'            => [ 'publish' ],
			'the copy is published as private' => [ 'private' ],
			'the copy is scheduled'            => [ 'future' ],
		];
	}

	/**
	 * Sends the form of the classic editor for a copy with a new text, and reads the message of the error page.
	 *
	 * @param WP_Post $copy   The rewrite copy.
	 * @param string  $status The status that the user chooses.
	 *
	 * @return string The message, or an empty text when there is no error page.
	 */
	private function get_message_of_edit_form( WP_Post $copy, $status ) {
		$fields = [
			'content'     => 'The rewritten text.',
			'post_status' => $status,
		];
		if ( $status === 'future' ) {
			$moment  = \strtotime( \get_date_from_gmt( \gmdate( 'Y-m-d H:i:s', ( \time() + \DAY_IN_SECONDS ) ) ) );
			$fields += [
				'edit_date' => '1',
				'aa'        => \gmdate( 'Y', $moment ),
				'mm'        => \gmdate( 'm', $moment ),
				'jj'        => \gmdate( 'd', $moment ),
				'hh'        => \gmdate( 'H', $moment ),
				'mn'        => \gmdate( 'i', $moment ),
				'ss'        => \gmdate( 's', $moment ),
			];
		}

		try {
			$this->send_edit_form( $copy, $fields );
		} catch ( WPDieException $error_page ) {
			return $error_page->getMessage();
		}

		return '';
	}

	/**
	 * Checks that the original is published with the text of the copy, at its own address.
	 *
	 * @param WP_Post $original The original.
	 * @param string  $text     The text of the copy.
	 *
	 * @return void
	 */
	private function assert_original_is_replaced( WP_Post $original, $text ) {
		\clean_post_cache( $original->ID );
		$stored = \get_post( $original->ID );

		$this->assertSame( $text, $stored->post_content );
		$this->assertSame( 'publish', $stored->post_status );
		$this->assertSame( $original->post_name, $stored->post_name );
	}

	/**
	 * Checks that the original has its old text, and that the copy is a draft with the new text and without the mark of a republish.
	 *
	 * @param WP_Post $original The original.
	 * @param WP_Post $copy     The rewrite copy.
	 *
	 * @return void
	 */
	private function assert_original_is_not_replaced( WP_Post $original, WP_Post $copy ) {
		\clean_post_cache( $original->ID );
		\clean_post_cache( $copy->ID );

		$this->assertSame( 'The original text.', \get_post( $original->ID )->post_content );
		$this->assertSame( [ '_dp_has_rewrite_republish_copy' => [ (string) $copy->ID ] ], $this->get_marks( $original->ID ) );
		$this->assertSame( 'draft', \get_post( $copy->ID )->post_status );
		$this->assertSame( 'The rewritten text.', \get_post( $copy->ID )->post_content );
		$this->assertArrayNotHasKey( '_dp_has_been_republished', $this->get_marks( $copy->ID ) );
	}

	/**
	 * Checks that a copy still exists and carries the mark of a republish.
	 *
	 * @param WP_Post $copy The rewrite copy.
	 *
	 * @return void
	 */
	private function assert_copy_is_kept_as_republished( WP_Post $copy ) {
		$this->assertSame( 'dp-rewrite-republish', \get_post( $copy->ID )->post_status );
		$this->assertSame( '1', \get_post_meta( $copy->ID, '_dp_has_been_republished', true ) );
	}

	/**
	 * Checks that a copy is gone, and that its original names no copy any more.
	 *
	 * @param WP_Post $copy     The rewrite copy.
	 * @param WP_Post $original The original.
	 *
	 * @return void
	 */
	private function assert_copy_is_deleted( WP_Post $copy, WP_Post $original ) {
		$this->assertNull( \get_post( $copy->ID ) );
		$this->assertSame( [], $this->get_marks( $original->ID ) );
	}

	/**
	 * Publishes a rewrite copy over the REST API without a sign of a program, and checks that the copy is kept with the mark of a republish.
	 *
	 * @param WP_Post $copy The copy.
	 *
	 * @return void
	 */
	private function republish_over_rest_api( WP_Post $copy ) {
		$answer = $this->send_to_rest_api(
			'POST',
			'/wp/v2/posts/' . $copy->ID,
			[
				'content' => 'The rewritten text.',
				'status'  => 'publish',
			],
		);
		$this->end_request();

		$this->assertSame( 200, $answer['status'] );
		$this->assert_copy_is_kept_as_republished( $copy );
	}
}
