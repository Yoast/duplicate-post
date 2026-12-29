<?php

namespace Yoast\WP\Duplicate_Post;

use WP_Error;
use WP_Post;

/**
 * Duplicate Post class to create copies.
 *
 * @since 4.0
 *
 * @internal This class is not part of the public surface of the plugin. It can change or go away in any release.
 */
class Post_Duplicator {

	/**
	 * The code of the error that is returned when a copy is refused.
	 *
	 * @var string
	 */
	private const REFUSED_ERROR_CODE = 'duplicate_post_refused';

	/**
	 * The code of the error that is returned when create_copy() is called with a status that it does not accept.
	 *
	 * @var string
	 */
	private const INVALID_STATUS_ERROR_CODE = 'duplicate_post_invalid_status';

	/**
	 * The names of the options of a copy that follows the settings of the plugin.
	 *
	 * @var array<string>
	 */
	private const COPY_OPTION_NAMES = [
		'copy_title',
		'copy_date',
		'copy_status',
		'copy_name',
		'copy_excerpt',
		'copy_content',
		'copy_thumbnail',
		'copy_template',
		'copy_format',
		'copy_author',
		'copy_password',
		'copy_menu_order',
		'copy_meta',
		'copy_taxonomies',
		'copy_children',
		'copy_attachments',
		'copy_comments',
		'copy_notes',
		'title_prefix',
		'title_suffix',
		'increase_menu_order_by',
		'meta_excludelist',
		'taxonomies_excludelist',
	];

	/**
	 * What a Rewrite & Republish copy gets from the values of the original. The settings of the plugin do not change it.
	 *
	 * @var array<string, bool|string|null>
	 */
	private const REWRITE_OPTIONS = [
		'copy_title'             => true,
		'copy_date'              => true,
		'copy_status'            => false,
		'copy_name'              => false,
		'copy_excerpt'           => true,
		'copy_content'           => true,
		'copy_author'            => true,
		'copy_password'          => true,
		'copy_menu_order'        => true,
		'title_prefix'           => '',
		'title_suffix'           => '',
		'increase_menu_order_by' => null,
	];

	/**
	 * The names of the meta fields that belong to one post and are never copied to another post.
	 *
	 * @var array<string>
	 */
	private const INTERNAL_META_NAMES = [
		'_edit_lock',
		'_edit_last',
		'_wp_desired_post_slug',
		'_dp_original',
		'_dp_is_rewrite_republish_copy',
		'_dp_has_rewrite_republish_copy',
		'_dp_has_been_republished',
		'_dp_creation_date_gmt',
	];

	/**
	 * The options of the plugin.
	 *
	 * @var Plugin_Options
	 */
	private $plugin_options;

	/**
	 * What the user may copy.
	 *
	 * @var Copy_Permissions
	 */
	private $copy_permissions;

	/**
	 * The links between a post and its copies.
	 *
	 * @var Copy_Links
	 */
	private $copy_links;

	/**
	 * The object that copies the Notes of a post.
	 *
	 * @var Notes_Copier
	 */
	private $notes_copier;

	/**
	 * Initializes the class.
	 *
	 * @param Plugin_Options|null   $plugin_options   The options of the plugin.
	 * @param Copy_Permissions|null $copy_permissions What the user may copy.
	 * @param Copy_Links|null       $copy_links       The links between a post and its copies.
	 * @param Notes_Copier|null     $notes_copier     The object that copies the Notes of a post.
	 */
	public function __construct( ?Plugin_Options $plugin_options = null, ?Copy_Permissions $copy_permissions = null, ?Copy_Links $copy_links = null, ?Notes_Copier $notes_copier = null ) {
		$this->plugin_options   = ( $plugin_options ?? new Plugin_Options() );
		$this->copy_links       = ( $copy_links ?? new Copy_Links() );
		$this->copy_permissions = ( $copy_permissions ?? new Copy_Permissions( new Post_Types( $this->plugin_options ), $this->copy_links ) );
		$this->notes_copier     = ( $notes_copier ?? new Notes_Copier() );
	}

	/**
	 * Returns an array with the default option values.
	 *
	 * @return array<string, bool|int|string|array|null> The default options values.
	 */
	private function get_default_copy_options() {
		return [
			'copy_title'             => true,
			'copy_date'              => false,
			'copy_status'            => false,
			'copy_name'              => false,
			'copy_excerpt'           => true,
			'copy_content'           => true,
			'copy_thumbnail'         => true,
			'copy_template'          => true,
			'copy_format'            => true,
			'copy_author'            => false,
			'copy_password'          => false,
			'copy_attachments'       => false,
			'copy_children'          => false,
			'copy_comments'          => false,
			'copy_notes'             => false,
			'copy_menu_order'        => true,
			'title_prefix'           => '',
			'title_suffix'           => '',
			'increase_menu_order_by' => null,
			'parent_id'              => null,
			'meta_excludelist'       => [],
			'taxonomies_excludelist' => [],
			'use_filters'            => true,
		];
	}

	/**
	 * Modifies the post data to set the modified date to now.
	 *
	 * This is needed for the Block editor when a post is copied with its date,
	 * so that the current publish date is shown instead of "Immediately".
	 *
	 * @param array $data The array of post data.
	 *
	 * @return array The updated array of post data.
	 */
	public function set_modified( $data ) {
		$data['post_modified']     = \current_time( 'mysql' );
		$data['post_modified_gmt'] = \current_time( 'mysql', 1 );

		return $data;
	}

	/**
	 * Wraps the function to create a copy for the Rewrite & Republish feature.
	 *
	 * It does not check whether the post can be rewritten: see create_rewrite_copy().
	 *
	 * @param WP_Post $post The original post object.
	 *
	 * @return int|WP_Error The copy ID, or a WP_Error object on failure.
	 */
	public function create_duplicate_for_rewrite_and_republish( WP_Post $post ) {
		return $this->store_rewrite_copy( $post );
	}

	/**
	 * Creates a copy of a post for the Rewrite & Republish feature.
	 *
	 * The copy is refused when Copy_Permissions::check_rewrite() refuses the post.
	 * An earlier copy that was republished and stayed behind is deleted first.
	 *
	 * @param WP_Post $post The original post object.
	 *
	 * @return int|WP_Error The copy ID, or a WP_Error object when the copy is refused or fails.
	 */
	public function create_rewrite_copy( WP_Post $post ) {
		$is_allowed = $this->copy_permissions->check_rewrite( $post );
		if ( \is_wp_error( $is_allowed ) ) {
			return $is_allowed;
		}

		$this->copy_links->delete_republished_copy( $post );

		return $this->store_rewrite_copy( $post );
	}

