<?php

namespace Yoast\WP\Duplicate_Post\Compat;

use WP_Post;

/**
 * Makes the copy of a post and its republish work together with Elementor.
 *
 * @internal This class is not part of the public surface of the plugin. It can change or go away in any release.
 */
class Elementor {

	/**
	 * The custom fields that hold what Elementor generated from the content of a page. Elementor generates them again when they are missing.
	 *
	 * @var array<string>
	 */
	private const GENERATED_FIELDS = [
		'_elementor_css',
		'_elementor_element_cache',
		'_elementor_page_assets',
		'elementor-interactions-cache',
		'_elementor_used_global_class',
		'_elementor_used_global_class_preview',
		'_elementor_global_class_usage_indexed',
		'_elementor_global_class_usage_indexed_preview',
	];

	/**
	 * Adds hooks to integrate with WordPress.
	 *
	 * @return void
	 */
	public function register_hooks() {
		\add_filter( 'duplicate_post_excludelist_filter', [ $this, 'leave_out_generated_fields' ] );
		\add_filter( 'duplicate_post_rewrite_excludelist_filter', [ $this, 'leave_out_generated_fields' ] );
		\add_action( 'duplicate_post_after_republish', [ $this, 'refresh_original' ], 10, 2 );
	}

	/**
	 * Adds the generated fields of Elementor to the custom fields that a copy does not get.
	 *
	 * @param array<string> $meta_excludelist The names of the custom fields to leave out.
	 *
	 * @return array<string> The names, with those of the generated fields.
	 */
	public function leave_out_generated_fields( $meta_excludelist ) {
		return \array_merge( $meta_excludelist, self::GENERATED_FIELDS );
	}

	/**
	 * Removes from a republished original what Elementor removed from the copy, and what Elementor generated for its earlier content.
	 *
	 * @param WP_Post $copy     The Rewrite & Republish copy.
	 * @param WP_Post $original The original post.
	 *
	 * @return void
	 */
	public function refresh_original( $copy, $original ) {
		// Elementor deletes these fields when it has nothing to store in them.
		foreach ( [ '_elementor_page_settings', '_elementor_edit_mode' ] as $name ) {
			if ( ! \metadata_exists( 'post', $copy->ID, $name ) ) {
				\delete_post_meta( $original->ID, $name );
			}
		}

		foreach ( self::GENERATED_FIELDS as $name ) {
			\delete_post_meta( $original->ID, $name );
		}

		foreach ( [ 'local', 'global', 'component-styles-related-posts' ] as $store ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reason: using an Elementor hook.
			\do_action( 'elementor/atomic-widgets/styles/clear', [ $store, $original->ID ] );
		}
	}
}
