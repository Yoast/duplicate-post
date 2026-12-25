<?php

namespace Yoast\WP\Duplicate_Post\Tests\WP\Regression;

use WP_Post;
use WPDieException;

/**
 * Describes when a rewrite copy is deleted, and when the original is free to be rewritten again.
 *
 * Every test is one wp-admin request of an administrator.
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
	 * Tests that a copy that got stuck halfway a republish is deleted when its original is opened for editing.
	 *
	 * @dataProvider provide_copies_of_an_opened_original
	 *
	 * @param string $status     The status of the rewrite copy.
	 * @param bool   $is_deleted Whether the copy is deleted.
	 *
	 * @return void
	 */
	public function test_stuck_copy_is_deleted_when_its_original_is_opened( $status, $is_deleted ) {
		$moment   = \gmdate( 'Y-m-d H:i:s', ( \time() + \DAY_IN_SECONDS ) );
		$original = $this->create_original();
		$copy     = $this->store_rewrite_copy_of(
			$original,
			[
				'post_status'   => $status,
				'post_date'     => \get_date_from_gmt( $moment ),
				'post_date_gmt' => $moment,
			],
		);

		$this->assertSame( $status, $copy->post_status );

		$this->open_edit_screen( $original );

		$this->assertSame( $is_deleted, ( \get_post( $copy->ID ) === null ) );
		$this->assertSame( $is_deleted, ( $this->get_marks( $original->ID ) === [] ) );
		$this->assertSame( ( $is_deleted ) ? [ [ $copy->ID, $original->ID ] ] : [], $this->announced );
	}

	/**
	 * Provides rewrite copies in different statuses.
	 *
	 * @return array<string, array{0: string, 1: bool}>
	 */
	public static function provide_copies_of_an_opened_original() {
		return [
			'a copy that got stuck halfway a republish' => [ 'dp-rewrite-republish', true ],
			'a copy that is still being written'        => [ 'draft', false ],
			'a copy that is scheduled'                  => [ 'future', false ],
		];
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
}