	/**
	 * Stores the copy of a post for the Rewrite & Republish feature, and the marks that tie the two together.
	 *
	 * @param WP_Post $post The original post object.
	 *
	 * @return int|WP_Error The copy ID, or a WP_Error object when WordPress does not store the copy.
	 */
	private function store_rewrite_copy( WP_Post $post ) {
		/**
		 * Fires before the Rewrite & Republish copy of a post is made.
		 *
		 * @since 4.8
		 *
		 * @param WP_Post $post The original post object.
		 */
		\do_action( 'duplicate_post_before_rewriting', $post );

		/**
		 * Filters the names of the custom fields that a Rewrite & Republish copy does not get.
		 *
		 * A name can contain the wildcard *, which stands for any number of letters, digits and underscores.
		 * The custom fields that the plugin and the editor keep for one post are left out in any case.
		 *
		 * @since 4.8
		 *
		 * @param array<string> $meta_excludelist The names of the custom fields to leave out. Empty by default.
		 * @param WP_Post       $post             The original post object.
		 *
		 * @return array<string>
		 */
		$meta_excludelist = \apply_filters( 'duplicate_post_rewrite_excludelist_filter', [], $post );

		/**
		 * Filters the names of the taxonomies of which a Rewrite & Republish copy does not get the terms.
		 *
		 * The republish replaces the terms of the original with those of the copy, also when the copy has none.
		 *
		 * @since 4.8
		 *
		 * @param array<string> $taxonomies_excludelist The names of the taxonomies to leave out. Empty by default.
		 * @param WP_Post       $post                   The original post object.
		 *
		 * @return array<string>
		 */
		$taxonomies_excludelist = \apply_filters( 'duplicate_post_rewrite_taxonomies_excludelist_filter', [], $post );

		$new_post    = $this->get_new_post_from_settings( $post, '', '', self::REWRITE_OPTIONS );
		$new_post_id = $this->insert_copy( $new_post, $post, true );

		if ( ! \is_wp_error( $new_post_id ) ) {
			$this->replace_taxonomies( $new_post_id, $post, $this->get_list( $taxonomies_excludelist ) );
			$this->replace_custom_fields( $new_post_id, $post, $this->get_list( $meta_excludelist ) );

			\update_post_meta( $new_post_id, '_dp_is_rewrite_republish_copy', 1 );
			\update_post_meta( $post->ID, '_dp_has_rewrite_republish_copy', $new_post_id );
			\update_post_meta( $new_post_id, '_dp_creation_date_gmt', \current_time( 'mysql', 1 ) );

			/**
			 * Fires after the Rewrite & Republish copy of a post is stored with its custom fields, its taxonomies and its marks.
			 *
			 * @since 4.8
			 *
			 * @param int     $new_post_id The ID of the Rewrite & Republish copy.
			 * @param WP_Post $post        The original post object.
			 */
			\do_action( 'duplicate_post_rewrite_copy_created', $new_post_id, $post );
		}

		return $new_post_id;
	}

	/**
	 * Gives the original the terms and the custom fields of its Rewrite & Republish copy.
	 *
	 * For every taxonomy of the post type, the terms of the original are replaced with those of the copy. A custom field that the copy
	 * does not have stays on the original as it is.
	 *
	 * @param WP_Post $copy     The Rewrite & Republish copy.
	 * @param WP_Post $original The original post object.
	 *
	 * @return void
	 */
	public function copy_to_original( WP_Post $copy, WP_Post $original ) {
		$this->replace_taxonomies( $original->ID, $copy, [] );
		$this->replace_custom_fields( $original->ID, $copy, [] );
	}

	/**
	 * Stores a new post, and on it which post it was made from.
	 *
	 * @param array<string, int|string> $new_post     The values for the new post.
	 * @param WP_Post                   $post         The original post object.
	 * @param bool                      $set_modified Whether the modified date is the current moment instead of the date of the new post.
	 *
	 * @return int|WP_Error The copy ID, or a WP_Error object when WordPress does not store the copy.
	 */
	private function insert_copy( array $new_post, WP_Post $post, $set_modified ) {
		if ( $set_modified ) {
			\add_filter( 'wp_insert_post_data', [ $this, 'set_modified' ], 1, 1 );
		}

		$new_post_id = \wp_insert_post( \wp_slash( $new_post ), true );

		if ( $set_modified ) {
			\remove_filter( 'wp_insert_post_data', [ $this, 'set_modified' ], 1 );
		}

		if ( ! \is_wp_error( $new_post_id ) ) {
			\delete_post_meta( $new_post_id, '_dp_original' );
			\add_post_meta( $new_post_id, '_dp_original', $post->ID );
		}

		return $new_post_id;
	}

	/**
	 * Creates a copy of a post with options for this one copy.
	 *
	 * An option that is not given has the value that the settings of the plugin give it.
	 * The duplicate_post_copy_options filter can change every option afterwards.
	 * The child posts are copied with the same options and the same status.
	 * The featured image and the page template follow their own options when copy_meta is off,
	 * and so does the post format when copy_taxonomies is off.
	 * The author and the status of the copy follow the capabilities of the current user for the post type of the copy.
	 * A copy that would be published or scheduled without the password of the original is a draft.
	 * The attachments are copied only when the current user can upload files.
	 * The copy is refused when Copy_Permissions::check_copy() refuses the post. Each child post is
	 * checked on its own, and a child post that is refused is left out.
	 *
	 * @param WP_Post                                           $post    The original post object.
	 * @param array<string, bool|int|string|array<int, string>> $options Optional. The options of this copy, by name. An entry with
	 *                                                                   a name that is not an option is ignored.
	 * @param string                                            $status  Optional. An empty string to let the options decide the
	 *                                                                   status of the copy, 'draft' to always get a draft.
	 *
	 * @return int|WP_Error The copy ID, or a WP_Error object when the status is not accepted, or when the copy is refused or fails.
	 */
	public function create_copy( WP_Post $post, array $options = [], $status = '' ) {
		if ( $status !== '' && $status !== 'draft' ) {
			return new WP_Error(
				self::INVALID_STATUS_ERROR_CODE,
				\__( 'A copy can only be requested with the status "draft" or without a status.', 'duplicate-post' ),
			);
		}

		$options = \array_intersect_key( $options, \array_flip( self::COPY_OPTION_NAMES ) );

		return $this->copy_with_checks( $post, $status, '', $options );
	}

	/**
	 * Creates a copy of a post that Copy_Permissions::check_copy() allows, and then a copy of each of its child posts in the same way.
	 *
	 * @param WP_Post                                           $post           The original post object.
	 * @param string                                            $status         The intended destination status.
	 * @param int|string                                        $parent_id      The ID of the copy of the parent, when the post is copied as a child post.
	 * @param array<string, bool|int|string|array<int, string>> $caller_options The options that the caller gives for this copy.
	 *
	 * @return int|WP_Error The copy ID, or a WP_Error object when the copy is refused or fails.
	 */
	private function copy_with_checks( WP_Post $post, $status, $parent_id, array $caller_options ) {
		$is_allowed = $this->copy_permissions->check_copy( $post );
		if ( $is_allowed !== true ) {
			return $is_allowed;
		}

		/** This action is documented in src/post-duplicator.php */
		\do_action( 'duplicate_post_pre_copy', $post, $status, $parent_id );

		/** This filter is documented in src/post-duplicator.php */
		if ( ! \apply_filters( 'duplicate_post_allow', true, $post, $status, $parent_id ) ) {
			return new WP_Error(
				self::REFUSED_ERROR_CODE,
				\__( 'You aren\'t allowed to duplicate this post', 'duplicate-post' ),
			);
		}

		$options = $this->merge_copy_options( $post, $status, $parent_id, $caller_options );
		if ( ! \current_user_can( 'upload_files' ) ) {
			$options['copy_attachments'] = false;
		}

		$new_post_id = $this->store_copy( $post, $status, $parent_id, $options );

		if ( $new_post_id !== 0 && ! \is_wp_error( $new_post_id ) ) {
			if ( $options['copy_children'] ) {
				foreach ( $this->get_child_posts( $post ) as $child ) {
					$this->copy_with_checks( $child, $status, $new_post_id, $caller_options );
				}
			}

			$this->finish_copy( $new_post_id, $post, $status );
		}

		/** This action is documented in src/post-duplicator.php */
		\do_action( 'duplicate_post_post_copy', $new_post_id, $post, $status, $parent_id );

		return $new_post_id;
	}

	/**
	 * Stores the copy of one post with the parts that the options ask for, without its child posts.
	 *
	 * @param WP_Post                                           $post      The original post object.
	 * @param string                                            $status    The intended destination status.
	 * @param int|string                                        $parent_id The ID of the copy of the parent, when the post is copied as a child post.
	 * @param array<string, bool|int|string|array<int, string>> $options   The options of the copy.
	 *
	 * @return int|WP_Error The copy ID, or a WP_Error object when WordPress does not store the copy.
	 */
	private function store_copy( WP_Post $post, $status, $parent_id, array $options ) {
		$new_post = $this->get_new_post_from_settings( $post, $status, $parent_id, $options );
		$new_post = $this->limit_new_post_to_post_type_capabilities( $new_post, $post, $status, $options );
		$new_post = $this->keep_copy_without_password_unpublished( $new_post, $post );

		/** This filter is documented in src/post-duplicator.php */
		$new_post    = \apply_filters( 'duplicate_post_new_post', $new_post, $post );
		$new_post_id = \wp_insert_post( \wp_slash( $new_post ), true );

		if ( $new_post_id !== 0 && ! \is_wp_error( $new_post_id ) ) {
			$this->copy_custom_fields( $new_post_id, $post, $options );
			$this->copy_attachments_comments_and_taxonomies( $new_post_id, $post, $options );
		}

		return $new_post_id;
	}

