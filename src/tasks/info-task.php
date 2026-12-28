<?php

namespace Yoast\WP\Duplicate_Post\Tasks;

use WP_Error;
use WP_Post;
use Yoast\WP\Duplicate_Post\Copy_Links;
use Yoast\WP\Duplicate_Post\Copy_Permissions;

/**
 * Tells whether a post is a copy, of which post, whether it has a Rewrite & Republish copy, and whether the user can start one.
 *
 * @internal This class is not part of the public surface of the plugin. It can change or go away in any release.
 */
class Info_Task {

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
	 * @param Copy_Links       $copy_links       The links between a post and its copies.
	 * @param Copy_Permissions $copy_permissions What the user may copy.
	 */
	public function __construct( Copy_Links $copy_links, Copy_Permissions $copy_permissions ) {
		$this->copy_links       = $copy_links;
		$this->copy_permissions = $copy_permissions;
	}

	/**
	 * Returns the copy information of a post, as wp-admin shows it to the current user.
	 *
	 * @param int $post_id The ID of the post.
	 *
	 * @return array<string, int|string|bool|array<string, int|string|bool|null>|null>|WP_Error The information, or the reason for a refusal.
	 */
	public function run( $post_id ) {
		// For an empty value get_post() returns the post of the current page.
		$post = ( $post_id > 0 ) ? \get_post( $post_id ) : null;
		if ( ! $post instanceof WP_Post ) {
			return new WP_Error(
				'duplicate_post_post_not_found',
				\__( 'Post not found.', 'duplicate-post' ),
				[ 'status' => 404 ],
			);
		}

		if ( ! \current_user_can( 'edit_post', $post->ID ) ) {
			return new WP_Error(
				'duplicate_post_cannot_edit',
				\__( 'You aren\'t allowed to edit this post', 'duplicate-post' ),
				[ 'status' => 403 ],
			);
		}

		$original     = $this->copy_links->get_original( $post );
		$rewrite_copy = $this->copy_links->get_rewrite_copy( $post );

		return [
			'id'               => $post->ID,
			'type'             => $post->post_type,
			'status'           => $post->post_status,
			'is_copy'          => ( $original instanceof WP_Post ),
			'is_rewrite_copy'  => $this->copy_links->is_rewrite_copy( $post ),
			'original'         => $this->describe_original( $original ),
			'has_rewrite_copy' => ( $rewrite_copy instanceof WP_Post ),
			'rewrite_copy'     => $this->describe_rewrite_copy( $rewrite_copy ),
			'can_be_rewritten' => ( $this->copy_permissions->check_rewrite( $post ) === true ),
		];
	}

	/**
	 * Describes the original of a copy.
	 *
	 * @param WP_Post|null $original The original, or null when there is none.
	 *
	 * @return array<string, int|string|bool|null>|null The ID, the title and whether the user can edit the original.
	 */
	private function describe_original( $original ) {
		if ( ! $original instanceof WP_Post ) {
			return null;
		}

		$can_edit  = \current_user_can( 'edit_post', $original->ID );
		$is_public = ( $original->post_status === 'publish' && \is_post_type_viewable( $original->post_type ) );

		return [
			'id'       => ( $can_edit || $is_public ) ? $original->ID : null,
			'title'    => $original->post_title,
			'can_edit' => $can_edit,
		];
	}

	/**
	 * Describes the Rewrite & Republish copy of a post.
	 *
	 * @param WP_Post|null $rewrite_copy The Rewrite & Republish copy, or null when there is none.
	 *
	 * @return array<string, int|string|bool|null>|null The ID, the title, the status, the scheduled date and whether the user can edit the copy.
	 */
	private function describe_rewrite_copy( $rewrite_copy ) {
		if ( ! $rewrite_copy instanceof WP_Post ) {
			return null;
		}

		$can_edit     = \current_user_can( 'edit_post', $rewrite_copy->ID );
		$is_scheduled = ( $rewrite_copy->post_status === 'future' );

		return [
			'id'                 => ( $can_edit ) ? $rewrite_copy->ID : null,
			'title'              => ( $can_edit ) ? $rewrite_copy->post_title : null,
			'status'             => $rewrite_copy->post_status,
			'scheduled_date'     => ( $is_scheduled ) ? \mysql_to_rfc3339( $rewrite_copy->post_date ) : null,
			'scheduled_date_gmt' => ( $is_scheduled ) ? \mysql_to_rfc3339( $rewrite_copy->post_date_gmt ) : null,
			'can_edit'           => $can_edit,
		];
	}
}
