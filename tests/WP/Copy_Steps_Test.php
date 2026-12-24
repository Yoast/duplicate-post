<?php

namespace Yoast\WP\Duplicate_Post\Tests\WP;

use WP_Post;
use Yoast\WP\Duplicate_Post\Post_Duplicator;
use Yoast\WPTestUtils\WPIntegration\TestCase;

/**
 * Tests what other plugins can do to a copy that follows the settings, through the hooks of the plugin.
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
	 * Hooks the steps of a copy as the plugin does, and creates a post with a custom field and a tag.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		\set_current_screen( 'edit.php' );

		\update_option( 'duplicate_post_types_enabled', [ 'post', 'page' ] );
		\update_option( 'duplicate_post_copytitle', '1' );
		\update_option( 'duplicate_post_title_prefix', '' );
		\update_option( 'duplicate_post_title_suffix', '' );
		\update_option( 'duplicate_post_blacklist', '' );
		\update_option( 'duplicate_post_taxonomies_blacklist', [] );

		// Hooks the steps of a copy, as the plugin does on admin_init.
		\duplicate_post_admin_init();

		\wp_set_current_user( $this->factory->user->create( [ 'role' => 'administrator' ] ) );

		$this->instance = new Post_Duplicator();
		$this->original = $this->factory->post->create_and_get( [ 'post_title' => 'The original' ] );

		\add_post_meta( $this->original->ID, 'a_custom_field', 'a value' );
		\wp_set_post_tags( $this->original->ID, [ 'a tag' ] );
	}

	/**
	 * Tests that a step that another plugin removed does not run.
	 *
	 * @covers ::create_duplicate_from_settings
	 *
	 * @return void
	 */
	public function test_a_step_that_was_removed_does_not_run() {
		\remove_action( 'duplicate_post_after_duplicated', 'duplicate_post_copy_post_taxonomies', 50 );

		$copy_id = $this->instance->create_duplicate_from_settings( $this->original );

		$this->assertSame( [ 'a value' ], \get_post_meta( $copy_id, 'a_custom_field', false ) );
		$this->assertSame( [], \wp_get_post_tags( $copy_id, [ 'fields' => 'names' ] ) );
	}

	/**
	 * Tests that a callback of another plugin between two steps sees the result of the first step only.
	 *
	 * @covers ::create_duplicate_from_settings
	 *
	 * @return void
	 */
	public function test_a_callback_between_two_steps_sees_the_copy_half_filled() {
		$seen = [];

		\add_action(
			'duplicate_post_after_duplicated',
			static function ( $copy_id ) use ( &$seen ) {
				$seen = [
					'custom field' => \get_post_meta( $copy_id, 'a_custom_field', false ),
					'tags'         => \wp_get_post_tags( $copy_id, [ 'fields' => 'names' ] ),
				];
			},
			30,
		);

		$copy_id = $this->instance->create_duplicate_from_settings( $this->original );

		$this->assertSame(
			[
				'custom field' => [ 'a value' ],
				'tags'         => [],
			],
			$seen,
		);
		$this->assertSame( [ 'a tag' ], \wp_get_post_tags( $copy_id, [ 'fields' => 'names' ] ) );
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
}