	/**
	 * Gives a new post the author and the status that the current user may give to a post of its post type.
	 *
	 * A status that publishes the post or makes it private becomes 'pending' when the current user cannot publish posts of that type.
	 * A post type that is not registered has the capabilities for posts.
	 *
	 * @param array<string, int|string>                         $new_post The values for the new post.
	 * @param WP_Post                                           $post     The original post object.
	 * @param string                                            $status   The intended destination status.
	 * @param array<string, bool|int|string|array<int, string>> $options  The options of the copy.
	 *
	 * @return array<string, int|string> The values for the new post.
	 */
	private function limit_new_post_to_post_type_capabilities( array $new_post, WP_Post $post, $status, array $options ) {
		$post_type_object = \get_post_type_object( $post->post_type );
		$publish          = ( $post_type_object !== null ) ? $post_type_object->cap->publish_posts : 'publish_posts';
		$edit_others      = ( $post_type_object !== null ) ? $post_type_object->cap->edit_others_posts : 'edit_others_posts';

		$new_post['post_author'] = \wp_get_current_user()->ID;
		if ( $options['copy_author'] && \current_user_can( $edit_others ) ) {
			$new_post['post_author'] = $post->post_author;
		}

		if ( $post->post_type !== 'attachment' && $options['copy_status'] ) {
			$new_post['post_status'] = ( empty( $status ) ) ? $post->post_status : $status;
			if ( \in_array( $new_post['post_status'], [ 'publish', 'future', 'private' ], true ) && ! \current_user_can( $publish ) ) {
				$new_post['post_status'] = 'pending';
			}
		}

		return $new_post;
	}

	/**
	 * Makes a new post a draft when it would be published or scheduled without the password of the original.
	 *
	 * @param array<string, int|string> $new_post The values for the new post.
	 * @param WP_Post                   $post     The original post object.
	 *
	 * @return array<string, int|string> The values for the new post.
	 */
	private function keep_copy_without_password_unpublished( array $new_post, WP_Post $post ) {
		if ( $post->post_password !== '' && $new_post['post_password'] === ''
			&& \in_array( $new_post['post_status'], [ 'publish', 'future' ], true )
		) {
			$new_post['post_status'] = 'draft';
		}

		return $new_post;
	}

	/**
	 * Creates a copy of a post, accordingly to the settings of the plugin.
	 *
	 * The duplicate_post_copy_options filter can change which parts of the post are copied.
	 * When a user is logged in, the copy of a post that this user cannot edit is refused.
	 *
	 * @param WP_Post    $post      The original post object.
	 * @param string     $status    Optional. The intended destination status.
	 * @param int|string $parent_id Optional. The parent post ID if this is called recursively.
	 *
	 * @return int|WP_Error The copy ID, or a WP_Error object when the copy is refused or fails.
	 */
	public function create_duplicate_from_settings( $post, $status = '', $parent_id = '' ) {
		return $this->copy_from_settings( $post, $status, $parent_id, [] );
	}

	/**
	 * Creates a copy of a post, accordingly to the settings of the plugin and to the options of the caller.
	 *
	 * @param WP_Post                                           $post           The original post object.
	 * @param string                                            $status         The intended destination status.
	 * @param int|string                                        $parent_id      The parent post ID if this is called recursively.
	 * @param array<string, bool|int|string|array<int, string>> $caller_options The options that the caller gives for this copy.
	 *
	 * @return int|WP_Error The copy ID, or a WP_Error object when the copy is refused or fails.
	 */
	private function copy_from_settings( $post, $status, $parent_id, array $caller_options ) {
		/**
		 * Fires before duplicating a post.
		 *
		 * @param WP_Post $post      The original post object.
		 * @param bool    $status    The intended destination status.
		 * @param int     $parent_id The parent post ID if we are calling this recursively.
		 */
		\do_action( 'duplicate_post_pre_copy', $post, $status, $parent_id );

		/**
		 * Filter allowing to copy post.
		 *
		 * @param bool    $can_duplicate Default to `true`.
		 * @param WP_Post $post          The original post object.
		 * @param bool    $status        The intended destination status.
		 * @param int     $parent_id     The parent post ID if we are calling this recursively.
		 *
		 * @return bool
		 */
		$can_duplicate = \apply_filters( 'duplicate_post_allow', true, $post, $status, $parent_id );
		if ( ! $can_duplicate || ( \is_user_logged_in() && ! \current_user_can( 'edit_post', $post->ID ) ) ) {
			return new WP_Error(
				self::REFUSED_ERROR_CODE,
				\__( 'You aren\'t allowed to duplicate this post', 'duplicate-post' ),
			);
		}

		if ( ! $this->is_post_type_enabled( $post->post_type ) && $post->post_type !== 'attachment' ) {
			return new WP_Error(
				self::REFUSED_ERROR_CODE,
				\__( 'Copy features for this post type are not enabled in options page', 'duplicate-post' ) . ': '
				. $post->post_type,
			);
		}

		$options  = $this->merge_copy_options( $post, $status, $parent_id, $caller_options );
		$new_post = $this->get_new_post_from_settings( $post, $status, $parent_id, $options );

		/**
		 * Filter new post values.
		 *
		 * @param array   $new_post New post values.
		 * @param WP_Post $post     Original post object.
		 *
		 * @return array
		 */
		$new_post    = \apply_filters( 'duplicate_post_new_post', $new_post, $post );
		$new_post_id = \wp_insert_post( \wp_slash( $new_post ), true );

		if ( $new_post_id !== 0 && ! \is_wp_error( $new_post_id ) ) {
			$this->copy_parts( $new_post_id, $post, $status, $options, $caller_options );
			$this->finish_copy( $new_post_id, $post, $status );
		}

		/**
		 * Fires after duplicating a post.
		 *
		 * @param int|WP_Error $new_post_id The new post id or WP_Error object on error.
		 * @param WP_Post      $post        The original post object.
		 * @param bool         $status      The intended destination status.
		 * @param int          $parent_id   The parent post ID if we are calling this recursively.
		 */
		\do_action( 'duplicate_post_post_copy', $new_post_id, $post, $status, $parent_id );

		return $new_post_id;
	}

	/**
	 * Tells other code that a post has been copied, and stores on the copy which post it was made from.
	 *
	 * @param int     $new_post_id The ID of the copy.
	 * @param WP_Post $post        The original post object.
	 * @param string  $status      The intended destination status.
	 *
	 * @return void
	 */
	private function finish_copy( $new_post_id, $post, $status ) {
		// If you have written a plugin which uses non-WP database tables to save
		// information about a post you can hook this action to dupe that data.

		/**
		 * Fires after a post has been duplicated, when the parts that the options ask for are copied.
		 *
		 * @param int     $new_post_id The ID of the new post.
		 * @param WP_Post $post        The original post object.
		 * @param string  $status      The status of the new post.
		 * @param string  $post_type   The post type of the duplicated post.
		 */
		\do_action( 'duplicate_post_after_duplicated', $new_post_id, $post, $status, $post->post_type );

		// Deprecated hooks for backward compatibility.
		if ( $post->post_type === 'page' || \is_post_type_hierarchical( $post->post_type ) ) {
			\do_action_deprecated( 'dp_duplicate_page', [ $new_post_id, $post, $status ], 'Yoast Duplicate Post 4.6', 'duplicate_post_after_duplicated' );
		}
		else {
			\do_action_deprecated( 'dp_duplicate_post', [ $new_post_id, $post, $status ], 'Yoast Duplicate Post 4.6', 'duplicate_post_after_duplicated' );
		}

		\delete_post_meta( $new_post_id, '_dp_original' );
		\add_post_meta( $new_post_id, '_dp_original', $post->ID );
	}

