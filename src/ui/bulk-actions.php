<?php

namespace Yoast\WP\Duplicate_Post\UI;

use Yoast\WP\Duplicate_Post\Copy_Permissions;
use Yoast\WP\Duplicate_Post\Plugin_Options;
use Yoast\WP\Duplicate_Post\Post_Types;

/**
 * Duplicate Post class to manage the bulk actions menu.
 *
 * @internal This class is not part of the public surface of the plugin. It can change or go away in any release.
 */
class Bulk_Actions {

	/**
	 * The post types that the plugin works on.
	 *
	 * @var Post_Types
	 */
	protected $post_types;

	/**
	 * What the user may copy.
	 *
	 * @var Copy_Permissions
	 */
	protected $copy_permissions;

	/**
	 * The options of the plugin.
	 *
	 * @var Plugin_Options
	 */
	protected $plugin_options;

	/**
	 * Initializes the class.
	 *
	 * @param Post_Types       $post_types       The post types that the plugin works on.
	 * @param Copy_Permissions $copy_permissions What the user may copy.
	 * @param Plugin_Options   $plugin_options   The options of the plugin.
	 */
	public function __construct( Post_Types $post_types, Copy_Permissions $copy_permissions, Plugin_Options $plugin_options ) {
		$this->post_types       = $post_types;
		$this->copy_permissions = $copy_permissions;
		$this->plugin_options   = $plugin_options;
	}

	/**
	 * Adds hooks to integrate with WordPress.
	 *
	 * @return void
	 */
	public function register_hooks() {
		if ( (int) $this->plugin_options->get_key( 'duplicate_post_show_link_in', 'bulkactions' ) === 0 ) {
			return;
		}

		\add_action( 'admin_init', [ $this, 'add_bulk_filters' ] );
	}

	/**
	 * Hooks the function to add the Rewrite & Republish option in the bulk actions for the selected post types.
	 *
	 * @return void
	 */
	public function add_bulk_filters() {
		if ( ! $this->copy_permissions->can_user_copy() ) {
			return;
		}

		$duplicate_post_types_enabled = $this->post_types->get_enabled();
		foreach ( $duplicate_post_types_enabled as $duplicate_post_type_enabled ) {
			\add_filter( "bulk_actions-edit-{$duplicate_post_type_enabled}", [ $this, 'register_bulk_action' ] );
		}
	}

	/**
	 * Adds 'Rewrite & Republish' to the bulk action dropdown.
	 *
	 * @param array<string, string> $bulk_actions The bulk actions array.
	 *
	 * @return array<string, string> The bulk actions array.
	 */
	public function register_bulk_action( $bulk_actions ) {
		$is_draft_or_trash = isset( $_REQUEST['post_status'] ) && \in_array( $_REQUEST['post_status'], [ 'draft', 'trash' ], true );

		// The name of the filter that WordPress calls this method through ends with the post type of the list.
		$post_type = \substr( \current_filter(), \strlen( 'bulk_actions-edit-' ) );

		if ( (int) $this->plugin_options->get_key( 'duplicate_post_show_link', 'clone' ) === 1
			&& $this->copy_permissions->can_user_create_posts( $post_type )
		) {
			$bulk_actions['duplicate_post_bulk_clone'] = \esc_html__( 'Clone', 'duplicate-post' );
		}

		if ( ! $is_draft_or_trash
			&& (int) $this->plugin_options->get_key( 'duplicate_post_show_link', 'rewrite_republish' ) === 1
		) {
			$bulk_actions['duplicate_post_bulk_rewrite_republish'] = \esc_html__( 'Rewrite & Republish', 'duplicate-post' );
		}

		return $bulk_actions;
	}
}
