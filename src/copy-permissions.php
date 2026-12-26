<?php

namespace Yoast\WP\Duplicate_Post;

use WP_Error;
use WP_Post;

/**
 * What the user may copy.
 *
 * @internal This class is not part of the public surface of the plugin. It can change or go away in any release.
 */
class Copy_Permissions {

	/**
	 * The code of the error for a user who may not copy posts.
	 *
	 * @var string
	 */
	private const CANNOT_COPY_ERROR_CODE = 'duplicate_post_cannot_copy';

	/**
	 * The code of the error for a post that the user may not edit.
	 *
	 * @var string
	 */
	private const CANNOT_EDIT_ERROR_CODE = 'duplicate_post_cannot_edit';

	/**
	 * The code of the error for a post of a post type of which the user may not create posts.
	 *
	 * @var string
	 */
	private const CANNOT_CREATE_ERROR_CODE = 'duplicate_post_cannot_create';

	/**
	 * The code of the error for a post that is a Rewrite & Republish copy.
	 *
	 * @var string
	 */
	private const IS_REWRITE_COPY_ERROR_CODE = 'duplicate_post_is_rewrite_copy';

	/**
	 * The code of the error for a post of a post type that is not enabled.
	 *
	 * @var string
	 */
	private const POST_TYPE_NOT_ENABLED_ERROR_CODE = 'duplicate_post_post_type_not_enabled';

	/**
	 * The codes of the errors that check_copy() answers with.
	 *
	 * @var array<string>
	 */
	public const ERROR_CODES = [
		self::CANNOT_COPY_ERROR_CODE,
		self::CANNOT_EDIT_ERROR_CODE,
		self::CANNOT_CREATE_ERROR_CODE,
		self::IS_REWRITE_COPY_ERROR_CODE,
		self::POST_TYPE_NOT_ENABLED_ERROR_CODE,
	];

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
	 * Initializes the class.
	 *
	 * @param Post_Types $post_types The post types that the plugin works on.
	 * @param Copy_Links $copy_links The links between a post and its copies.
	 */
	public function __construct( Post_Types $post_types, Copy_Links $copy_links ) {
		$this->post_types = $post_types;
		$this->copy_links = $copy_links;
	}

	/**
	 * Determines if the current user can copy posts.
	 *
	 * @return bool Whether the current user can copy posts.
	 */
	public function can_user_copy() {
		return \current_user_can( 'copy_posts' );
	}

	/**
	 * Determines if the current user can create posts of a post type.
	 *
	 * A post type that is not registered has the capability to edit posts.
	 *
	 * @param string $post_type The post type.
	 *
	 * @return bool Whether the current user can create posts of the post type.
	 */
	public function can_user_create_posts( $post_type ) {
		$post_type_object = \get_post_type_object( $post_type );

		return \current_user_can( ( $post_type_object !== null ) ? $post_type_object->cap->create_posts : 'edit_posts' );
	}

	/**
	 * Determines if the current user can copy posts and can edit a post.
	 *
	 * A Rewrite & Republish of the post needs these two rights. A copy needs more: see check_copy().
	 *
	 * @param WP_Post $post The post.
	 *
	 * @return bool Whether the current user can copy posts and can edit the post.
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

	/**
	 * Checks whether the current user may copy a post, and whether the post can be copied.
	 *
	 * @param WP_Post $post The post.
	 *
	 * @return true|WP_Error True, or the reason why the post is not copied.
	 */
	public function check_copy( WP_Post $post ) {
		if ( ! $this->can_user_copy() ) {
			return new WP_Error(
				self::CANNOT_COPY_ERROR_CODE,
				\__( 'Current user is not allowed to copy posts.', 'duplicate-post' ),
			);
		}

		if ( ! \current_user_can( 'edit_post', $post->ID ) ) {
			return new WP_Error(
				self::CANNOT_EDIT_ERROR_CODE,
				\__( 'You aren\'t allowed to duplicate this post', 'duplicate-post' ),
			);
		}

		if ( ! $this->can_user_create_posts( $post->post_type ) ) {
			return new WP_Error(
				self::CANNOT_CREATE_ERROR_CODE,
				\__( 'You aren\'t allowed to create posts of this type', 'duplicate-post' ),
			);
		}

		if ( $this->copy_links->is_rewrite_copy( $post ) ) {
			return new WP_Error(
				self::IS_REWRITE_COPY_ERROR_CODE,
				\__( 'You cannot create a copy of a post which is intended for Rewrite & Republish.', 'duplicate-post' ),
			);
		}

		if ( $post->post_type !== 'attachment' && ! $this->post_types->is_enabled( $post->post_type ) ) {
			return new WP_Error(
				self::POST_TYPE_NOT_ENABLED_ERROR_CODE,
				\__( 'Copy features for this post type are not enabled in options page', 'duplicate-post' ) . ': '
				. $post->post_type,
			);
		}

		return true;
	}
}
