<?php

namespace Yoast\WP\Duplicate_Post\Tasks;

use WP_Error;
use WP_Post;
use Yoast\WP\Duplicate_Post\Copy_Permissions;
use Yoast\WP\Duplicate_Post\Post_Duplicator;

/**
 * Makes a copy of a post for a caller that is not a screen of wp-admin.
 *
 * @internal This class is not part of the public surface of the plugin. It can change or go away in any release.
 */
class Clone_Task {

	/**
	 * The status of a REST answer for each error of a copy that is refused.
	 *
	 * @var array<string, int>
	 */
	private const STATUSES = [
		'duplicate_post_cannot_copy'           => 403,
		'duplicate_post_cannot_edit'           => 403,
		'duplicate_post_cannot_create'         => 403,
		'duplicate_post_refused'               => 403,
		'duplicate_post_is_rewrite_copy'       => 400,
		'duplicate_post_post_type_not_enabled' => 400,
	];

	/**
	 * The class that makes the copy.
	 *
	 * @var Post_Duplicator
	 */
	private $post_duplicator;

	/**
	 * What the user may copy.
	 *
	 * @var Copy_Permissions
	 */
	private $copy_permissions;

	/**
	 * Initializes the class.
	 *
	 * @param Post_Duplicator  $post_duplicator  The class that makes the copy.
	 * @param Copy_Permissions $copy_permissions What the user may copy.
	 */
	public function __construct( Post_Duplicator $post_duplicator, Copy_Permissions $copy_permissions ) {
		$this->post_duplicator  = $post_duplicator;
		$this->copy_permissions = $copy_permissions;
	}

	/**
	 * Makes a copy of a post that follows the settings of the plugin, apart from the choices of the caller.
	 *
	 * @param int                                               $post_id The ID of the post.
	 * @param bool                                              $draft   Whether the copy is a draft, whatever the settings say.
	 * @param array<string, bool|int|string|array<int, string>> $choices The choices of the caller for this copy, by the name of the option.
	 *
	 * @return array<string, int|string|false|null>|WP_Error The copy that was made, or the reason for a refusal.
	 */
	public function run( $post_id, $draft, $choices ) {
		// For an empty value get_post() returns the post of the current page.
		$post = ( $post_id > 0 ) ? \get_post( $post_id ) : null;
		if ( ! $post instanceof WP_Post ) {
			return new WP_Error(
				'duplicate_post_post_not_found',
				\__( 'Post not found.', 'duplicate-post' ),
				[ 'status' => 404 ],
			);
		}

		// The copy of an attachment would point to the file of the original.
		if ( $post->post_type === 'attachment' ) {
			$is_allowed = $this->copy_permissions->check_copy( $post );
			if ( \is_wp_error( $is_allowed ) ) {
				return $this->add_status( $is_allowed );
			}

			return new WP_Error(
				'duplicate_post_post_type_not_enabled',
				\__( 'Copy features for this post type are not enabled in options page', 'duplicate-post' ) . ': attachment',
				[ 'status' => 400 ],
			);
		}

		if ( $choices !== [] && ! \current_user_can( 'duplicate_post_override_settings' ) ) {
			return new WP_Error(
				'duplicate_post_cannot_override_settings',
				\__( 'You aren\'t allowed to change the copy settings for a single copy.', 'duplicate-post' ),
				[ 'status' => 403 ],
			);
		}

		$copy_id = $this->post_duplicator->create_copy( $post, $choices, ( $draft ) ? 'draft' : '' );
		if ( \is_wp_error( $copy_id ) ) {
			return $this->add_status( $copy_id );
		}

		return [
			'id'          => $copy_id,
			'original_id' => $post->ID,
			'status'      => \get_post_status( $copy_id ),
			'edit_link'   => $this->get_edit_link( $copy_id ),
		];
	}

