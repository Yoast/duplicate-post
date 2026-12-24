<?php

namespace Yoast\WP\Duplicate_Post\Watchers;

use WP_Post;
use Yoast\WP\Duplicate_Post\Permissions_Helper;
use Yoast\WP\Duplicate_Post\Rewrite_Copies;
use Yoast\WP\Duplicate_Post\Utils;

/**
 * Duplicate Post Original post watcher class.
 *
 * Watches the original post for changes.
 *
 * @since 4.0
 */
class Original_Post_Watcher {

	/**
	 * The relationship between a post and its Rewrite & Republish copy.
	 *
	 * @var Rewrite_Copies
	 */
	protected $rewrite_copies;

	/**
	 * Holds the permissions helper.
	 *
	 * @var Permissions_Helper
	 */
	protected $permissions_helper;

	/**
	 * Initializes the class.
	 *
	 * @param Rewrite_Copies     $rewrite_copies     The relationship between a post and its Rewrite & Republish copy.
	 * @param Permissions_Helper $permissions_helper The Permissions helper object.
	 */
	public function __construct( Rewrite_Copies $rewrite_copies, Permissions_Helper $permissions_helper ) {
		$this->rewrite_copies     = $rewrite_copies;
		$this->permissions_helper = $permissions_helper;
	}

	/**
	 * Registers the hooks.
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
	 * @return string The translated text for the notice.
	 */
	public function get_notice_text() {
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
		if ( ! $this->permissions_helper->is_classic_editor() ) {
			return;
		}

		$post = \get_post();

		if ( ! $post instanceof WP_Post ) {
			return;
		}

		if ( $this->has_original_changed( $post ) ) {
			print '<div id="message" class="notice notice-warning is-dismissible fade"><p>'
				. \esc_html( $this->get_notice_text() )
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
				'text'          => $this->get_notice_text(),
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
	 * Determines if the original post has changed since the creation of the copy.
	 *
	 * @param WP_Post $post The post object.
	 *
	 * @return bool Whether the original post has changed since the creation of the copy.
	 */
	private function has_original_changed( WP_Post $post ) {
		if ( ! $this->rewrite_copies->is_copy( $post ) ) {
			return false;
		}

		$original               = Utils::get_original( $post );
		$copy_creation_date_gmt = \get_post_meta( $post->ID, '_dp_creation_date_gmt', true );

		if ( $original && $copy_creation_date_gmt ) {
			if ( \strtotime( $original->post_modified_gmt ) > \strtotime( $copy_creation_date_gmt ) ) {
				return true;
			}
		}

		return false;
	}
}
