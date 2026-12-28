<?php

namespace Yoast\WP\Duplicate_Post\Tests\WP\Regression;

use WP_Post;
use WPDieException;

/**
 * Describes what a Rewrite & Republish stores when it is started, and when it is scheduled.
 *
 * Every test is one wp-admin request of an administrator.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 *
 * @coversNothing
 */
final class Rewrite_Start_Test extends Separate_Request_TestCase {

	use Stored_Rewrites;

	/**
	 * The role of the user who makes the request.
	 *
	 * @return string
	 */
	protected function get_user_role() {
		$roles = [
			'test_post_that_the_user_may_not_edit_is_counted_as_passed_over' => 'author',
			'test_rewrite_needs_no_right_to_create_posts_of_the_post_type'   => 'editor',
		];

		return ( $roles[ $this->getName( false ) ] ?? 'administrator' );
	}

	/**
	 * The settings that were changed before the request.
	 *
	 * @return array<string, mixed>
	 */
	protected function get_stored_settings() {
		if ( $this->getName( false ) === 'test_rewrite_needs_no_right_to_create_posts_of_the_post_type' ) {
			return [ 'duplicate_post_types_enabled' => [ 'post', 'page', 'dp_leaflet' ] ];
		}

		return [];
	}

	/**
	 * The rights that differ from the ones the roles have after the plugin is installed, by role and by name.
	 *
	 * @return array<string, array<string, bool>>
	 */
	protected function get_changed_rights() {
		return [
			'author' => [ 'copy_posts' => true ],
		];
	}

	/**
	 * Tests that a started rewrite stores a copy of the whole post, and the marks that tie the two together.
	 *
	 * @return void
	 */
	public function test_started_rewrite_stores_a_copy_and_its_marks() {
		$original = $this->create_original( 'publish' );

		\wp_update_post(
			\wp_slash(
				[
					'ID'           => $original->ID,
					'post_title'   => 'The original title, with a \\ sign',
					'post_content' => 'The original text, with a \\ sign.',
					'post_excerpt' => 'The original summary, with a \\ sign.',
				],
			),
		);
		\update_post_meta( $original->ID, 'colour', \wp_slash( 'green, with a \\ sign' ) );

		$moment_before = \time();
		$address       = $this->do_bulk_action( 'duplicate_post_bulk_rewrite_republish', 'post', [ $original->ID ] );
		$moment_after  = \time();

		$this->assertSame( \admin_url( 'edit.php?bulk_rewriting=1' ), $address );

		$copy_id = (int) \get_post_meta( $original->ID, '_dp_has_rewrite_republish_copy', true );
		$copy    = \get_post( $copy_id );

		$this->assertInstanceOf( WP_Post::class, $copy );
		$this->assertNotSame( $original->ID, $copy->ID );

		$created = \get_post_meta( $copy->ID, '_dp_creation_date_gmt', true );
		$this->assertMatchesRegularExpression( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $created, 'The moment at which the rewrite started is not stored as a date.' );
		$this->assertGreaterThanOrEqual( $moment_before, \strtotime( $created . ' UTC' ) );
		$this->assertLessThanOrEqual( $moment_after, \strtotime( $created . ' UTC' ) );

		$this->assertSame(
			[
				'title'         => 'The original title, with a \\ sign',
				'content'       => 'The original text, with a \\ sign.',
				'excerpt'       => 'The original summary, with a \\ sign.',
				'status'        => 'draft',
				'slug'          => '',
				'author'        => $original->post_author,
				'date'          => '2020-01-02 03:04:05',
				'tags'          => [ 'old' ],
				'custom fields' => [ 'colour' => [ 'green, with a \\ sign' ] ],
				'marks'         => [
					'_dp_creation_date_gmt'         => [ $created ],
					'_dp_is_rewrite_republish_copy' => [ '1' ],
					'_dp_original'                  => [ (string) $original->ID ],
				],
			],
			$this->describe( $copy ),
		);

		$this->assertSame(
			[ '_dp_has_rewrite_republish_copy' => [ (string) $copy->ID ] ],
			$this->describe( \get_post( $original->ID ) )['marks'],
		);
	}