	/**
	 * Tells whether a result of create_copy(), create_rewrite_copy() or create_duplicate_from_settings() says that the copy was refused.
	 *
	 * @param int|WP_Error $result The result to check.
	 *
	 * @return bool Whether the copy was refused.
	 */
	public function is_refusal( $result ) {
		return $result instanceof WP_Error
			&& \in_array( $result->get_error_code(), \array_merge( [ self::REFUSED_ERROR_CODE ], Copy_Permissions::ERROR_CODES ), true );
	}

	/**
	 * Returns the options of a copy that follows the settings of the plugin.
	 *
	 * @param WP_Post    $post      The original post object.
	 * @param string     $status    Optional. The intended destination status.
	 * @param int|string $parent_id Optional. The parent post ID if the copy is the child of another copy.
	 *
	 * @return array<string, bool|int|string|array<int, string>> The options.
	 */
	public function get_copy_options( $post, $status = '', $parent_id = '' ) {
		return $this->merge_copy_options( $post, $status, $parent_id, [] );
	}

	/**
	 * Returns the options of a copy: the settings of the plugin, then the options of the caller, then the answer of the filter.
	 *
	 * @param WP_Post                                           $post           The original post object.
	 * @param string                                            $status         The intended destination status.
	 * @param int|string                                        $parent_id      The parent post ID if the copy is the child of another copy.
	 * @param array<string, bool|int|string|array<int, string>> $caller_options The options that the caller gives for this copy.
	 *
	 * @return array<string, bool|int|string|array<int, string>> The options.
	 */
	private function merge_copy_options( $post, $status, $parent_id, array $caller_options ) {
		$options = \array_merge( $this->get_options_from_settings(), $caller_options );

		/**
		 * Filters the options of a copy that follows the settings of the plugin.
		 *
		 * The entries copy_meta, copy_children, copy_attachments, copy_comments, copy_notes and copy_taxonomies
		 * tell whether that part of the post is copied. A child post is a copy of its own, with its own options.
		 *
		 * @since 4.8
		 *
		 * @param array<string, bool|int|string|array<int, string>> $options   The options, as the settings of the plugin and the caller give them.
		 * @param WP_Post                                           $post      The original post object.
		 * @param string                                            $status    The intended destination status.
		 * @param int|string                                        $parent_id The parent post ID if the copy is the child of another copy.
		 *
		 * @return array<string, bool|int|string|array<int, string>>
		 */
		$filtered_options = \apply_filters( 'duplicate_post_copy_options', $options, $post, $status, $parent_id );
		if ( ! \is_array( $filtered_options ) ) {
			return $options;
		}

		return \array_merge( $options, $filtered_options );
	}

	/**
	 * Copies the parts of a post that the options ask for to its copy.
	 *
	 * @param int                                               $new_id         The new post ID.
	 * @param WP_Post                                           $post           The original post object.
	 * @param string                                            $status         The intended destination status.
	 * @param array<string, bool|int|string|array<int, string>> $options        The options of the copy.
	 * @param array<string, bool|int|string|array<int, string>> $caller_options The options that the caller gives for this copy.
	 *
	 * @return void
	 */
	private function copy_parts( $new_id, $post, $status, $options, array $caller_options ) {
		$this->copy_custom_fields( $new_id, $post, $options );

		if ( $options['copy_children'] ) {
			$this->copy_children( $new_id, $post, $status, $caller_options );
		}

		$this->copy_attachments_comments_and_taxonomies( $new_id, $post, $options );
	}

	/**
	 * Copies the custom fields that the options ask for to the copy of a post.
	 *
	 * @param int                                               $new_id  The new post ID.
	 * @param WP_Post                                           $post    The original post object.
	 * @param array<string, bool|int|string|array<int, string>> $options The options of the copy.
	 *
	 * @return void
	 */
	private function copy_custom_fields( $new_id, $post, $options ) {
		if ( $options['copy_meta'] ) {
			$this->copy_post_meta_info_from_settings( $new_id, $post, $options );
		}
		elseif ( $options['copy_thumbnail'] || $options['copy_template'] ) {
			$this->copy_meta_from_settings( $new_id, $post, $options, [ '_thumbnail_id', '_wp_page_template' ] );
		}
	}

	/**
	 * Copies the attachments, the comments and the taxonomies that the options ask for to the copy of a post.
	 *
	 * @param int                                               $new_id  The new post ID.
	 * @param WP_Post                                           $post    The original post object.
	 * @param array<string, bool|int|string|array<int, string>> $options The options of the copy.
	 *
	 * @return void
	 */
	private function copy_attachments_comments_and_taxonomies( $new_id, $post, $options ) {
		if ( $options['copy_attachments'] ) {
			$this->copy_post_attachments( $new_id, $post, $options );
		}

		if ( $options['copy_comments'] ) {
			$this->copy_post_comments( $new_id, $post, $options );
		}

		if ( $options['copy_notes'] ) {
			$this->notes_copier->copy( $new_id, $post, $options['copy_date'] );
		}

		if ( $options['copy_taxonomies'] ) {
			$this->copy_taxonomies_from_settings( $new_id, $post, $options );
		}
		elseif ( $options['copy_format'] ) {
			$this->copy_terms(
				$new_id,
				$post,
				\array_intersect( $this->get_taxonomies_of_post_type( $post ), [ 'post_format' ] ),
				$this->get_taxonomies_excludelist( $post, $options ),
			);
		}
	}

	/**
	 * Copies the taxonomies of a post to another post.
	 *
	 * @param int     $new_id  New post ID.
	 * @param WP_Post $post    The original post object.
	 * @param array   $options The options array.
	 *
	 * @return void
	 */
	public function copy_post_taxonomies( $new_id, $post, $options ) {
		$this->copy_taxonomies_from_settings( $new_id, $post, $options, (bool) ( $options['use_filters'] ?? true ) );
	}

	/**
	 * Replaces the terms of a copy with those of its original, for the taxonomies that the options and the filter of a copy do not leave out.
	 *
	 * @param int                               $new_id     The new post ID.
	 * @param WP_Post                           $post       The original post object.
	 * @param array<string, bool|array<string>> $options    The options array.
	 * @param bool                              $run_filter Optional. Whether the filter of a copy runs. Default true.
	 *
	 * @return void
	 */
	private function copy_taxonomies_from_settings( $new_id, $post, $options, $run_filter = true ) {
		$this->clear_default_category( $new_id );

		$this->copy_terms(
			$new_id,
			$post,
			$this->get_taxonomies_of_post_type( $post ),
			$this->get_taxonomies_excludelist( $post, $options, $run_filter ),
		);
	}

	/**
	 * Replaces the terms of a post with those of another post, for the taxonomies that are not in the excludelist.
	 *
	 * @param int           $new_id                 The ID of the post that gets the terms.
	 * @param WP_Post       $post                   The post that is read.
	 * @param array<string> $taxonomies_excludelist The taxonomies excludelist.
	 *
	 * @return void
	 */
	private function replace_taxonomies( $new_id, $post, array $taxonomies_excludelist ) {
		$this->clear_default_category( $new_id );

		$this->copy_terms( $new_id, $post, $this->get_taxonomies_of_post_type( $post ), $taxonomies_excludelist );
	}

	/**
	 * Removes the categories of a post: wp_insert_post() gives a new post the default category.
	 *
	 * @param int $post_id The ID of the post.
	 *
	 * @return void
	 */
	private function clear_default_category( $post_id ) {
		\wp_set_object_terms( $post_id, [], 'category' );
	}

	/**
	 * Returns the taxonomies of the post type of a post.
	 *
	 * @param WP_Post $post The original post object.
	 *
	 * @return array<string> The names of the taxonomies.
	 */
	private function get_taxonomies_of_post_type( $post ) {
		$post_taxonomies = \get_object_taxonomies( $post->post_type );
		// Several plugins just add support to post-formats but don't register post_format taxonomy.
		if ( \post_type_supports( $post->post_type, 'post-formats' ) && ! \in_array( 'post_format', $post_taxonomies, true ) ) {
			$post_taxonomies[] = 'post_format';
		}

		return $post_taxonomies;
	}

