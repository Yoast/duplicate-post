<?php

namespace Yoast\WP\Duplicate_Post\Tasks;

use WP_Error;
use WP_Post;
use Yoast\WP\Duplicate_Post\Post_Duplicator;

/**
 * Starts a Rewrite & Republish of a post for a caller that is not a screen of wp-admin.
 *
 * @internal This class is not part of the public surface of the plugin. It can change or go away in any release.
 */
class Rewrite_Task {

	/**
	 * The status of a REST answer for each error of a rewrite that is refused.
	 *
	 * @var array<string, int>
	 */
	private const STATUSES = [
		'duplicate_post_cannot_copy'           => 403,
		'duplicate_post_cannot_edit'           => 403,
		'duplicate_post_post_type_not_enabled' => 400,
		'duplicate_post_is_rewrite_copy'       => 400,
		'duplicate_post_not_published'         => 400,
		'duplicate_post_has_rewrite_copy'      => 409,
	];

	/**
	 * The class that makes the rewrite copy.
	 *
	 * @var Post_Duplicator
	 */
	private $post_duplicator;

	/**
	 * The task that describes the rewrite copy of a post.
	 *
	 * @var Info_Task
	 */
	private $info_task;

	/**
	 * Initializes the class.
	 *
	 * @param Post_Duplicator $post_duplicator The class that makes the rewrite copy.
	 * @param Info_Task       $info_task       The task that describes the rewrite copy of a post.
	 */
	public function __construct( Post_Duplicator $post_duplicator, Info_Task $info_task ) {
		$this->post_duplicator = $post_duplicator;
		$this->info_task       = $info_task;
	}

	/**
	 * Starts a Rewrite & Republish of a post.
	 *
	 * @param int $post_id The ID of the post.
	 *
	 * @return array<string, int|string|false|null>|WP_Error The rewrite copy that was made, or the reason for a refusal.
	 */
	public function run( $post_id ) {
		// For an empty value get_post() returns the post of the current page.
		$post = ( $post_id > 0 ) ? \get_post( $post_id ) : null;
		if ( ! $post instanceof WP_Post ) {
			return new WP_Error(
				'duplicate_post_post_not_found',
				\__( 'Post not found.', 'duplicate-post' ),
				[ 'status' => 404 ],
			);
		}

		$copy_id = $this->post_duplicator->create_rewrite_copy( $post );
		if ( \is_wp_error( $copy_id ) ) {
			return $this->describe_refusal( $copy_id, $post );
		}

		return [
			'id'          => $copy_id,
			'original_id' => $post->ID,
			'status'      => \get_post_status( $copy_id ),
			'edit_link'   => $this->get_edit_link( $copy_id ),
		];
	}

	/**
	 * Gives the error of a rewrite that was not started the status of a REST answer, and the description of a rewrite copy that exists already.
	 *
	 * @param WP_Error $error The error.
	 * @param WP_Post  $post  The post.
	 *
	 * @return WP_Error The error for the caller.
	 */
	private function describe_refusal( $error, WP_Post $post ) {
		$data = [ 'status' => ( self::STATUSES[ $error->get_error_code() ] ?? 500 ) ];

		if ( $error->get_error_code() === 'duplicate_post_has_rewrite_copy' ) {
			return $this->describe_existing_rewrite( $error, $data, $post );
		}

		$error->add_data( $data );

		return $error;
	}

	/**
	 * Adds to the refusal for a post that has a rewrite copy already what the user can know about that copy.
	 *
	 * @param WP_Error           $error The error.
	 * @param array<string, int> $data  The data of the error.
	 * @param WP_Post            $post  The post.
	 *
	 * @return WP_Error The error with the longer message, and with the description of the rewrite copy in its data.
	 */
	private function describe_existing_rewrite( $error, $data, WP_Post $post ) {
		$info         = $this->info_task->run( $post->ID );
		$rewrite_copy = ( \is_wp_error( $info ) ) ? null : $info['rewrite_copy'];
		$sentences    = [ $error->get_error_message() ];

		if ( $rewrite_copy !== null && $rewrite_copy['can_edit'] ) {
			/* translators: %d: the ID of the rewrite copy. */
			$sentences[] = \sprintf( \__( 'The ID of that copy is %d.', 'duplicate-post' ), $rewrite_copy['id'] );
		}

		if ( $rewrite_copy !== null && $rewrite_copy['status'] === 'trash' ) {
			$sentences[] = \__( 'That copy is in the trash: delete it permanently to start a new rewrite.', 'duplicate-post' );
		}

		$data['rewrite_copy'] = $rewrite_copy;

		return new WP_Error( $error->get_error_code(), \implode( ' ', $sentences ), $data );
	}

	/**
	 * Returns the link to edit a rewrite copy.
	 *
	 * @param int $copy_id The ID of the rewrite copy.
	 *
	 * @return string|null The link, or null when WordPress has no edit link for the user.
	 */
	private function get_edit_link( $copy_id ) {
		$link = \get_edit_post_link( $copy_id, 'raw' );

		return ( \is_string( $link ) && $link !== '' ) ? $link : null;
	}
}
