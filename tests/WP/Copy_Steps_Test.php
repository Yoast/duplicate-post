<?php

namespace Yoast\WP\Duplicate_Post\Tests\WP;

use WP_Post;
use Yoast\WP\Duplicate_Post\Compat\Legacy_Copy_Hooks;
use Yoast\WP\Duplicate_Post\Post_Duplicator;
use Yoast\WP\Duplicate_Post\Service_Provider;
use Yoast\WPTestUtils\WPIntegration\TestCase;

/**
 * Tests what other plugins can do to a copy that follows the settings, through the hooks of the plugin,
 * and the parts that such a copy gets.
 *
 * @coversDefaultClass \Yoast\WP\Duplicate_Post\Post_Duplicator
 */
final class Copy_Steps_Test extends TestCase {

	/**
	 * Instance of the Post_Duplicator class.
	 *
	 * @var Post_Duplicator
	 */
	private $instance;

	/**
	 * The original post.
	 *
	 * @var WP_Post
	 */
	private $original;

	/**
	 * Loads the functions that are hooked as the steps of a copy.
	 *
	 * @return void
	 */
	public static function set_up_before_class() {
		parent::set_up_before_class();

		// The file returns early when is_admin() is false, which is the case in the WP tests.
		\set_current_screen( 'edit.php' );

		if ( ! \function_exists( 'duplicate_post_create_duplicate' ) ) {
			require_once \DUPLICATE_POST_PATH . 'admin-functions.php';
		}
	}

	/**
	 * Creates a post with a custom field and a tag.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		\update_option( 'duplicate_post_types_enabled', [ 'post', 'page' ] );
		\update_option( 'duplicate_post_copytitle', '1' );
		\update_option( 'duplicate_post_title_prefix', '' );
		\update_option( 'duplicate_post_title_suffix', '' );
		\update_option( 'duplicate_post_blacklist', '' );
		\update_option( 'duplicate_post_taxonomies_blacklist', [] );
		\update_option( 'duplicate_post_copychildren', '0' );
		\update_option( 'duplicate_post_copycomments', '0' );
		\update_option( 'duplicate_post_copyattachments', '0' );

		\wp_set_current_user( $this->factory->user->create( [ 'role' => 'administrator' ] ) );

		$this->instance = new Post_Duplicator();
		$this->original = $this->factory->post->create_and_get( [ 'post_title' => 'The original' ] );

		\add_post_meta( $this->original->ID, 'a_custom_field', 'a value' );
		\wp_set_post_tags( $this->original->ID, [ 'a tag' ] );
	}

	/**
	 * Tests that a copy gets its custom fields, taxonomies, comments and child posts outside wp-admin.
	 *
	 * @covers ::create_duplicate_from_settings
	 * @covers ::copy_parts
	 *
	 * @return void
	 */
	public function test_a_copy_gets_its_parts_outside_wp_admin() {
		\set_current_screen( 'front' );
		\update_option( 'duplicate_post_copychildren', '1' );
		\update_option( 'duplicate_post_copycomments', '1' );

		$this->factory->comment->create( [ 'comment_post_ID' => $this->original->ID ] );
		$this->create_child( 'The child' );

		$copy_id = $this->instance->create_duplicate_from_settings( $this->original );

		$this->assertFalse( \is_admin() );
		$this->assertSame( [ 'a value' ], \get_post_meta( $copy_id, 'a_custom_field', false ) );
		$this->assertSame( [ 'a tag' ], \wp_get_post_tags( $copy_id, [ 'fields' => 'names' ] ) );
		$this->assertCount( 1, \get_comments( [ 'post_id' => $copy_id ] ) );
		$this->assertSame( [ 'The child' ], $this->get_titles_of_children( $copy_id ) );
	}

	/**
	 * Tests that other code can leave a part out of a copy with the filter, and what the filter receives.
	 *
	 * @covers ::create_duplicate_from_settings
	 * @covers ::get_copy_options
	 * @covers ::copy_parts
	 *
	 * @return void
	 */
	public function test_the_filter_leaves_a_part_out() {
		$received = [];

		\add_filter(
			'duplicate_post_copy_options',
			static function ( $options, $post, $status, $parent_id ) use ( &$received ) {
				$received = [ $options['copy_meta'], $options['copy_taxonomies'], $post->ID, $status, $parent_id ];

				$options['copy_meta'] = false;

				return $options;
			},
			10,
			4,
		);

		$copy_id = $this->instance->create_duplicate_from_settings( $this->original, 'pending' );

		$this->assertSame( [ true, true, $this->original->ID, 'pending', '' ], $received );
		$this->assertSame( [], \get_post_meta( $copy_id, 'a_custom_field', false ) );
		$this->assertSame( [ 'a tag' ], \wp_get_post_tags( $copy_id, [ 'fields' => 'names' ] ) );
	}

