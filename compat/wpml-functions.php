<?php
/**
 * WPML compatibility functions
 *
 * @global array $duplicated_posts Array to store the posts being duplicated.
 *
 * @package Yoast\WP\Duplicate_Post
 * @since   3.2
 */

use Yoast\WP\Duplicate_Post\Compat\WPML_Translations;
use Yoast\WP\Duplicate_Post\Service_Provider;

add_action( 'admin_init', 'duplicate_post_wpml_init' );

/**
 * Add handlers for WPML compatibility.
 *
 * @return void
 */
function duplicate_post_wpml_init() {
	if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
		add_action( 'duplicate_post_after_duplicated', 'duplicate_post_wpml_copy_translations', 10, 3 );
		add_action( 'shutdown', 'duplicate_wpml_string_packages', 11 );
	}
}

global $duplicated_posts;

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Reason: Renaming a global variable is a BC break.
$duplicated_posts = [];

/**
 * Copy post translations.
 *
 * @param int     $post_id ID of the copy.
 * @param WP_Post $post    Original post object.
 * @param string  $status  Status of the new post.
 *
 * @return void
 */
function duplicate_post_wpml_copy_translations( $post_id, $post, $status = '' ) {
	remove_action( 'duplicate_post_after_duplicated', 'duplicate_post_wpml_copy_translations', 10 );

	$refusal = Service_Provider::get_container()->get( WPML_Translations::class )->copy_translations( $post_id, $post, $status );

	if ( $refusal !== null ) {
		wp_die( esc_html( $refusal->get_error_message() ) );
	}
}

/**
 * Duplicate string packages.
 *
 * @return void
 */
function duplicate_wpml_string_packages() { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Reason: renaming the function would be a BC-break.
	Service_Provider::get_container()->get( WPML_Translations::class )->copy_string_packages();
}
