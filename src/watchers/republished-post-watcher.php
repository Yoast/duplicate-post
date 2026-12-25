<?php

namespace Yoast\WP\Duplicate_Post\Watchers;

use Yoast\WP\Duplicate_Post\UI\Edit_Screen;

/**
 * Duplicate Post class to watch if the post has been republished for Rewrite & Republish.
 *
 * @since 4.0
 *
 * @internal This class is not part of the public surface of the plugin. It can change or go away in any release.
 */
class Republished_Post_Watcher {

	/**
	 * The edit screen of a post.
	 *
	 * @var Edit_Screen
	 */
	protected $edit_screen;

	/**
	 * Initializes the class.
	 *
	 * @param Edit_Screen $edit_screen The edit screen of a post.
	 */
	public function __construct( Edit_Screen $edit_screen ) {
		$this->edit_screen = $edit_screen;
	}

	/**
	 * Adds hooks to integrate with WordPress.
	 *
	 * @return void
	 */
	public function register_hooks() {
		\add_filter( 'removable_query_args', [ $this, 'add_removable_query_args' ] );
		\add_action( 'admin_notices', [ $this, 'add_admin_notice' ] );
		\add_action( 'enqueue_block_editor_assets', [ $this, 'add_block_editor_notice' ], 11 );
	}

	/**
	 * Adds vars to the removable query args.
	 *
	 * @param array<string> $removable_query_args Array of query args keys.
	 *
	 * @return array<string> The updated array of query args keys.
	 */
	public function add_removable_query_args( $removable_query_args ) {
		if ( \is_array( $removable_query_args ) ) {
			$removable_query_args[] = 'dprepublished';
			$removable_query_args[] = 'dpcopy';
			$removable_query_args[] = 'dpnonce';
		}
		return $removable_query_args;
	}

	/**
	 * Generates the translated text for the republished notice.
	 *
	 * @return string The translated text for the republished notice.
	 */
	private function build_notice_text() {
		return \__(
			'Your original post has been replaced with the rewritten post. You are now viewing the (rewritten) original post.',
			'duplicate-post',
		);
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

		if ( ! empty( $_REQUEST['dprepublished'] ) ) {
			echo '<div id="message" class="notice notice-success is-dismissible"><p>'
				. \esc_html( $this->build_notice_text() )
				. '</p></div>';
		}
	}

	/**
	 * Shows a notice on the Block editor.
	 *
	 * @return void
	 */
	public function add_block_editor_notice() {
		if ( ! empty( $_REQUEST['dprepublished'] ) ) {
			$notice = [
				'text'          => $this->build_notice_text(),
				'status'        => 'success',
				'isDismissible' => true,
			];

			\wp_add_inline_script(
				'duplicate_post_edit_script',
				'duplicatePostNotices.republished_notice = ' . \wp_json_encode( $notice ) . ';',
				'before',
			);
		}
	}

	/* ********************* DEPRECATED METHODS ********************* */

	/**
	 * Generates the translated text for the republished notice.
	 *
	 * @deprecated 4.8
	 * @codeCoverageIgnore
	 *
	 * @return string The translated text for the republished notice.
	 */
	public function get_notice_text() {
		\_deprecated_function( __METHOD__, 'Yoast Duplicate Post 4.8' );

		return $this->build_notice_text();
	}
}