	/**
	 * Tests that the options that the filter returns also apply to the post itself, not only to its parts.
	 *
	 * @covers ::create_duplicate_from_settings
	 * @covers ::get_copy_options
	 *
	 * @return void
	 */
	public function test_the_filter_changes_the_new_post() {
		\add_filter(
			'duplicate_post_copy_options',
			static function ( $options ) {
				$options['title_prefix'] = 'Filtered';

				return $options;
			},
		);

		$copy_id = $this->instance->create_duplicate_from_settings( $this->original );

		$this->assertSame( 'Filtered The original', \get_post( $copy_id )->post_title );
	}

	/**
	 * Tests that the filter runs for a child post as a copy of its own, with the ID of the copy of its parent.
	 *
	 * @covers ::create_duplicate_from_settings
	 * @covers ::get_copy_options
	 * @covers ::copy_post_children
	 *
	 * @return void
	 */
	public function test_the_filter_can_change_the_copy_of_a_child_only() {
		\update_option( 'duplicate_post_copychildren', '1' );

		$child = $this->create_child( 'The child' );
		\add_post_meta( $child->ID, 'a_custom_field', 'a value of the child' );

		\add_filter(
			'duplicate_post_copy_options',
			static function ( $options, $post, $status, $parent_id ) {
				if ( ! empty( $parent_id ) ) {
					$options['copy_meta'] = false;
				}

				return $options;
			},
			10,
			4,
		);

		$copy_id       = $this->instance->create_duplicate_from_settings( $this->original );
		$child_copy_id = \get_children( [ 'post_parent' => $copy_id ] );
		$child_copy_id = \key( $child_copy_id );

		$this->assertSame( [ 'a value' ], \get_post_meta( $copy_id, 'a_custom_field', false ) );
		$this->assertSame( [], \get_post_meta( $child_copy_id, 'a_custom_field', false ) );
	}

	/**
	 * Tests that an answer of the filter that is not a list of options is ignored, and that missing entries keep their value.
	 *
	 * @covers ::get_copy_options
	 *
	 * @dataProvider provide_answers_of_the_filter
	 *
	 * @param mixed         $answer        What the filter returns.
	 * @param array<string> $expected_tags The tags of the copy.
	 *
	 * @return void
	 */
	public function test_the_filter_returns_something_else_than_all_options( $answer, $expected_tags ) {
		\add_filter(
			'duplicate_post_copy_options',
			static function () use ( $answer ) {
				return $answer;
			},
		);

		$copy_id = $this->instance->create_duplicate_from_settings( $this->original );

		$this->assertSame( [ 'a value' ], \get_post_meta( $copy_id, 'a_custom_field', false ) );
		$this->assertSame( $expected_tags, \wp_get_post_tags( $copy_id, [ 'fields' => 'names' ] ) );
	}

	/**
	 * Provides answers of the filter that are not a complete list of options.
	 *
	 * @return array<string, array{0: mixed, 1: array<string>}>
	 */
	public static function provide_answers_of_the_filter() {
		return [
			'nothing'         => [ null, [ 'a tag' ] ],
			'one option only' => [ [ 'copy_taxonomies' => false ], [] ],
		];
	}

	/**
	 * Tests that an entry use_filters that other code adds to the options does not stop the filter on the taxonomies to leave out.
	 *
	 * @covers ::create_duplicate_from_settings
	 * @covers ::get_copy_options
	 * @covers ::copy_taxonomies_from_settings
	 *
	 * @return void
	 */
	public function test_the_filter_does_not_switch_off_the_filter_on_the_taxonomies() {
		$category_id = $this->factory->category->create( [ 'name' => 'A category' ] );
		\wp_set_post_categories( $this->original->ID, [ $category_id ] );

		$option_calls   = 0;
		$taxonomy_calls = 0;

		\add_filter(
			'duplicate_post_copy_options',
			static function ( $options ) use ( &$option_calls ) {
				++$option_calls;

				$options['use_filters'] = false;

				return $options;
			},
		);
		\add_filter(
			'duplicate_post_taxonomies_excludelist_filter',
			static function ( $taxonomies_excludelist ) use ( &$taxonomy_calls ) {
				++$taxonomy_calls;

				$taxonomies_excludelist[] = 'post_tag';

				return $taxonomies_excludelist;
			},
		);

		$copy_id = $this->instance->create_duplicate_from_settings( $this->original );

		$this->assertSame( [ 'a value' ], \get_post_meta( $copy_id, 'a_custom_field', false ) );
		$this->assertSame( [ 'A category' ], \wp_get_post_categories( $copy_id, [ 'fields' => 'names' ] ) );
		$this->assertSame( [], \wp_get_post_tags( $copy_id, [ 'fields' => 'names' ] ) );
		$this->assertSame( 1, $option_calls );
		$this->assertSame( 1, $taxonomy_calls );
	}

