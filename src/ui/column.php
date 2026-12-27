<?php

namespace Yoast\WP\Duplicate_Post\UI;

use WP_Post;
use Yoast\WP\Duplicate_Post\Copy_Links;
use Yoast\WP\Duplicate_Post\Plugin_Options;
use Yoast\WP\Duplicate_Post\Post_Types;

/**
 * Duplicate Post class to manage the custom column + quick edit.
 *
 * @internal This class is not part of the public surface of the plugin. It can change or go away in any release.
 */
class Column {

	/**
	 * The post types that the plugin works on.
	 *
	 * @var Post_Types
	 */
	protected $post_types;

	/**
	 * The links between a post and its copies.
	 *
	 * @var Copy_Links
	 */
	protected $copy_links;

	/**
	 * Builds the links of the plugin.
	 *
	 * @var Link_Builder
	 */
	protected $link_builder;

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
	 * @param Post_Types     $post_types     The post types that the plugin works on.
	 * @param Copy_Links     $copy_links     The links between a post and its copies.
	 * @param Link_Builder   $link_builder   Builds the links of the plugin.
	 * @param Asset_Manager  $asset_manager  The asset manager.
	 * @param Plugin_Options $plugin_options The options of the plugin.
	 */
	public function __construct( Post_Types $post_types, Copy_Links $copy_links, Link_Builder $link_builder, Asset_Manager $asset_manager, Plugin_Options $plugin_options ) {
		$this->post_types     = $post_types;
		$this->copy_links     = $copy_links;
		$this->link_builder   = $link_builder;
		$this->asset_manager  = $asset_manager;
		$this->plugin_options = $plugin_options;
	}

	/**
	 * Adds hooks to integrate with WordPress.
	 *
	 * @return void
	 */
	public function register_hooks() {
		if ( (int) $this->plugin_options->get( 'duplicate_post_show_original_column' ) === 1 ) {
			$enabled_post_types = $this->post_types->get_enabled();
			if ( \count( $enabled_post_types ) ) {
				foreach ( $enabled_post_types as $enabled_post_type ) {
					\add_filter( "manage_{$enabled_post_type}_posts_columns", [ $this, 'add_original_column' ] );
					\add_action( "manage_{$enabled_post_type}_posts_custom_column", [ $this, 'show_original_item' ], 10, 2 );
				}
				\add_action( 'quick_edit_custom_box', [ $this, 'quick_edit_remove_original' ] );
				\add_action( 'admin_enqueue_scripts', [ $this, 'admin_enqueue_scripts' ] );
				\add_action( 'admin_enqueue_scripts', [ $this, 'admin_enqueue_styles' ] );
			}
		}
	}

	/**
	 * Adds Original item column to the post list.
	 *
	 * @param array<string, string> $post_columns The post columns array.
	 *
	 * @return array<string, string> The updated array.
	 */
	public function add_original_column( $post_columns ) {
		if ( \is_array( $post_columns ) ) {
			$post_columns['duplicate_post_original_item'] = \__( 'Original item', 'duplicate-post' );
		}
		return $post_columns;
	}

	/**
	 * Sets the text to be displayed in the Original item column for the current post.
	 *
	 * @param string $column_name The name for the current column.
	 * @param int    $post_id     The ID for the current post.
	 *
	 * @return void
	 */
	public function show_original_item( $column_name, $post_id ) {
		if ( $column_name === 'duplicate_post_original_item' ) {
			$column_content = '-';
			$data_attr      = ' data-no-original="1"';
			$original_item  = $this->copy_links->get_original( $post_id );
			if ( $original_item ) {
				$post      = \get_post( $post_id );
				$data_attr = '';

				if ( $post instanceof WP_Post
					&& $this->copy_links->is_rewrite_copy( $post ) ) {
					$data_attr = ' data-copy-is-for-rewrite-and-republish="1"';
				}

				$column_content = $this->link_builder->get_edit_or_view_link( $original_item );
			}
			\printf(
				'<span class="duplicate_post_original_link"%s>%s</span>',
				$data_attr, // phpcs:ignore WordPress.Security.EscapeOutput
				$column_content, // phpcs:ignore WordPress.Security.EscapeOutput
			);
		}
	}

	/**
	 * Adds original item checkbox + edit link in the Quick Edit.
	 *
	 * @param string $column_name The name for the current column.
	 *
	 * @return void
	 */
	public function quick_edit_remove_original( $column_name ) {
		if ( $column_name !== 'duplicate_post_original_item' ) {
			return;
		}
		\printf(
			'<fieldset class="inline-edit-col-left" id="duplicate_post_quick_edit_fieldset">
			<div class="inline-edit-col">
				<input type="checkbox"
				name="duplicate_post_remove_original"
				id="duplicate-post-remove-original"
				value="duplicate_post_remove_original"
				aria-describedby="duplicate-post-remove-original-description">
				<label for="duplicate-post-remove-original">
					<span class="checkbox-title">%s</span>
				</label>
				<span id="duplicate-post-remove-original-description" class="checkbox-title">%s</span>
			</div>
		</fieldset>',
			\esc_html__(
				'Delete reference to original item.',
				'duplicate-post',
			),
			\wp_kses(
				\__(
					'The original item this was copied from is: <span class="duplicate_post_original_item_title_span"></span>',
					'duplicate-post',
				),
				[
					'span' => [
						'class' => [],
					],
				],
			),
		);
	}

	/**
	 * Enqueues the Javascript file to inject column data into the Quick Edit.
	 *
	 * @param string $hook The current admin page.
	 *
	 * @return void
	 */
	public function admin_enqueue_scripts( $hook ) {
		if ( $hook === 'edit.php' ) {
			$this->asset_manager->enqueue_quick_edit_script();
		}
	}

	/**
	 * Enqueues the CSS file to for the Quick edit
	 *
	 * @param string $hook The current admin page.
	 *
	 * @return void
	 */
	public function admin_enqueue_styles( $hook ) {
		if ( $hook === 'edit.php' ) {
			$this->asset_manager->enqueue_styles();
		}
	}
}
