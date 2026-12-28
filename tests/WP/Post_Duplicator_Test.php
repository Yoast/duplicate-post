<?php

namespace Yoast\WP\Duplicate_Post\Tests\WP;

use Yoast\WP\Duplicate_Post\Post_Duplicator;
use Yoast\WPTestUtils\WPIntegration\TestCase;

/**
 * Class Post_Duplicator.
 *
 * @coversDefaultClass \Yoast\WP\Duplicate_Post\Post_Duplicator
 */
final class Post_Duplicator_Test extends TestCase {

	/**
	 * Instance of the Post_Duplicator class.
	 *
	 * @var Post_Duplicator
	 */
	private $instance;

	/**
	 * Setting up the instance of Post_Duplicator.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		$this->instance = new Post_Duplicator();
	}

	/**
	 * Tests that an option of the caller decides for this one copy, and that the setting decides when the caller does not name it.
	 *
	 * @covers ::create_copy
	 * @covers ::copy_with_checks
	 * @covers ::store_copy
	 * @covers ::finish_copy
	 * @covers ::merge_copy_options
	 * @covers ::copy_custom_fields
	 * @covers ::copy_attachments_comments_and_taxonomies
	 *
	 * @return void
	 */
	public function test_create_copy_with_an_option_of_the_caller() {
		$this->log_in_as_a_user_who_may_copy();

		\update_option( 'duplicate_post_copycomments', '1' );

		$post = self::factory()->post->create_and_get();
		self::factory()->comment->create( [ 'comment_post_ID' => $post->ID ] );

		$as_the_setting_says = $this->instance->create_copy( $post );
		$without_comments    = $this->instance->create_copy( $post, [ 'copy_comments' => false ] );

		$this->assertIsInt( $as_the_setting_says );
		$this->assertIsInt( $without_comments );
		$this->assertNotSame( $as_the_setting_says, $without_comments );
		$this->assertSame( [ $as_the_setting_says, $without_comments ], $this->get_copies_of( $post->ID ) );

		$this->assertCount( 1, \get_comments( [ 'post_id' => $as_the_setting_says ] ) );
		$this->assertCount( 0, \get_comments( [ 'post_id' => $without_comments ] ) );
	}

	/**
	 * Tests that a status other than a draft is refused before anything is done.
	 *
	 * @covers ::create_copy
	 *
	 * @return void
	 */
	public function test_create_copy_refuses_another_status() {
		$post = self::factory()->post->create_and_get();

		$actions_before = \did_action( 'duplicate_post_pre_copy' );
		$posts_before   = $this->get_all_post_ids();

		$result = $this->instance->create_copy( $post, [], 'publish' );

		$this->assertWPError( $result );
		$this->assertSame( 'duplicate_post_invalid_status', $result->get_error_code() );
		$this->assertFalse( $this->instance->is_refusal( $result ) );
		$this->assertSame( $actions_before, \did_action( 'duplicate_post_pre_copy' ) );
		$this->assertSame( $posts_before, $this->get_all_post_ids() );
	}

	/**
	 * Tests that create_copy() and the older method both refuse a post of a post type that is not enabled, with the
	 * same message. The error of create_copy() has a code of its own.
	 *
	 * @covers ::create_copy
	 * @covers ::create_duplicate_from_settings
	 * @covers ::copy_from_settings
	 * @covers ::finish_copy
	 * @covers ::copy_with_checks
	 * @covers ::store_copy
	 *
	 * @return void
	 */
	public function test_create_copy_of_a_post_type_that_is_not_enabled() {
		$this->log_in_as_a_user_who_may_copy();

		\update_option( 'duplicate_post_types_enabled', [ 'page' ] );

		$post         = self::factory()->post->create_and_get();
		$posts_before = $this->get_all_post_ids();

		$result     = $this->instance->create_copy( $post );
		$old_result = $this->instance->create_duplicate_from_settings( $post );

		$this->assertWPError( $result );
		$this->assertTrue( $this->instance->is_refusal( $result ) );
		$this->assertSame( 'duplicate_post_post_type_not_enabled', $result->get_error_code() );
		$this->assertWPError( $old_result );
		$this->assertTrue( $this->instance->is_refusal( $old_result ) );
		$this->assertSame( 'duplicate_post_refused', $old_result->get_error_code() );
		$this->assertSame( $result->get_error_message(), $old_result->get_error_message() );
		$this->assertSame( $posts_before, $this->get_all_post_ids() );
	}

