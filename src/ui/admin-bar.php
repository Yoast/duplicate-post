<?php

namespace Yoast\WP\Duplicate_Post\UI;

use WP_Post;
use Yoast\WP\Duplicate_Post\Copy_Links;
use Yoast\WP\Duplicate_Post\Plugin_Options;

/**
 * Duplicate Post class to manage the admin bar.
 *
 * @internal This class is not part of the public surface of the plugin. It can change or go away in any release.
 */
class Admin_Bar {

	/**
	 * Holds the object to create the action link to duplicate.
	 *
	 * @var Link_Builder
	 */
	protected $link_builder;

	/**
	 * The links between a post and its copies.
	 *
	 * @var Copy_Links
	 */
	protected $copy_links;

	/**
	 * The edit screen of a post.
	 *
	 * @var Edit_Screen
	 */
	protected $edit_screen;

	/**
	 * Holds the asset manager.
	 *
	 * @var Asset_Manager
	 */
	protected $asset_manager;

	/**
	 * The options of the plugin.
	 *
	 * @var Plugin_Options
	 */
	protected $plugin_options;

	/**
	 * Initializes the class.
	 *
	 * @param Link_Builder   $link_builder   The link builder.
	 * @param Copy_Links     $copy_links     The links between a post and its copies.
	 * @param Edit_Screen    $edit_screen    The edit screen of a post.
	 * @param Asset_Manager  $asset_manager  The asset manager.
	 * @param Plugin_Options $plugin_options The options of the plugin.
	 */
	public function __construct( Link_Builder $link_builder, Copy_Links $copy_links, Edit_Screen $edit_screen, Asset_Manager $asset_manager, Plugin_Options $plugin_options ) {
		$this->link_builder   = $link_builder;
		$this->copy_links     = $copy_links;
		$this->edit_screen    = $edit_screen;
		$this->asset_manager  = $asset_manager;
		$this->plugin_options = $plugin_options;
	}

	/**
	 * Adds hooks to integrate with WordPress.
	 *
	 * @return void
	 */
	public function register_hooks() {
		if ( (int) $this->plugin_options->get_key( 'duplicate_post_show_link_in', 'adminbar' ) === 1 ) {
			\add_action( 'wp_before_admin_bar_render', [ $this, 'admin_bar_render' ] );
			\add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_styles' ] );
			\add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_styles' ] );
		}
	}