	/**
	 * Tests that no rewrite is started for a post that cannot be rewritten at that moment.
	 *
	 * @dataProvider provide_posts_that_cannot_be_rewritten
	 *
	 * @param string $kind_of_post The kind of post that is ticked in the list.
	 *
	 * @return void
	 */
	public function test_no_rewrite_is_started_when_it_is_not_possible( $kind_of_post ) {
		$original = $this->create_original( ( $kind_of_post === 'a draft' ) ? 'draft' : 'publish' );
		$copy     = $this->create_rewrite_copy_of( $original, ( $kind_of_post !== 'a draft' ) );
		$ticked   = ( $kind_of_post === 'a rewrite copy' ) ? $copy : $original;

		if ( $kind_of_post === 'a post with a rewrite copy in the trash' ) {
			\wp_trash_post( $copy->ID );
			$this->assertSame( 'trash', \get_post( $copy->ID )->post_status );
		}

		$posts_before = $this->count_posts();
		$marks_before = $this->describe( \get_post( $ticked->ID ) )['marks'];

		$address = $this->do_bulk_action( 'duplicate_post_bulk_rewrite_republish', 'post', [ $ticked->ID ] );

		$this->assertSame( \admin_url( 'edit.php?bulk_rewriting=0' ), $address );
		$this->assertSame( $posts_before, $this->count_posts() );
		$this->assertSame( $marks_before, $this->describe( \get_post( $ticked->ID ) )['marks'] );
	}