	/**
	 * Tests that create_copy() refuses a copy when nobody is logged in, and for a user who may edit the post
	 * but may not copy posts, before other code is told about the copy.
	 *
	 * @covers ::create_copy
	 * @covers ::copy_with_checks
	 * @covers ::is_refusal
	 *
	 * @dataProvider provide_users_who_may_not_copy
	 *
	 * @param string $role The role of the user, or an empty text when nobody is logged in.
	 *
	 * @return void
	 */
	public function test_create_copy_without_the_right_to_copy( $role ) {
		$post = self::factory()->post->create_and_get();

		if ( $role !== '' ) {
			$user = self::factory()->user->create_and_get( [ 'role' => $role ] );
			$user->add_cap( 'copy_posts', false );
			\wp_set_current_user( $user->ID );

			$this->assertTrue( \current_user_can( 'edit_post', $post->ID ) );
		}

		$actions_before = \did_action( 'duplicate_post_pre_copy' );
		$posts_before   = $this->get_all_post_ids();

		$result = $this->instance->create_copy( $post );

		$this->assertWPError( $result );
		$this->assertSame( 'duplicate_post_cannot_copy', $result->get_error_code() );
		$this->assertTrue( $this->instance->is_refusal( $result ) );
		$this->assertSame( $actions_before, \did_action( 'duplicate_post_pre_copy' ) );
		$this->assertSame( $posts_before, $this->get_all_post_ids() );
	}

	/**
	 * Provides the users who may not copy posts.
	 *
	 * @return array<string, array<string>> The role of the user, or an empty text when nobody is logged in.
	 */
	public static function provide_users_who_may_not_copy() {
		return [
			'nobody is logged in'                 => [ '' ],
			'an editor without the right to copy' => [ 'editor' ],
		];
	}

	/**
	 * Tests that other code is told about a copy that WordPress does not store, with the error in place of the ID of the copy.
	 *
	 * @covers ::create_copy
	 * @covers ::copy_with_checks
	 * @covers ::store_copy
	 * @covers ::is_refusal
	 *
	 * @return void
	 */
	public function test_create_copy_tells_other_code_about_a_copy_that_is_not_stored() {
		$this->log_in_as_a_user_who_may_copy();

		$post         = self::factory()->post->create_and_get();
		$posts_before = $this->get_all_post_ids();

		$received = [];
		\add_action(
			'duplicate_post_post_copy',
			static function ( $new_post_id, $original ) use ( &$received ) {
				$received[] = [ $new_post_id, $original->ID ];
			},
			10,
			2,
		);
		\add_filter( 'wp_insert_post_empty_content', '__return_true' );

		$actions_before = \did_action( 'duplicate_post_after_duplicated' );

		$result = $this->instance->create_copy( $post );

		$this->assertWPError( $result );
		$this->assertFalse( $this->instance->is_refusal( $result ) );
		$this->assertSame( $posts_before, $this->get_all_post_ids() );
		$this->assertSame( [ [ $result, $post->ID ] ], $received );
		$this->assertSame( $actions_before, \did_action( 'duplicate_post_after_duplicated' ) );
	}

