<?php

namespace Yoast\WP\Duplicate_Post\Handlers;

use WP_Post;
use Yoast\WP\Duplicate_Post\Copy_Permissions;
use Yoast\WP\Duplicate_Post\Post_Duplicator;
use Yoast\WP\Duplicate_Post\Post_Types;
use Yoast\WP\Duplicate_Post\Rewrite_Copies;

/**
 * Duplicate Post handler class for duplication bulk actions.
 *
 * @since 4.0
 *
 * @internal This class is not part of the public surface of the plugin. It can change or go away in any release.
 */
class Bulk_Handler {

	/**
	 * Post_Duplicator object.
	 *
	 * @var Post_Duplicator
	 */
	protected $post_duplicator;

	/**
	 * The post types that the plugin works on.
	 *
	 * @var Post_Types
	 */
	protected $post_types;

	/**
	 * The relationship between a post and its Rewrite & Republish copy.
	 *
	 * @var Rewrite_Copies
	 */
	protected $rewrite_copies;

	/**
	 * What the user may copy.
	 *
	 * @var Copy_Permissions
	 */
	protected $copy_permissions;

	/**
	 * Initializes the class.
	 *
	 * @param Post_Duplicator  $post_duplicator  The Post_Duplicator object.
	 * @param Post_Types       $post_types       The post types that the plugin works on.
	 * @param Rewrite_Copies   $rewrite_copies   The relationship between a post and its Rewrite & Republish copy.
	 * @param Copy_Permissions $copy_permissions What the user may copy.
	 */
	public function __construct( Post_Duplicator $post_duplicator, Post_Types $post_types, Rewrite_Copies $rewrite_copies, Copy_Permissions $copy_permissions ) {
		$this->post_duplicator  = $post_duplicator;
		$this->post_types       = $post_types;
		$this->rewrite_copies   = $rewrite_copies;
		$this->copy_permissions = $copy_permissions;
	}

	/**
	 * Adds hooks to integrate with WordPress.
	 *
	 * @return void
	 */
	public function register_hooks() {
		\add_action( 'admin_init', [ $this, 'add_bulk_handlers' ] );
	}

	/**
	 * Hooks the handler for the Rewrite & Republish action for all the selected post types.
	 *
	 * @return void
	 */
	public function add_bulk_handlers() {
		$duplicate_post_types_enabled = $this->post_types->get_enabled();

		foreach ( $duplicate_post_types_enabled as $duplicate_post_type_enabled ) {
			\add_filter( "handle_bulk_actions-edit-{$duplicate_post_type_enabled}", [ $this, 'bulk_action_handler' ], 10, 3 );
		}
	}

	/**
	 * Handles the bulk actions.
	 *
	 * @param string $redirect_to The URL to redirect to.
	 * @param string $doaction    The action that has been called.
	 * @param array  $post_ids    The array of marked post IDs.
	 *
	 * @return string The URL to redirect to.
	 */
	public function bulk_action_handler( $redirect_to, $doaction, $post_ids ) {
		$redirect_to = $this->handle_bulk_clone( $redirect_to, $doaction, $post_ids );
		return $this->handle_bulk_rewrite( $redirect_to, $doaction, $post_ids );
	}

	/**
	 * Handles the bulk action for the Rewrite & Republish feature.
	 *
	 * @param string     $redirect_to The URL to redirect to.
	 * @param string     $doaction    The action that has been called.
	 * @param array<int> $post_ids    The array of marked post IDs.
	 *
	 * @return string The URL to redirect to.
	 */
	private function handle_bulk_rewrite( $redirect_to, $doaction, $post_ids ) {
		if ( $doaction !== 'duplicate_post_bulk_rewrite_republish' ) {
			return $redirect_to;
		}

		$counter = 0;
		$skipped = 0;
		if ( \is_array( $post_ids ) ) {
			foreach ( $post_ids as $post_id ) {
				$post = \get_post( $post_id );
				if ( empty( $post ) || ! $this->rewrite_copies->can_be_rewritten( $post ) ) {
					continue;
				}
				if ( ! $this->copy_permissions->can_user_copy_post( $post ) ) {
					++$skipped;
					continue;
				}
				$new_post_id = $this->post_duplicator->create_duplicate_for_rewrite_and_republish( $post );
				if ( ! \is_wp_error( $new_post_id ) ) {
					++$counter;
				}
			}
		}
		$redirect_to = \add_query_arg( 'bulk_rewriting', $counter, $redirect_to );
		if ( $skipped > 0 ) {
			$redirect_to = \add_query_arg( 'bulk_rewriting_skipped', $skipped, $redirect_to );
		}
		return $redirect_to;
	}