	/**
	 * Provides the kinds of post for which no rewrite is started.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function provide_posts_that_cannot_be_rewritten() {
		return [
			'a post that is already being rewritten'    => [ 'a post with a rewrite copy' ],
			'a post whose rewrite copy is in the trash' => [ 'a post with a rewrite copy in the trash' ],
			'a post that is not published'              => [ 'a draft' ],
			'a rewrite copy'                            => [ 'a rewrite copy' ],
		];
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
	 * Tests that a user who may edit the posts of a post type can start a rewrite without the right to create posts of that post type.
	 *
	 * @return void
	 */
	public function test_rewrite_needs_no_right_to_create_posts_of_the_post_type() {
		\register_post_type(
			'dp_leaflet',
			[
				'public'       => true,
				'map_meta_cap' => true,
				'capabilities' => [ 'create_posts' => 'create_dp_leaflets' ],
			],
		);

		$original = $this->create_original( 'publish', 'dp_leaflet' );

		$this->assertTrue( \current_user_can( 'edit_post', $original->ID ) );
		$this->assertFalse( \current_user_can( \get_post_type_object( 'dp_leaflet' )->cap->create_posts ) );

		$address = $this->do_bulk_action( 'duplicate_post_bulk_rewrite_republish', 'dp_leaflet', [ $original->ID ] );

		$this->assertSame( \admin_url( 'edit.php?bulk_rewriting=1' ), $address );

		$copy = \get_post( (int) \get_post_meta( $original->ID, '_dp_has_rewrite_republish_copy', true ) );

		$this->assertInstanceOf( WP_Post::class, $copy );
		$this->assertNotSame( $original->ID, $copy->ID );
		$this->assertSame( 'dp_leaflet', $copy->post_type );
		$this->assertSame( 'draft', $copy->post_status );
		$this->assertSame( [ (string) $original->ID ], $this->get_marks( $copy->ID )['_dp_original'] );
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
	 * Tests that the rewrite copy of a post with a password has that password, and that the original still has it after the republish.
	 *
	 * The settings of the site do not copy the password.
	 *
	 * @return void
	 */
	public function test_password_of_the_original_stays_through_a_rewrite() {
		$original = $this->create_original( 'publish' );
		\wp_update_post(
			[
				'ID'            => $original->ID,
				'post_password' => 'the password',
			],
		);

		$this->do_bulk_action( 'duplicate_post_bulk_rewrite_republish', 'post', [ $original->ID ] );

		$copy = \get_post( (int) \get_post_meta( $original->ID, '_dp_has_rewrite_republish_copy', true ) );

		$this->assertNotSame( $original->ID, $copy->ID );
		$this->assertSame( 'the password', $copy->post_password );

		$moment = \gmdate( 'Y-m-d H:i:s', ( \time() + \DAY_IN_SECONDS ) );
		\wp_update_post(
			[
				'ID'            => $copy->ID,
				'post_title'    => 'The rewritten title',
				'post_status'   => 'future',
				'post_date'     => \get_date_from_gmt( $moment ),
				'post_date_gmt' => $moment,
				'edit_date'     => true,
			],
		);
		$this->let_scheduled_moment_arrive( $copy->ID );

		\clean_post_cache( $original->ID );
		$stored = \get_post( $original->ID );

		$this->assertSame( 'The rewritten title', $stored->post_title );
		$this->assertSame( 'publish', $stored->post_status );
		$this->assertSame( 'the password', $stored->post_password );
	}

	/**
	 * Tests that scheduling a rewrite asks WordPress to publish the copy at that moment, and leaves the original as it is.
	 *
	 * @return void
	 */
	public function test_scheduling_a_rewrite_leaves_the_original_as_it_is() {
		$original = $this->create_original( 'publish' );
		$copy     = $this->create_rewrite_copy_of( $original, true );
		$before   = $this->describe( \get_post( $original->ID ) );
		$moment   = \gmdate( 'Y-m-d H:i:s', ( \time() + \DAY_IN_SECONDS ) );

		\wp_update_post(
			[
				'ID'            => $copy->ID,
				'post_title'    => 'The rewritten title',
				'post_status'   => 'future',
				'post_date'     => \get_date_from_gmt( $moment ),
				'post_date_gmt' => $moment,
				'edit_date'     => true,
			],
		);

		\clean_post_cache( $copy->ID );
		\clean_post_cache( $original->ID );

		$this->assertSame( 'future', \get_post( $copy->ID )->post_status );
		$this->assertSame( 'The rewritten title', \get_post( $copy->ID )->post_title );
		$this->assertSame( \strtotime( $moment . ' GMT' ), \wp_next_scheduled( 'publish_future_post', [ $copy->ID ] ) );
		$this->assertSame( $before, $this->describe( \get_post( $original->ID ) ) );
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

	/**
	 * Stores a draft with the title of a post, as a rewrite copy of that post or as an ordinary draft.
	 *
	 * @param WP_Post $original  The post.
	 * @param bool    $is_marked Whether the draft and the post are marked as belonging together. Without the marks it is an ordinary draft.
	 *
	 * @return WP_Post The draft.
	 */
	private function create_rewrite_copy_of( WP_Post $original, $is_marked ) {
		if ( $is_marked ) {
			return $this->store_rewrite_copy_of( $original );
		}

		return self::factory()->post->create_and_get(
			[
				'post_title'  => 'The original title',
				'post_status' => 'draft',
				'post_author' => $original->post_author,
			],
		);
	}

	/**
	 * Counts the posts of the site, whatever their status.
	 *
	 * @return int
	 */
	private function count_posts() {
		return \array_sum( (array) \wp_count_posts( 'post' ) );
	}

	/**
	 * Describes what is stored for a post.
	 *
	 * @param WP_Post $post The post.
	 *
	 * @return array<string, mixed>
	 */
	private function describe( WP_Post $post ) {
		$fields = [];
		$marks  = [];
		foreach ( \array_keys( \get_post_meta( $post->ID ) ) as $name ) {
			if ( \strpos( $name, '_dp_' ) === 0 ) {
				$marks[ $name ] = \get_post_meta( $post->ID, $name, false );
			}
			elseif ( \strpos( $name, '_' ) !== 0 ) {
				$fields[ $name ] = \get_post_meta( $post->ID, $name, false );
			}
		}

		\ksort( $fields, \SORT_STRING );
		\ksort( $marks, \SORT_STRING );

		return [
			'title'         => $post->post_title,
			'content'       => $post->post_content,
			'excerpt'       => $post->post_excerpt,
			'status'        => $post->post_status,
			'slug'          => $post->post_name,
			'author'        => $post->post_author,
			'date'          => $post->post_date,
			'tags'          => \wp_get_object_terms( $post->ID, 'post_tag', [ 'fields' => 'names' ] ),
			'custom fields' => $fields,
			'marks'         => $marks,
		];
	}
}
