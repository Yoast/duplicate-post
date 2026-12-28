<?php

namespace Yoast\WP\Duplicate_Post;

use WP_Post;

/**
 * Permissions helper for Duplicate Post.
 *
 * @since 4.0
 *
 * @deprecated 4.8 The plugin does not use this class any more.
 * @codeCoverageIgnore
 */
class Permissions_Helper {

	/**
	 * The post types that the plugin works on.
	 *
	 * @var Post_Types
	 */
	private $post_types;

	/**
	 * The links between a post and its copies.
	 *
	 * @var Copy_Links
	 */
	private $copy_links;

	/**
	 * What the user may copy.
	 *
	 * @var Copy_Permissions
	 */
	private $copy_permissions;

	/**
	 * Initializes the class.
	 *
	 * @param Plugin_Options|null $plugin_options The options of the plugin.
	 */
	public function __construct( ?Plugin_Options $plugin_options = null ) {
		$this->post_types       = new Post_Types( ( $plugin_options ?? new Plugin_Options() ) );
		$this->copy_links       = new Copy_Links();
		$this->copy_permissions = new Copy_Permissions( $this->post_types, $this->copy_links );
	}

	/**
	 * Returns the array of the enabled post types.
	 *
	 * @deprecated 4.8
	 * @codeCoverageIgnore
	 *
	 * @return array<string> The array of post types.
	 */
	public function get_enabled_post_types() {
		\_deprecated_function( __METHOD__, 'Yoast Duplicate Post 4.8' );

		return $this->post_types->get_enabled();
	}

	/**
	 * Determines if post type is enabled to be copied.
	 *
	 * @deprecated 4.8
	 * @codeCoverageIgnore
	 *
	 * @param string $post_type The post type to check.
	 *
	 * @return bool Whether the post type is enabled to be copied.
	 */
	public function is_post_type_enabled( $post_type ) {
		\_deprecated_function( __METHOD__, 'Yoast Duplicate Post 4.8' );

		return $this->post_types->is_enabled( $post_type );
	}

	/**
	 * Determines if the current user can copy posts.
	 *
	 * @deprecated 4.8
	 * @codeCoverageIgnore
	 *
	 * @return bool Whether the current user can copy posts.
	 */
	public function is_current_user_allowed_to_copy() {
		\_deprecated_function( __METHOD__, 'Yoast Duplicate Post 4.8' );

		return $this->copy_permissions->can_user_copy();
	}

	/**
	 * Determines if the post is a copy intended for Rewrite & Republish.
	 *
	 * @deprecated 4.8
	 * @codeCoverageIgnore
	 *
	 * @param WP_Post $post The post object.
	 *
	 * @return bool Whether the post is a copy intended for Rewrite & Republish.
	 */
	public function is_rewrite_and_republish_copy( WP_Post $post ) {
		\_deprecated_function( __METHOD__, 'Yoast Duplicate Post 4.8' );

		return $this->copy_links->is_rewrite_copy( $post );
	}

	/**
	 * Gets the Rewrite & Republish copy ID for the passed post.
	 *
	 * @deprecated 4.8
	 * @codeCoverageIgnore
	 *
	 * @param WP_Post $post The post object.
	 *
	 * @return int The Rewrite & Republish copy ID.
	 */
	public function get_rewrite_and_republish_copy_id( WP_Post $post ) {
		\_deprecated_function( __METHOD__, 'Yoast Duplicate Post 4.8' );

		return \get_post_meta( $post->ID, '_dp_has_rewrite_republish_copy', true );
	}

	/**
	 * Gets the copy post object for the passed post.
	 *
	 * @deprecated 4.8
	 * @codeCoverageIgnore
	 *
	 * @param WP_Post $post The post to get the copy for.
	 *
	 * @return WP_Post|null The copy's post object or null if it doesn't exist.
	 */
	public function get_rewrite_and_republish_copy( WP_Post $post ) {
		\_deprecated_function( __METHOD__, 'Yoast Duplicate Post 4.8' );

		return $this->copy_links->get_rewrite_copy( $post );
	}

	/**
	 * Determines if the post has a copy intended for Rewrite & Republish.
	 *
	 * @deprecated 4.8
	 * @codeCoverageIgnore
	 *
	 * @param WP_Post $post The post object.
	 *
	 * @return bool Whether the post has a copy intended for Rewrite & Republish.
	 */
	public function has_rewrite_and_republish_copy( WP_Post $post ) {
		\_deprecated_function( __METHOD__, 'Yoast Duplicate Post 4.8' );

		return $this->copy_links->has_rewrite_copy( $post );
	}

	/**
	 * Determines if the post has a copy intended for Rewrite & Republish which is scheduled to be published.
	 *
	 * @deprecated 4.8
	 * @codeCoverageIgnore
	 *
	 * @param WP_Post $post The post object.
	 *
	 * @return bool|WP_Post The scheduled copy if present, false if the post has no scheduled copy.
	 */
	public function has_scheduled_rewrite_and_republish_copy( WP_Post $post ) {
		\_deprecated_function( __METHOD__, 'Yoast Duplicate Post 4.8' );

		$copy = $this->copy_links->get_rewrite_copy( $post );

		if ( ! empty( $copy ) && $copy->post_status === 'future' ) {
			return $copy;
		}

		return false;
	}

	/**
	 * Determines whether the current screen is an edit post screen.
	 *
	 * @deprecated 4.8
	 * @codeCoverageIgnore
	 *
	 * @return bool Whether or not the current screen is editing an existing post.
	 */
	public function is_edit_post_screen() {
		\_deprecated_function( __METHOD__, 'Yoast Duplicate Post 4.8' );

		return $this->is_post_screen( false );
	}

