<?php

namespace Yoast\WP\Duplicate_Post\Tests\WP\Regression;

use WP_Post;
use WPDieException;

/**
 * Describes when a rewrite copy is deleted, and when the original is free to be rewritten again.
 *
 * Every test is one wp-admin request, of an administrator unless the test says otherwise.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 *
 * @coversNothing
 */
final class Rewrite_Clean_Up_Test extends Separate_Request_TestCase {

	use Stored_Rewrites;

	/**
	 * What the plugin told other code about the end of a rewrite: the copy and the original.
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
		return ( \strpos( $this->getName( false ), 'user_who_may_not_edit' ) !== false ) ? 'author' : 'administrator';
	}

	/**
	 * Listens to what the plugin tells other code about the end of a rewrite.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		\add_action(
			'duplicate_post_after_rewriting',
			function ( $copy_id, $original_id ) {
				$this->announced[] = [ $copy_id, $original_id ];
			},
			10,
			2,
		);
	}

	/**
	 * Tests what happens to a rewrite copy when the editor goes back to the original after a republish.
	 *
	 * @dataProvider provide_returns_to_the_original
	 *
	 * @param bool $was_republished Whether the copy is marked as republished.
	 * @param bool $has_valid_check Whether the address carries the check that the plugin gave it.
	 * @param bool $is_deleted      Whether the copy is deleted.
	 *
	 * @return void
	 */
	public function test_republished_copy_is_deleted_when_the_editor_returns_to_the_original( $was_republished, $has_valid_check, $is_deleted ) {
		$original = $this->create_original();
		$copy     = $this->store_rewrite_copy_of( $original, [ 'post_status' => 'draft' ] );

		if ( $was_republished ) {
			\update_post_meta( $copy->ID, '_dp_has_been_republished', '1' );
		}

		$was_refused = false;
		try {
			$this->open_edit_screen(
				$original,
				[
					'dprepublished' => '1',
					'dpcopy'        => (string) $copy->ID,
					'dpnonce'       => ( $has_valid_check ) ? \wp_create_nonce( 'dp-republish' ) : 'not-the-check',
				],
			);
		} catch ( WPDieException $refusal ) {
			$was_refused = true;
		}

		$this->assertSame( ! $is_deleted, $was_refused );
		$this->assertSame( $is_deleted, ( \get_post( $copy->ID ) === null ) );
		$this->assertSame( $is_deleted, ( $this->get_marks( $original->ID ) === [] ) );
		$this->assertSame( ( $is_deleted ) ? [ [ $copy->ID, $original->ID ] ] : [], $this->announced );
	}

	/**
	 * Provides the ways in which the editor goes back to the original.
	 *
	 * @return array<string, array{0: bool, 1: bool, 2: bool}>
	 */
	public static function provide_returns_to_the_original() {
		return [
			'after a republish'                         => [ true, true, true ],
			'for a copy that was not republished'       => [ false, true, false ],
			'without the check that the plugin gave'    => [ true, false, false ],
		];
	}

	/**
	 * Tests that the page of the original shows no error when the copy was deleted before the editor goes back.
	 *
	 * @return void
	 */
	public function test_return_to_the_original_after_the_copy_was_deleted() {
		$original = $this->create_original();
		$copy     = $this->store_rewrite_copy_of( $original );
		\wp_delete_post( $copy->ID, true );

		$this->open_edit_screen(
			$original,
			[
				'dprepublished' => '1',
				'dpcopy'        => (string) $copy->ID,
				'dpnonce'       => \wp_create_nonce( 'dp-republish' ),
			],
		);

		$this->assertSame( [], $this->get_marks( $original->ID ) );
		$this->assertSame( [], $this->announced );
	}