	/**
	 * Tests that other code on the action sees a copy with all its parts.
	 *
	 * @covers ::create_duplicate_from_settings
	 * @covers ::copy_parts
	 *
	 * @return void
	 */
	public function test_other_code_on_the_action_sees_the_complete_copy() {
		$this->attach_the_deprecated_functions();

		$seen = [];

		\add_action(
			'duplicate_post_after_duplicated',
			static function ( $copy_id ) use ( &$seen ) {
				$seen = [
					'custom field' => \get_post_meta( $copy_id, 'a_custom_field', false ),
					'tags'         => \wp_get_post_tags( $copy_id, [ 'fields' => 'names' ] ),
				];
			},
			5,
		);

		$this->instance->create_duplicate_from_settings( $this->original );

		$this->assertSame(
			[
				'custom field' => [ 'a value' ],
				'tags'         => [ 'a tag' ],
			],
			$seen,
		);
	}

	/**
	 * Tests that a part is copied once while its deprecated function is attached to the action.
	 *
	 * @covers ::create_duplicate_from_settings
	 * @covers \Yoast\WP\Duplicate_Post\Compat\Legacy_Copy_Hooks::register_hooks
	 * @covers \Yoast\WP\Duplicate_Post\Compat\Legacy_Copy_Hooks::apply_removed_functions
	 *
	 * @return void
	 */
	public function test_a_part_is_copied_once_while_its_deprecated_function_is_attached() {
		\update_option( 'duplicate_post_copycomments', '1' );
		$this->attach_the_deprecated_functions();

		$this->factory->comment->create( [ 'comment_post_ID' => $this->original->ID ] );

		$copy_id = $this->instance->create_duplicate_from_settings( $this->original );

		$this->assertSame( 10, \has_action( 'duplicate_post_after_duplicated', 'duplicate_post_copy_post_meta_info' ) );
		$this->assertSame( [ 'a value' ], \get_post_meta( $copy_id, 'a_custom_field', false ) );
		$this->assertCount( 1, \get_comments( [ 'post_id' => $copy_id ] ) );
	}

	/**
	 * Tests that a part whose deprecated function other code removed from the action is left out,
	 * and that this is reported once during a request.
	 *
	 * @covers ::create_duplicate_from_settings
	 * @covers \Yoast\WP\Duplicate_Post\Compat\Legacy_Copy_Hooks::apply_removed_functions
	 *
	 * @return void
	 */
	public function test_a_step_that_was_removed_does_not_run() {
		$this->attach_the_deprecated_functions();
		$this->setExpectedDeprecated( "remove_action( 'duplicate_post_after_duplicated', 'duplicate_post_copy_post_taxonomies' )" );

		$reports = 0;
		\add_action(
			'deprecated_function_run',
			static function () use ( &$reports ) {
				++$reports;
			},
		);

		\remove_action( 'duplicate_post_after_duplicated', 'duplicate_post_copy_post_taxonomies', 50 );

		$copy_id       = $this->instance->create_duplicate_from_settings( $this->original );
		$later_copy_id = $this->instance->create_duplicate_from_settings( $this->original );

		$this->assertSame( [ 'a value' ], \get_post_meta( $copy_id, 'a_custom_field', false ) );
		$this->assertSame( [], \wp_get_post_tags( $copy_id, [ 'fields' => 'names' ] ) );
		$this->assertSame( [], \wp_get_post_tags( $later_copy_id, [ 'fields' => 'names' ] ) );
		$this->assertSame( 1, $reports );
	}

	/**
	 * Tests that a part is copied once when other code moved its deprecated function to another priority.
	 *
	 * @covers ::create_duplicate_from_settings
	 * @covers \Yoast\WP\Duplicate_Post\Compat\Legacy_Copy_Hooks::apply_removed_functions
	 *
	 * @return void
	 */
	public function test_a_step_that_was_moved_runs_once() {
		$this->attach_the_deprecated_functions();
		$this->setExpectedDeprecated( "remove_action( 'duplicate_post_after_duplicated', 'duplicate_post_copy_post_meta_info' )" );
		$this->setExpectedDeprecated( 'duplicate_post_copy_post_meta_info' );

		\remove_action( 'duplicate_post_after_duplicated', 'duplicate_post_copy_post_meta_info', 10 );
		\add_action( 'duplicate_post_after_duplicated', 'duplicate_post_copy_post_meta_info', 60, 2 );

		$copy_id = $this->instance->create_duplicate_from_settings( $this->original );

		$this->assertSame( [ 'a value' ], \get_post_meta( $copy_id, 'a_custom_field', false ) );
	}