	/**
	 * Returns the taxonomies to leave out of a copy, from the options and the filter of a copy.
	 *
	 * @param WP_Post                           $post       The original post object.
	 * @param array<string, bool|array<string>> $options    The options array.
	 * @param bool                              $run_filter Optional. Whether the filter of a copy runs. Default true.
	 *
	 * @return array<string> The names of the taxonomies.
	 */
	private function get_taxonomies_excludelist( $post, $options, $run_filter = true ) {
		$taxonomies_excludelist = $this->get_list( $options['taxonomies_excludelist'] );

		if ( ! $options['copy_format'] ) {
			$taxonomies_excludelist[] = 'post_format';
		}

		if ( ! $run_filter ) {
			return $taxonomies_excludelist;
		}

		/**
		 * Filters the taxonomy excludelist when copying a post.
		 *
		 * @param array   $taxonomies_excludelist The taxonomy excludelist from the options.
		 * @param WP_Post $post                   The original post object. Since 4.8.
		 *
		 * @return array
		 */
		return \apply_filters( 'duplicate_post_taxonomies_excludelist_filter', $taxonomies_excludelist, $post );
	}

	/**
	 * Copies the terms of a post to another post, for the taxonomies that are not in the excludelist.
	 *
	 * @param int           $new_id                 New post ID.
	 * @param WP_Post       $post                   The original post object.
	 * @param array<string> $post_taxonomies        The names of the taxonomies of the post type.
	 * @param array<string> $taxonomies_excludelist The taxonomies excludelist.
	 *
	 * @return void
	 */
	private function copy_terms( $new_id, $post, $post_taxonomies, $taxonomies_excludelist ) {
		$post_taxonomies = \array_diff( $post_taxonomies, $taxonomies_excludelist );

		foreach ( $post_taxonomies as $taxonomy ) {
			$post_terms = \wp_get_object_terms( $post->ID, $taxonomy, [ 'orderby' => 'term_order' ] );
			$terms      = [];
			$num_terms  = \count( $post_terms );
			for ( $i = 0; $i < $num_terms; $i++ ) {
				$terms[] = $post_terms[ $i ]->slug;
			}
			\wp_set_object_terms( $new_id, $terms, $taxonomy );
		}
	}

	/**
	 * Copies the meta information of a post to another post, for a copy that follows the settings of the plugin.
	 *
	 * @param int                                               $new_id  The new post ID.
	 * @param WP_Post                                           $post    The original post object.
	 * @param array<string, bool|int|string|array<int, string>> $options The options of the copy.
	 *
	 * @return void
	 */
	public function copy_post_meta_info_from_settings( $new_id, $post, $options ) {
		$this->copy_meta_from_settings( $new_id, $post, $options, null );
	}

	/**
	 * Copies the meta information of a post to another post, for a copy that follows the settings of the plugin.
	 *
	 * @param int                                               $new_id     The new post ID.
	 * @param WP_Post                                           $post       The original post object.
	 * @param array<string, bool|int|string|array<int, string>> $options    The options of the copy.
	 * @param array<int, string>|null                           $only_names The only names that are copied, out of the names
	 *                                                                      that the excludelist and the filters leave. Null for all of them.
	 *
	 * @return void
	 */
	private function copy_meta_from_settings( $new_id, $post, $options, $only_names ) {
		$post_meta_keys = \get_post_custom_keys( $post->ID );
		if ( empty( $post_meta_keys ) ) {
			return;
		}
		$meta_excludelist   = $this->get_list( $options['meta_excludelist'] );
		$meta_excludelist[] = '_edit_lock'; // Edit lock.
		$meta_excludelist[] = '_edit_last'; // Edit lock.
		$meta_excludelist[] = '_wp_desired_post_slug';
		$meta_excludelist[] = '_dp_is_rewrite_republish_copy';
		$meta_excludelist[] = '_dp_has_rewrite_republish_copy';
		if ( ! $options['copy_template'] ) {
			$meta_excludelist[] = '_wp_page_template';
		}
		if ( ! $options['copy_thumbnail'] ) {
			$meta_excludelist[] = '_thumbnail_id';
		}

		$meta_keys = $this->get_meta_keys_to_copy( $post, $post_meta_keys, $meta_excludelist );
		if ( $only_names !== null ) {
			$meta_keys = \array_intersect( $meta_keys, $only_names );
		}

		$this->copy_meta_values( $new_id, $post, $meta_keys, false );
	}

	/**
	 * Copies attachments, including physical files.
	 *
	 * @param int                                               $new_id  The new post ID.
	 * @param WP_Post                                           $post    The original post object.
	 * @param array<string, bool|int|string|array<int, string>> $options The options of the copy.
	 *
	 * @return void
	 */
	public function copy_post_attachments( $new_id, $post, $options ) {
		// WordPress loads these files by itself only in wp-admin.
		require_once \ABSPATH . 'wp-admin/includes/file.php';
		require_once \ABSPATH . 'wp-admin/includes/media.php';
		require_once \ABSPATH . 'wp-admin/includes/image.php';

		// Get thumbnail ID.
		$old_thumbnail_id = \get_post_thumbnail_id( $post->ID );
		// Get children.
		$children = \get_posts(
			[
				'post_type'   => 'any',
				'numberposts' => -1,
				'post_status' => 'any',
				'post_parent' => $post->ID,
			],
		);
		// Clone old attachments.
		foreach ( $children as $child ) {
			if ( $child->post_type !== 'attachment' ) {
				continue;
			}
			$url = \wp_get_attachment_url( $child->ID );
			// Let's copy the actual file.
			$tmp = \download_url( $url );
			if ( \is_wp_error( $tmp ) ) {
				continue;
			}

			$desc = \wp_slash( $child->post_content );

			$file_array             = [];
			$file_array['name']     = \basename( $url );
			$file_array['tmp_name'] = $tmp;
			// "Upload" to the media collection.
			$new_attachment_id = \media_handle_sideload( $file_array, $new_id, $desc );

			if ( \is_wp_error( $new_attachment_id ) ) {
				\wp_delete_file( $file_array['tmp_name'] );
				continue;
			}
			$new_post_author = \wp_get_current_user();
			$cloned_child    = [
				'ID'           => $new_attachment_id,
				'post_title'   => $child->post_title,
				'post_excerpt' => $child->post_excerpt, // Caption.
				'post_content' => $child->post_content, // Description.
				'post_author'  => $new_post_author->ID,
			];
			\wp_update_post( \wp_slash( $cloned_child ) );

			$alt_title = \get_post_meta( $child->ID, '_wp_attachment_image_alt', true );
			if ( $alt_title ) {
				\update_post_meta( $new_attachment_id, '_wp_attachment_image_alt', \wp_slash( $alt_title ) );
			}

			// If we have cloned the post thumbnail, set the copy as the thumbnail for the new post.
			if ( $options['copy_thumbnail'] && $old_thumbnail_id === $child->ID ) {
				\set_post_thumbnail( $new_id, $new_attachment_id );
			}
		}
	}

	/**
	 * Copies child posts. A child whose copy is refused is left out.
	 *
	 * @param int     $new_id The new post ID.
	 * @param WP_Post $post   The original post object.
	 * @param string  $status Optional. The destination status.
	 *
	 * @return void
	 */
	public function copy_post_children( $new_id, $post, $status = '' ) {
		$this->copy_children( $new_id, $post, $status, [] );
	}

	/**
	 * Copies child posts with the options of the caller. A child whose copy is refused is left out.
	 *
	 * @param int                                               $new_id         The new post ID.
	 * @param WP_Post                                           $post           The original post object.
	 * @param string                                            $status         The destination status.
	 * @param array<string, bool|int|string|array<int, string>> $caller_options The options that the caller gives for the copy.
	 *
	 * @return void
	 */
	private function copy_children( $new_id, $post, $status, array $caller_options ) {
		foreach ( $this->get_child_posts( $post ) as $child ) {
			$this->copy_from_settings( $child, $status, $new_id, $caller_options );
		}
	}