	/**
	 * Tests that the address to which the editor goes back deletes nothing when it names a copy of another post, or a post that is no rewrite copy.
	 *
	 * @dataProvider provide_posts_that_do_not_belong_to_the_original
	 *
	 * @param bool $is_rewrite_copy Whether the post in the address is a rewrite copy, of another post. If not, it is an ordinary copy of the opened post.
	 *
	 * @return void
	 */
	public function test_return_with_a_post_that_does_not_belong_to_the_original_deletes_nothing( $is_rewrite_copy ) {
		$opened = $this->create_original();
		$other  = $this->create_original();
		$copy   = $this->store_rewrite_copy_of( ( $is_rewrite_copy ) ? $other : $opened );
		\update_post_meta( $copy->ID, '_dp_has_been_republished', '1' );

		if ( ! $is_rewrite_copy ) {
			\delete_post_meta( $copy->ID, '_dp_is_rewrite_republish_copy' );
			\delete_post_meta( $opened->ID, '_dp_has_rewrite_republish_copy' );
		}

		$marks_of_other = $this->get_marks( $other->ID );

		$this->return_to_the_original( $opened, $copy );

		$this->assertInstanceOf( WP_Post::class, \get_post( $copy->ID ) );
		$this->assertSame( $marks_of_other, $this->get_marks( $other->ID ) );
		$this->assertSame( [], $this->announced );
	}

	/**
	 * Provides posts that do not belong to the original in the address.
	 *
	 * @return array<string, array{0: bool}>
	 */
	public static function provide_posts_that_do_not_belong_to_the_original() {
		return [
			'the rewrite copy of another post' => [ true ],
			'an ordinary copy'                 => [ false ],
		];
	}

	/**
	 * Tests that the address to which the editor goes back deletes nothing for a user who may not edit the original.
	 *
	 * @return void
	 */
	public function test_return_by_a_user_who_may_not_edit_the_original_deletes_nothing() {
		$original = $this->create_original();
		$copy     = $this->store_rewrite_copy_of( $original, [ 'post_status' => 'dp-rewrite-republish' ] );
		\update_post_meta( $copy->ID, '_dp_has_been_republished', '1' );

		$this->assertFalse( \current_user_can( 'edit_post', $original->ID ) );

		$this->return_to_the_original( $original, $copy );

		$this->assertInstanceOf( WP_Post::class, \get_post( $copy->ID ) );
		$this->assertSame( [ '_dp_has_rewrite_republish_copy' => [ (string) $copy->ID ] ], $this->get_marks( $original->ID ) );
		$this->assertSame( [], $this->announced );
	}

	/**
	 * Opens the original at the address to which the editor goes back after a republish.
	 *
	 * @param WP_Post $original The original.
	 * @param WP_Post $copy     The copy that the address names.
	 *
	 * @return void
	 */
	private function return_to_the_original( WP_Post $original, WP_Post $copy ) {
		$this->open_edit_screen(
			$original,
			[
				'dprepublished' => '1',
				'dpcopy'        => (string) $copy->ID,
				'dpnonce'       => \wp_create_nonce( 'dp-republish' ),
			],
		);
	}

	/**
	 * Tests that a user who may not edit the original changes nothing by opening its address.
	 *
	 * @dataProvider provide_whether_the_copy_was_republished
	 *
	 * @param bool $was_republished Whether the copy is marked as republished.
	 *
	 * @return void
	 */
	public function test_copy_stays_as_it_is_for_a_user_who_may_not_edit_the_original( $was_republished ) {
		$original = $this->create_original();
		$copy     = $this->store_rewrite_copy_of( $original, [ 'post_status' => 'dp-rewrite-republish' ] );
		if ( $was_republished ) {
			\update_post_meta( $copy->ID, '_dp_has_been_republished', '1' );
		}

		$this->assertFalse( \current_user_can( 'edit_post', $original->ID ) );

		$this->open_edit_screen( $original );

		$this->assertInstanceOf( WP_Post::class, \get_post( $copy->ID ) );
		$this->assertSame( 'dp-rewrite-republish', \get_post( $copy->ID )->post_status );
		$this->assertSame( [], $this->announced );
	}

	/**
	 * Provides whether a copy was republished.
	 *
	 * @return array<string, array{0: bool}>
	 */
	public static function provide_whether_the_copy_was_republished() {
		return [
			'a copy that was republished and stayed behind' => [ true ],
			'a copy whose text never reached the original' => [ false ],
		];
	}