	/**
	 * Tests that a child post that is a Rewrite & Republish copy is left out, and that other code is not told about it.
	 *
	 * @covers ::create_copy
	 * @covers ::copy_with_checks
	 * @covers ::get_child_posts
	 *
	 * @return void
	 */
	public function test_create_copy_leaves_out_a_child_post_that_is_a_rewrite_copy() {
		\update_option( 'duplicate_post_copychildren', '1' );

		$this->log_in_as_a_user_who_may_copy();

		$parent       = self::factory()->post->create_and_get( [ 'post_type' => 'page' ] );
		$child        = self::factory()->post->create_and_get(
			[
				'post_type'   => 'page',
				'post_parent' => $parent->ID,
			],
		);
		$rewrite_copy = self::factory()->post->create_and_get(
			[
				'post_type'   => 'page',
				'post_parent' => $parent->ID,
			],
		);
		\update_post_meta( $rewrite_copy->ID, '_dp_is_rewrite_republish_copy', 1 );

		$actions_before = \did_action( 'duplicate_post_pre_copy' );

		$new_id = $this->instance->create_copy( $parent );

		$this->assertIsInt( $new_id );
		$this->assertCount( 1, $this->get_copies_of( $child->ID ) );
		$this->assertSame( [], $this->get_copies_of( $rewrite_copy->ID ) );
		$this->assertSame( ( $actions_before + 2 ), \did_action( 'duplicate_post_pre_copy' ) );
	}

	/**
	 * Tests the copy of a post with two child posts, one of which the user is not allowed to edit:
	 * the child post that is copied gets the options and the status of the caller, and the other one is left out.
	 *
	 * @covers ::create_copy
	 * @covers ::copy_with_checks
	 * @covers ::store_copy
	 * @covers ::finish_copy
	 * @covers ::copy_custom_fields
	 * @covers ::copy_attachments_comments_and_taxonomies
	 * @covers ::get_child_posts
	 *
	 * @return void
	 */
	public function test_create_copy_with_child_posts_and_one_that_is_refused() {
		\update_option( 'duplicate_post_copychildren', '1' );
		\update_option( 'duplicate_post_copycomments', '1' );
		\update_option( 'duplicate_post_copystatus', '1' );

		$author       = self::factory()->user->create( [ 'role' => 'author' ] );
		$other_author = self::factory()->user->create( [ 'role' => 'author' ] );

		$menu   = self::factory()->post->create_and_get( [ 'post_author' => $author ] );
		$lunch  = self::factory()->post->create_and_get(
			[
				'post_author' => $author,
				'post_parent' => $menu->ID,
			],
		);
		$dinner = self::factory()->post->create_and_get(
			[
				'post_author' => $other_author,
				'post_parent' => $menu->ID,
			],
		);
		self::factory()->comment->create( [ 'comment_post_ID' => $lunch->ID ] );

		\get_userdata( $author )->add_cap( 'copy_posts' );
		\wp_set_current_user( $author );

		$new_id = $this->instance->create_copy( $menu, [ 'copy_comments' => false ], 'draft' );

		$this->assertSame( [ $new_id ], $this->get_copies_of( $menu->ID ) );
		$this->assertSame( 'draft', \get_post_status( $new_id ) );

		$copies_of_lunch = $this->get_copies_of( $lunch->ID );
		$this->assertCount( 1, $copies_of_lunch );
		$this->assertSame( $new_id, \get_post( $copies_of_lunch[0] )->post_parent );
		$this->assertSame( 'draft', \get_post_status( $copies_of_lunch[0] ) );
		$this->assertCount( 0, \get_comments( [ 'post_id' => $copies_of_lunch[0] ] ) );

		$this->assertSame( [], $this->get_copies_of( $dinner->ID ) );
	}

	/**
	 * Tests that a child post gets the options that the caller gave, also when the filter changed one of them
	 * for its parent only.
	 *
	 * @covers ::create_copy
	 * @covers ::copy_with_checks
	 * @covers ::store_copy
	 * @covers ::finish_copy
	 * @covers ::merge_copy_options
	 * @covers ::copy_custom_fields
	 * @covers ::copy_attachments_comments_and_taxonomies
	 * @covers ::get_child_posts
	 *
	 * @return void
	 */
	public function test_create_copy_gives_a_child_post_the_options_of_the_caller() {
		$this->log_in_as_a_user_who_may_copy();

		\update_option( 'duplicate_post_copychildren', '1' );

		$parent = self::factory()->post->create_and_get( [ 'post_type' => 'page' ] );
		$child  = self::factory()->post->create_and_get(
			[
				'post_type'   => 'page',
				'post_parent' => $parent->ID,
			],
		);
		self::factory()->comment->create( [ 'comment_post_ID' => $parent->ID ] );
		self::factory()->comment->create( [ 'comment_post_ID' => $child->ID ] );

		\add_filter(
			'duplicate_post_copy_options',
			static function ( $options, $post ) use ( $parent ) {
				if ( $post->ID === $parent->ID ) {
					$options['copy_comments'] = false;
				}

				return $options;
			},
			10,
			2,
		);

		$new_id = $this->instance->create_copy( $parent, [ 'copy_comments' => true ] );

		$copies_of_child = $this->get_copies_of( $child->ID );
		$this->assertCount( 1, $copies_of_child );
		$this->assertCount( 0, \get_comments( [ 'post_id' => $new_id ] ) );
		$this->assertCount( 1, \get_comments( [ 'post_id' => $copies_of_child[0] ] ) );
	}

