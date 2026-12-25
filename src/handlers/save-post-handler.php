<?php

namespace Yoast\WP\Duplicate_Post\Handlers;

use Yoast\WP\Duplicate_Post\Copy_Links;
use Yoast\WP\Duplicate_Post\Plugin_Options;

/**
 * Duplicate Post handler class for save_post action.
 *
 * @since 4.0
 *
 * @internal This class is not part of the public surface of the plugin. It can change or go away in any release.
 */
class Save_Post_Handler {

	/**
	 * The relationship between a post and its Rewrite & Republish copy.
	 *
	 * @var Copy_Links
	 */
	protected $copy_links;

	/**
	 * The options of the plugin.
	 *
	 * @var Plugin_Options
	 */
	protected $plugin_options;

	/**
	 * Initializes the class.
	 *
	 * @param Copy_Links     $copy_links     The relationship between a post and its Rewrite & Republish copy.
	 * @param Plugin_Options $plugin_options The options of the plugin.
	 */
	public function __construct( Copy_Links $copy_links, Plugin_Options $plugin_options ) {
		$this->copy_links     = $copy_links;
		$this->plugin_options = $plugin_options;
	}

	/**
	 * Adds hooks to integrate with WordPress.
	 *
	 * @return void
	 */
	public function register_hooks() {
		if ( (int) $this->plugin_options->get( 'duplicate_post_show_original_meta_box' ) === 1
			|| (int) $this->plugin_options->get( 'duplicate_post_show_original_column' ) === 1
		) {
			\add_action( 'save_post', [ $this, 'delete_on_save_post' ] );
		}
	}

	/**
	 * Deletes the custom field with the ID of the original post.
	 *
	 * Handles the classic editor checkbox for removing the original reference.
	 *
	 * @param int $post_id The current post ID.
	 *
	 * @return void
	 */
	public function delete_on_save_post( $post_id ) {
		if ( \defined( 'DOING_AUTOSAVE' ) && \DOING_AUTOSAVE ) {
			return;
		}

		if ( ! \current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$post = \get_post( $post_id );
		if ( ! $post ) {
			return;
		}

		if ( $this->copy_links->is_rewrite_copy( $post ) ) {
			return;
		}

		// Check for classic editor (POST request).
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified in the metabox.
		if ( ! empty( $_POST['duplicate_post_remove_original'] ) ) {
			\delete_post_meta( $post_id, '_dp_original' );
		}
	}
}
