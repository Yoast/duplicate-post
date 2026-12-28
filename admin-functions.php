<?php
/**
 * Backend functions.
 *
 * @package Yoast\WP\Duplicate_Post
 * @since   2.0
 */

if ( ! is_admin() ) {
	return;
}

use Yoast\WP\Duplicate_Post\Admin\Plugin_Upgrade;
use Yoast\WP\Duplicate_Post\Compat\Legacy_Copy_Hooks;
use Yoast\WP\Duplicate_Post\Post_Duplicator;
use Yoast\WP\Duplicate_Post\Service_Provider;
use Yoast\WP\Duplicate_Post\UI\Plugin_Links;
use Yoast\WP\Duplicate_Post\UI\Welcome_Notice;

require_once DUPLICATE_POST_PATH . 'compat/wpml-functions.php';
require_once DUPLICATE_POST_PATH . 'compat/jetpack-functions.php';

/**
 * Wrapper for the option 'duplicate_post_version'.
 *
 * @deprecated 4.8 Use get_option( 'duplicate_post_version' ) instead.
 * @codeCoverageIgnore
 *
 * @return mixed
 */
function duplicate_post_get_installed_version() {
	_deprecated_function( __FUNCTION__, 'Yoast Duplicate Post 4.8', "get_option( 'duplicate_post_version' )" );

	return get_option( 'duplicate_post_version' );
}

/**
 * Wrapper for the defined constant DUPLICATE_POST_CURRENT_VERSION.
 *
 * @deprecated 4.8 Use the DUPLICATE_POST_CURRENT_VERSION constant instead.
 * @codeCoverageIgnore
 *
 * @return string
 */
function duplicate_post_get_current_version() {
	_deprecated_function( __FUNCTION__, 'Yoast Duplicate Post 4.8', 'the DUPLICATE_POST_CURRENT_VERSION constant' );

	return DUPLICATE_POST_CURRENT_VERSION;
}

/**
 * Adds handlers depending on the options.
 *
 * @deprecated 4.8 The plugin attaches a method of the Duplicate_Post class to the admin_init action instead.
 * @codeCoverageIgnore
 *
 * @return void
 */
function duplicate_post_admin_init() {
	_deprecated_function( __FUNCTION__, 'Yoast Duplicate Post 4.8' );

	$container = Service_Provider::get_container();

	$container->get( Plugin_Upgrade::class )->upgrade();
	$container->get( Welcome_Notice::class )->register_hooks();
	$container->get( Legacy_Copy_Hooks::class )->register_hooks();
	$container->get( Plugin_Links::class )->register_hooks();
}

/**
 * Plugin upgrade.
 *
 * @deprecated 4.8 The plugin runs the upgrade routine itself.
 * @codeCoverageIgnore
 *
 * @return void
 */
function duplicate_post_plugin_upgrade() {
	_deprecated_function( __FUNCTION__, 'Yoast Duplicate Post 4.8' );

	Service_Provider::get_container()->get( Plugin_Upgrade::class )->upgrade();
}

/**
 * Runs the upgrade routine for version 4.0 to update the options in the database.
 *
 * @deprecated 4.8 The plugin runs the upgrade routine itself.
 * @codeCoverageIgnore
 *
 * @param array $defaults The default options to fall back on.
 *
 * @return void
 */
function duplicate_post_migrate_show_links_in_options( $defaults ) {
	_deprecated_function( __FUNCTION__, 'Yoast Duplicate Post 4.8' );

	Service_Provider::get_container()->get( Plugin_Upgrade::class )->migrate_show_links_in_options( $defaults );
}

/**
 * Shows the welcome notice.
 *
 * @deprecated 4.8 The plugin attaches a method of the Welcome_Notice class to the action instead.
 *                 To switch the notice off, set the duplicate_post_show_notice site option to 0.
 * @codeCoverageIgnore
 *
 * @global string $wp_version The WordPress version string.
 *
 * @return void
 */
function duplicate_post_show_update_notice() {
	_deprecated_function( __FUNCTION__, 'Yoast Duplicate Post 4.8' );

	Service_Provider::get_container()->get( Welcome_Notice::class )->show();
}