	/**
	 * Determines whether the current screen is an new post screen.
	 *
	 * @deprecated 4.8
	 * @codeCoverageIgnore
	 *
	 * @return bool Whether or not the current screen is editing an new post.
	 */
	public function is_new_post_screen() {
		\_deprecated_function( __METHOD__, 'Yoast Duplicate Post 4.8' );

		return $this->is_post_screen( true );
	}

	/**
	 * Determines if we are currently editing a post with Classic editor.
	 *
	 * @deprecated 4.8
	 * @codeCoverageIgnore
	 *
	 * @return bool Whether we are currently editing a post with Classic editor.
	 */
	public function is_classic_editor() {
		\_deprecated_function( __METHOD__, 'Yoast Duplicate Post 4.8' );

		if ( ! $this->is_post_screen( false ) && ! $this->is_post_screen( true ) ) {
			return false;
		}

		$screen = \get_current_screen();
		if ( $screen->is_block_editor() ) {
			return false;
		}

		return true;
	}

	/**
	 * Determines if the original post has changed since the creation of the copy.
	 *
	 * @deprecated 4.8
	 * @codeCoverageIgnore
	 *
	 * @param WP_Post $post The post object.
	 *
	 * @return bool Whether the original post has changed since the creation of the copy.
	 */
	public function has_original_changed( WP_Post $post ) {
		\_deprecated_function( __METHOD__, 'Yoast Duplicate Post 4.8' );

		if ( ! $this->copy_links->is_rewrite_copy( $post ) ) {
			return false;
		}

		$original               = $this->copy_links->get_original( $post );
		$copy_creation_date_gmt = \get_post_meta( $post->ID, '_dp_creation_date_gmt', true );

		if ( $original && $copy_creation_date_gmt ) {
			if ( \strtotime( $original->post_modified_gmt ) > \strtotime( $copy_creation_date_gmt ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Determines if duplicate links for the post can be displayed.
	 *
	 * @deprecated 4.8
	 * @codeCoverageIgnore
	 *
	 * @param WP_Post $post The post object.
	 *
	 * @return bool Whether the links can be displayed.
	 */
	public function should_links_be_displayed( WP_Post $post ) {
		\_deprecated_function( __METHOD__, 'Yoast Duplicate Post 4.8' );

		/** This filter is documented in src/ui/link-builder.php */
		$display_links = \apply_filters( 'duplicate_post_show_link', $this->copy_permissions->can_user_copy() && $this->post_types->is_enabled( $post->post_type ), $post );

		return ! $this->copy_links->is_rewrite_copy( $post ) && $display_links;
	}

	/**
	 * Determines if the Rewrite & Republish link for the post should be displayed.
	 *
	 * @deprecated 4.8
	 * @codeCoverageIgnore
	 *
	 * @param WP_Post $post The post object.
	 *
	 * @return bool Whether the links should be displayed.
	 */
	public function should_rewrite_and_republish_be_allowed( WP_Post $post ) {
		\_deprecated_function( __METHOD__, 'Yoast Duplicate Post 4.8' );

		return $this->copy_links->can_be_rewritten( $post );
	}

	/**
	 * Determines whether the passed post type is public and shows an admin bar.
	 *
	 * @deprecated 4.8
	 * @codeCoverageIgnore
	 *
	 * @param string $post_type The post_type to copy.
	 *
	 * @return bool Whether or not the post can be copied to a new draft.
	 */
	public function post_type_has_admin_bar( $post_type ) {
		\_deprecated_function( __METHOD__, 'Yoast Duplicate Post 4.8' );

		$post_type_object = \get_post_type_object( $post_type );

		if ( empty( $post_type_object ) ) {
			return false;
		}

		return $post_type_object->public && $post_type_object->show_in_admin_bar;
	}

	/**
	 * Determines whether a Rewrite & Republish copy can be republished.
	 *
	 * @deprecated 4.8
	 * @codeCoverageIgnore
	 *
	 * @param WP_Post $post The post object.
	 *
	 * @return bool Whether the Rewrite & Republish copy can be republished.
	 */
	public function is_copy_allowed_to_be_republished( WP_Post $post ) {
		\_deprecated_function( __METHOD__, 'Yoast Duplicate Post 4.8' );

		return \in_array( $post->post_status, [ 'dp-rewrite-republish', 'private' ], true );
	}

	/**
	 * Determines if the post has a trashed copy intended for Rewrite & Republish.
	 *
	 * @deprecated 4.8
	 * @codeCoverageIgnore
	 *
	 * @param WP_Post $post The post object.
	 *
	 * @return bool Whether the post has a trashed copy intended for Rewrite & Republish.
	 */
	public function has_trashed_rewrite_and_republish_copy( WP_Post $post ) {
		\_deprecated_function( __METHOD__, 'Yoast Duplicate Post 4.8' );

		$copy = $this->copy_links->get_rewrite_copy( $post );

		return ( $copy && $copy->post_status === 'trash' );
	}

	/**
	 * Determines whether the current screen is the screen to edit a post or the screen to add one.
	 *
	 * @param bool $adding Whether to ask for the screen to add a post.
	 *
	 * @return bool Whether the current screen is the one asked for.
	 */
	private function is_post_screen( $adding ) {
		if ( ! \is_admin() ) {
			return false;
		}

		$current_screen = \get_current_screen();

		return $current_screen->base === 'post' && ( ( $current_screen->action === 'add' ) === $adding );
	}
}