	/**
	 * Tests that the child posts of a child post are copied below the copy of their parent, with the options
	 * and the status of the caller, and that the older method copies them as the settings say.
	 *
	 * @covers ::create_copy
	 * @covers ::create_duplicate_from_settings
	 * @covers ::copy_from_settings
	 * @covers ::finish_copy
	 * @covers ::copy_with_checks
	 * @covers ::store_copy
	 * @covers ::copy_children
	 * @covers ::get_child_posts
	 *
	 * @return void
	 */
	public function test_create_copy_with_child_posts_two_levels_deep() {
		\update_option( 'duplicate_post_copychildren', '1' );
		\update_option( 'duplicate_post_copycomments', '1' );
		\update_option( 'duplicate_post_copystatus', '1' );

		$this->log_in_as_a_user_who_may_copy();

		$top    = self::factory()->post->create_and_get( [ 'post_type' => 'page' ] );
		$middle = self::factory()->post->create_and_get(
			[
				'post_type'   => 'page',
				'post_parent' => $top->ID,
			],
		);
		$bottom = self::factory()->post->create_and_get(
			[
				'post_type'   => 'page',
				'post_parent' => $middle->ID,
			],
		);
		self::factory()->comment->create( [ 'comment_post_ID' => $bottom->ID ] );

		$new_id = $this->instance->create_copy( $top, [ 'copy_comments' => false ], 'draft' );

		$copies_of_middle = $this->get_copies_of( $middle->ID );
		$copies_of_bottom = $this->get_copies_of( $bottom->ID );
		$this->assertCount( 1, $copies_of_middle );
		$this->assertCount( 1, $copies_of_bottom );
		$this->assertSame( $new_id, \get_post( $copies_of_middle[0] )->post_parent );
		$this->assertSame( $copies_of_middle[0], \get_post( $copies_of_bottom[0] )->post_parent );
		$this->assertSame( 'draft', \get_post_status( $copies_of_bottom[0] ) );
		$this->assertCount( 0, \get_comments( [ 'post_id' => $copies_of_bottom[0] ] ) );

		$other_new_id = $this->instance->create_duplicate_from_settings( $top );

		$this->assertIsInt( $other_new_id );
		$this->assertCount( 2, $this->get_copies_of( $middle->ID ) );
		$this->assertCount( 2, $this->get_copies_of( $bottom->ID ) );

		$other_copy_of_middle = \array_values( \array_diff( $this->get_copies_of( $middle->ID ), $copies_of_middle ) )[0];
		$other_copy_of_bottom = \array_values( \array_diff( $this->get_copies_of( $bottom->ID ), $copies_of_bottom ) )[0];
		$this->assertSame( $other_new_id, \get_post( $other_copy_of_middle )->post_parent );
		$this->assertSame( $other_copy_of_middle, \get_post( $other_copy_of_bottom )->post_parent );
		$this->assertSame( 'publish', \get_post_status( $other_copy_of_bottom ) );
		$this->assertCount( 1, \get_comments( [ 'post_id' => $other_copy_of_bottom ] ) );
	}

