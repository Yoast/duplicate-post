<?php

namespace Yoast\WP\Duplicate_Post\UI;

use Yoast\WP\Duplicate_Post\Permissions_Helper;

/**
 * Builds the link to copy a post for the template tags that themes call.
 */
class Template_Tags {

	/**
	 * Holds the object to create the action link to duplicate.
	 *
	 * @var Link_Builder
	 */
	protected $link_builder;

	/**
	 * Holds the permissions helper.
	 *
	 * @var Permissions_Helper
	 */
	protected $permissions_helper;

	/**
	 * Initializes the class.
	 *
	 * @param Link_Builder       $link_builder       The link builder.
	 * @param Permissions_Helper $permissions_helper The permissions helper.
	 */
	public function __construct( Link_Builder $link_builder, Permissions_Helper $permissions_helper ) {
		$this->link_builder       = $link_builder;
		$this->permissions_helper = $permissions_helper;
	}

	/**
	 * Retrieves the link to copy a post.
	 *
	 * @param int    $id      Optional. Post ID.
	 * @param string $context Optional, default to display. How to write the '&', defaults to '&amp;'.
	 * @param bool   $draft   Optional, default to true.
	 *
	 * @return string The link, or an empty string when the link is not available.
	 */
	public function get_clone_post_link( $id = 0, $context = 'display', $draft = true ) {
		$post = \get_post( $id );
		if ( ! $post ) {
			return '';
		}

		if ( ! $this->permissions_helper->should_links_be_displayed( $post ) ) {
			return '';
		}

		if ( $draft ) {
			return $this->link_builder->build_new_draft_link( $post, $context );
		}
		else {
			return $this->link_builder->build_clone_link( $post, $context );
		}
	}

	/**
	 * Displays the link to copy a post.
	 *
	 * @param string|null $link   Optional. Anchor text.
	 * @param string      $before Optional. Display before edit link.
	 * @param string      $after  Optional. Display after edit link.
	 * @param int         $id     Optional. Post ID.
	 *
	 * @return void
	 */
	public function clone_post_link( $link = null, $before = '', $after = '', $id = 0 ) {
		$post = \get_post( $id );
		if ( ! $post ) {
			return;
		}

		$url = $this->get_clone_post_link( $post->ID );
		if ( ! $url ) {
			return;
		}

		$link ??= \__( 'Copy to a new draft', 'duplicate-post' );
		$link   = '<a class="post-clone-link" href="' . \esc_url( $url ) . '">' . \esc_html( $link ) . '</a>';

		/**
		 * Filter on the clone link HTML.
		 *
		 * @param string $link The full HTML tag of the link.
		 * @param int    $ID   The ID of the post.
		 *
		 * @return string
		 */
		echo $before . \apply_filters( 'duplicate_post_clone_post_link', $link, $post->ID ) . $after; // phpcs:ignore WordPress.Security.EscapeOutput
	}
}