	/**
	 * Tests what happens to a rewrite copy when its original is opened for editing: a copy that was republished is deleted, and
	 * a copy that got stuck before its text reached the original is a draft again.
	 *
	 * @dataProvider provide_copies_of_an_opened_original
	 *
	 * @param string $status          The status of the rewrite copy.
	 * @param bool   $was_republished Whether the copy is marked as republished.
	 * @param string $expected_status The status of the copy afterwards. An empty text when the copy is deleted.
	 *
	 * @return void
	 */
	public function test_stuck_copy_is_deleted_when_its_original_is_opened( $status, $was_republished, $expected_status ) {
		$moment   = \gmdate( 'Y-m-d H:i:s', ( \time() + \DAY_IN_SECONDS ) );
		$original = $this->create_original();
		$copy     = $this->store_rewrite_copy_of(
			$original,
			[
				'post_content'  => 'The rewritten text.',
				'post_status'   => $status,
				'post_date'     => \get_date_from_gmt( $moment ),
				'post_date_gmt' => $moment,
			],
		);
		if ( $was_republished ) {
			\update_post_meta( $copy->ID, '_dp_has_been_republished', '1' );
		}

		$this->assertSame( $status, $copy->post_status );

		$this->open_edit_screen( $original );

		$stored     = \get_post( $copy->ID );
		$is_deleted = ( $expected_status === '' );

		$this->assertSame( $is_deleted, ( $stored === null ) );
		$this->assertSame( $is_deleted, ( $this->get_marks( $original->ID ) === [] ) );
		$this->assertSame( ( $is_deleted ) ? [ [ $copy->ID, $original->ID ] ] : [], $this->announced );

		if ( ! $is_deleted ) {
			$this->assertSame( $expected_status, $stored->post_status );
			$this->assertSame( 'The rewritten text.', $stored->post_content );
		}
	}

	/**
	 * Provides rewrite copies in different statuses.
	 *
	 * @return array<string, array{0: string, 1: bool, 2: string}>
	 */
	public static function provide_copies_of_an_opened_original() {
		return [
			'a copy that was republished and stayed behind' => [ 'dp-rewrite-republish', true, '' ],
			'a private copy that was republished and stayed behind' => [ 'private', true, '' ],
			'a copy whose text never reached the original' => [ 'dp-rewrite-republish', false, 'draft' ],
			'a copy that is still being written'           => [ 'draft', false, 'draft' ],
			'a copy that is scheduled'                     => [ 'future', false, 'future' ],
		];
	}

	/**
	 * Tests that of two rewrite copies of a post, the one that the post does not name goes to the trash when it is opened in the editor, and only then.
	 *
	 * @dataProvider provide_opened_copies
	 *
	 * @param bool                  $is_extra   Whether the opened copy is the one that the post does not name.
	 * @param array<string, string> $query      What the address of the screen carries besides the post and the action "edit".
	 * @param bool                  $is_trashed Whether the opened copy goes to the trash.
	 *
	 * @return void
	 */
	public function test_extra_copy_goes_to_the_trash_when_it_is_opened( $is_extra, array $query, $is_trashed ) {
		$original = $this->create_original();
		$extra    = $this->store_rewrite_copy_of( $original );
		$named    = $this->store_rewrite_copy_of( $original );

		$this->open_edit_screen( ( $is_extra ) ? $extra : $named, $query );

		$this->assertSame( ( $is_trashed ) ? 'trash' : 'draft', \get_post( $extra->ID )->post_status );
		$this->assertSame( 'draft', \get_post( $named->ID )->post_status );
		$this->assertSame( [ '_dp_has_rewrite_republish_copy' => [ (string) $named->ID ] ], $this->get_marks( $original->ID ) );
		$this->assertSame( [], $this->announced );
	}