	/**
	 * Returns the child posts of a post, without its attachments.
	 *
	 * @param WP_Post $post The post.
	 *
	 * @return array<int, WP_Post> The child posts.
	 */
	private function get_child_posts( $post ) {
		$children = \get_posts(
			[
				'post_type'   => 'any',
				'numberposts' => -1,
				'post_status' => 'any',
				'post_parent' => $post->ID,
			],
		);

		return \array_filter(
			$children,
			static function ( $child ) {
				return $child->post_type !== 'attachment';
			},
		);
	}

	/**
	 * Copies comments.
	 *
	 * @param int                                               $new_id  The new post ID.
	 * @param WP_Post                                           $post    The original post object.
	 * @param array<string, bool|int|string|array<int, string>> $options The options of the copy.
	 *
	 * @return void
	 */
	public function copy_post_comments( $new_id, $post, $options ) {
		$comments = \get_comments(
			[
				'post_id' => $post->ID,
				'order'   => 'ASC',
				'orderby' => 'comment_date_gmt',
			],
		);

		$old_id_to_new = [];
		foreach ( $comments as $comment ) {
			// Do not copy pingbacks or trackbacks.
			if ( $comment->comment_type === 'pingback' || $comment->comment_type === 'trackback' ) {
				continue;
			}
			$parent      = ( $comment->comment_parent && $old_id_to_new[ $comment->comment_parent ] ) ? $old_id_to_new[ $comment->comment_parent ] : 0;
			$commentdata = [
				'comment_post_ID'      => $new_id,
				'comment_author'       => $comment->comment_author,
				'comment_author_email' => $comment->comment_author_email,
				'comment_author_url'   => $comment->comment_author_url,
				'comment_content'      => $comment->comment_content,
				'comment_type'         => $comment->comment_type,
				'comment_parent'       => $parent,
				'user_id'              => $comment->user_id,
				'comment_author_IP'    => $comment->comment_author_IP,
				'comment_agent'        => $comment->comment_agent,
				'comment_karma'        => $comment->comment_karma,
				'comment_approved'     => $comment->comment_approved,
			];
			if ( $options['copy_date'] ) {
				$commentdata['comment_date']     = $comment->comment_date;
				$commentdata['comment_date_gmt'] = \get_gmt_from_date( $comment->comment_date );
			}
			$new_comment_id = \wp_insert_comment( $commentdata );
			$commentmeta    = \get_comment_meta( $new_comment_id );
			foreach ( $commentmeta as $meta_key => $meta_value ) {
				\add_comment_meta( $new_comment_id, $meta_key, $this->slash_strings( $meta_value ) );
			}
			$old_id_to_new[ $comment->comment_ID ] = $new_comment_id;
		}
	}

	/**
	 * Generates and returns the title for the copy.
	 *
	 * @param WP_Post                                   $post    The original post object.
	 * @param array<string, bool|int|string|array|null> $options The options array.
	 *
	 * @return string The calculated title for the copy.
	 */
	private function get_copy_title( WP_Post $post, array $options ) {
		$prefix = \sanitize_text_field( $options['title_prefix'] );
		$suffix = \sanitize_text_field( $options['title_suffix'] );

		return $this->build_copy_title( $post, $prefix, $suffix, $options['copy_title'], '' );
	}

	/**
	 * Generates and returns the status for the copy.
	 *
	 * @param WP_Post                                   $post    The original post object.
	 * @param array<string, bool|int|string|array|null> $options The options array.
	 *
	 * @return string The calculated status for the copy.
	 */
	private function get_copy_status( WP_Post $post, array $options ) {
		$new_post_status = 'draft';

		if ( $options['copy_status'] ) {
			$new_post_status = $this->limit_status_to_capabilities( $post, $post->post_status );
		}

		return $new_post_status;
	}

	/**
	 * Generates and returns the author ID for the copy.
	 *
	 * @param WP_Post                                   $post    The original post object.
	 * @param array<string, bool|int|string|array|null> $options The options array.
	 *
	 * @return int|string The calculated author ID for the copy.
	 */
	private function get_copy_author( WP_Post $post, array $options ) {
		$new_post_author = \wp_get_current_user();

		return $this->get_copy_author_id( $post, $new_post_author->ID, $options['copy_author'] );
	}

	/**
	 * Tells whether a post type is enabled to be copied in the settings of the plugin.
	 *
	 * @param string $post_type The post type to check.
	 *
	 * @return bool Whether the post type is enabled.
	 */
	public function is_post_type_enabled( $post_type ) {
		$enabled_post_types = $this->plugin_options->get( 'duplicate_post_types_enabled' );
		if ( ! \is_array( $enabled_post_types ) ) {
			$enabled_post_types = [ $enabled_post_types ];
		}

		/** This filter is documented in src/post-types.php */
		$enabled_post_types = \apply_filters( 'duplicate_post_enabled_post_types', $enabled_post_types );

		return \in_array( $post_type, $enabled_post_types, true );
	}

	/**
	 * Returns the options for a copy that follows the settings of the plugin.
	 *
	 * @return array<string, bool|int|string|array<int, string>> The options.
	 */
	private function get_options_from_settings() {
		$taxonomies_excludelist = $this->plugin_options->get( 'duplicate_post_taxonomies_blacklist' );
		if ( empty( $taxonomies_excludelist ) ) {
			$taxonomies_excludelist = [];
		}
		elseif ( ! \is_array( $taxonomies_excludelist ) ) {
			$taxonomies_excludelist = [ $taxonomies_excludelist ];
		}

		$meta_excludelist = $this->plugin_options->get( 'duplicate_post_blacklist' );
		if ( $meta_excludelist === '' ) {
			$meta_excludelist = [];
		}
		else {
			$meta_excludelist = \explode( ',', $meta_excludelist );
			$meta_excludelist = \array_filter( $meta_excludelist );
			$meta_excludelist = \array_map( 'trim', $meta_excludelist );
		}

		return [
			'copy_title'             => ( (int) $this->plugin_options->get( 'duplicate_post_copytitle' ) === 1 ),
			'copy_date'              => ( (int) $this->plugin_options->get( 'duplicate_post_copydate' ) === 1 ),
			'copy_status'            => ( (int) $this->plugin_options->get( 'duplicate_post_copystatus' ) !== 0 ),
			'copy_name'              => ( (int) $this->plugin_options->get( 'duplicate_post_copyslug' ) === 1 ),
			'copy_excerpt'           => ( (int) $this->plugin_options->get( 'duplicate_post_copyexcerpt' ) === 1 ),
			'copy_content'           => ( (int) $this->plugin_options->get( 'duplicate_post_copycontent' ) === 1 ),
			'copy_thumbnail'         => ( (int) $this->plugin_options->get( 'duplicate_post_copythumbnail' ) === 1 ),
			'copy_template'          => ( (int) $this->plugin_options->get( 'duplicate_post_copytemplate' ) !== 0 ),
			'copy_format'            => ( (int) $this->plugin_options->get( 'duplicate_post_copyformat' ) !== 0 ),
			'copy_author'            => ( (int) $this->plugin_options->get( 'duplicate_post_copyauthor' ) === 1 ),
			'copy_password'          => ( (int) $this->plugin_options->get( 'duplicate_post_copypassword' ) === 1 ),
			'copy_menu_order'        => ( (int) $this->plugin_options->get( 'duplicate_post_copymenuorder' ) === 1 ),
			'copy_meta'              => true,
			'copy_taxonomies'        => true,
			'copy_children'          => ( (int) $this->plugin_options->get( 'duplicate_post_copychildren' ) === 1 ),
			'copy_attachments'       => ( (int) $this->plugin_options->get( 'duplicate_post_copyattachments' ) === 1 ),
			'copy_comments'          => ( (int) $this->plugin_options->get( 'duplicate_post_copycomments' ) === 1 ),
			'copy_notes'             => ( (int) $this->plugin_options->get( 'duplicate_post_copynotes' ) === 1 ),
			'title_prefix'           => $this->plugin_options->get( 'duplicate_post_title_prefix' ),
			'title_suffix'           => $this->plugin_options->get( 'duplicate_post_title_suffix' ),
			'increase_menu_order_by' => $this->plugin_options->get( 'duplicate_post_increase_menu_order_by' ),
			'meta_excludelist'       => $meta_excludelist,
			'taxonomies_excludelist' => $taxonomies_excludelist,
		];
	}