	/**
	 * Tests that a part is copied once when other code removed its deprecated function and attached it again the old way.
	 *
	 * @covers ::create_duplicate_from_settings
	 * @covers \Yoast\WP\Duplicate_Post\Compat\Legacy_Copy_Hooks::apply_removed_functions
	 *
	 * @return void
	 */
	public function test_a_step_that_was_removed_and_attached_again_runs_once() {
		$this->attach_the_deprecated_functions();
		$this->setExpectedDeprecated( "remove_action( 'duplicate_post_after_duplicated', 'duplicate_post_copy_post_meta_info' )" );
		$this->setExpectedDeprecated( 'duplicate_post_copy_post_meta_info' );

		\remove_action( 'duplicate_post_after_duplicated', 'duplicate_post_copy_post_meta_info', 10 );
		\add_action( 'duplicate_post_after_duplicated', 'duplicate_post_copy_post_meta_info', 10, 2 );

		$copy_id = $this->instance->create_duplicate_from_settings( $this->original );

		$this->assertSame( [ 'a value' ], \get_post_meta( $copy_id, 'a_custom_field', false ) );
	}

	/**
	 * Tests that a deprecated function that other code calls copies its part, also when the setting of that part is off.
	 *
	 * @covers ::copy_post_comments
	 * @covers ::get_copy_options
	 *
	 * @return void
	 */
	public function test_a_deprecated_function_that_other_code_calls_copies_its_part() {
		$this->setExpectedDeprecated( 'duplicate_post_copy_comments' );

		$this->factory->comment->create( [ 'comment_post_ID' => $this->original->ID ] );
		$other_post_id = $this->factory->post->create();

		\duplicate_post_copy_comments( $other_post_id, $this->original );

		$this->assertCount( 1, \get_comments( [ 'post_id' => $other_post_id ] ) );
	}

	/**
	 * Tests that a deprecated function that other code attached to a deprecated action still runs there.
	 *
	 * @covers ::create_duplicate_from_settings
	 *
	 * @return void
	 */
	public function test_a_deprecated_function_on_a_deprecated_action_still_runs() {
		$this->setExpectedDeprecated( 'dp_duplicate_post' );
		$this->setExpectedDeprecated( 'duplicate_post_copy_post_taxonomies' );

		\add_filter(
			'duplicate_post_copy_options',
			static function ( $options ) {
				$options['copy_taxonomies'] = false;

				return $options;
			},
		);
		\add_action( 'dp_duplicate_post', 'duplicate_post_copy_post_taxonomies', 50, 2 );

		$copy_id = $this->instance->create_duplicate_from_settings( $this->original );

		$this->assertSame( [ 'a tag' ], \wp_get_post_tags( $copy_id, [ 'fields' => 'names' ] ) );
	}

	/**
	 * Tests that a child post whose copy is refused is left out, and that the other child posts are copied.
	 *
	 * @covers ::create_duplicate_from_settings
	 * @covers ::copy_post_children
	 *
	 * @return void
	 */
	public function test_a_child_whose_copy_is_refused_is_left_out() {
		\update_option( 'duplicate_post_copychildren', '1' );

		$this->create_child( 'A child that may not be copied' );
		$this->create_child( 'A child that may be copied' );

		\add_filter(
			'duplicate_post_allow',
			static function ( $is_allowed, $post ) {
				return ( $post->post_title !== 'A child that may not be copied' );
			},
			10,
			2,
		);

		$copy_id = $this->instance->create_duplicate_from_settings( $this->original );

		$this->assertIsInt( $copy_id );
		$this->assertSame( [ 'A child that may be copied' ], $this->get_titles_of_children( $copy_id ) );
	}

