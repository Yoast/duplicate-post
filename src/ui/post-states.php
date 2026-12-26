<?php

namespace Yoast\WP\Duplicate_Post\UI;

use WP_Post;
use Yoast\WP\Duplicate_Post\Copy_Links;
use Yoast\WP\Duplicate_Post\Plugin_Options;

/**
 * Duplicate Post class to manage the post states display.
 *
 * @internal This class is not part of the public surface of the plugin. It can change or go away in any release.
 */
class Post_States {

	/**
	 * The links between a post and its copies.
	 *
	 * @var Copy_Links
	 */
	protected $copy_links;

	/**
	 * Builds the links of the plugin.
	 *
	 * @var Link_Builder
	 */
	protected $link_builder;

	/**
	 * The options of the plugin.
	 *
	 * @var Plugin_Options
	 */
	protected $plugin_options;

	/**
	 * Initializes the class.
	 *
	 * @param Copy_Links     $copy_links     The links between a post and its copies.
	 * @param Link_Builder   $link_builder   Builds the links of the plugin.
	 * @param Plugin_Options $plugin_options The options of the plugin.
	 */
	public function __construct( Copy_Links $copy_links, Link_Builder $link_builder, Plugin_Options $plugin_options ) {
		$this->copy_links     = $copy_links;
		$this->link_builder   = $link_builder;
		$this->plugin_options = $plugin_options;
	}

	/**
	 * Adds hooks to integrate with WordPress.
	 *
	 * @return void
	 */
	public function register_hooks() {
		\add_filter( 'display_post_states', [ $this, 'show_original_in_post_states' ], 10, 2 );
	}

	/**
	 * Shows link to original post in the post states.
	 *
	 * @param array<string, string> $post_states The array of post states.
	 * @param WP_Post               $post        The current post.
	 *
	 * @return array<string, string> The updated post states array.
	 */
	public function show_original_in_post_states( $post_states, $post ) {
		if ( ! $post instanceof WP_Post
			|| ! \is_array( $post_states ) ) {
			return $post_states;
		}

		$original_item = $this->copy_links->get_original( $post );

		if ( ! $original_item ) {
			return $post_states;
		}

		if ( $this->copy_links->is_rewrite_copy( $post ) ) {
			/* translators: %s: Original item link (to view or edit) or title. */
			$post_states['duplicate_post_original_item'] = \sprintf( \esc_html__( 'Rewrite & Republish of %s', 'duplicate-post' ), $this->link_builder->get_edit_or_view_link( $original_item ) );
			return $post_states;
		}

		if ( (int) $this->plugin_options->get( 'duplicate_post_show_original_in_post_states' ) === 1 ) {
			/* translators: %s: Original item link (to view or edit) or title. */
			$post_states['duplicate_post_original_item'] = \sprintf( \__( 'Original: %s', 'duplicate-post' ), $this->link_builder->get_edit_or_view_link( $original_item ) );
		}

		return $post_states;
	}
}