	/**
	 * Returns the choices that a caller can make for a single copy, by the name of the option, each with its type and its description.
	 *
	 * @return array<string, array<string, string|array<string, string>>> The choices.
	 */
	public function get_choices() {
		$texts = [
			'copy_title'       => \__( 'Whether the copy gets the title of the original.', 'duplicate-post' ),
			'copy_date'        => \__( 'Whether the copy gets the date of the original.', 'duplicate-post' ),
			'copy_status'      => \__( 'Whether the copy gets the status of the original. With false the copy is a draft.', 'duplicate-post' ),
			'copy_name'        => \__( 'Whether the copy gets the slug of the original.', 'duplicate-post' ),
			'copy_excerpt'     => \__( 'Whether the copy gets the excerpt of the original.', 'duplicate-post' ),
			'copy_content'     => \__( 'Whether the copy gets the content of the original.', 'duplicate-post' ),
			'copy_thumbnail'   => \__( 'Whether the copy gets the featured image of the original.', 'duplicate-post' ),
			'copy_template'    => \__( 'Whether the copy gets the page template of the original.', 'duplicate-post' ),
			'copy_format'      => \__( 'Whether the copy gets the post format of the original.', 'duplicate-post' ),
			'copy_author'      => \__( 'Whether the copy gets the author of the original. With false the author is the current user.', 'duplicate-post' ),
			'copy_password'    => \__( 'Whether the copy gets the password of the original.', 'duplicate-post' ),
			'copy_menu_order'  => \__( 'Whether the copy gets the menu order of the original.', 'duplicate-post' ),
			'copy_meta'        => \__( 'Whether the custom fields of the original are copied.', 'duplicate-post' ),
			'copy_taxonomies'  => \__( 'Whether the categories, the tags and the other taxonomy terms of the original are copied.', 'duplicate-post' ),
			'copy_children'    => \__( 'Whether the child posts of the original are copied too.', 'duplicate-post' ),
			'copy_attachments' => \__( 'Whether the files that are attached to the original are copied too.', 'duplicate-post' ),
			'copy_comments'    => \__( 'Whether the comments of the original are copied.', 'duplicate-post' ),
		];

		$choices = [];
		foreach ( $texts as $name => $text ) {
			$choices[ $name ] = [
				'type'        => 'boolean',
				'description' => $text,
			];
		}

		$choices['title_prefix']           = [
			'type'        => 'string',
			'description' => \__( 'A text to put before the title of the copy.', 'duplicate-post' ),
		];
		$choices['title_suffix']           = [
			'type'        => 'string',
			'description' => \__( 'A text to put after the title of the copy.', 'duplicate-post' ),
		];
		$choices['increase_menu_order_by'] = [
			'type'        => 'integer',
			'description' => \__( 'A number to add to the menu order of the copy.', 'duplicate-post' ),
		];
		$choices['meta_excludelist']       = [
			'type'        => 'array',
			'items'       => [ 'type' => 'string' ],
			'description' => \__( 'The names of the custom fields that are not copied. An asterisk in a name stands for zero or more letters, digits or underscores.', 'duplicate-post' ),
		];
		$choices['taxonomies_excludelist'] = [
			'type'        => 'array',
			'items'       => [ 'type' => 'string' ],
			'description' => \__( 'The names of the taxonomies whose terms are not copied.', 'duplicate-post' ),
		];

		$needs_the_right = \__( 'It needs the right to change the copy settings for a single copy.', 'duplicate-post' );
		foreach ( $choices as $name => $choice ) {
			$choices[ $name ]['description'] = $choice['description'] . ' ' . $needs_the_right;
		}

		return $choices;
	}

	/**
	 * Gives the error of a copy that was not made the status of a REST answer.
	 *
	 * @param WP_Error $error The error.
	 *
	 * @return WP_Error The same error, with its status.
	 */
	private function add_status( $error ) {
		$error->add_data( [ 'status' => ( self::STATUSES[ $error->get_error_code() ] ?? 500 ) ] );

		return $error;
	}

	/**
	 * Returns the link to edit a copy.
	 *
	 * @param int $copy_id The ID of the copy.
	 *
	 * @return string|null The link, or null when WordPress has no edit link for the user.
	 */
	private function get_edit_link( $copy_id ) {
		$link = \get_edit_post_link( $copy_id, 'raw' );

		return ( \is_string( $link ) && $link !== '' ) ? $link : null;
	}
}
