<?php

namespace Yoast\WP\Duplicate_Post\Tests\WP\Regression;

use WP_Post;

/**
 * Creates the posts that the tests about Rewrite & Republish start from.
 */
trait Stored_Rewrites {

	/**
	 * Creates a post with a tag and a custom field, written by an editor.
	 *
	 * @param string $status    The status of the post.
	 * @param string $post_type The post type.
	 *
	 * @return WP_Post
	 */
	protected function create_original( $status = 'publish', $post_type = 'post' ) {
		$original = self::factory()->post->create_and_get(
			[
				'post_type'    => $post_type,
				'post_title'   => 'The original title',
				'post_content' => 'The original text.',
				'post_excerpt' => 'The original summary.',
				'post_status'  => $status,
				'post_name'    => 'the-original-address',
				'post_date'    => '2020-01-02 03:04:05',
				'post_author'  => self::factory()->user->create( [ 'role' => 'editor' ] ),
			],
		);

		\wp_set_object_terms( $original->ID, [ 'old' ], 'post_tag' );
		\update_post_meta( $original->ID, 'colour', 'green' );

		return $original;
	}

	/**
	 * Stores a rewrite copy of a post the way the plugin stores one: a post of its own, and the marks that tie the two together.
	 *
	 * @param WP_Post              $original The post that is being rewritten.
	 * @param array<string, mixed> $fields   The fields of the copy that differ from a draft with the title of the original.
	 *
	 * @return WP_Post The rewrite copy.
	 */
	protected function store_rewrite_copy_of( WP_Post $original, array $fields = [] ) {
		$copy = self::factory()->post->create_and_get(
			\array_merge(
				[
					'post_title'  => 'The original title',
					'post_status' => 'draft',
					'post_type'   => $original->post_type,
					'post_author' => $original->post_author,
				],
				$fields,
			),
		);

		\update_post_meta( $copy->ID, '_dp_original', $original->ID );
		\update_post_meta( $copy->ID, '_dp_is_rewrite_republish_copy', 1 );
		\update_post_meta( $copy->ID, '_dp_creation_date_gmt', \current_time( 'mysql', 1 ) );
		\update_post_meta( $original->ID, '_dp_has_rewrite_republish_copy', $copy->ID );

		return $copy;
	}

	/**
	 * Reads the custom fields that the plugin keeps for itself on a post.
	 *
	 * @param int $post_id The post.
	 *
	 * @return array<string, array<int, mixed>>
	 */
	protected function get_marks( $post_id ) {
		$marks = [];
		foreach ( \array_keys( \get_post_meta( $post_id ) ) as $name ) {
			if ( \strpos( $name, '_dp_' ) === 0 ) {
				$marks[ $name ] = \get_post_meta( $post_id, $name, false );
			}
		}

		\ksort( $marks, \SORT_STRING );

		return $marks;
	}
}
