<?php

namespace Yoast\WP\Duplicate_Post\Tests\WP\Regression;

use WP_Post;

/**
 * Describes what happens when the moment arrives for which a Rewrite & Republish was scheduled.
 *
 * Every test is one request of the scheduler of WordPress: no wp-admin code is loaded and
 * nobody is logged in. The scheduled rewrite copy is stored the way the plugin stores one,
 * so that no test needs wp-admin to make it.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 *
 * @coversNothing
 */
final class Scheduled_Republish_Test extends Separate_Request_TestCase {

	use Stored_Rewrites;

	/**
	 * What the plugin told other code during the request: the name of each hook and the posts it was about.
	 *
	 * @var array<int, array<int, mixed>>
	 */
	private $announced = [];

	/**
	 * The kind of request.
	 *
	 * @return string
	 */
	protected function get_request_kind() {
		return Test_Request::SCHEDULER;
	}

	/**
	 * The role of the user who makes the request: nobody is logged in.
	 *
	 * @return string
	 */
	protected function get_user_role() {
		return '';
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
	 * Tests that the rewrite replaces the original when its moment arrives, and that the copy is gone afterwards.
	 *
	 * @return void
	 */
	public function test_rewrite_replaces_the_original_when_its_moment_arrives() {
		$original = $this->create_original();
		$copy     = $this->create_scheduled_rewrite_of( $original );

		$moment = $this->let_scheduled_moment_arrive( $copy->ID );

		\clean_post_cache( $original->ID );
		$stored = \get_post( $original->ID );

		$this->assertSame(
			[
				'title'         => 'The rewritten title, with a \\ sign',
				'content'       => 'The rewritten text, with a \\ sign. <iframe src="https://example.org/video"></iframe>',
				'excerpt'       => 'The rewritten summary, with a \\ sign.',
				'status'        => 'publish',
				'slug'          => 'the-original-address',
				'author'        => $original->post_author,
				'date'          => $moment,
				'date GMT'      => \get_gmt_from_date( $moment ),
				'tags'          => [ 'fresh' ],
				'custom fields' => [ 'colour' => [ 'blue, with a \\ sign' ] ],
				'marks'         => [],
				'revisions'     => 0,
			],
			[
				'title'         => $stored->post_title,
				'content'       => $stored->post_content,
				'excerpt'       => $stored->post_excerpt,
				'status'        => $stored->post_status,
				'slug'          => $stored->post_name,
				'author'        => $stored->post_author,
				'date'          => $stored->post_date,
				'date GMT'      => $stored->post_date_gmt,
				'tags'          => \wp_get_object_terms( $original->ID, 'post_tag', [ 'fields' => 'names' ] ),
				'custom fields' => $this->get_custom_fields( $original->ID, false ),
				'marks'         => $this->get_custom_fields( $original->ID, true ),
				'revisions'     => \count( \wp_get_post_revisions( $original->ID ) ),
			],
		);

		$this->assertNull( \get_post( $copy->ID ), 'The rewrite copy still exists.' );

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
		$copy     = $this->create_scheduled_rewrite_of( $original );
		\delete_post_meta( $copy->ID, 'colour' );
		\wp_set_object_terms( $copy->ID, [], 'post_tag' );

		$this->assertSame( [], \get_post_meta( $copy->ID, 'colour', false ) );
		$this->assertSame( [], \wp_get_object_terms( $copy->ID, 'post_tag', [ 'fields' => 'names' ] ) );

		if ( $is_tag_restored ) {
			$this->keep_the_tags_of_the_original();
		}

		$this->let_scheduled_moment_arrive( $copy->ID );
		\clean_post_cache( $original->ID );

		$this->assertSame( 'The rewritten title, with a \\ sign', \get_post( $original->ID )->post_title );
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
	 * Tests that WordPress cleans the text of a post again after the rewrite replaced the original.
	 *
	 * @return void
	 */
	public function test_text_of_other_posts_is_cleaned_again_afterwards() {
		$copy = $this->create_scheduled_rewrite_of( $this->create_original() );

		$this->let_scheduled_moment_arrive( $copy->ID );

		$other = self::factory()->post->create_and_get( [ 'post_content' => 'Text. <iframe src="https://example.org/video"></iframe>' ] );

		$this->assertSame( 'Text. ', $other->post_content );
	}

	/**
	 * Tests that a scheduled rewrite whose original was deleted ends in the trash when its moment arrives, and is never announced as published.
	 *
	 * @return void
	 */
	public function test_rewrite_of_a_deleted_original_ends_in_the_trash() {
		$original = $this->create_original();
		$copy     = $this->create_scheduled_rewrite_of( $original );

		\wp_delete_post( $original->ID, true );
		$this->announced = [];
		$this->listen_to_saves();

		$this->let_scheduled_moment_arrive( $copy->ID );

		\clean_post_cache( $copy->ID );

		$this->assertSame( 'trash', \get_post( $copy->ID )->post_status );
		$this->assertSame( [ [ 'duplicate_post_after_rewriting', $copy->ID, null ] ], $this->announced );
		$this->assertSame(
			[
				[ 'transition_post_status', $copy->ID, 'future', 'trash' ],
				[ 'save_post', $copy->ID, null, 'trash' ],
				[ 'wp_after_insert_post', $copy->ID, null, 'trash' ],
			],
			$this->get_announced_saves_of( $copy->ID ),
		);
	}

	/**
	 * Tests that WordPress tells other code that the original was updated, one time, and nothing about the rewrite copy.
	 *
	 * @dataProvider provide_post_types
	 *
	 * @param string $post_type The post type.
	 *
	 * @return void
	 */
	public function test_only_the_original_is_announced( $post_type ) {
		$original = $this->create_original( 'publish', $post_type );
		$copy     = $this->create_scheduled_rewrite_of( $original );
		$this->listen_to_saves();

		$this->let_scheduled_moment_arrive( $copy->ID );

		$this->assertSame(
			[
				[ 'transition_post_status', $original->ID, 'publish', 'publish' ],
				[ 'publish_' . $post_type, $original->ID, null, 'publish' ],
				[ 'save_post', $original->ID, null, 'publish' ],
				[ 'wp_after_insert_post', $original->ID, null, 'publish' ],
			],
			$this->announced_saves,
		);
		$this->assertSame( 'The rewritten title, with a \\ sign', \get_post( $original->ID )->post_title );
		$this->assertNull( \get_post( $copy->ID ), 'The rewrite copy still exists.' );
	}

	/**
	 * Provides the post types of WordPress that can be rewritten.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function provide_post_types() {
		return [
			'a post' => [ 'post' ],
			'a page' => [ 'page' ],
		];
	}

	/**
	 * Tests that the rewrite copy stays scheduled and that WordPress sets the timer again when the timer runs before the moment.
	 *
	 * @return void
	 */
	public function test_timer_that_runs_too_early_is_set_again() {
		$original = $this->create_original();
		$copy     = $this->create_scheduled_rewrite_of( $original );
		\wp_clear_scheduled_hook( 'publish_future_post', [ $copy->ID ] );
		$this->listen_to_saves();

		$this->run_timer_of_scheduled_post( $copy->ID );

		\clean_post_cache( $original->ID );
		\clean_post_cache( $copy->ID );

		$this->assertSame( \strtotime( $copy->post_date_gmt . ' GMT' ), \wp_next_scheduled( 'publish_future_post', [ $copy->ID ] ) );
		$this->assertSame( 'future', \get_post( $copy->ID )->post_status );
		$this->assertSame( 'The original title', \get_post( $original->ID )->post_title );
		$this->assertSame( [], $this->announced );
		$this->assertSame( [], $this->announced_saves );
	}

	/**
	 * Tests that nothing happens when the timer runs for a rewrite copy that is a draft with a date in the past.
	 *
	 * @return void
	 */
	public function test_timer_leaves_a_draft_alone() {
		$original = $this->create_original();
		$copy     = $this->store_rewrite_copy_of(
			$original,
			[
				'post_title'    => 'The rewritten title',
				'post_date'     => '2021-01-02 03:04:05',
				'post_date_gmt' => \get_gmt_from_date( '2021-01-02 03:04:05' ),
			],
		);
		$this->listen_to_saves();

		$this->run_timer_of_scheduled_post( $copy->ID );

		\clean_post_cache( $original->ID );
		\clean_post_cache( $copy->ID );

		$this->assertSame( 'draft', \get_post( $copy->ID )->post_status );
		$this->assertSame( 'The original title', \get_post( $original->ID )->post_title );
		$this->assertSame( [], $this->announced );
		$this->assertSame( [], $this->announced_saves );
	}

	/**
	 * Tests that the rewrite replaces the original as well when other code publishes the rewrite copy without the timer of WordPress.
	 *
	 * WordPress announces the rewrite copy as published in this case, before the plugin can act.
	 *
	 * @return void
	 */
	public function test_rewrite_that_other_code_publishes_without_the_timer_replaces_the_original() {
		$original = $this->create_original();
		$copy     = $this->create_scheduled_rewrite_of( $original );
		$this->move_scheduled_moment_to_the_past( $copy->ID );
		$this->listen_to_saves();

		\wp_publish_post( $copy->ID );

		\clean_post_cache( $original->ID );

		$this->assertSame( 'The rewritten title, with a \\ sign', \get_post( $original->ID )->post_title );
		$this->assertSame( 'publish', \get_post( $original->ID )->post_status );
		$this->assertNull( \get_post( $copy->ID ), 'The rewrite copy still exists.' );
		$this->assertSame(
			[
				[ 'duplicate_post_before_republish', $copy->ID, $original->ID ],
				[ 'duplicate_post_after_republish', $copy->ID, $original->ID ],
				[ 'duplicate_post_after_rewriting', $copy->ID, $original->ID ],
			],
			$this->announced,
		);
		$this->assertContains( [ 'transition_post_status', $copy->ID, 'future', 'publish' ], $this->announced_saves );
	}

	/**
	 * Tests that the original is replaced one time when other code refuses the deletion of the rewrite copy, which WordPress then publishes.
	 *
	 * @return void
	 */
	public function test_original_is_replaced_once_when_the_copy_cannot_be_deleted() {
		$original = $this->create_original();
		$copy     = $this->create_scheduled_rewrite_of( $original );
		\add_filter(
			'pre_delete_post',
			static function ( $is_deleted, $post ) use ( $copy ) {
				return ( $post->ID === $copy->ID ) ? false : $is_deleted;
			},
			10,
			2,
		);
		$this->listen_to_saves();

		$this->let_scheduled_moment_arrive( $copy->ID );

		\clean_post_cache( $original->ID );
		\clean_post_cache( $copy->ID );

		$this->assertSame( 'The rewritten title, with a \\ sign', \get_post( $original->ID )->post_title );
		$this->assertSame( 'publish', \get_post( $copy->ID )->post_status );
		$this->assertSame(
			[
				[ 'duplicate_post_before_republish', $copy->ID, $original->ID ],
				[ 'duplicate_post_after_republish', $copy->ID, $original->ID ],
				[ 'duplicate_post_after_rewriting', $copy->ID, $original->ID ],
			],
			$this->announced,
		);
		$this->assertCount( 1, \array_keys( $this->announced_saves, [ 'save_post', $original->ID, null, 'publish' ], true ) );
	}

	/**
	 * Tests that a scheduled post that is not a rewrite copy is published and announced the way WordPress does it.
	 *
	 * @return void
	 */
	public function test_other_scheduled_posts_are_published_as_usual() {
		$original  = $this->create_original();
		$scheduled = self::factory()->post->create_and_get(
			[
				'post_title'  => 'An ordinary scheduled post',
				'post_status' => 'future',
				'post_date'   => \gmdate( 'Y-m-d H:i:s', ( \time() + \DAY_IN_SECONDS ) ),
			],
		);

		$this->assertSame( 'future', $scheduled->post_status );

		$this->listen_to_saves();

		$this->let_scheduled_moment_arrive( $scheduled->ID );

		$this->assertSame( 'publish', \get_post( $scheduled->ID )->post_status );
		$this->assertSame( 'An ordinary scheduled post', \get_post( $scheduled->ID )->post_title );
		$this->assertSame( 'The original title', \get_post( $original->ID )->post_title );
		$this->assertSame( [], $this->announced );
		$this->assertSame(
			[
				[ 'transition_post_status', $scheduled->ID, 'future', 'publish' ],
				[ 'future_to_publish', $scheduled->ID, null, 'publish' ],
				[ 'publish_post', $scheduled->ID, null, 'publish' ],
				[ 'save_post', $scheduled->ID, null, 'publish' ],
				[ 'wp_after_insert_post', $scheduled->ID, null, 'publish' ],
			],
			$this->get_announced_saves_of( $scheduled->ID ),
		);
	}

	/**
	 * Tests that the earlier versions of the rewrite copy become earlier versions of the original,
	 * and that the oldest versions go when the site keeps a limited number of them.
	 *
	 * @dataProvider provide_numbers_of_versions_to_keep
	 *
	 * @param int $number_to_keep  How many earlier versions the site keeps for a post. A negative number: all of them.
	 * @param int $expected_number How many earlier versions the original has afterwards.
	 *
	 * @return void
	 */
	public function test_earlier_versions_of_the_copy_move_to_the_original( $number_to_keep, $expected_number ) {
		\add_filter(
			'wp_revisions_to_keep',
			static function () use ( $number_to_keep ) {
				return $number_to_keep;
			},
		);

		$original = $this->create_original();
		$copy     = $this->create_scheduled_rewrite_of( $original );
		$versions = [
			$this->store_earlier_version( $original, 'The first version of the original.' ) => 'The first version of the original.',
			$this->store_earlier_version( $original, 'The second version of the original.' ) => 'The second version of the original.',
			$this->store_earlier_version( $copy, 'The first version of the copy.' ) => 'The first version of the copy.',
			$this->store_earlier_version( $copy, 'The second version of the copy.' ) => 'The second version of the copy.',
		];

		$this->let_scheduled_moment_arrive( $copy->ID );

		$kept = [];
		foreach ( \wp_get_post_revisions( $original->ID, [ 'order' => 'ASC' ] ) as $version ) {
			$this->assertSame( $original->ID . '-revision-v1', $version->post_name );

			$kept[ $version->ID ] = $version->post_content;
		}

		$this->assertSame( \array_slice( $versions, ( 4 - $expected_number ), null, true ), $kept );
	}

	/**
	 * Provides how many earlier versions of a post the site keeps.
	 *
	 * @return array<string, array{0: int, 1: int}>
	 */
	public static function provide_numbers_of_versions_to_keep() {
		return [
			'the site keeps every version' => [ -1, 4 ],
			'the site keeps three versions: the oldest one goes' => [ 3, 3 ],
		];
	}

	/**
	 * Stores an earlier version of a post, the way WordPress does when a post is changed.
	 *
	 * @param WP_Post $post The post.
	 * @param string  $text The text of the post in that version.
	 *
	 * @return int The ID of the version.
	 */
	private function store_earlier_version( WP_Post $post, $text ) {
		return \_wp_put_post_revision( \array_merge( $post->to_array(), [ 'post_content' => $text ] ) );
	}

	/**
	 * Stores a rewrite copy of a post that was changed and then scheduled, the way the plugin stores one.
	 *
	 * The text holds HTML that WordPress removes from the text of a user who may not write
	 * every kind of HTML. The editor who rewrote the post may.
	 *
	 * @param WP_Post $original The post that is being rewritten.
	 *
	 * @return WP_Post The rewrite copy.
	 */
	private function create_scheduled_rewrite_of( WP_Post $original ) {
		$moment = \gmdate( 'Y-m-d H:i:s', ( \time() + \DAY_IN_SECONDS ) );

		\kses_remove_filters();
		$copy = $this->store_rewrite_copy_of(
			$original,
			\wp_slash(
				[
					'post_title'    => 'The rewritten title, with a \\ sign',
					'post_content'  => 'The rewritten text, with a \\ sign. <iframe src="https://example.org/video"></iframe>',
					'post_excerpt'  => 'The rewritten summary, with a \\ sign.',
					'post_status'   => 'future',
					'post_date'     => \get_date_from_gmt( $moment ),
					'post_date_gmt' => $moment,
				],
			),
		);
		\kses_init_filters();

		$this->assertSame( 'future', $copy->post_status );
		$this->assertStringContainsString( '<iframe', $copy->post_content );

		\wp_set_object_terms( $copy->ID, [ 'fresh' ], 'post_tag' );
		\update_post_meta( $copy->ID, 'colour', \wp_slash( 'blue, with a \\ sign' ) );

		return $copy;
	}

	/**
	 * Reads the custom fields of a post.
	 *
	 * @param int  $post_id   The post.
	 * @param bool $are_marks Whether to read the fields the plugin keeps for itself, and not the other fields.
	 *
	 * @return array<string, array<int, mixed>>
	 */
	private function get_custom_fields( $post_id, $are_marks ) {
		$fields = [];
		foreach ( \array_keys( \get_post_meta( $post_id ) ) as $name ) {
			if ( ( \strpos( $name, '_dp_' ) === 0 ) === $are_marks && ( $are_marks || \strpos( $name, '_' ) !== 0 ) ) {
				$fields[ $name ] = \get_post_meta( $post_id, $name, false );
			}
		}

		\ksort( $fields, \SORT_STRING );

		return $fields;
	}
}
