<?php

namespace Yoast\WP\Duplicate_Post\UI;

/**
 * Shows the notice that welcomes the user after the plugin is installed.
 *
 * @internal This class is not part of the public surface of the plugin. It can change or go away in any release.
 */
class Welcome_Notice {

	/**
	 * Adds hooks to integrate with WordPress.
	 *
	 * @return void
	 */
	public function register_hooks() {
		if ( (int) \get_site_option( 'duplicate_post_show_notice' ) !== 1 ) {
			return;
		}

		if ( \is_multisite() ) {
			\add_action( 'network_admin_notices', [ $this, 'show' ] );
		}
		else {
			\add_action( 'admin_notices', [ $this, 'show' ] );
		}

		\add_action( 'wp_ajax_duplicate_post_dismiss_notice', [ $this, 'dismiss' ] );
	}

	/**
	 * Shows the welcome notice.
	 *
	 * @return void
	 */
	public function show() {
		if ( ! \current_user_can( 'manage_options' ) ) {
			return;
		}

		$current_screen = \get_current_screen();
		if ( empty( $current_screen )
			|| empty( $current_screen->base )
			|| ( $current_screen->base !== 'dashboard' && $current_screen->base !== 'plugins' )
		) {
			return;
		}

		$title = \sprintf(
			/* translators: %s: Yoast Duplicate Post. */
			\esc_html__( 'You\'ve successfully installed %s!', 'duplicate-post' ),
			'Yoast Duplicate Post',
		);

		$img_path = \plugins_url( '/duplicate_post_yoast_icon-125x125.png', \DUPLICATE_POST_FILE );

		echo '<div id="duplicate-post-notice" class="notice is-dismissible" style="display: flex; align-items: flex-start;">
			<img src="' . \esc_url( $img_path ) . '" alt="" style="margin: 1em 1em 1em 0; width: 130px; align-self: center;"/>
			<div style="margin: 0.5em">
				<h1 style="font-size: 14px; color: #a4286a; font-weight: 600; margin-top: 8px;">' . $title . '</h1>' // phpcs:ignore WordPress.Security.EscapeOutput -- Reason: escaped properly above.
				. Newsletter::newsletter_signup_form() // phpcs:ignore WordPress.Security.EscapeOutput -- Reason: escaped in newsletter.php.
			. '</div>
		</div>';

		$dismiss_nonce = \wp_create_nonce( 'duplicate_post_dismiss_notice' );

		echo "<script>
			function duplicate_post_dismiss_notice(){
				var data = {
				'action': 'duplicate_post_dismiss_notice',
				'nonce': '" . \esc_js( $dismiss_nonce ) . "',
				};

				jQuery.post(ajaxurl, data, function(response) {
					jQuery('#duplicate-post-notice').hide();
				});
			}

			jQuery(document).ready(function(){
				jQuery('body').on('click', '.notice-dismiss', function(){
					duplicate_post_dismiss_notice();
				});
			});
			</script>";
	}

	/**
	 * Dismisses the welcome notice.
	 *
	 * @return bool Whether the notice was dismissed.
	 */
	public function dismiss() {
		if ( ! \current_user_can( 'manage_options' ) ) {
			return false;
		}

		if ( ! \check_ajax_referer( 'duplicate_post_dismiss_notice', 'nonce', false ) ) {
			return false;
		}

		return \update_site_option( 'duplicate_post_show_notice', 0 );
	}
}
