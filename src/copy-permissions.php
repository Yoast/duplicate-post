<?php

namespace Yoast\WP\Duplicate_Post;

use WP_Post;

/**
 * What the user may copy.
 *
 * @internal This class is not part of the public surface of the plugin. It can change or go away in any release.
 */
class Copy_Permissions {

	/**
	 * Determines if the current user can copy posts.
	 *
	 * @return bool Whether the current user can copy posts.
	 */
	public function can_user_copy() {
		return \current_user_can( 'copy_posts' );
	}

	/**
	 * Determines if the current user can copy a post, or start a Rewrite & Republish of it.
	 *
	 * @param WP_Post $post The post.
	 *
	 * @return bool Whether the current user can copy the post.
	 */
	public function can_user_copy_post( WP_Post $post ) {
		return $this->can_user_copy() && \current_user_can( 'edit_post', $post->ID );
	}

	/**
	 * Determines if the current user can republish a Rewrite & Republish copy onto its original.
	 *
	 * @param WP_Post $original The original post.
	 *
	 * @return bool Whether the current user can republish onto the original.
	 */
	public function can_user_republish( WP_Post $original ) {
		return \current_user_can( 'edit_post', $original->ID );
	}
}
