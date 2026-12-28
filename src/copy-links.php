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
	 * Gets the original of a copy.
	 *
	 * @param int|WP_Post|null $post   Optional. The ID or the post object of the copy. The current post if empty.
	 * @param string           $output Optional. OBJECT, ARRAY_A or ARRAY_N. OBJECT by default.
	 *
	 * @return WP_Post|array<int|string, int|string>|null The original, or null if the post is no copy or its original is gone.
	 */
	public function get_original( $post = null, $output = \OBJECT ) {
		$post = \get_post( $post );
		if ( ! $post ) {
			return null;
		}

		$original_id = $this->get_original_id( $post->ID );

		if ( empty( $original_id ) ) {
			return null;
		}

		return \get_post( $original_id, $output );
	}

	/**
	 * Gets the ID of the original of a copy.
	 *
	 * @param int $post_id The ID of the copy.
	 *
	 * @return int The ID of the original, or 0 if the post is no copy.
	 */
	public function get_original_id( $post_id ) {
		return (int) \get_post_meta( $post_id, '_dp_original', true );
	}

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
	 * A copy that was republished does not count.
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
	 * A copy that was republished does not count.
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
	 * Determines if a Rewrite & Republish copy has overwritten its original.
	 *
	 * @param int $copy_id The ID of the copy.
	 *
	 * @return bool Whether the copy was republished.
	 */
	public function was_republished( $copy_id ) {
		return ( (int) \get_post_meta( $copy_id, '_dp_has_been_republished', true ) === 1 );
	}

	/**
	 * Deletes the Rewrite & Republish copy that the passed post names, if that copy was republished and stayed behind.
	 *
	 * @param WP_Post $original The original post.
	 *
	 * @return void
	 */
	public function delete_republished_copy( WP_Post $original ) {
		$copy_id = (int) $this->get_stored_copy_id( $original );

		if ( $copy_id === 0 || ! $this->was_republished( $copy_id ) ) {
			return;
		}

		/** This action is documented in src/post-republisher.php */
		\do_action( 'duplicate_post_after_rewriting', $copy_id, $original->ID );

		\wp_delete_post( $copy_id, true );
		\delete_post_meta( $original->ID, '_dp_has_rewrite_republish_copy', $copy_id );
	}

	/**
	 * Gets the ID of the Rewrite & Republish copy of the passed post, unless that copy was republished.
	 *
	 * @param WP_Post $post The post object.
	 *
	 * @return int|string The ID of the copy, or an empty string when the post has no copy that counts.
	 */
	private function get_rewrite_copy_id( WP_Post $post ) {
		$copy_id = $this->get_stored_copy_id( $post );

		if ( ! empty( $copy_id ) && $this->was_republished( (int) $copy_id ) ) {
			return '';
		}

		return $copy_id;
	}

	/**
	 * Gets the stored ID of the Rewrite & Republish copy of the passed post.
	 *
	 * @param WP_Post $post The post object.
	 *
	 * @return int|string The stored ID of the copy, or an empty string when none is stored.
	 */
	private function get_stored_copy_id( WP_Post $post ) {
		return \get_post_meta( $post->ID, '_dp_has_rewrite_republish_copy', true );
	}
}