/**
 * Dismisses the notice.
 *
 * @deprecated 4.8 The plugin attaches a method of the Welcome_Notice class to the action instead.
 * @codeCoverageIgnore
 *
 * @return bool
 */
function duplicate_post_dismiss_notice() {
	_deprecated_function( __FUNCTION__, 'Yoast Duplicate Post 4.8' );

	return Service_Provider::get_container()->get( Welcome_Notice::class )->dismiss();
}

/**
 * Copies the taxonomies of a post to another post.
 *
 * The plugin attaches this function to the duplicate_post_after_duplicated action without arguments,
 * only to notice that other code removed it. Called that way, the function does nothing.
 *
 * @deprecated 4.8 Use the duplicate_post_copy_options filter to change which parts of a post are copied.
 * @codeCoverageIgnore
 *
 * @param int|null     $new_id New post ID.
 * @param WP_Post|null $post   The original post object.
 *
 * @return void
 */
function duplicate_post_copy_post_taxonomies( $new_id = null, $post = null ) {
	if ( func_num_args() === 0 ) {
		return;
	}

	_deprecated_function( __FUNCTION__, 'Yoast Duplicate Post 4.8', 'the duplicate_post_copy_options filter' );

	$post_duplicator = Service_Provider::get_container()->get( Post_Duplicator::class );
	$post_duplicator->copy_post_taxonomies( $new_id, $post, $post_duplicator->get_copy_options( $post ) );
}

/**
 * Copies the meta information of a post to another post
 *
 * The plugin attaches this function to the duplicate_post_after_duplicated action without arguments,
 * only to notice that other code removed it. Called that way, the function does nothing.
 *
 * @deprecated 4.8 Use the duplicate_post_copy_options filter to change which parts of a post are copied.
 * @codeCoverageIgnore
 *
 * @param int|null     $new_id The new post ID.
 * @param WP_Post|null $post   The original post object.
 *
 * @return void
 */
function duplicate_post_copy_post_meta_info( $new_id = null, $post = null ) {
	if ( func_num_args() === 0 ) {
		return;
	}

	_deprecated_function( __FUNCTION__, 'Yoast Duplicate Post 4.8', 'the duplicate_post_copy_options filter' );

	$post_duplicator = Service_Provider::get_container()->get( Post_Duplicator::class );
	$post_duplicator->copy_post_meta_info_from_settings( $new_id, $post, $post_duplicator->get_copy_options( $post ) );
}

/**
 * Workaround for inconsistent wp_slash.
 * Works only with WP 4.4+ (map_deep)
 *
 * @deprecated 4.8 Use wp_slash() instead.
 * @codeCoverageIgnore
 *
 * @param mixed $value Array or object to be recursively slashed.
 * @return string|mixed
 */
function duplicate_post_addslashes_deep( $value ) {
	_deprecated_function( __FUNCTION__, 'Yoast Duplicate Post 4.8', 'wp_slash()' );

	return map_deep(
		$value,
		static function ( $item ) {
			return is_string( $item ) ? addslashes( $item ) : $item;
		},
	);
}

/**
 * Adds slashes only to strings.
 *
 * @deprecated 4.8 Use wp_slash() instead.
 * @codeCoverageIgnore
 *
 * @param mixed $value Value to slash only if string.
 * @return string|mixed
 */
function duplicate_post_addslashes_to_strings_only( $value ) {
	_deprecated_function( __FUNCTION__, 'Yoast Duplicate Post 4.8', 'wp_slash()' );

	return is_string( $value ) ? addslashes( $value ) : $value;
}

/**
 * Replacement function for faulty core wp_slash().
 *
 * @deprecated 4.8 Use wp_slash() instead.
 * @codeCoverageIgnore
 *
 * @param mixed $value What to add slash to.
 * @return mixed
 */
function duplicate_post_wp_slash( $value ) {
	_deprecated_function( __FUNCTION__, 'Yoast Duplicate Post 4.8', 'wp_slash()' );

	return map_deep(
		$value,
		static function ( $item ) {
			return is_string( $item ) ? addslashes( $item ) : $item;
		},
	);
}

