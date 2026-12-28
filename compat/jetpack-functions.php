<?php
/**
 * JetPack compatibility functions.
 *
 * @package Yoast\WP\Duplicate_Post
 * @since   3.2
 */

use Yoast\WP\Duplicate_Post\Compat\Jetpack;
use Yoast\WP\Duplicate_Post\Service_Provider;

/**
 * Add handlers for JetPack compatibility.
 *
 * @deprecated 4.8 The plugin attaches the methods of the Jetpack class itself.
 * @codeCoverageIgnore
 *
 * @return void
 */
function duplicate_post_jetpack_init() {
	_deprecated_function( __FUNCTION__, 'Yoast Duplicate Post 4.8' );

	Service_Provider::get_container()->get( Jetpack::class )->register_hooks();
}

/**
 * Add some JetPack custom field wildcards to be filtered out when cloning.
 *
 * @deprecated 4.8 The plugin attaches a method of the Jetpack class to the filter instead.
 * @codeCoverageIgnore
 *
 * @param array $meta_excludelist The array containing the blacklist of custom fields.
 * @return array
 */
function duplicate_post_jetpack_add_to_excludelist( $meta_excludelist ) {
	_deprecated_function( __FUNCTION__, 'Yoast Duplicate Post 4.8' );

	return Service_Provider::get_container()->get( Jetpack::class )->add_to_excludelist( $meta_excludelist );
}

/**
 * Disable Markdown.
 *
 * To be called before copy.
 *
 * @deprecated 4.8 The plugin attaches a method of the Jetpack class to the action instead.
 * @codeCoverageIgnore
 *
 * @return void
 */
function duplicate_post_jetpack_disable_markdown() {
	_deprecated_function( __FUNCTION__, 'Yoast Duplicate Post 4.8' );

	Service_Provider::get_container()->get( Jetpack::class )->disable_markdown();
}

/**
 * Enaable Markdown.
 *
 * To be called after copy.
 *
 * @deprecated 4.8 The plugin attaches a method of the Jetpack class to the action instead.
 * @codeCoverageIgnore
 *
 * @return void
 */
function duplicate_post_jetpack_enable_markdown() {
	_deprecated_function( __FUNCTION__, 'Yoast Duplicate Post 4.8' );

	Service_Provider::get_container()->get( Jetpack::class )->enable_markdown();
}
