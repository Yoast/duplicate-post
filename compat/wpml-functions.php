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

/**
 * Add handlers for WPML compatibility.
 *
 * @deprecated 4.8 The plugin attaches the methods of the WPML_Translations class itself.
 * @codeCoverageIgnore
 *
 * @return void
 */
function duplicate_post_wpml_init() {
	_deprecated_function( __FUNCTION__, 'Yoast Duplicate Post 4.8' );

	if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
		Service_Provider::get_container()->get( WPML_Translations::class )->register_hooks();
	}
}

global $duplicated_posts;

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Reason: Renaming a global variable is a BC break.
$duplicated_posts = [];

/**
 * Copy post translations.
 *
 * @deprecated 4.8 The plugin attaches a method of the WPML_Translations class to the action instead.
 * @codeCoverageIgnore
 *
 * @param int     $post_id ID of the copy.
 * @param WP_Post $post    Original post object.
 * @param string  $status  Status of the new post.
 *
 * @return void
 */
function duplicate_post_wpml_copy_translations( $post_id, $post, $status = '' ) {
	_deprecated_function( __FUNCTION__, 'Yoast Duplicate Post 4.8' );

	Service_Provider::get_container()->get( WPML_Translations::class )->copy_translations( $post_id, $post, $status );
}

/**
 * Duplicate string packages.
 *
 * @deprecated 4.8 The plugin attaches a method of the WPML_Translations class to the action instead.
 * @codeCoverageIgnore
 *
 * @return void
 */
function duplicate_wpml_string_packages() { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Reason: renaming the function would be a BC-break.
	_deprecated_function( __FUNCTION__, 'Yoast Duplicate Post 4.8' );

	Service_Provider::get_container()->get( WPML_Translations::class )->copy_string_packages();
}