/**
 * Copies attachments, including physical files.
 *
 * The plugin attaches this function to the duplicate_post_after_duplicated action without arguments,
 * only to notice that other code removed it. Called that way, the function does nothing.
 *
 * @deprecated 4.8 Use the duplicate_post_copy_options filter to change which parts of a post are copied.
 * @codeCoverageIgnore
 *
 * @param int|null     $new_id The new post ID.
 * @param WP_Post|null $post   The original post object.
 *
 * @return void
 */
function duplicate_post_copy_attachments( $new_id = null, $post = null ) {
	if ( func_num_args() === 0 ) {
		return;
	}

	_deprecated_function( __FUNCTION__, 'Yoast Duplicate Post 4.8', 'the duplicate_post_copy_options filter' );

	$post_duplicator = Service_Provider::get_container()->get( Post_Duplicator::class );
	$post_duplicator->copy_post_attachments( $new_id, $post, $post_duplicator->get_copy_options( $post ) );
}

/**
 * Copies child posts.
 *
 * The plugin attaches this function to the duplicate_post_after_duplicated action without arguments,
 * only to notice that other code removed it. Called that way, the function does nothing.
 *
 * @deprecated 4.8 Use the duplicate_post_copy_options filter to change which parts of a post are copied.
 * @codeCoverageIgnore
 *
 * @param int|null     $new_id The new post ID.
 * @param WP_Post|null $post   The original post object.
 * @param string       $status Optional. The destination status.
 *
 * @return void
 */
function duplicate_post_copy_children( $new_id = null, $post = null, $status = '' ) {
	if ( func_num_args() === 0 ) {
		return;
	}

	_deprecated_function( __FUNCTION__, 'Yoast Duplicate Post 4.8', 'the duplicate_post_copy_options filter' );

	$post_duplicator = Service_Provider::get_container()->get( Post_Duplicator::class );
	$post_duplicator->copy_post_children( $new_id, $post, $status );
}

/**
 * Copies comments.
 *
 * The plugin attaches this function to the duplicate_post_after_duplicated action without arguments,
 * only to notice that other code removed it. Called that way, the function does nothing.
 *
 * @deprecated 4.8 Use the duplicate_post_copy_options filter to change which parts of a post are copied.
 * @codeCoverageIgnore
 *
 * @param int|null     $new_id The new post ID.
 * @param WP_Post|null $post   The original post object.
 *
 * @return void
 */
function duplicate_post_copy_comments( $new_id = null, $post = null ) {
	if ( func_num_args() === 0 ) {
		return;
	}

	_deprecated_function( __FUNCTION__, 'Yoast Duplicate Post 4.8', 'the duplicate_post_copy_options filter' );

	$post_duplicator = Service_Provider::get_container()->get( Post_Duplicator::class );
	$post_duplicator->copy_post_comments( $new_id, $post, $post_duplicator->get_copy_options( $post ) );
}

/**
 * Creates a duplicate from a post.
 *
 * This is the main functions that does the cloning.
 *
 * @param WP_Post $post      The original post object.
 * @param string  $status    Optional. The intended destination status.
 * @param string  $parent_id Optional. The parent post ID if we are calling this recursively.
 * @return int|WP_Error
 */
function duplicate_post_create_duplicate( $post, $status = '', $parent_id = '' ) {
	$post_duplicator = Service_Provider::get_container()->get( Post_Duplicator::class );
	$new_post_id     = $post_duplicator->create_duplicate_from_settings( $post, $status, $parent_id );

	if ( $post_duplicator->is_refusal( $new_post_id ) ) {
		wp_die( esc_html( $new_post_id->get_error_message() ) );
	}

	return $new_post_id;
}

/**
 * Adds some links on the plugin page.
 *
 * @deprecated 4.8 The plugin attaches a method of the Plugin_Links class to the filter instead.
 * @codeCoverageIgnore
 *
 * @param array<string> $links The links array.
 * @param string        $file  The file name.
 * @return array<string>
 */
function duplicate_post_add_plugin_links( $links, $file ) {
	_deprecated_function( __FUNCTION__, 'Yoast Duplicate Post 4.8' );

	return Service_Provider::get_container()->get( Plugin_Links::class )->add_documentation_link( $links, $file );
}
