<?php

namespace Yoast\WP\Duplicate_Post\Tests\WP\Regression;

use WP_Post;

/**
 * Describes what a Rewrite & Republish stores when it is started, and when it is scheduled.
 *
 * The classes `Rewrite_Start_Bulk_Test` and `Rewrite_Start_Route_Test` run these tests: the first with the rewrites started
 * by the bulk action "Rewrite & Republish" on a wp-admin page, the second with the rewrites started by a request to the
 * REST route of the plugin.
 *
 * @coversNothing
 */
abstract class Rewrite_Start_TestCase extends Separate_Request_TestCase {

	use Stored_Rewrites;

	/**
	 * Asks the plugin to start a rewrite of a post, in the way of the test class, and checks the form of the answer.
	 *
	 * @param WP_Post $post The post.
	 *
	 * @return bool Whether the answer says that the rewrite was started.
	 */
	abstract protected function ask_to_start_rewrite( WP_Post $post );

	/**
	 * The role of the user who makes the request.
	 *
	 * @return string
	 */
	protected function get_user_role() {
		return ( $this->getName( false ) === 'test_rewrite_needs_no_right_to_create_posts_of_the_post_type' ) ? 'editor' : 'administrator';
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
		$copy          = $this->start_rewrite( $original );
		$moment_after  = \time();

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
	 * @param string $kind_of_post The kind of post.
	 *
	 * @return void
	 */
	public function test_no_rewrite_is_started_when_it_is_not_possible( $kind_of_post ) {
		$original = $this->create_original( ( $kind_of_post === 'a draft' ) ? 'draft' : 'publish' );
		$copy     = $this->create_rewrite_copy_of( $original, ( $kind_of_post !== 'a draft' ) );
		$post     = ( $kind_of_post === 'a rewrite copy' ) ? $copy : $original;

		if ( $kind_of_post === 'a post with a rewrite copy in the trash' ) {
			\wp_trash_post( $copy->ID );
			$this->assertSame( 'trash', \get_post( $copy->ID )->post_status );
		}

		$posts_before = $this->count_posts();
		$marks_before = $this->describe( \get_post( $post->ID ) )['marks'];

		$this->assertFalse( $this->ask_to_start_rewrite( $post ) );
		$this->assertSame( $posts_before, $this->count_posts() );
		$this->assertSame( $marks_before, $this->describe( \get_post( $post->ID ) )['marks'] );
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

		$copy = $this->start_rewrite( $original );

		$this->assertSame( 'dp_leaflet', $copy->post_type );
		$this->assertSame( 'draft', $copy->post_status );
		$this->assertSame( [ (string) $original->ID ], $this->get_marks( $copy->ID )['_dp_original'] );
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

		$copy = $this->start_rewrite( $original );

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
		$copy     = $this->start_rewrite( $original );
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
	 * Starts a rewrite of a post in the way of the test class, and reads the rewrite copy from the database.
	 *
	 * @param WP_Post $original The post.
	 *
	 * @return WP_Post The rewrite copy.
	 */
	private function start_rewrite( WP_Post $original ) {
		$this->assertTrue( $this->ask_to_start_rewrite( $original ), 'No rewrite was started.' );

		$copy = \get_post( (int) \get_post_meta( $original->ID, '_dp_has_rewrite_republish_copy', true ) );

		$this->assertInstanceOf( WP_Post::class, $copy );
		$this->assertNotSame( $original->ID, $copy->ID );

		return $copy;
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
	protected function count_posts() {
		return \array_sum( (array) \wp_count_posts( 'post' ) );
	}

	/**
	 * Describes what is stored for a post.
	 *
	 * @param WP_Post $post The post.
	 *
	 * @return array<string, mixed>
	 */
	protected function describe( WP_Post $post ) {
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