	/**
	 * Returns the values for the new post, accordingly to the settings of the plugin.
	 *
	 * @param WP_Post                                           $post      The original post object.
	 * @param string                                            $status    The intended destination status.
	 * @param int|string                                        $parent_id The parent post ID if this is called recursively.
	 * @param array<string, bool|int|string|array<int, string>> $options   The options of the copy.
	 *
	 * @return array<string, int|string> The values for the new post.
	 */
	private function get_new_post_from_settings( $post, $status, $parent_id, $options ) {
		$new_post_status = ( empty( $status ) ) ? $post->post_status : $status;
		$title           = ' ';

		if ( $post->post_type !== 'attachment' ) {
			$prefix = \sanitize_text_field( $options['title_prefix'] );
			$suffix = \sanitize_text_field( $options['title_suffix'] );
			$title  = $this->build_copy_title( $post, $prefix, $suffix, $options['copy_title'], ' ' );

			if ( ! $options['copy_status'] ) {
				$new_post_status = 'draft';
			}
			else {
				$new_post_status = $this->limit_status_to_capabilities( $post, $new_post_status );
			}
		}

		$new_post_author    = \wp_get_current_user();
		$new_post_author_id = $this->get_copy_author_id( $post, $new_post_author->ID, $options['copy_author'] );

		$menu_order             = ( $options['copy_menu_order'] ) ? $post->menu_order : 0;
		$increase_menu_order_by = $options['increase_menu_order_by'];
		if ( ! empty( $increase_menu_order_by ) && \is_numeric( $increase_menu_order_by ) ) {
			$menu_order += (int) $increase_menu_order_by;
		}

		$post_name = $post->post_name;
		if ( ! $options['copy_name'] ) {
			$post_name = '';
		}
		$new_post_parent = empty( $parent_id ) ? $post->post_parent : $parent_id;

		$new_post = [
			'menu_order'            => $menu_order,
			'comment_status'        => $post->comment_status,
			'ping_status'           => $post->ping_status,
			'post_author'           => $new_post_author_id,
			'post_content'          => ( $options['copy_content'] ) ? $post->post_content : '',
			'post_content_filtered' => ( $options['copy_content'] ) ? $post->post_content_filtered : '',
			'post_excerpt'          => ( $options['copy_excerpt'] ) ? $post->post_excerpt : '',
			'post_mime_type'        => $post->post_mime_type,
			'post_parent'           => $new_post_parent,
			'post_password'         => ( $options['copy_password'] ) ? $post->post_password : '',
			'post_status'           => $new_post_status,
			'post_title'            => $title,
			'post_type'             => $post->post_type,
			'post_name'             => $post_name,
		];

		if ( $options['copy_date'] ) {
			$new_post_date             = $post->post_date;
			$new_post['post_date']     = $new_post_date;
			$new_post['post_date_gmt'] = \get_gmt_from_date( $new_post_date );
		}

		return $new_post;
	}

	/**
	 * Builds the title for the copy.
	 *
	 * @param WP_Post $post        The original post object.
	 * @param string  $prefix      The sanitized prefix for the title.
	 * @param string  $suffix      The sanitized suffix for the title.
	 * @param bool    $copy_title  Whether the title of the original is copied.
	 * @param string  $blank_title The title to use when the title of the original is not copied.
	 *
	 * @return string The title for the copy.
	 */
	private function build_copy_title( $post, $prefix, $suffix, $copy_title, $blank_title ) {
		if ( $copy_title ) {
			$title = $post->post_title;
			if ( ! empty( $prefix ) ) {
				$prefix .= ' ';
			}
			if ( ! empty( $suffix ) ) {
				$suffix = ' ' . $suffix;
			}
		}
		else {
			$title = $blank_title;
		}
		return \trim( $prefix . $title . $suffix );
	}

	/**
	 * Changes a status that publishes the copy to 'pending' when the current user cannot publish.
	 *
	 * @param WP_Post $post            The original post object.
	 * @param string  $new_post_status The status meant for the copy.
	 *
	 * @return string The status for the copy.
	 */
	private function limit_status_to_capabilities( $post, $new_post_status ) {
		if ( $new_post_status === 'publish' || $new_post_status === 'future' ) {
			// Check if the user has the right capability.
			if ( \is_post_type_hierarchical( $post->post_type ) ) {
				if ( ! \current_user_can( 'publish_pages' ) ) {
					$new_post_status = 'pending';
				}
			}
			elseif ( ! \current_user_can( 'publish_posts' ) ) {
				$new_post_status = 'pending';
			}
		}

		return $new_post_status;
	}

	/**
	 * Returns the author ID for the copy.
	 *
	 * @param WP_Post $post            The original post object.
	 * @param int     $current_user_id The ID of the current user.
	 * @param bool    $copy_author     Whether the author of the original is copied.
	 *
	 * @return int|string The author ID for the copy.
	 */
	private function get_copy_author_id( $post, $current_user_id, $copy_author ) {
		$new_post_author_id = $current_user_id;
		if ( $copy_author ) {
			// Check if the user has the right capability.
			if ( \is_post_type_hierarchical( $post->post_type ) ) {
				if ( \current_user_can( 'edit_others_pages' ) ) {
					$new_post_author_id = $post->post_author;
				}
			}
			elseif ( \current_user_can( 'edit_others_posts' ) ) {
				$new_post_author_id = $post->post_author;
			}
		}

		return $new_post_author_id;
	}

	/**
	 * Replaces the custom fields of a post with those of another post, without the ones in the excludelist and the ones that
	 * belong to one post alone.
	 *
	 * @param int           $new_id           The ID of the post that gets the custom fields.
	 * @param WP_Post       $post             The post that is read.
	 * @param array<string> $meta_excludelist The meta fields excludelist.
	 *
	 * @return void
	 */
	private function replace_custom_fields( $new_id, $post, array $meta_excludelist ) {
		$post_meta_keys = \get_post_custom_keys( $post->ID );
		if ( empty( $post_meta_keys ) ) {
			return;
		}

		$meta_keys = \array_diff( $this->remove_excluded_meta_keys( $post_meta_keys, $meta_excludelist ), self::INTERNAL_META_NAMES );

		$this->copy_meta_values( $new_id, $post, $meta_keys, true );
	}

	/**
	 * Returns the names of the meta fields to copy, after the two filters of a copy, with the ones in the excludelist removed.
	 *
	 * @param WP_Post       $post             The original post object.
	 * @param array<string> $post_meta_keys   The names of the meta fields of the original post.
	 * @param array<string> $meta_excludelist The meta fields excludelist.
	 * @param string        $wildcard_pattern Optional. The regular expression for an excludelist with a wildcard,
	 *                                        with %s in the place of the names.
	 *
	 * @return array<string> The names of the meta fields to copy.
	 */
	private function get_meta_keys_to_copy( $post, $post_meta_keys, $meta_excludelist, $wildcard_pattern = '#^(%s)$#' ) {
		/**
		 * Filters the meta fields excludelist when copying a post.
		 *
		 * @param array   $meta_excludelist The meta fields excludelist from the options.
		 * @param WP_Post $post             The original post object. Since 4.8.
		 *
		 * @return array
		 */
		$meta_excludelist = \apply_filters( 'duplicate_post_excludelist_filter', $meta_excludelist, $post );

		$meta_keys = $this->remove_excluded_meta_keys( $post_meta_keys, $meta_excludelist, $wildcard_pattern );

		/**
		 * Filters the list of meta fields names when copying a post.
		 *
		 * @param array   $meta_keys The list of meta fields name, with the ones in the excludelist already removed.
		 * @param WP_Post $post      The original post object. Since 4.8.
		 *
		 * @return array
		 */
		return \apply_filters( 'duplicate_post_meta_keys_filter', $meta_keys, $post );
	}

