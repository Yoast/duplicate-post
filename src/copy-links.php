<?php

namespace Yoast\WP\Duplicate_Post;

use WP_Post;

/**
 * The links between a post and its copies.
 *
 * @internal This class is not part of the public surface of the plugin. It can change or go away in any release.
 */
class Copy_Links {

	/**
	 * Determines if the post is a copy intended for Rewrite & Republish.
	 *
	 * @param WP_Post $post The post object.
	 *
	 * @return bool Whether the post is a copy intended for Rewrite & Republish.
	 */
	public function is_rewrite_copy( WP_Post $post ) {
		return ( (int) \get_post_meta( $post->ID, '_dp_is_rewrite_republish_copy', true ) === 1 );
	}

	/**
	 * Gets the copy post object for the passed post.
	 *
	 * @param WP_Post $post The post to get the copy for.
	 *
	 * @return WP_Post|null The copy's post object or null if it doesn't exist.
	 */
	public function get_rewrite_copy( WP_Post $post ) {
		$copy_id = $this->get_rewrite_copy_id( $post );

		if ( empty( $copy_id ) ) {
			return null;
		}

		return \get_post( $copy_id );
	}

	/**
	 * Determines if the post has a copy intended for Rewrite & Republish.
	 *
	 * @param WP_Post $post The post object.
	 *
	 * @return bool Whether the post has a copy intended for Rewrite & Republish.
	 */
	public function has_rewrite_copy( WP_Post $post ) {
		return ( ! empty( $this->get_rewrite_copy_id( $post ) ) );
	}

	/**
	 * Determines if a Rewrite & Republish copy can be made of the post.
	 *
	 * @param WP_Post $post The post object.
	 *
	 * @return bool Whether a Rewrite & Republish copy can be made of the post.
	 */
	public function can_be_rewritten( WP_Post $post ) {
		return $post->post_status === 'publish'
			&& ! $this->is_rewrite_copy( $post )
			&& ! $this->has_rewrite_copy( $post );
	}

	/**
	 * Gets the stored ID of the Rewrite & Republish copy of the passed post.
	 *
	 * @param WP_Post $post The post object.
	 *
	 * @return int|string The stored ID of the copy, or an empty string when the post has no copy.
	 */
	private function get_rewrite_copy_id( WP_Post $post ) {
		return \get_post_meta( $post->ID, '_dp_has_rewrite_republish_copy', true );
	}
}
