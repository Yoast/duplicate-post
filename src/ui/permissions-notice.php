<?php

namespace Yoast\WP\Duplicate_Post\UI;

/**
 * Shows the notice that tells an administrator who can copy a post, after an update that changed it for the site.
 *
 * @internal This class is not part of the public surface of the plugin. It can change or go away in any release.
 */
class Permissions_Notice {

	/**
	 * Adds hooks to integrate with WordPress.
	 *
	 * @return void
	 */
	public function register_hooks() {
		\add_action( 'admin_notices', [ $this, 'show' ] );
		\add_action( 'wp_ajax_duplicate_post_dismiss_permissions_notice', [ $this, 'dismiss' ] );
	}

	/**
	 * Shows the notice.
	 *
	 * @return void
	 */
	public function show() {
		if ( (int) \get_option( 'duplicate_post_show_permissions_notice' ) !== 1 || ! \current_user_can( 'manage_options' ) ) {
			return;
		}

		$current_screen = \get_current_screen();
		if ( empty( $current_screen->base )
			|| ! \in_array( $current_screen->base, [ 'dashboard', 'plugins', 'settings_page_duplicatepost' ], true )
		) {
			return;
		}

		echo '<div id="duplicate-post-permissions-notice" class="notice notice-warning is-dismissible">
			<p><strong>Yoast Duplicate Post</strong></p>
			<p>'
				. \esc_html__( 'Users can copy, or rewrite and republish, only the posts that they are allowed to edit. Before this update, a role that is allowed to copy could do that with all posts, also those of other users.', 'duplicate-post' )
			. '</p>
			<p>'
				. \esc_html__( 'On this site, at least one role is allowed to copy posts and is not allowed to edit the posts of other users. Users with such a role can no longer copy the posts of other users.', 'duplicate-post' )
			. '</p>
			<p>
				<a href="' . \esc_url( \menu_page_url( 'duplicatepost', false ) ) . '">' . \esc_html__( 'Check the roles that are allowed to copy', 'duplicate-post' ) . '</a>
			</p>
		</div>';

		$dismiss_nonce = \wp_create_nonce( 'duplicate_post_dismiss_permissions_notice' );

		echo "<script>
			jQuery( document ).ready( function() {
				jQuery( '#duplicate-post-permissions-notice' ).on( 'click', '.notice-dismiss', function() {
					jQuery.post( ajaxurl, {
						'action': 'duplicate_post_dismiss_permissions_notice',
						'nonce': '" . \esc_js( $dismiss_nonce ) . "',
					} );
				} );
			} );
			</script>";
	}

	/**
	 * Dismisses the notice for good.
	 *
	 * @return bool Whether the notice was dismissed.
	 */
	public function dismiss() {
		if ( ! \current_user_can( 'manage_options' ) ) {
			return false;
		}

		if ( ! \check_ajax_referer( 'duplicate_post_dismiss_permissions_notice', 'nonce', false ) ) {
			return false;
		}

		return \delete_option( 'duplicate_post_show_permissions_notice' );
	}
}
