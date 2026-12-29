<?php

namespace Yoast\WP\Duplicate_Post\Watchers;

use WP_Post;
use Yoast\WP\Duplicate_Post\Copy_Links;
use Yoast\WP\Duplicate_Post\UI\Edit_Screen;

/**
 * Duplicate Post Original post watcher class.
 *
 * Watches the original post for changes.
 *
 * @since 4.0
 *
 * @internal This class is not part of the public surface of the plugin. It can change or go away in any release.
 */
class Original_Post_Watcher {

	/**
	 * The links between a post and its copies.
	 *
	 * @var Copy_Links
	 */
	protected $copy_links;

	/**
	 * The edit screen of a post.
	 *
	 * @var Edit_Screen
	 */
	protected $edit_screen;

	/**
	 * Initializes the class.
	 *
	 * @param Copy_Links  $copy_links  The links between a post and its copies.
	 * @param Edit_Screen $edit_screen The edit screen of a post.
	 */
	public function __construct( Copy_Links $copy_links, Edit_Screen $edit_screen ) {
		$this->copy_links  = $copy_links;
		$this->edit_screen = $edit_screen;
	}

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register_hooks() {
		\add_action( 'admin_notices', [ $this, 'add_admin_notice' ] );
		\add_action( 'enqueue_block_editor_assets', [ $this, 'add_block_editor_notice' ], 11 );

		if ( \defined( 'ELEMENTOR_VERSION' ) ) {
			\add_filter( 'elementor/document/config', [ $this, 'add_original_changed_warning_to_elementor_config' ], 11, 2 );
		}
	}

	/**
	 * Generates the translated text for the notice.
	 *
	 * @return string The translated text for the notice.
	 */
	private function build_notice_text() {
		return \__(
			'The original post has been edited in the meantime. If you click "Republish", this rewritten post will replace the original post.',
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

		$post = \get_post();

		if ( ! $post instanceof WP_Post ) {
			return;
		}

		if ( $this->has_original_changed( $post ) ) {
			print '<div id="message" class="notice notice-warning is-dismissible fade"><p>'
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
		$post = \get_post();

		if ( ! $post instanceof WP_Post ) {
			return;
		}

		if ( $this->has_original_changed( $post ) ) {

			$notice = [
				'text'          => $this->build_notice_text(),
				'status'        => 'warning',
				'isDismissible' => true,
			];

			\wp_add_inline_script(
				'duplicate_post_edit_script',
				'duplicatePostNotices.has_original_changed_notice = ' . \wp_json_encode( $notice ) . ';',
				'before',
			);
		}
	}

	/**
	 * Adds the warning to the data that Elementor loads for a page.
	 *
	 * @param array<string, array<string, array<string, string>|bool|string|null>|bool|int|string|null> $config  The data that Elementor loads for the page.
	 * @param int                                                                                       $post_id The ID of the page.
	 *
	 * @return array<string, array<string, array<string, string>|bool|string|null>|bool|int|string|null> The data, with the warning in the entry of the plugin when the original has changed.
	 */
	public function add_original_changed_warning_to_elementor_config( $config, $post_id ) {
		if ( ! isset( $config['duplicatePost'] ) || ! \is_array( $config['duplicatePost'] ) ) {
			return $config;
		}

		// For an empty ID, get_post() returns the current post.
		$post = ( empty( $post_id ) ) ? null : \get_post( $post_id );

		if ( ! $post instanceof WP_Post || ! $this->has_original_changed( $post ) ) {
			return $config;
		}

		$config['duplicatePost']['originalChangedWarning'] = [ 'text' => $this->build_notice_text() ];

		return $config;
	}

	/**
	 * Determines if the original post has changed since the creation of the copy.
	 *
	 * @param WP_Post $post The post object.
	 *
	 * @return bool Whether the original post has changed since the creation of the copy.
	 */
	private function has_original_changed( WP_Post $post ) {
		if ( ! $this->copy_links->is_rewrite_copy( $post ) ) {
			return false;
		}

		$original               = $this->copy_links->get_original( $post );
		$copy_creation_date_gmt = \get_post_meta( $post->ID, '_dp_creation_date_gmt', true );

		if ( $original && $copy_creation_date_gmt ) {
			if ( \strtotime( $original->post_modified_gmt ) > \strtotime( $copy_creation_date_gmt ) ) {
				return true;
			}
		}

		return false;
	}

	/* ********************* DEPRECATED METHODS ********************* */

	/**
	 * Generates the translated text for the notice.
	 *
	 * @deprecated 4.8
	 * @codeCoverageIgnore
	 *
	 * @return string The translated text for the notice.
	 */
	public function get_notice_text() {
		\_deprecated_function( __METHOD__, 'Yoast Duplicate Post 4.8' );

		return $this->build_notice_text();
	}
}
