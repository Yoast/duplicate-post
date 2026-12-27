<?php

namespace Yoast\WP\Duplicate_Post\UI;

use WP_Post;
use Yoast\WP\Duplicate_Post\Copy_Links;
use Yoast\WP\Duplicate_Post\Plugin_Options;
use Yoast\WP\Duplicate_Post\Post_Types;

/**
 * Duplicate Post class to manage the metabox.
 *
 * @internal This class is not part of the public surface of the plugin. It can change or go away in any release.
 */
class Metabox {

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
	 * @param Plugin_Options $plugin_options The options of the plugin.
	 */
	public function __construct( Post_Types $post_types, Copy_Links $copy_links, Link_Builder $link_builder, Plugin_Options $plugin_options ) {
		$this->post_types     = $post_types;
		$this->copy_links     = $copy_links;
		$this->link_builder   = $link_builder;
		$this->plugin_options = $plugin_options;
	}

	/**
	 * Adds hooks to integrate with WordPress.
	 *
	 * @return void
	 */
	public function register_hooks() {
		if ( (int) $this->plugin_options->get( 'duplicate_post_show_original_meta_box' ) === 1 ) {
			\add_action( 'add_meta_boxes', [ $this, 'add_custom_metabox' ], 10, 2 );
		}
	}

	/**
	 * Adds a metabox to Edit screen.
	 *
	 * @param string  $post_type The post type.
	 * @param WP_Post $post      The current post object.
	 *
	 * @return void
	 */
	public function add_custom_metabox( $post_type, $post ) {
		// Don't show the metabox in the block editor, we use the sidebar panel instead.
		if ( \use_block_editor_for_post( $post ) ) {
			return;
		}

		$enabled_post_types = $this->post_types->get_enabled();

		if ( \in_array( $post_type, $enabled_post_types, true )
			&& $post instanceof WP_Post ) {
			$original_item = $this->copy_links->get_original( $post );

			if ( $original_item instanceof WP_Post ) {
				\add_meta_box(
					'duplicate_post_show_original',
					\__( 'Duplicate Post', 'duplicate-post' ),
					[ $this, 'custom_metabox_html' ],
					$post_type,
					'side',
					'default',
					[ 'original' => $original_item ],
				);
			}
		}
	}

	/**
	 * Outputs the HTML for the metabox.
	 *
	 * @param WP_Post $post    The current post.
	 * @param array   $metabox The array containing the metabox data.
	 *
	 * @return void
	 */
	public function custom_metabox_html( $post, $metabox ) {
		$original_item = $metabox['args']['original'];
		if ( ! $this->copy_links->is_rewrite_copy( $post ) ) {
			?>
		<p>
			<input type="checkbox"
				name="duplicate_post_remove_original"
				id="duplicate-post-remove-original"
				value="duplicate_post_remove_original"
				aria-describedby="duplicate-post-remove-original-description">
			<label for="duplicate-post-remove-original">
				<?php \esc_html_e( 'Delete reference to original item.', 'duplicate-post' ); ?>
			</label>
		</p>
			<?php
		}
		?>
		<p id="duplicate-post-remove-original-description">
			<?php
			\printf(
				\wp_kses(
					/* translators: %s: post title */
					\__(
						'The original item this was copied from is: <span class="duplicate_post_original_item_title_span">%s</span>',
						'duplicate-post',
					),
					[
						'span' => [
							'class' => [],
						],
					],
				),
				$this->link_builder->get_edit_or_view_link( $original_item ),  // phpcs:ignore WordPress.Security.EscapeOutput
			);
			?>
		</p>
		<?php
	}
}