	/**
	 * Provides the ways to open one of two rewrite copies of a post.
	 *
	 * @return array<string, array{0: bool, 1: array<string, string>, 2: bool}>
	 */
	public static function provide_opened_copies() {
		return [
			'the copy that the post does not name' => [ true, [], true ],
			'the copy that the post names'         => [ false, [], false ],
			'the second request of the block editor for the copy that the post does not name' => [ true, [ 'meta-box-loader' => '1' ], false ],
		];
	}

	/**
	 * Tests that a rewrite copy that its original does not name stays when the other copy does not exist any more.
	 *
	 * @return void
	 */
	public function test_extra_copy_stays_when_the_other_copy_is_gone() {
		$original = $this->create_original();
		$extra    = $this->store_rewrite_copy_of( $original );
		$named    = $this->store_rewrite_copy_of( $original );
		\wp_delete_post( $named->ID, true );

		$this->open_edit_screen( $extra );

		$this->assertSame( 'draft', \get_post( $extra->ID )->post_status );
	}

	/**
	 * Tests that an extra rewrite copy goes to the trash when the copy that the post names was republished and is still there.
	 *
	 * @return void
	 */
	public function test_extra_copy_goes_to_the_trash_when_the_other_copy_was_republished() {
		$original = $this->create_original();
		$extra    = $this->store_rewrite_copy_of( $original );
		$named    = $this->store_rewrite_copy_of( $original, [ 'post_status' => 'dp-rewrite-republish' ] );
		\update_post_meta( $named->ID, '_dp_has_been_republished', '1' );

		$this->open_edit_screen( $extra );

		$this->assertSame( 'trash', \get_post( $extra->ID )->post_status );
		$this->assertSame( 'dp-rewrite-republish', \get_post( $named->ID )->post_status );
	}

	/**
	 * Tests that an extra rewrite copy stays when the copy that the post names is in the trash.
	 *
	 * @return void
	 */
	public function test_extra_copy_stays_when_the_other_copy_is_in_the_trash() {
		$original = $this->create_original();
		$extra    = $this->store_rewrite_copy_of( $original );
		$named    = $this->store_rewrite_copy_of( $original );
		\wp_trash_post( $named->ID );

		$this->open_edit_screen( $extra );

		$this->assertSame( 'draft', \get_post( $extra->ID )->post_status );
		$this->assertSame( 'trash', \get_post( $named->ID )->post_status );
	}

	/**
	 * Tests that a user who may not edit an extra rewrite copy does not send it to the trash by opening its address.
	 *
	 * @return void
	 */
	public function test_extra_copy_stays_for_a_user_who_may_not_edit_it() {
		$original = $this->create_original();
		$extra    = $this->store_rewrite_copy_of( $original );
		$this->store_rewrite_copy_of( $original );

		$this->assertFalse( \current_user_can( 'edit_post', $extra->ID ) );

		$this->open_edit_screen( $extra );

		$this->assertSame( 'draft', \get_post( $extra->ID )->post_status );
	}

	/**
	 * Tests that deleting an older rewrite copy by hand leaves the mark of the original that names the newer copy.
	 *
	 * @return void
	 */
	public function test_deleting_an_older_copy_leaves_the_mark_of_the_newer_copy() {
		$original = $this->create_original();
		$older    = $this->store_rewrite_copy_of( $original );
		$newer    = $this->store_rewrite_copy_of( $original );

		\wp_delete_post( $older->ID, true );

		$this->assertNull( \get_post( $older->ID ) );
		$this->assertSame( [ '_dp_has_rewrite_republish_copy' => [ (string) $newer->ID ] ], $this->get_marks( $original->ID ) );
	}

	/**
	 * Tests that opening a rewrite copy for editing deletes nothing.
	 *
	 * @return void
	 */
	public function test_opening_the_copy_itself_deletes_nothing() {
		$original = $this->create_original();
		$copy     = $this->store_rewrite_copy_of( $original, [ 'post_status' => 'dp-rewrite-republish' ] );

		$this->open_edit_screen( $copy );

		$this->assertInstanceOf( WP_Post::class, \get_post( $copy->ID ) );
		$this->assertSame( [], $this->announced );
	}

