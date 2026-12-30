<?php

namespace Yoast\WP\Duplicate_Post\UI;

use WP_Post;
use Yoast\WP\Duplicate_Post\Copy_Links;
use Yoast\WP\Duplicate_Post\Plugin_Options;

/**
 * Duplicate Post class to manage the block editor UI.
 *
 * @internal This class is not part of the public surface of the plugin. It can change or go away in any release.
 */
class Block_Editor {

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
		\add_action( 'elementor/editor/after_enqueue_styles', [ $this, 'hide_elementor_post_status' ] );
		\add_action( 'elementor/editor/before_enqueue_scripts', [ $this, 'enqueue_elementor_script' ], 9 );
		\add_action( 'admin_enqueue_scripts', [ $this, 'should_previously_used_keyword_assessment_run' ], 9 );
		\add_action( 'enqueue_block_editor_assets', [ $this, 'enqueue_block_editor_scripts' ] );
		\add_filter( 'wpseo_link_suggestions_indexables', [ $this, 'remove_original_from_wpseo_link_suggestions' ], 10, 3 );

		if ( \defined( 'ELEMENTOR_VERSION' ) ) {
			\add_filter( 'elementor/document/config', [ $this, 'add_page_data_to_elementor_config' ], 10, 2 );
		}
	}

	/**
	 * Enqueues the necessary Elementor script for the current post.
	 *
	 * @return void
	 */
	public function enqueue_elementor_script() {
		$post = \get_post();

		if ( ! $post instanceof WP_Post ) {
			return;
		}

		$edit_js_object = $this->generate_js_object( $post );
		$this->asset_manager->enqueue_elementor_script( $edit_js_object );
	}

	/**
	 * Adds what the Elementor script needs to know about a page to the data that Elementor loads for that page.
	 *
	 * Elementor asks for this data for every page that its editor opens, also when the user goes to another page inside the editor.
	 *
	 * @param array<string, array<string, string>|bool|int|string|null> $config  The data that Elementor loads for the page.
	 * @param int                                                       $post_id The ID of the page.
	 *
	 * @return array<string, array<string, array<string, string>|bool|string|null>|bool|int|string|null> The data, with an entry of the plugin when the page exists.
	 */
	public function add_page_data_to_elementor_config( $config, $post_id ) {
		// For an empty ID, get_post() returns the current post.
		$post = ( empty( $post_id ) ) ? null : \get_post( $post_id );

		if ( ! $post instanceof WP_Post ) {
			return $config;
		}

		$is_rewrite_copy = $this->copy_links->is_rewrite_copy( $post );

		$config['duplicatePost'] = [
			'rewriting'          => $is_rewrite_copy,
			'originalEditURL'    => $this->get_original_edit_url( $post ),
			'rewriteCopyWarning' => $this->get_rewrite_copy_warning( $post ),
			// In the Elementor editor, a click on the button only saves a scheduled copy.
			'republishText'      => ( $is_rewrite_copy && $post->post_status !== 'future' ) ? \__( 'Republish', 'duplicate-post' ) : null,
		];

		return $config;
	}

	/**
	 * Hides the post status control if we're working on a Rewrite and Republish post.
	 *
	 * @return void
	 */
	public function hide_elementor_post_status() {
		$post = \get_post();

		if ( ! $post instanceof WP_Post || ! $this->copy_links->is_rewrite_copy( $post ) ) {
			return;
		}
		\wp_add_inline_style(
			'elementor-editor',
			'.elementor-control-post_status { display: none !important; }',
		);
	}

	/**
	 * Disables the Yoast SEO PreviouslyUsedKeyword assessment for Rewrite & Republish original and duplicate posts.
	 *
	 * @return void
	 */
	public function should_previously_used_keyword_assessment_run() {
		if ( $this->edit_screen->is_edit_post() || $this->edit_screen->is_new_post() ) {

			$post = \get_post();

			if (
				$post instanceof WP_Post
				&& (
					$this->copy_links->is_rewrite_copy( $post )
					|| $this->copy_links->has_rewrite_copy( $post )
				)
			) {
				\add_filter( 'wpseo_previously_used_keyword_active', '__return_false' );
			}
		}
	}

	/**
	 * Enqueues the necessary JavaScript code for the block editor.
	 *
	 * @return void
	 */
	public function enqueue_block_editor_scripts() {
		if ( ! $this->edit_screen->is_edit_post() && ! $this->edit_screen->is_new_post() ) {
			return;
		}

		$post = \get_post();

		if ( ! $post instanceof WP_Post ) {
			return;
		}

		$this->asset_manager->enqueue_styles();

		$edit_js_object = $this->generate_js_object( $post );
		$this->asset_manager->enqueue_edit_script( $edit_js_object );

		if ( $this->copy_links->is_rewrite_copy( $post ) ) {
			$string_js_object = [
				'checkLink' => $this->get_check_changes_url(),
			];
			$this->asset_manager->enqueue_strings_script( $string_js_object );
		}
	}

	/**
	 * Generates a New Draft permalink for the current post.
	 *
	 * @return string The permalink. Returns empty if the post can't be copied.
	 */
	private function get_new_draft_url() {
		$post = \get_post();

		if ( ! $post instanceof WP_Post || ! $this->link_builder->should_copy_links_be_displayed( $post ) ) {
			return '';
		}

		return $this->link_builder->build_new_draft_link( $post );
	}

	/**
	 * Generates a Rewrite & Republish permalink for the current post.
	 *
	 * @return string The permalink. Returns empty if the post cannot be copied for Rewrite & Republish.
	 */
	private function get_rewrite_url() {
		$post = \get_post();

		if (
			! $post instanceof WP_Post
			|| $this->copy_links->is_rewrite_copy( $post )
			|| $this->copy_links->has_rewrite_copy( $post )
			|| ! $this->link_builder->should_links_be_displayed( $post )
		) {
			return '';
		}

		return $this->link_builder->build_rewrite_and_republish_link( $post );
	}

	/**
	 * Generates a Check Changes permalink for the current post, if it's intended for Rewrite & Republish.
	 *
	 * @return string The permalink. Returns empty if the post does not exist or it's not a Rewrite & Republish copy.
	 */
	private function get_check_changes_url() {
		$post = \get_post();

		if ( ! $post instanceof WP_Post || ! $this->copy_links->is_rewrite_copy( $post ) ) {
			return '';
		}

		return $this->link_builder->build_check_link( $post );
	}

	/**
	 * Generates a URL to the original post edit screen.
	 *
	 * @param WP_Post|null $post The copy.
	 *
	 * @return string The URL. Empty if the copy post doesn't have an original.
	 */
	private function get_original_edit_url( $post ) {
		if ( ! $post instanceof WP_Post || ! $this->copy_links->is_rewrite_copy( $post ) ) {
			return '';
		}

		$original_post_id = $this->copy_links->get_original_id( $post->ID );

		if ( ! $original_post_id ) {
			return '';
		}

		return \add_query_arg(
			[
				'dprepublished' => 1,
				'dpcopy'        => $post->ID,
				'dpnonce'       => \wp_create_nonce( 'dp-republish' ),
			],
			\admin_url( 'post.php?action=edit&post=' . $original_post_id ),
		);
	}

	/**
	 * Generates the warning that the Elementor editor shows for a post that has a Rewrite & Republish copy.
	 *
	 * @param WP_Post $post The post.
	 *
	 * @return array<string, string>|null The sentence, the text of the link and its URL. The URL is empty when the user cannot edit the copy.
	 *                                    Null when the post has no copy or the copy is in the trash.
	 */
	private function get_rewrite_copy_warning( WP_Post $post ) {
		$copy = $this->copy_links->get_rewrite_copy( $post );

		if ( ! $copy instanceof WP_Post || $copy->post_status === 'trash' ) {
			return null;
		}

		$text = \__( 'Changes you make here will be replaced when the duplicate is republished.', 'duplicate-post' );

		if ( $copy->post_status === 'future' ) {
			$text = \sprintf(
				/* translators: %1$s: scheduled date of the copy, %2$s: scheduled time of the copy. */
				\__( 'A duplicate is scheduled to replace this post on %1$s at %2$s.', 'duplicate-post' ),
				\get_the_time( \get_option( 'date_format' ), $copy ),
				\get_the_time( \get_option( 'time_format' ), $copy ),
			);
		}

		return [
			'text'     => $text,
			'linkText' => \__( 'Edit the duplicate', 'duplicate-post' ),
			// get_edit_post_link() returns null when the current user cannot edit the copy.
			'url'      => \esc_url_raw( (string) \get_edit_post_link( $copy->ID, 'raw' ) ),
		];
	}

	/**
	 * Generates an array of data to be passed as a localization object to JavaScript.
	 *
	 * @param WP_Post $post The current post object.
	 *
	 * @return array<string, mixed> The data to pass to JavaScript.
	 */
	protected function generate_js_object( WP_Post $post ) {
		$is_rewrite_and_republish_copy = $this->copy_links->is_rewrite_copy( $post );
		$original_item                 = $this->copy_links->get_original( $post );
		$original_data                 = null;

		if ( $original_item instanceof WP_Post ) {
			// get_edit_post_link() returns null when the current user cannot edit the original post.
			$edit_link = (string) \get_edit_post_link( $original_item->ID, 'raw' );

			$original_data = [
				'editUrl'  => \esc_url_raw( $edit_link ),
				'viewUrl'  => \esc_url_raw( \get_permalink( $original_item->ID ) ),
				'title'    => \html_entity_decode( \_draft_or_post_title( $original_item ), \ENT_QUOTES, 'UTF-8' ),
				'canEdit'  => \current_user_can( 'edit_post', $original_item->ID ),
			];
		}

		return [
			'postId'                  => $post->ID,
			'newDraftLink'            => $this->get_new_draft_url(),
			'rewriteAndRepublishLink' => $this->get_rewrite_url(),
			'showLinks'               => $this->plugin_options->get( 'duplicate_post_show_link' ),
			'showLinksIn'             => $this->plugin_options->get( 'duplicate_post_show_link_in' ),
			'rewriting'               => ( $is_rewrite_and_republish_copy ) ? 1 : 0,
			'originalEditURL'         => $this->get_original_edit_url( $post ),
			'showOriginalMetaBox'     => (int) $this->plugin_options->get( 'duplicate_post_show_original_meta_box' ) === 1,
			'originalItem'            => $original_data,
		];
	}

	/**
	 * Filters the Yoast SEO Premium link suggestions.
	 *
	 * Removes the original post from the Yoast SEO Premium link suggestions
	 * displayed on the Rewrite & Republish copy.
	 *
	 * @param array  $suggestions An array of suggestion indexables that can be filtered.
	 * @param int    $object_id   The object id for the current indexable.
	 * @param string $object_type The object type for the current indexable.
	 *
	 * @return array The filtered array of suggestion indexables.
	 */
	public function remove_original_from_wpseo_link_suggestions( $suggestions, $object_id, $object_type ) {
		if ( $object_type !== 'post' ) {
			return $suggestions;
		}

		// WordPress get_post already checks if the passed ID is valid and returns null if it's not.
		$post = \get_post( $object_id );

		if ( ! $post instanceof WP_Post || ! $this->copy_links->is_rewrite_copy( $post ) ) {
			return $suggestions;
		}

		$original_post_id = $this->copy_links->get_original_id( $post->ID );

		return \array_filter(
			$suggestions,
			static function ( $suggestion ) use ( $original_post_id ) {
				return $suggestion->object_id !== $original_post_id;
			},
		);
	}

	/* ********************* DEPRECATED METHODS ********************* */

	/**
	 * Generates a New Draft permalink for the current post.
	 *
	 * @deprecated 4.8
	 * @codeCoverageIgnore
	 *
	 * @return string The permalink. Returns empty if the post can't be copied.
	 */
	public function get_new_draft_permalink() {
		\_deprecated_function( __METHOD__, 'Yoast Duplicate Post 4.8' );

		return $this->get_new_draft_url();
	}

	/**
	 * Generates a Rewrite & Republish permalink for the current post.
	 *
	 * @deprecated 4.8
	 * @codeCoverageIgnore
	 *
	 * @return string The permalink. Returns empty if the post cannot be copied for Rewrite & Republish.
	 */
	public function get_rewrite_republish_permalink() {
		\_deprecated_function( __METHOD__, 'Yoast Duplicate Post 4.8' );

		return $this->get_rewrite_url();
	}

	/**
	 * Generates a Check Changes permalink for the current post, if it's intended for Rewrite & Republish.
	 *
	 * @deprecated 4.8
	 * @codeCoverageIgnore
	 *
	 * @return string The permalink. Returns empty if the post does not exist or it's not a Rewrite & Republish copy.
	 */
	public function get_check_permalink() {
		\_deprecated_function( __METHOD__, 'Yoast Duplicate Post 4.8' );

		return $this->get_check_changes_url();
	}

	/**
	 * Generates a URL to the original post edit screen.
	 *
	 * @deprecated 4.8
	 * @codeCoverageIgnore
	 *
	 * @return string The URL. Empty if the copy post doesn't have an original.
	 */
	public function get_original_post_edit_url() {
		\_deprecated_function( __METHOD__, 'Yoast Duplicate Post 4.8' );

		return $this->get_original_edit_url( \get_post() );
	}
}
