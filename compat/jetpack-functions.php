<?php
/**
 * JetPack compatibility functions.
 *
 * @package Yoast\WP\Duplicate_Post
 * @since   3.2
 */

use Yoast\WP\Duplicate_Post\Compat\Jetpack;
use Yoast\WP\Duplicate_Post\Service_Provider;

add_action( 'admin_init', 'duplicate_post_jetpack_init' );

/**
 * Add handlers for JetPack compatibility.
 *
 * @return void
 */
function duplicate_post_jetpack_init() {
	add_filter( 'duplicate_post_excludelist_filter', 'duplicate_post_jetpack_add_to_excludelist', 10, 1 );

	if ( class_exists( 'WPCom_Markdown' ) ) {
		add_action( 'duplicate_post_pre_copy', 'duplicate_post_jetpack_disable_markdown', 10 );
		add_action( 'duplicate_post_post_copy', 'duplicate_post_jetpack_enable_markdown', 10 );
	}
}

/**
 * Add some JetPack custom field wildcards to be filtered out when cloning.
 *
 * @param array $meta_excludelist The array containing the blacklist of custom fields.
 * @return array
 */
function duplicate_post_jetpack_add_to_excludelist( $meta_excludelist ) {
	return Service_Provider::get_container()->get( Jetpack::class )->add_to_excludelist( $meta_excludelist );
}

/**
 * Disable Markdown.
 *
 * To be called before copy.
 *
 * @return void
 */
function duplicate_post_jetpack_disable_markdown() {
	Service_Provider::get_container()->get( Jetpack::class )->disable_markdown();
}

/**
 * Enaable Markdown.
 *
 * To be called after copy.
 *
 * @return void
 */
function duplicate_post_jetpack_enable_markdown() {
	Service_Provider::get_container()->get( Jetpack::class )->enable_markdown();
}
