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
	 * What the plugin told or asked other code: the name of each hook and what it passed along.
	 *
	 * @var array<int, array<int, mixed>>
	 */
	private $announced = [];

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
		if ( $this->getName( false ) === 'test_other_code_is_not_told_about_a_rewrite_that_the_user_may_not_start' ) {
			return 'author';
		}

		return ( $this->is_test_with_leaflets() ) ? 'editor' : 'administrator';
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
	 * The settings that were changed before the request.
	 *
	 * @return array<string, mixed>
	 */
	protected function get_stored_settings() {
		if ( $this->is_test_with_leaflets() ) {
			return [ 'duplicate_post_types_enabled' => [ 'post', 'page', 'dp_leaflet' ] ];
		}

		if ( $this->getName( false ) === 'test_settings_and_hooks_of_a_copy_have_no_effect_on_a_rewrite' ) {
			return [
				'duplicate_post_copytitle'              => '0',
				'duplicate_post_copydate'               => '0',
				'duplicate_post_copystatus'             => '1',
				'duplicate_post_copyslug'               => '1',
				'duplicate_post_copyexcerpt'            => '0',
				'duplicate_post_copycontent'            => '0',
				'duplicate_post_copyauthor'             => '0',
				'duplicate_post_copymenuorder'          => '0',
				'duplicate_post_copychildren'           => '1',
				'duplicate_post_copycomments'           => '1',
				'duplicate_post_title_prefix'           => 'Before',
				'duplicate_post_title_suffix'           => 'After',
				'duplicate_post_increase_menu_order_by' => '5',
				'duplicate_post_blacklist'              => 'colour',
				'duplicate_post_taxonomies_blacklist'   => [ 'post_tag' ],
			];
		}

		return [];
	}

	/**
	 * Tells whether the test is about a post type of its own, "dp_leaflet", and an editor.
	 *
	 * @return bool
	 */
	private function is_test_with_leaflets() {
		return \in_array(
			$this->getName( false ),
			[
				'test_rewrite_needs_no_right_to_create_posts_of_the_post_type',
				'test_author_of_the_rewrite_copy_follows_the_rights_of_the_user',
			],
			true,
		);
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
	 * Tests that the rewrite copy has the date of the original, and that it was modified at the moment at which the rewrite started.
	 *
	 * @return void
	 */
	public function test_rewrite_copy_is_modified_at_the_moment_of_the_start() {
		$original = $this->create_original( 'publish' );

		$this->assertSame( '2020-01-02 03:04:05', $original->post_modified );

		$moment_before = \time();
		$copy          = $this->start_rewrite( $original );
		$moment_after  = \time();

		$this->assertSame( '2020-01-02 03:04:05', $copy->post_date );
		$this->assertSame( $original->post_date_gmt, $copy->post_date_gmt );
		$this->assertGreaterThanOrEqual( $moment_before, \strtotime( $copy->post_modified_gmt . ' UTC' ) );
		$this->assertLessThanOrEqual( $moment_after, \strtotime( $copy->post_modified_gmt . ' UTC' ) );
		$this->assertSame( \get_date_from_gmt( $copy->post_modified_gmt ), $copy->post_modified );
	}

	/**
	 * Tests that a custom field that other code stores while WordPress stores the rewrite copy is replaced with the one of the original.
	 *
	 * @return void
	 */
	public function test_field_that_the_rewrite_copy_has_already_is_replaced() {
		$original = $this->create_original( 'publish' );
		\add_post_meta( $original->ID, 'colour', 'yellow' );

		$added = [];
		\add_action(
			'wp_insert_post',
			static function ( $post_id ) use ( &$added ) {
				$added[] = \add_post_meta( $post_id, 'colour', 'the colour of other code' );
			},
		);

		$copy = $this->start_rewrite( $original );

		$this->assertCount( 1, $added );
		$this->assertIsInt( $added[0] );
		$this->assertSame( [ 'green', 'yellow' ], \get_post_meta( $copy->ID, 'colour', false ) );
		$this->assertSame( [ 'green', 'yellow' ], \get_post_meta( $original->ID, 'colour', false ) );
	}

	/**
	 * Tests that the rewrite copy of a post that is itself a copy names that post as its original, and does not get what WordPress
	 * keeps about the last edit of that post and about its time in the trash.
	 *
	 * @return void
	 */
	public function test_rewrite_of_a_copy_leaves_out_what_belongs_to_that_copy() {
		$original = $this->create_copy_that_was_edited();
		$copy     = $this->start_rewrite( $original );

		$this->assert_nothing_of_the_edited_copy_came_along( $original, $copy );
	}

	/**
	 * Tests who the author of the rewrite copy is, for a user who may edit the posts of others of the post type but
	 * misses one of the two rights to edit posts or pages of others.
	 *
	 * @dataProvider provide_rights_and_the_author
	 *
	 * @param bool   $is_hierarchical Whether the posts of the post type can have a parent.
	 * @param string $missing_right   The right that the user does not have.
	 * @param string $expected        Whose post the rewrite copy is: "the user" or "the author of the original".
	 *
	 * @return void
	 */
	public function test_author_of_the_rewrite_copy_follows_the_rights_of_the_user( $is_hierarchical, $missing_right, $expected ) {
		\register_post_type(
			'dp_leaflet',
			[
				'public'          => true,
				'hierarchical'    => $is_hierarchical,
				'map_meta_cap'    => true,
				'capability_type' => 'dp_leaflet',
			],
		);

		$rights = \array_fill_keys( \array_values( (array) \get_post_type_object( 'dp_leaflet' )->cap ), true );
		unset( $rights['read'], $rights['edit_dp_leaflet'], $rights['read_dp_leaflet'], $rights['delete_dp_leaflet'] );
		$rights[ $missing_right ] = false;

		\add_filter(
			'user_has_cap',
			static function ( $all_rights ) use ( $rights ) {
				return \array_merge( $all_rights, $rights );
			},
		);

		$original = $this->create_original( 'publish', 'dp_leaflet' );

		$this->assertNotSame( \get_current_user_id(), (int) $original->post_author );
		$this->assertTrue( \current_user_can( 'edit_post', $original->ID ) );
		$this->assertTrue( \current_user_can( \get_post_type_object( 'dp_leaflet' )->cap->edit_others_posts ) );
		$this->assertFalse( \current_user_can( $missing_right ) );

		$copy = $this->start_rewrite( $original );

		$this->assertSame(
			( $expected === 'the user' ) ? \get_current_user_id() : (int) $original->post_author,
			(int) $copy->post_author,
		);
	}

	/**
	 * Provides a kind of post type, the right that the user does not have, and whose post the rewrite copy is.
	 *
	 * @return array<string, array{0: bool, 1: string, 2: string}>
	 */
	public static function provide_rights_and_the_author() {
		return [
			'posts without parents, no right to edit posts of others' => [ false, 'edit_others_posts', 'the user' ],
			'posts without parents, no right to edit pages of others' => [ false, 'edit_others_pages', 'the author of the original' ],
			'posts with parents, no right to edit pages of others'    => [ true, 'edit_others_pages', 'the user' ],
			'posts with parents, no right to edit posts of others'    => [ true, 'edit_others_posts', 'the author of the original' ],
		];
	}

	/**
	 * Tests that the settings of the plugin do not change a rewrite copy, and that other code that listens to a copy hears nothing of it.
	 *
	 * @return void
	 */
	public function test_settings_and_hooks_of_a_copy_have_no_effect_on_a_rewrite() {
		$this->assertSame( 'colour', \get_option( 'duplicate_post_blacklist' ) );

		$original = $this->create_original( 'publish', 'page' );
		\register_taxonomy_for_object_type( 'post_tag', 'page' );
		\wp_update_post(
			[
				'ID'         => $original->ID,
				'menu_order' => 3,
			],
		);
		self::factory()->comment->create( [ 'comment_post_ID' => $original->ID ] );
		self::factory()->post->create(
			[
				'post_type'   => 'page',
				'post_parent' => $original->ID,
			],
		);

		$this->listen_to(
			[
				'duplicate_post_pre_copy',
				'duplicate_post_allow',
				'duplicate_post_copy_options',
				'duplicate_post_new_post',
				'duplicate_post_excludelist_filter',
				'duplicate_post_meta_keys_filter',
				'duplicate_post_taxonomies_excludelist_filter',
				'duplicate_post_after_duplicated',
				'dp_duplicate_post',
				'dp_duplicate_page',
				'duplicate_post_post_copy',
			],
		);

		$copy   = $this->start_rewrite( $original );
		$stored = $this->describe( $copy );
		unset( $stored['marks'] );

		$this->assertSame(
			[
				'title'         => 'The original title',
				'content'       => 'The original text.',
				'excerpt'       => 'The original summary.',
				'status'        => 'draft',
				'slug'          => '',
				'author'        => $original->post_author,
				'date'          => '2020-01-02 03:04:05',
				'tags'          => [ 'old' ],
				'custom fields' => [ 'colour' => [ 'green' ] ],
			],
			$stored,
		);
		$this->assertSame( 3, $copy->menu_order );
		$this->assertCount( 0, \get_comments( [ 'post_id' => $copy->ID ] ) );
		$this->assertSame( [], \get_children( [ 'post_parent' => $copy->ID ] ) );
		$this->assertSame( [], $this->announced );
	}

	/**
	 * Tests what the plugin tells and asks other code when a rewrite starts, in which order, and what is stored at the first and at the last moment.
	 *
	 * @return void
	 */
	public function test_other_code_is_told_about_the_start_of_a_rewrite() {
		$original     = $this->create_original( 'publish' );
		$posts_before = $this->count_posts();
		$at_the_start = null;
		$at_the_end   = null;

		$this->listen_to_the_start_of_a_rewrite();
		\add_action(
			'duplicate_post_before_rewriting',
			function ( $post ) use ( &$at_the_start ) {
				$at_the_start = [ $this->count_posts(), $this->get_marks( $post->ID ) ];
			},
		);
		\add_action(
			'duplicate_post_rewrite_copy_created',
			function ( $copy_id, $post ) use ( &$at_the_end ) {
				$at_the_end = [ $this->describe( \get_post( $copy_id ) ), $this->get_marks( $post->ID ) ];
			},
			10,
			2,
		);

		$copy = $this->start_rewrite( $original );

		$this->assertSame(
			[
				[ 'duplicate_post_before_rewriting', 'post:' . $original->ID ],
				[ 'duplicate_post_rewrite_excludelist_filter', [], 'post:' . $original->ID ],
				[ 'duplicate_post_rewrite_taxonomies_excludelist_filter', [], 'post:' . $original->ID ],
				[ 'duplicate_post_rewrite_copy_created', $copy->ID, 'post:' . $original->ID ],
			],
			$this->announced,
		);
		$this->assertSame( [ $posts_before, [] ], $at_the_start );
		$this->assertSame( [ $this->describe( $copy ), $this->get_marks( $original->ID ) ], $at_the_end );
	}

	/**
	 * Tests that other code hears nothing when a rewrite is refused.
	 *
	 * @return void
	 */
	public function test_other_code_is_not_told_about_a_rewrite_that_is_refused() {
		$original = $this->create_original( 'draft' );

		$this->listen_to_the_start_of_a_rewrite();

		$this->assertFalse( $this->ask_to_start_rewrite( $original ) );
		$this->assertSame( [], $this->announced );
	}

	/**
	 * Tests that other code hears nothing when a rewrite of a published post is refused because the user may not edit that post.
	 *
	 * @return void
	 */
	public function test_other_code_is_not_told_about_a_rewrite_that_the_user_may_not_start() {
		$original = $this->create_original( 'publish' );

		$this->assertTrue( \current_user_can( 'copy_posts' ) );
		$this->assertFalse( \current_user_can( 'edit_post', $original->ID ) );

		$this->listen_to_the_start_of_a_rewrite();

		$this->assertFalse( $this->ask_to_start_rewrite( $original ) );
		$this->assertSame( [], $this->announced );
	}

	/**
	 * Tests that other code can keep custom fields out of a rewrite copy, and that a name counts as a whole.
	 *
	 * @dataProvider provide_names_to_leave_out
	 *
	 * @param array<int, string> $names    The names that other code adds to the list.
	 * @param array<int, string> $expected The names of the custom fields of the rewrite copy.
	 *
	 * @return void
	 */
	public function test_other_code_can_keep_fields_out_of_a_rewrite_copy( array $names, array $expected ) {
		$original = $this->create_original( 'publish' );
		foreach ( [ 'bar', 'foo', 'foo-bar', 'foo_one', 'my_bar_field' ] as $name ) {
			\update_post_meta( $original->ID, $name, 'a value' );
		}

		$this->leave_out( 'duplicate_post_rewrite_excludelist_filter', $names );

		$copy = $this->start_rewrite( $original );

		$this->assertSame( $expected, \array_keys( $this->describe( $copy )['custom fields'] ) );
		$this->assertSame( [ 'old' ], $this->describe( $copy )['tags'] );
		$this->assertSame(
			[ 'bar', 'colour', 'foo', 'foo-bar', 'foo_one', 'my_bar_field' ],
			\array_keys( $this->describe( \get_post( $original->ID ) )['custom fields'] ),
		);
	}

	/**
	 * Provides names that other code adds to the list, and the names of the custom fields that the rewrite copy has.
	 *
	 * @return array<string, array{0: array<int, string>, 1: array<int, string>}>
	 */
	public static function provide_names_to_leave_out() {
		return [
			'one name'                          => [ [ 'colour' ], [ 'bar', 'foo', 'foo-bar', 'foo_one', 'my_bar_field' ] ],
			'a name with a wildcard'            => [ [ 'foo_*' ], [ 'bar', 'colour', 'foo', 'foo-bar', 'my_bar_field' ] ],
			'a name with a wildcard and a name' => [ [ 'foo*', 'bar' ], [ 'colour', 'foo-bar', 'my_bar_field' ] ],
		];
	}

	/**
	 * Tests that other code that returns the list as it is does not bring back what belongs to the original alone.
	 *
	 * @return void
	 */
	public function test_other_code_cannot_bring_back_what_belongs_to_the_original_alone() {
		$original = $this->create_copy_that_was_edited();

		$this->listen_to_the_start_of_a_rewrite();

		$copy = $this->start_rewrite( $original );

		$this->assertContains( [ 'duplicate_post_rewrite_excludelist_filter', [], 'post:' . $original->ID ], $this->announced );
		$this->assert_nothing_of_the_edited_copy_came_along( $original, $copy );
	}

	/**
	 * Tests that other code can keep a taxonomy out of a rewrite copy, also the categories, of which WordPress gives every post one.
	 *
	 * @dataProvider provide_taxonomies_to_leave_out
	 *
	 * @param string             $taxonomy            The taxonomy that other code adds to the list.
	 * @param array<int, string> $expected_tags       The tags of the rewrite copy.
	 * @param array<int, string> $expected_categories The categories of the rewrite copy.
	 *
	 * @return void
	 */
	public function test_other_code_can_keep_a_taxonomy_out_of_a_rewrite_copy( $taxonomy, array $expected_tags, array $expected_categories ) {
		$original = $this->create_original( 'publish' );
		\wp_set_object_terms( $original->ID, [ self::factory()->category->create( [ 'name' => 'A category' ] ) ], 'category' );

		$this->leave_out( 'duplicate_post_rewrite_taxonomies_excludelist_filter', [ $taxonomy ] );

		$copy = $this->start_rewrite( $original );

		$this->assertSame( $expected_tags, \wp_get_object_terms( $copy->ID, 'post_tag', [ 'fields' => 'names' ] ) );
		$this->assertSame( $expected_categories, \wp_get_object_terms( $copy->ID, 'category', [ 'fields' => 'names' ] ) );
		$this->assertSame( [ 'colour' => [ 'green' ] ], $this->describe( $copy )['custom fields'] );
	}

	/**
	 * Provides a taxonomy that other code leaves out, and the terms that the rewrite copy has.
	 *
	 * @return array<string, array{0: string, 1: array<int, string>, 2: array<int, string>}>
	 */
	public static function provide_taxonomies_to_leave_out() {
		return [
			'the tags'       => [ 'post_tag', [], [ 'A category' ] ],
			'the categories' => [ 'category', [ 'old' ], [] ],
		];
	}

	/**
	 * Tests what the original has after the republish, for a custom field and a taxonomy that other code kept out of the rewrite copy.
	 *
	 * @dataProvider provide_republishes_after_something_was_left_out
	 *
	 * @param bool                                     $is_scheduled    Whether the republish is scheduled. Otherwise the rewrite copy is published at once.
	 * @param bool                                     $is_filled_in    Whether somebody adds the field and a tag to the rewrite copy.
	 * @param bool                                     $is_tag_restored Whether other code gives the rewrite copy the tags of the original before the republish.
	 * @param array<string, string|array<int, string>> $expected        The colour and the tags of the original after the republish.
	 *
	 * @return void
	 */
	public function test_original_gets_what_the_rewrite_copy_has( $is_scheduled, $is_filled_in, $is_tag_restored, array $expected ) {
		$original = $this->create_original( 'publish' );

		$this->leave_out( 'duplicate_post_rewrite_excludelist_filter', [ 'colour' ] );
		$this->leave_out( 'duplicate_post_rewrite_taxonomies_excludelist_filter', [ 'post_tag' ] );

		$copy = $this->start_rewrite( $original );

		$this->assertSame( [], $this->describe( $copy )['custom fields'] );
		$this->assertSame( [], $this->describe( $copy )['tags'] );

		if ( $is_filled_in ) {
			\update_post_meta( $copy->ID, 'colour', 'blue' );
			\wp_set_object_terms( $copy->ID, [ 'fresh' ], 'post_tag' );
		}

		if ( $is_tag_restored ) {
			$this->keep_the_tags_of_the_original();
		}

		$this->republish( $copy, $is_scheduled );

		\clean_post_cache( $original->ID );
		$stored = $this->describe( \get_post( $original->ID ) );

		$this->assertSame( 'The rewritten title', $stored['title'] );
		$this->assertSame( [ 'colour' => [ $expected['colour'] ] ], $stored['custom fields'] );
		$this->assertSame( $expected['tags'], $stored['tags'] );
	}

	/**
	 * Provides the ways to republish, and what happened to the rewrite copy before.
	 *
	 * @return array<string, array{0: bool, 1: bool, 2: bool, 3: array<string, string|array<int, string>>}>
	 */
	public static function provide_republishes_after_something_was_left_out() {
		$untouched = [
			'colour' => 'green',
			'tags'   => [],
		];
		$filled_in = [
			'colour' => 'blue',
			'tags'   => [ 'fresh' ],
		];
		$restored  = [
			'colour' => 'green',
			'tags'   => [ 'old' ],
		];

		return [
			'at once, nothing filled in'           => [ false, false, false, $untouched ],
			'at once, filled in'                   => [ false, true, false, $filled_in ],
			'at once, other code keeps the tags'   => [ false, false, true, $restored ],
			'scheduled, nothing filled in'         => [ true, false, false, $untouched ],
			'scheduled, filled in'                 => [ true, true, false, $filled_in ],
			'scheduled, other code keeps the tags' => [ true, false, true, $restored ],
		];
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
	 * Tests that a rewrite is started for a post whose mark does not name a rewrite copy of that post, that the mark names the new rewrite copy
	 * afterwards, and that the post that the mark named stays as it is.
	 *
	 * @dataProvider provide_what_a_mark_without_a_rewrite_copy_names
	 *
	 * @param string $named What the mark names.
	 *
	 * @return void
	 */
	public function test_rewrite_is_started_when_the_mark_names_no_rewrite_copy_of_the_post( $named ) {
		$original     = $this->create_original( 'publish' );
		$named_id     = $this->store_mark_that_names( $original, $named );
		$named_post   = \get_post( $named_id );
		$named_marks  = $this->get_marks( $named_id );
		$posts_before = $this->count_posts();

		$this->assertSame( ( $named === 'no post' ), ( $named_post === null ) );

		$copy = $this->start_rewrite( $original );

		$this->assertSame( ( $posts_before + 1 ), $this->count_posts() );
		$this->assertSame( [ '_dp_has_rewrite_republish_copy' => [ (string) $copy->ID ] ], $this->get_marks( $original->ID ) );
		$this->assertSame( [ (string) $original->ID ], $this->get_marks( $copy->ID )['_dp_original'] );
		$this->assertEquals( $named_post, \get_post( $named_id ) );
		$this->assertSame( $named_marks, $this->get_marks( $named_id ) );
	}

	/**
	 * Provides what a mark names that does not name a rewrite copy of the post.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function provide_what_a_mark_without_a_rewrite_copy_names() {
		return [
			'a post that does not exist'     => [ 'no post' ],
			'an unrelated post'              => [ 'an unrelated post' ],
			'a rewrite copy of another post' => [ 'a rewrite copy of another post' ],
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
	 * Creates a post that is a copy of another post, that somebody edited and that was in the trash as a draft.
	 *
	 * @return WP_Post
	 */
	private function create_copy_that_was_edited() {
		$post = $this->create_original( 'publish' );

		\update_post_meta( $post->ID, '_dp_original', self::factory()->post->create() );
		\update_post_meta( $post->ID, '_edit_lock', '1577934245:' . $post->post_author );
		\update_post_meta( $post->ID, '_edit_last', $post->post_author );
		\update_post_meta( $post->ID, '_wp_desired_post_slug', '' );

		return $post;
	}

	/**
	 * Checks that a rewrite copy of a post that is itself a copy has the custom field of that post, and nothing that belongs to that post alone.
	 *
	 * @param WP_Post $original The post that is itself a copy.
	 * @param WP_Post $copy     The rewrite copy.
	 *
	 * @return void
	 */
	private function assert_nothing_of_the_edited_copy_came_along( WP_Post $original, WP_Post $copy ) {
		$this->assertSame( [ (string) $original->ID ], \get_post_meta( $copy->ID, '_dp_original', false ) );
		$this->assertSame( [], \get_post_meta( $copy->ID, '_edit_lock', false ) );
		$this->assertSame( [], \get_post_meta( $copy->ID, '_edit_last', false ) );
		$this->assertSame( [], \get_post_meta( $copy->ID, '_wp_desired_post_slug', false ) );
		$this->assertSame( [ 'green' ], \get_post_meta( $copy->ID, 'colour', false ) );
	}

	/**
	 * Remembers what the plugin tells and asks other code when a rewrite starts.
	 *
	 * @return void
	 */
	private function listen_to_the_start_of_a_rewrite() {
		$this->listen_to(
			[
				'duplicate_post_before_rewriting',
				'duplicate_post_rewrite_excludelist_filter',
				'duplicate_post_rewrite_taxonomies_excludelist_filter',
				'duplicate_post_rewrite_copy_created',
			],
		);
	}

	/**
	 * Remembers every time a hook fires, with what it passes along: the text "post:" and the ID for a post object, the value itself for something else.
	 *
	 * @param array<int, string> $hook_names The names of the hooks.
	 *
	 * @return void
	 */
	private function listen_to( array $hook_names ) {
		foreach ( $hook_names as $hook_name ) {
			\add_filter(
				$hook_name,
				function ( ...$arguments ) use ( $hook_name ) {
					$line = [ $hook_name ];
					foreach ( $arguments as $argument ) {
						$line[] = ( $argument instanceof WP_Post ) ? 'post:' . $argument->ID : $argument;
					}

					$this->announced[] = $line;

					return $arguments[0];
				},
				10,
				4,
			);
		}
	}

	/**
	 * Adds names to the list of what is left out of a rewrite copy, the way other code does.
	 *
	 * @param string             $hook_name The name of the filter.
	 * @param array<int, string> $names     The names.
	 *
	 * @return void
	 */
	private function leave_out( $hook_name, array $names ) {
		\add_filter(
			$hook_name,
			static function ( $list_of_names ) use ( $names ) {
				return \array_merge( $list_of_names, $names );
			},
		);
	}

	/**
	 * Changes the title of a rewrite copy and republishes it.
	 *
	 * @param WP_Post $copy         The rewrite copy.
	 * @param bool    $is_scheduled Whether the republish is scheduled and its moment arrives. Otherwise the rewrite copy is published at once.
	 *
	 * @return void
	 */
	private function republish( WP_Post $copy, $is_scheduled ) {
		if ( ! $is_scheduled ) {
			$this->save_from_other_code(
				$copy,
				[
					'post_title'  => 'The rewritten title',
					'post_status' => 'publish',
				],
			);

			return;
		}

		$moment = \gmdate( 'Y-m-d H:i:s', ( \time() + \DAY_IN_SECONDS ) );
		$this->save_from_other_code(
			$copy,
			[
				'post_title'    => 'The rewritten title',
				'post_status'   => 'future',
				'post_date'     => \get_date_from_gmt( $moment ),
				'post_date_gmt' => $moment,
				'edit_date'     => true,
			],
		);
		$this->let_scheduled_moment_arrive( $copy->ID );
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
