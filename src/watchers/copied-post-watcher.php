<?php

namespace Yoast\WP\Duplicate_Post\Watchers;

use WP_Post;
use Yoast\WP\Duplicate_Post\Rewrite_Copies;
use Yoast\WP\Duplicate_Post\UI\Edit_Screen;

/**
 * Duplicate Post class to watch if the current post has a Rewrite & Republish copy.
 *
 * @internal This class is not part of the public surface of the plugin. It can change or go away in any release.
 */
class Copied_Post_Watcher {

	/**
	 * The relationship between a post and its Rewrite & Republish copy.
	 *
	 * @var Rewrite_Copies
	 */
	protected $rewrite_copies;

	/**
	 * The edit screen of a post.
	 *
	 * @var Edit_Screen
	 */
	protected $edit_screen;

	/**
	 * Initializes the class.
	 *
	 * @param Rewrite_Copies $rewrite_copies The relationship between a post and its Rewrite & Republish copy.
	 * @param Edit_Screen    $edit_screen    The edit screen of a post.
	 */
	public function __construct( Rewrite_Copies $rewrite_copies, Edit_Screen $edit_screen ) {
		$this->rewrite_copies = $rewrite_copies;
		$this->edit_screen    = $edit_screen;
	}

	/**
	 * Adds hooks to integrate with WordPress.
	 *
	 * @return void
	 */
	public function register_hooks() {
		\add_action( 'admin_notices', [ $this, 'add_admin_notice' ] );
		\add_action( 'enqueue_block_editor_assets', [ $this, 'add_block_editor_notice' ], 11 );
	}

	/**
	 * Generates the translated text for the notice.
	 *
	 * @param WP_Post $post The current post object.
	 *
	 * @return string The translated text for the notice.
	 */
	private function build_notice_text( $post ) {
		$copy = $this->rewrite_copies->get_copy( $post );

		if ( $copy && $copy->post_status === 'trash' ) {
			$trash_url       = \add_query_arg(
				[
					'post_status' => 'trash',
					'post_type'   => $post->post_type,
				],
				\admin_url( 'edit.php' ),
			);
			$view_trash_html = \sprintf(
				' <a href="%1$s">%2$s</a>',
				\esc_url( $trash_url ),
				\__( 'View trash.', 'duplicate-post' ),
			);

			return \__(
				'You can only make one Rewrite & Republish duplicate at a time, and a duplicate of this post already exists in the trash. Permanently delete it if you want to make a new duplicate.',
				'duplicate-post',
			) . $view_trash_html;
		}

		$edit_url  = ( $copy instanceof WP_Post ) ? \get_edit_post_link( $copy->ID, 'raw' ) : '';
		$link_html = '';
		if ( ! empty( $edit_url ) ) {
			$link_html = \sprintf(
				' <a href="%1$s">%2$s</a>',
				\esc_url( $edit_url ),
				\__( 'Edit the duplicate.', 'duplicate-post' ),
			);
		}

		if ( empty( $copy ) || $copy->post_status !== 'future' ) {
			return \__(
				'A duplicate of this post was made. Please note that any changes you make to this post will be replaced when the duplicated version is republished.',
				'duplicate-post',
			) . $link_html;
		}

		return \sprintf(
			/* translators: %1$s: scheduled date of the copy, %2$s: scheduled time of the copy. */
			\__(
				'A duplicate of this post was made, which is scheduled to replace this post on %1$s at %2$s.',
				'duplicate-post',
			),
			\get_the_time( \get_option( 'date_format' ), $copy ),
			\get_the_time( \get_option( 'time_format' ), $copy ),
		) . $link_html;
	}

	/**
	 * Shows a notice on the Classic editor.
	 *
	 * @return void
	 */
	public function add_admin_notice() {
		if ( ! $this->edit_screen->is_classic_editor() ) {
			return;
		}

		$post = \get_post();

		if ( ! $post instanceof WP_Post ) {
			return;
		}

		if ( $this->rewrite_copies->has_copy( $post ) ) {
			print '<div id="message" class="notice notice-warning is-dismissible fade"><p>'
				. \wp_kses( $this->build_notice_text( $post ), [ 'a' => [ 'href' => [] ] ] )
				. '</p></div>';
		}
	}

	/**
	 * Shows a notice on the Block editor.
	 *
	 * @return void
	 */
	public function add_block_editor_notice() {
		$post = \get_post();

		if ( ! $post instanceof WP_Post ) {
			return;
		}

		if ( $this->rewrite_copies->has_copy( $post ) ) {

			$notice = [
				'text'          => $this->build_notice_text( $post ),
				'status'        => 'warning',
				'isDismissible' => true,
				'isHTML'        => true,
			];

			\wp_add_inline_script(
				'duplicate_post_edit_script',
				'duplicatePostNotices.has_rewrite_and_republish_notice = ' . \wp_json_encode( $notice ) . ';',
				'before',
			);
		}
	}

	/* ********************* DEPRECATED METHODS ********************* */

	/**
	 * Generates the translated text for the notice.
	 *
	 * @deprecated 4.8
	 * @codeCoverageIgnore
	 *
	 * @param WP_Post $post The current post object.
	 *
	 * @return string The translated text for the notice.
	 */
	public function get_notice_text( $post ) {
		\_deprecated_function( __METHOD__, 'Yoast Duplicate Post 4.8' );

		return $this->build_notice_text( $post );
	}
}
