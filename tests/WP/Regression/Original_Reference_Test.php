<?php

namespace Yoast\WP\Duplicate_Post\Tests\WP\Regression;

use WP_Post;

/**
 * Describes the box "Duplicate Post" on the screen of the classic editor, and its tick box that removes the link from a copy to its original.
 *
 * Every test is one wp-admin request of an administrator.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 *
 * @coversNothing
 */
final class Original_Reference_Test extends Separate_Request_TestCase {

	use Stored_Rewrites;

	/**
	 * The settings that were changed before the request: the first value of the case.
	 *
	 * @return array<string, mixed>
	 */
	protected function get_stored_settings() {
		return $this->getProvidedData()[0];
	}

	/**
	 * The role of the user who makes the request.
	 *
	 * @return string
	 */
	protected function get_user_role() {
		return ( ( $this->getProvidedData()[4] ?? '' ) === 'by a user who may not edit the post' ) ? 'contributor' : 'administrator';
	}

	/**
	 * Tests for which posts the screen that edits a post shows the box with the original.
	 *
	 * @dataProvider provide_edit_screens
	 *
	 * @param array<string, mixed> $settings     The settings that were changed before the request.
	 * @param string               $editor       The editor that the site uses for the post.
	 * @param string               $kind_of_post The post that is edited.
	 * @param bool                 $is_shown     Whether the box is shown.
	 *
	 * @return void
	 */
	public function test_box_with_the_original_is_shown_for_a_copy_in_the_classic_editor( array $settings, $editor, $kind_of_post, $is_shown ) {
		\add_filter( 'use_block_editor_for_post', ( $editor === 'the classic editor' ) ? '__return_false' : '__return_true' );

		$post = $this->create_post_of_kind( $kind_of_post );

		$this->assertSame( $is_shown, \in_array( 'duplicate_post_show_original', $this->get_edit_screen_boxes( $post ), true ) );
	}

	/**
	 * Provides the settings, the editor and the post of an edit screen.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string, 2: string, 3: bool}>
	 */
	public static function provide_edit_screens() {
		$box_on = [ 'duplicate_post_show_original_meta_box' => '1' ];

		return [
			'the box is switched on, a copy'               => [ $box_on, 'the classic editor', 'a copy', true ],
			'the box is switched on, a rewrite copy'       => [ $box_on, 'the classic editor', 'a rewrite copy', true ],
			'the box is switched on, not a copy'           => [ $box_on, 'the classic editor', 'an ordinary post', false ],
			'the box is switched on, the block editor'     => [ $box_on, 'the block editor', 'a copy', false ],
			'the box is switched off, a copy'              => [ [], 'the classic editor', 'a copy', false ],
			'the box is switched on, a copy of a post type that is not enabled' => [
				[
					'duplicate_post_show_original_meta_box' => '1',
					'duplicate_post_types_enabled' => [ 'page' ],
				],
				'the classic editor',
				'a copy',
				false,
			],
		];
	}

	/**
	 * Tests that saving a copy with the tick box ticked removes the link to the original, and only then.
	 *
	 * @dataProvider provide_saves_from_the_classic_editor
	 *
	 * @param array<string, mixed> $settings        The settings that were changed before the request.
	 * @param string               $kind_of_post    The post that is saved.
	 * @param bool                 $is_ticked       Whether the tick box is ticked.
	 * @param bool                 $is_link_removed Whether the post has no link to an original afterwards.
	 * @param string               $kind_of_save    The save: `by the user`, `by a user who may not edit the post`, `automatic`.
	 *
	 * @return void
	 */
	public function test_ticked_box_removes_the_link_to_the_original( array $settings, $kind_of_post, $is_ticked, $is_link_removed, $kind_of_save ) {
		$post = $this->create_post_of_kind( $kind_of_post );

		$this->assertSame( ( $kind_of_save !== 'by a user who may not edit the post' ), \current_user_can( 'edit_post', $post->ID ) );

		$fields = ( $is_ticked ) ? [ 'duplicate_post_remove_original' => 'duplicate_post_remove_original' ] : [];

		if ( $kind_of_save === 'automatic' ) {
			$this->autosave_from_classic_editor( $post, $fields );

			$this->assertNotFalse( \wp_get_post_autosave( $post->ID ), 'WordPress did not save on its own.' );
		}
		else {
			$this->save_from_classic_editor( $post, $fields );
		}

		$this->assertSame( $is_link_removed, ( \get_post_meta( $post->ID, '_dp_original', true ) === '' ) );
	}

	/**
	 * Provides the settings, the post and the tick box of a save from the classic editor.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string, 2: bool, 3: bool, 4: string}>
	 */
	public static function provide_saves_from_the_classic_editor() {
		$box_on    = [ 'duplicate_post_show_original_meta_box' => '1' ];
		$column_on = [ 'duplicate_post_show_original_column' => '1' ];

		return [
			'the box is switched on, ticked'         => [ $box_on, 'a copy', true, true, 'by the user' ],
			'the box is switched on, not ticked'     => [ $box_on, 'a copy', false, false, 'by the user' ],
			'only the column is switched on, ticked' => [ $column_on, 'a copy', true, true, 'by the user' ],
			'the box and the column are switched off, ticked' => [ [], 'a copy', true, false, 'by the user' ],
			'ticked, an automatic save'              => [ $box_on, 'a copy', true, false, 'automatic' ],
			'ticked, a save by a user who may not edit the post' => [ $box_on, 'a copy', true, false, 'by a user who may not edit the post' ],
		];
	}

	/**
	 * Creates the post that a case is about.
	 *
	 * @param string $kind The kind of post.
	 *
	 * @return WP_Post
	 */
	private function create_post_of_kind( $kind ) {
		$original = $this->create_original();

		if ( $kind === 'a rewrite copy' ) {
			return $this->store_rewrite_copy_of( $original );
		}

		$post = self::factory()->post->create_and_get(
			[
				'post_status' => 'draft',
				'post_author' => $original->post_author,
			],
		);

		if ( $kind === 'a copy' ) {
			\update_post_meta( $post->ID, '_dp_original', $original->ID );
		}

		return $post;
	}
}
