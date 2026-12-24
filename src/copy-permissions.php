<?php

namespace Yoast\WP\Duplicate_Post;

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
}