	/**
	 * Tests that the copy of a post that the logged-in user is not allowed to edit is refused.
	 *
	 * @covers ::create_duplicate_from_settings
	 *
	 * @return void
	 */
	public function test_a_post_that_the_user_cannot_edit_is_refused() {
		\wp_set_current_user( $this->factory->user->create( [ 'role' => 'author' ] ) );

		$this->assertFalse( \current_user_can( 'edit_post', $this->original->ID ) );

		$posts_before = \array_sum( (array) \wp_count_posts() );
		$result       = $this->instance->create_duplicate_from_settings( $this->original );

		$this->assertTrue( $this->instance->is_refusal( $result ) );
		$this->assertSame( 'You aren\'t allowed to duplicate this post', $result->get_error_message() );
		$this->assertSame( $posts_before, \array_sum( (array) \wp_count_posts() ) );
	}

	/**
	 * Tests that a post is copied when no user is logged in.
	 *
	 * @covers ::create_duplicate_from_settings
	 *
	 * @return void
	 */
	public function test_a_post_is_copied_when_no_user_is_logged_in() {
		\wp_set_current_user( 0 );

		$copy_id = $this->instance->create_duplicate_from_settings( $this->original );

		$this->assertIsInt( $copy_id );
		$this->assertSame( 'The original', \get_post( $copy_id )->post_title );
	}

	/**
	 * Tests that a child post that the logged-in user is not allowed to edit is left out, and that the other child posts are copied.
	 *
	 * @covers ::create_duplicate_from_settings
	 * @covers ::copy_post_children
	 *
	 * @return void
	 */
	public function test_a_child_that_the_user_cannot_edit_is_left_out() {
		\update_option( 'duplicate_post_copychildren', '1' );

		$author_id = $this->factory->user->create( [ 'role' => 'author' ] );
		$own       = $this->create_child( 'A child of the user' );
		$others    = $this->create_child( 'A child of another user' );

		foreach ( [ $this->original, $own ] as $post ) {
			\wp_update_post(
				[
					'ID'          => $post->ID,
					'post_author' => $author_id,
				],
			);
		}
		\wp_set_current_user( $author_id );

		$this->assertTrue( \current_user_can( 'edit_post', $this->original->ID ) );
		$this->assertTrue( \current_user_can( 'edit_post', $own->ID ) );
		$this->assertFalse( \current_user_can( 'edit_post', $others->ID ) );

		$copy_id = $this->instance->create_duplicate_from_settings( $this->original );

		$this->assertIsInt( $copy_id );
		$this->assertSame( [ 'A child of the user' ], $this->get_titles_of_children( $copy_id ) );
	}

	/**
	 * Tests that every child post is copied when no user is logged in.
	 *
	 * @covers ::copy_post_children
	 *
	 * @return void
	 */
	public function test_every_child_is_copied_when_no_user_is_logged_in() {
		\update_option( 'duplicate_post_copychildren', '1' );

		$this->create_child( 'A child' );
		$this->create_child( 'Another child' );

		\wp_set_current_user( 0 );

		$copy_id = $this->instance->create_duplicate_from_settings( $this->original );
		$titles  = $this->get_titles_of_children( $copy_id );
		\sort( $titles, \SORT_STRING );

		$this->assertIsInt( $copy_id );
		$this->assertSame( [ 'A child', 'Another child' ], $titles );
	}

	/**
	 * Tests that a setting that another plugin changes right before the copy applies to that copy.
	 *
	 * @covers ::create_duplicate_from_settings
	 *
	 * @return void
	 */
	public function test_a_setting_changed_right_before_the_copy_applies_to_it() {
		\add_action(
			'duplicate_post_pre_copy',
			static function () {
				\update_option( 'duplicate_post_title_prefix', 'Changed' );
			},
		);

		$copy_id = $this->instance->create_duplicate_from_settings( $this->original );

		$this->assertSame( 'Changed The original', \get_post( $copy_id )->post_title );
	}

	/**
	 * Attaches the deprecated functions to the action, as the plugin does on admin_init.
	 *
	 * @return void
	 */
	private function attach_the_deprecated_functions() {
		\set_current_screen( 'edit.php' );
		Service_Provider::get_container()->get( Legacy_Copy_Hooks::class )->register_hooks();
	}

	/**
	 * Creates a child of the original post.
	 *
	 * @param string $title The title of the child.
	 *
	 * @return WP_Post The child.
	 */
	private function create_child( $title ) {
		return $this->factory->post->create_and_get(
			[
				'post_title'  => $title,
				'post_parent' => $this->original->ID,
			],
		);
	}

	/**
	 * Returns the titles of the child posts of a post.
	 *
	 * @param int $post_id The ID of the post.
	 *
	 * @return array<string> The titles.
	 */
	private function get_titles_of_children( $post_id ) {
		return \array_values( \wp_list_pluck( \get_children( [ 'post_parent' => $post_id ] ), 'post_title' ) );
	}
}
