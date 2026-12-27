<?php

namespace Yoast\WP\Duplicate_Post\Compat;

use WPCom_Markdown;

/**
 * Makes the copy of a post work together with Jetpack.
 *
 * @internal This class is not part of the public surface of the plugin. It can change or go away in any release.
 */
class Jetpack {

	/**
	 * Adds hooks to integrate with WordPress.
	 *
	 * @return void
	 */
	public function register_hooks() {
		\add_filter( 'duplicate_post_excludelist_filter', [ $this, 'add_to_excludelist' ] );

		if ( \class_exists( WPCom_Markdown::class ) ) {
			\add_action( 'duplicate_post_pre_copy', [ $this, 'disable_markdown' ] );
			\add_action( 'duplicate_post_post_copy', [ $this, 'enable_markdown' ] );
		}
	}

	/**
	 * Adds some Jetpack custom field wildcards to be filtered out when cloning.
	 *
	 * @param array<string> $meta_excludelist The array containing the excludelist of custom fields.
	 *
	 * @return array<string> The excludelist with the Jetpack custom fields.
	 */
	public function add_to_excludelist( $meta_excludelist ) {
		$meta_excludelist[] = '_wpas*'; // Jetpack Publicize.
		$meta_excludelist[] = '_publicize*'; // Jetpack Publicize.

		$meta_excludelist[] = '_jetpack*'; // Jetpack Subscriptions etc.

		return $meta_excludelist;
	}

	/**
	 * Disables Markdown.
	 *
	 * To be called before copy.
	 *
	 * @return void
	 */
	public function disable_markdown() {
		WPCom_Markdown::get_instance()->unload_markdown_for_posts();
	}

	/**
	 * Enables Markdown.
	 *
	 * To be called after copy.
	 *
	 * @return void
	 */
	public function enable_markdown() {
		WPCom_Markdown::get_instance()->load_markdown_for_posts();
	}
}