	/**
	 * Shows Rewrite & Republish link in the Toolbar.
	 *
	 * @global \WP_Admin_Bar $wp_admin_bar WP_Admin_Bar instance.
	 *
	 * @return void
	 */
	public function admin_bar_render() {
		global $wp_admin_bar;

		if ( ! \is_admin_bar_showing() ) {
			return;
		}

		$post = $this->find_current_post();

		if ( ! $post ) {
			return;
		}

		$show_new_draft             = ( (int) $this->plugin_options->get_key( 'duplicate_post_show_link', 'new_draft' ) === 1 )
									&& $this->link_builder->should_copy_links_be_displayed( $post );
		$show_rewrite_and_republish = ( (int) $this->plugin_options->get_key( 'duplicate_post_show_link', 'rewrite_republish' ) === 1 )
									&& $this->copy_links->can_be_rewritten( $post );

		if ( $show_new_draft && $show_rewrite_and_republish ) {
			$wp_admin_bar->add_menu(
				[
					'id'    => 'duplicate-post',
					'title' => '<span class="ab-icon"></span><span class="ab-label">' . \__( 'Duplicate Post', 'duplicate-post' ) . '</span>',
					'href'  => $this->link_builder->build_new_draft_link( $post ),
				],
			);
			$wp_admin_bar->add_menu(
				[
					'id'     => 'new-draft',
					'parent' => 'duplicate-post',
					'title'  => \__( 'Copy to a new draft', 'duplicate-post' ),
					'href'   => $this->link_builder->build_new_draft_link( $post ),
				],
			);
			$wp_admin_bar->add_menu(
				[
					'id'     => 'rewrite-republish',
					'parent' => 'duplicate-post',
					'title'  => \__( 'Rewrite & Republish', 'duplicate-post' ),
					'href'   => $this->link_builder->build_rewrite_and_republish_link( $post ),
				],
			);
		}
		else {
			if ( $show_new_draft ) {
				$wp_admin_bar->add_menu(
					[
						'id'     => 'new-draft',
						'title'  => '<span class="ab-icon"></span><span class="ab-label">' . \__( 'Copy to a new draft', 'duplicate-post' ) . '</span>',
						'href'   => $this->link_builder->build_new_draft_link( $post ),
					],
				);
			}

			if ( $show_rewrite_and_republish ) {
				$wp_admin_bar->add_menu(
					[
						'id'     => 'rewrite-republish',
						'title'  => '<span class="ab-icon"></span><span class="ab-label">' . \__( 'Rewrite & Republish', 'duplicate-post' ) . '</span>',
						'href'   => $this->link_builder->build_rewrite_and_republish_link( $post ),
					],
				);
			}
		}

		$copy = $this->permissions_helper->get_rewrite_and_republish_copy( $post );

		if ( $copy instanceof WP_Post && $copy->post_status !== 'trash' ) {
			$edit_copy_link = \get_edit_post_link( $copy->ID );

			if ( ! empty( $edit_copy_link ) ) {
				$wp_admin_bar->add_menu(
					[
						'id'    => 'edit-rewrite-republish',
						'title' => \__( 'Edit Rewritten Post', 'duplicate-post' ),
						'href'  => $edit_copy_link,
					],
				);
			}
		}
	}

	/**
	 * Links stylesheet for Toolbar link.
	 *
	 * @global \WP_Query $wp_the_query.
	 *
	 * @return void
	 */
	public function enqueue_styles() {
		if ( ! \is_admin_bar_showing() ) {
			return;
		}

		$post = $this->find_current_post();

		if ( ! $post ) {
			return;
		}

		$this->asset_manager->enqueue_styles();
	}

	/**
	 * Returns the current post object (both if it's displayed or being edited).
	 *
	 * @global \WP_Query $wp_the_query
	 *
	 * @return false|WP_Post The Post object, false if we are not on a post.
	 */
	private function find_current_post() {
		global $wp_the_query;

		if ( \is_admin() ) {
			$post = \get_post();
		}
		else {
			$post = $wp_the_query->get_queried_object();
		}

		if ( empty( $post ) || ! $post instanceof WP_Post ) {
			return false;
		}

		if (
			( ! $this->edit_screen->is_edit_post() && ! \is_singular( $post->post_type ) )
			|| ! $this->post_type_has_admin_bar( $post->post_type )
		) {
			return false;
		}

		if ( ! $this->link_builder->should_links_be_displayed( $post ) ) {
			return false;
		}

		return $post;
	}

	/**
	 * Determines whether the passed post type is public and shows an admin bar.
	 *
	 * @param string $post_type The post type.
	 *
	 * @return bool Whether the post type is public and shows an admin bar.
	 */
	private function post_type_has_admin_bar( $post_type ) {
		$post_type_object = \get_post_type_object( $post_type );

		if ( empty( $post_type_object ) ) {
			return false;
		}

		return $post_type_object->public && $post_type_object->show_in_admin_bar;
	}

	/* ********************* DEPRECATED METHODS ********************* */

	/**
	 * Returns the current post object (both if it's displayed or being edited).
	 *
	 * @deprecated 4.8
	 * @codeCoverageIgnore
	 *
	 * @global \WP_Query $wp_the_query
	 *
	 * @return false|WP_Post The Post object, false if we are not on a post.
	 */
	public function get_current_post() {
		\_deprecated_function( __METHOD__, 'Yoast Duplicate Post 4.8' );

		return $this->find_current_post();
	}
}