	/**
	 * Tests that the older method for the child posts copies them below the given post, with the given status.
	 *
	 * @covers ::copy_post_children
	 * @covers ::copy_children
	 * @covers ::get_child_posts
	 *
	 * @return void
	 */
	public function test_copy_post_children() {
		\update_option( 'duplicate_post_copystatus', '1' );

		\wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );

		$parent     = self::factory()->post->create_and_get( [ 'post_type' => 'page' ] );
		$child      = self::factory()->post->create_and_get(
			[
				'post_type'   => 'page',
				'post_parent' => $parent->ID,
			],
		);
		$new_parent = self::factory()->post->create( [ 'post_type' => 'page' ] );

		$this->assertNull( $this->instance->copy_post_children( $new_parent, $parent, 'pending' ) );

		$copies = $this->get_copies_of( $child->ID );
		$this->assertCount( 1, $copies );
		$this->assertSame( $new_parent, \get_post( $copies[0] )->post_parent );
		$this->assertSame( 'pending', \get_post_status( $copies[0] ) );
	}

	/**
	 * Tests that the caller gets a draft when it asks for one, also when the settings say that the status is copied,
	 * and that the settings decide when the caller asks for no status.
	 *
	 * @covers ::create_copy
	 * @covers ::copy_with_checks
	 * @covers ::store_copy
	 * @covers ::finish_copy
	 * @covers ::get_new_post_from_settings
	 *
	 * @return void
	 */
	public function test_create_copy_as_a_draft() {
		\update_option( 'duplicate_post_copystatus', '1' );

		$this->log_in_as_a_user_who_may_copy();

		$post = self::factory()->post->create_and_get( [ 'post_status' => 'publish' ] );

		$as_the_setting_says = $this->instance->create_copy( $post );
		$as_a_draft          = $this->instance->create_copy( $post, [], 'draft' );

		$this->assertSame( 'publish', \get_post_status( $as_the_setting_says ) );
		$this->assertSame( 'draft', \get_post_status( $as_a_draft ) );
	}

	/**
	 * Tests that a copy without custom fields has the featured image and the page template of the original,
	 * and that it has neither when their own options are off too.
	 *
	 * @covers ::create_copy
	 * @covers ::store_copy
	 * @covers ::copy_custom_fields
	 * @covers ::copy_attachments_comments_and_taxonomies
	 * @covers ::copy_meta_from_settings
	 *
	 * @return void
	 */
	public function test_create_copy_without_custom_fields() {
		$this->log_in_as_a_user_who_may_copy();

		$image = self::factory()->attachment->create();
		$post  = self::factory()->post->create_and_get( [ 'post_type' => 'page' ] );
		\update_post_meta( $post->ID, '_thumbnail_id', $image );
		\update_post_meta( $post->ID, '_wp_page_template', 'templates/wide.php' );
		\update_post_meta( $post->ID, 'price', '12' );

		$with_everything = $this->instance->create_copy( $post );
		$without_fields  = $this->instance->create_copy( $post, [ 'copy_meta' => false ] );
		$without_all     = $this->instance->create_copy(
			$post,
			[
				'copy_meta'      => false,
				'copy_thumbnail' => false,
				'copy_template'  => false,
			],
		);

		$this->assertSame( [ (string) $image ], \get_post_meta( $with_everything, '_thumbnail_id', false ) );
		$this->assertSame( [ 'templates/wide.php' ], \get_post_meta( $with_everything, '_wp_page_template', false ) );
		$this->assertSame( [ '12' ], \get_post_meta( $with_everything, 'price', false ) );

		$this->assertSame( [ (string) $image ], \get_post_meta( $without_fields, '_thumbnail_id', false ) );
		$this->assertSame( [ 'templates/wide.php' ], \get_post_meta( $without_fields, '_wp_page_template', false ) );
		$this->assertSame( [], \get_post_meta( $without_fields, 'price', false ) );

		$this->assertSame( [], \get_post_meta( $without_all, '_thumbnail_id', false ) );
		$this->assertSame( [], \get_post_meta( $without_all, '_wp_page_template', false ) );
		$this->assertSame( [], \get_post_meta( $without_all, 'price', false ) );
	}

	/**
	 * Tests that a copy without taxonomies has the post format of the original, and no format when its own option is off too.
	 *
	 * @covers ::create_copy
	 * @covers ::store_copy
	 * @covers ::copy_custom_fields
	 * @covers ::copy_attachments_comments_and_taxonomies
	 * @covers ::copy_terms
	 * @covers ::get_taxonomies_of_post_type
	 *
	 * @return void
	 */
	public function test_create_copy_without_taxonomies() {
		$this->log_in_as_a_user_who_may_copy();

		$post = self::factory()->post->create_and_get();
		\wp_set_post_tags( $post->ID, [ 'a tag' ] );
		\set_post_format( $post->ID, 'aside' );

		$with_everything    = $this->instance->create_copy( $post );
		$without_taxonomies = $this->instance->create_copy( $post, [ 'copy_taxonomies' => false ] );
		$without_all        = $this->instance->create_copy(
			$post,
			[
				'copy_taxonomies' => false,
				'copy_format'     => false,
			],
		);

		$this->assertSame( 'aside', \get_post_format( $with_everything ) );
		$this->assertSame( [ 'a tag' ], \wp_get_post_tags( $with_everything, [ 'fields' => 'names' ] ) );

		$this->assertSame( 'aside', \get_post_format( $without_taxonomies ) );
		$this->assertSame( [], \wp_get_post_tags( $without_taxonomies, [ 'fields' => 'names' ] ) );

		$this->assertFalse( \get_post_format( $without_all ) );
		$this->assertSame( [], \wp_get_post_tags( $without_all, [ 'fields' => 'names' ] ) );
	}

	/**
	 * Tests that a caller that switches the filters off gets the terms of a taxonomy that a function on the filter leaves out.
	 *
	 * @covers ::copy_post_taxonomies
	 * @covers ::copy_taxonomies_from_settings
	 * @covers ::get_taxonomies_excludelist
	 * @covers ::copy_terms
	 *
	 * @return void
	 */
	public function test_copy_post_taxonomies_without_the_filters() {
		$post = self::factory()->post->create_and_get();
		\wp_set_post_tags( $post->ID, [ 'a tag' ] );
		$new_id = self::factory()->post->create();

		\add_filter(
			'duplicate_post_taxonomies_excludelist_filter',
			static function ( $taxonomies_excludelist ) {
				$taxonomies_excludelist[] = 'post_tag';

				return $taxonomies_excludelist;
			},
		);

		$this->instance->copy_post_taxonomies(
			$new_id,
			$post,
			[
				'copy_format'            => true,
				'taxonomies_excludelist' => [],
				'use_filters'            => false,
			],
		);

		$this->assertSame( [ 'a tag' ], \wp_get_post_tags( $new_id, [ 'fields' => 'names' ] ) );
	}

	/**
	 * Logs in an administrator who has the right to copy posts.
	 *
	 * @return void
	 */
	private function log_in_as_a_user_who_may_copy() {
		$user = self::factory()->user->create_and_get( [ 'role' => 'administrator' ] );
		$user->add_cap( 'copy_posts' );

		\wp_set_current_user( $user->ID );
	}

	/**
	 * Returns the IDs of all posts, of every type and status.
	 *
	 * @return array<int> The IDs.
	 */
	private function get_all_post_ids() {
		$ids = \get_posts(
			[
				'post_type'   => 'any',
				'post_status' => 'any',
				'numberposts' => -1,
				'fields'      => 'ids',
				'orderby'     => 'ID',
				'order'       => 'ASC',
			],
		);

		return \array_map( 'intval', $ids );
	}

	/**
	 * Returns the IDs of the posts that are stored as a copy of a post.
	 *
	 * @param int $original_id The ID of the original.
	 *
	 * @return array<int> The IDs of the copies.
	 */
	private function get_copies_of( $original_id ) {
		$copies = [];
		foreach ( $this->get_all_post_ids() as $id ) {
			if ( (int) \get_post_meta( $id, '_dp_original', true ) === $original_id ) {
				$copies[] = $id;
			}
		}

		return $copies;
	}
}