	/**
	 * Handles the bulk action for the Clone feature.
	 *
	 * @param string     $redirect_to The URL to redirect to.
	 * @param string     $doaction    The action that has been called.
	 * @param array<int> $post_ids    The array of marked post IDs.
	 *
	 * @return string The URL to redirect to.
	 */
	private function handle_bulk_clone( $redirect_to, $doaction, $post_ids ) {
		if ( $doaction !== 'duplicate_post_bulk_clone' ) {
			return $redirect_to;
		}

		$counter = 0;
		$skipped = 0;
		if ( \is_array( $post_ids ) ) {
			foreach ( $post_ids as $post_id ) {
				$post = \get_post( $post_id );
				if ( empty( $post ) || $this->rewrite_copies->is_copy( $post ) ) {
					continue;
				}
				if ( ! $this->copy_permissions->can_user_copy_post( $post ) ) {
					++$skipped;
					continue;
				}
				if ( \is_post_type_hierarchical( $post->post_type ) && $this->is_copied_by_an_ancestor( $post, $post_ids ) ) {
					continue;
				}
				$new_id = $this->post_duplicator->create_duplicate_from_settings( $post );

				if ( $this->post_duplicator->is_refusal( $new_id ) ) {
					\wp_die( \esc_html( $new_id->get_error_message() ) );
				}

				if ( ! \is_wp_error( $new_id ) ) {
					++$counter;
				}
			}
		}
		$redirect_to = \add_query_arg( 'bulk_cloned', $counter, $redirect_to );
		if ( $skipped > 0 ) {
			$redirect_to = \add_query_arg( 'bulk_cloned_skipped', $skipped, $redirect_to );
		}
		return $redirect_to;
	}

	/**
	 * Tells whether a selected ancestor of a post copies the post along as one of its descendants.
	 *
	 * @param WP_Post    $post     The post.
	 * @param array<int> $post_ids The IDs of the selected posts.
	 *
	 * @return bool Whether a selected ancestor copies the post along.
	 */
	private function is_copied_by_an_ancestor( WP_Post $post, array $post_ids ) {
		$ancestor_id = \wp_get_post_parent_id( $post->ID );
		while ( $ancestor_id ) {
			$ancestor = \get_post( $ancestor_id );
			if ( ! $ancestor instanceof WP_Post
				|| ! $this->copy_permissions->can_user_copy_post( $ancestor )
				|| ! $this->post_duplicator->get_copy_options( $ancestor )['copy_children']
			) {
				return false;
			}
			if ( \in_array( $ancestor_id, $post_ids, true ) ) {
				return true;
			}
			$ancestor_id = \wp_get_post_parent_id( $ancestor_id );
		}

		return false;
	}

	/* ********************* DEPRECATED METHODS ********************* */

	/**
	 * Handles the bulk action for the Rewrite & Republish feature.
	 *
	 * @deprecated 4.8
	 * @codeCoverageIgnore
	 *
	 * @param string     $redirect_to The URL to redirect to.
	 * @param string     $doaction    The action that has been called.
	 * @param array<int> $post_ids    The array of marked post IDs.
	 *
	 * @return string The URL to redirect to.
	 */
	public function rewrite_bulk_action_handler( $redirect_to, $doaction, $post_ids ) {
		\_deprecated_function( __METHOD__, 'Yoast Duplicate Post 4.8' );

		return $this->handle_bulk_rewrite( $redirect_to, $doaction, $post_ids );
	}

	/**
	 * Handles the bulk action for the Clone feature.
	 *
	 * @deprecated 4.8
	 * @codeCoverageIgnore
	 *
	 * @param string     $redirect_to The URL to redirect to.
	 * @param string     $doaction    The action that has been called.
	 * @param array<int> $post_ids    The array of marked post IDs.
	 *
	 * @return string The URL to redirect to.
	 */
	public function clone_bulk_action_handler( $redirect_to, $doaction, $post_ids ) {
		\_deprecated_function( __METHOD__, 'Yoast Duplicate Post 4.8' );

		return $this->handle_bulk_clone( $redirect_to, $doaction, $post_ids );
	}
}