	/**
	 * Tests that the original is free to be rewritten again once its copy is deleted by hand, and not while the copy is in the trash.
	 *
	 * @dataProvider provide_ways_to_delete_a_copy
	 *
	 * @param bool $is_for_good Whether the copy is deleted for good, and not moved to the trash.
	 *
	 * @return void
	 */
	public function test_original_is_free_again_after_its_copy_is_deleted_by_hand( $is_for_good ) {
		$original = $this->create_original();
		$copy     = $this->store_rewrite_copy_of( $original );
		$other    = $this->create_original();
		$this->store_rewrite_copy_of( $other );

		$marks_of_other = $this->get_marks( $other->ID );

		\wp_delete_post( $copy->ID, $is_for_good );

		$this->assertSame(
			( $is_for_good ) ? [] : [ '_dp_has_rewrite_republish_copy' => [ (string) $copy->ID ] ],
			$this->get_marks( $original->ID ),
		);
		$this->assertSame( $marks_of_other, $this->get_marks( $other->ID ) );
	}

	/**
	 * Provides the two ways to delete a post by hand.
	 *
	 * @return array<string, array{0: bool}>
	 */
	public static function provide_ways_to_delete_a_copy() {
		return [
			'the copy is deleted for good'       => [ true ],
			'the copy is moved to the trash'     => [ false ],
		];
	}

	/**
	 * Tests that wp-admin offers the link "Rewrite & Republish" in the list of posts, and shows no notice about a rewrite copy in the classic editor,
	 * when the mark of the post does not name a rewrite copy of that post. A rewrite copy in the trash still counts.
	 *
	 * @dataProvider provide_rewrite_copies_that_wp_admin_shows
	 *
	 * @param string $named           What the mark names: "a draft" or "a copy in the trash" for a rewrite copy of the post, or something else.
	 * @param bool   $is_link_shown   Whether the list of posts shows the link.
	 * @param string $expected_notice The start of the notice in the classic editor. An empty text when there is no notice about a rewrite copy.
	 *
	 * @return void
	 */
	public function test_wp_admin_shows_whether_there_is_a_rewrite_copy( $named, $is_link_shown, $expected_notice ) {
		$original = $this->create_original();

		if ( $named === 'a draft' ) {
			$this->store_rewrite_copy_of( $original );
		}
		elseif ( $named === 'a copy in the trash' ) {
			\wp_trash_post( $this->store_rewrite_copy_of( $original )->ID );
		}
		else {
			$this->store_mark_that_names( $original, $named );
		}

		// The Classic Editor plugin switches the block editor off in the same way.
		\add_filter( 'use_block_editor_for_post_type', '__return_false' );
		$GLOBALS['post'] = $original;

		$row_links = $this->get_row_links( $original );
		$notices   = $this->get_admin_notices( 'post' );

		$this->assertSame(
			[
				'link'   => $is_link_shown,
				'notice' => ( $expected_notice !== '' ),
			],
			[
				'link'   => \in_array( 'rewrite', $row_links, true ),
				'notice' => ( \strpos( $notices, 'duplicate of this post' ) !== false ),
			],
		);
		if ( $expected_notice !== '' ) {
			$this->assertStringContainsString( $expected_notice, $notices );
		}
	}

	/**
	 * Provides what the mark of a post names, and what wp-admin shows for that post.
	 *
	 * @return array<string, array{0: string, 1: bool, 2: string}>
	 */
	public static function provide_rewrite_copies_that_wp_admin_shows() {
		return [
			'a rewrite copy that is a draft'              => [ 'a draft', false, 'A duplicate of this post was made.' ],
			'a rewrite copy in the trash'                 => [ 'a copy in the trash', false, 'a duplicate of this post already exists in the trash.' ],
			'a rewrite copy that does not exist any more' => [ 'no post', true, '' ],
			'an unrelated post'                           => [ 'an unrelated post', true, '' ],
			'a rewrite copy of another post'              => [ 'a rewrite copy of another post', true, '' ],
		];
	}
}