	/**
	 * Removes the names in an excludelist from the names of meta fields.
	 *
	 * @param array<string> $post_meta_keys   The names of the meta fields.
	 * @param array<string> $meta_excludelist The meta fields excludelist. A name can contain the wildcard *.
	 * @param string        $wildcard_pattern Optional. The regular expression for an excludelist with a wildcard,
	 *                                        with %s in the place of the names.
	 *
	 * @return array<string> The names that are left.
	 */
	private function remove_excluded_meta_keys( $post_meta_keys, $meta_excludelist, $wildcard_pattern = '#^(%s)$#' ) {
		$meta_excludelist_string = '(' . \implode( ')|(', $meta_excludelist ) . ')';
		if ( \strpos( $meta_excludelist_string, '*' ) === false ) {
			return \array_diff( $post_meta_keys, $meta_excludelist );
		}

		$meta_excludelist_string = \str_replace( [ '*' ], [ '[a-zA-Z0-9_]*' ], $meta_excludelist_string );

		$meta_keys = [];
		foreach ( $post_meta_keys as $meta_key ) {
			if ( ! \preg_match( \sprintf( $wildcard_pattern, $meta_excludelist_string ), $meta_key ) ) {
				$meta_keys[] = $meta_key;
			}
		}

		return $meta_keys;
	}

	/**
	 * Returns a list as it is, and an empty list for a value that is not a list.
	 *
	 * @param array<string>|string|bool|null $value The value.
	 *
	 * @return array<string> The list.
	 */
	private function get_list( $value ) {
		return \is_array( $value ) ? $value : [];
	}

	/**
	 * Copies the values of meta fields of a post to another post.
	 *
	 * @param int           $new_id    The new post ID.
	 * @param WP_Post       $post      The original post object.
	 * @param array<string> $meta_keys The names of the meta fields to copy.
	 * @param bool          $replace   Whether the values that the new post already has for a field are removed first.
	 *
	 * @return void
	 */
	private function copy_meta_values( $new_id, $post, $meta_keys, $replace ) {
		foreach ( $meta_keys as $meta_key ) {
			$meta_values = \get_post_custom_values( $meta_key, $post->ID );

			if ( $replace ) {
				// Clear existing meta data so that add_post_meta() works properly with non-unique keys.
				\delete_post_meta( $new_id, $meta_key );
			}

			foreach ( $meta_values as $meta_value ) {
				$meta_value = \maybe_unserialize( $meta_value );
				\add_post_meta( $new_id, $meta_key, $this->slash_strings( $meta_value ) );
			}
		}
	}

	/**
	 * Adds slashes to the strings in a value, also to the strings in a nested array or object.
	 *
	 * WordPress removes slashes from a meta value before it stores the value.
	 *
	 * @param array<string|int, string|int|float|bool|object|array<string|int>|null>|object|string|int|float|bool|null $value The value.
	 *
	 * @return array<string|int, string|int|float|bool|object|array<string|int>|null>|object|string|int|float|bool|null The value with slashes in its strings.
	 */
	private function slash_strings( $value ) {
		return \map_deep(
			$value,
			static function ( $item ) {
				return \is_string( $item ) ? \addslashes( $item ) : $item;
			},
		);
	}

	/* ********************* DEPRECATED METHODS ********************* */

	/**
	 * Creates a copy of a post object, accordingly to an options array.
	 *
	 * @deprecated 4.8
	 * @codeCoverageIgnore
	 *
	 * @param WP_Post $post    The original post object.
	 * @param array   $options The options overriding the default ones.
	 *
	 * @return int|WP_Error The copy ID, or a WP_Error object on failure.
	 */
	public function create_duplicate( WP_Post $post, array $options = [] ) {
		\_deprecated_function( __METHOD__, 'Yoast Duplicate Post 4.8' );

		$options = \wp_parse_args( $options, $this->get_default_copy_options() );

		$new_post               = $this->get_new_post_from_settings( $post, '', $options['parent_id'], $options );
		$new_post['post_title'] = ( $post->post_type !== 'attachment' ) ? $this->get_copy_title( $post, $options ) : '';

		if ( $options['use_filters'] ) {
			/** This filter is documented in src/post-duplicator.php */
			$new_post = \apply_filters( 'duplicate_post_new_post', $new_post, $post );
		}

		return $this->insert_copy( $new_post, $post, $options['copy_date'] );
	}

	/**
	 * Copies the meta information of a post to another post.
	 *
	 * @deprecated 4.8
	 * @codeCoverageIgnore
	 *
	 * @param int     $new_id  The new post ID.
	 * @param WP_Post $post    The original post object.
	 * @param array   $options The options array.
	 *
	 * @return void
	 */
	public function copy_post_meta_info( $new_id, $post, $options ) {
		\_deprecated_function( __METHOD__, 'Yoast Duplicate Post 4.8' );

		$post_meta_keys = \get_post_custom_keys( $post->ID );
		if ( empty( $post_meta_keys ) ) {
			return;
		}

		$meta_excludelist = \array_merge( $this->get_list( $options['meta_excludelist'] ), self::INTERNAL_META_NAMES );
		if ( ! $options['copy_template'] ) {
			$meta_excludelist[] = '_wp_page_template';
		}
		if ( ! $options['copy_thumbnail'] ) {
			$meta_excludelist[] = '_thumbnail_id';
		}

		if ( ( $options['use_filters'] ?? true ) ) {
			$meta_keys = $this->get_meta_keys_to_copy( $post, $post_meta_keys, $meta_excludelist, '#^%s$#' );
		}
		else {
			$meta_keys = $this->remove_excluded_meta_keys( $post_meta_keys, $meta_excludelist, '#^%s$#' );
		}

		$this->copy_meta_values( $new_id, $post, $meta_keys, true );
	}

	/**
	 * Returns an array with the default option values.
	 *
	 * @deprecated 4.8
	 * @codeCoverageIgnore
	 *
	 * @return array<string, bool|int|string|array|null> The default options values.
	 */
	public function get_default_options() {
		\_deprecated_function( __METHOD__, 'Yoast Duplicate Post 4.8' );

		return $this->get_default_copy_options();
	}

	/**
	 * Generates and returns the title for the copy.
	 *
	 * @deprecated 4.8
	 * @codeCoverageIgnore
	 *
	 * @param WP_Post                                   $post    The original post object.
	 * @param array<string, bool|int|string|array|null> $options The options array.
	 *
	 * @return string The calculated title for the copy.
	 */
	public function generate_copy_title( WP_Post $post, array $options ) {
		\_deprecated_function( __METHOD__, 'Yoast Duplicate Post 4.8' );

		return $this->get_copy_title( $post, $options );
	}

	/**
	 * Generates and returns the status for the copy.
	 *
	 * @deprecated 4.8
	 * @codeCoverageIgnore
	 *
	 * @param WP_Post                                   $post    The original post object.
	 * @param array<string, bool|int|string|array|null> $options The options array.
	 *
	 * @return string The calculated status for the copy.
	 */
	public function generate_copy_status( WP_Post $post, array $options ) {
		\_deprecated_function( __METHOD__, 'Yoast Duplicate Post 4.8' );

		return $this->get_copy_status( $post, $options );
	}

	/**
	 * Generates and returns the author ID for the copy.
	 *
	 * @deprecated 4.8
	 * @codeCoverageIgnore
	 *
	 * @param WP_Post                                   $post    The original post object.
	 * @param array<string, bool|int|string|array|null> $options The options array.
	 *
	 * @return int|string The calculated author ID for the copy.
	 */
	public function generate_copy_author( WP_Post $post, array $options ) {
		\_deprecated_function( __METHOD__, 'Yoast Duplicate Post 4.8' );

		return $this->get_copy_author( $post, $options );
	}
}
