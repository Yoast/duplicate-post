<?php

namespace Yoast\WP\Duplicate_Post\Tests\WP\Regression;

use WP_Error;
use WP_Post;

/**
 * Creates the posts that the tests about Rewrite & Republish start from.
 */
trait Stored_Rewrites {

	/**
	 * What WordPress told other code about saved posts since the test started to listen:
	 * the name of each hook, the post, its earlier status when the hook gives it, and its status.
	 *
	 * @var array<int, array{0: string, 1: int, 2: string|null, 3: string}>
	 */
	private $announced_saves = [];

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
	 * Gives a post a mark that does not name a rewrite copy of that post.
	 *
	 * @param WP_Post $original The post.
	 * @param string  $named    What the mark names: "no post", "an unrelated post" or "a rewrite copy of another post".
	 *
	 * @return int The ID that the mark names.
	 */
	protected function store_mark_that_names( WP_Post $original, $named ) {
		$named_id = 999_999;
		if ( $named === 'an unrelated post' ) {
			$named_id = self::factory()->post->create();
		}
		elseif ( $named === 'a rewrite copy of another post' ) {
			$named_id = $this->store_rewrite_copy_of( $this->create_original() )->ID;
		}

		\update_post_meta( $original->ID, '_dp_has_rewrite_republish_copy', $named_id );

		return $named_id;
	}

	/**
	 * Listens from now on to what WordPress tells other code about posts that are saved or published.
	 *
	 * @return void
	 */
	protected function listen_to_saves() {
		\add_action(
			'transition_post_status',
			function ( $new_status, $old_status, $post ) {
				$this->announced_saves[] = [ 'transition_post_status', $post->ID, $old_status, $new_status ];
			},
			10,
			3,
		);

		\add_action(
			'future_to_publish',
			function ( $post ) {
				$this->announced_saves[] = [ 'future_to_publish', $post->ID, null, $post->post_status ];
			},
		);

		foreach ( [ 'publish_post', 'publish_page', 'save_post', 'wp_after_insert_post' ] as $hook_name ) {
			\add_action(
				$hook_name,
				function ( $post_id, $post ) use ( $hook_name ) {
					$this->announced_saves[] = [ $hook_name, $post_id, null, $post->post_status ];
				},
				10,
				2,
			);
		}
	}

	/**
	 * Returns what WordPress told other code about one post since the test started to listen.
	 *
	 * @param int $post_id The post.
	 *
	 * @return array<int, array{0: string, 1: int, 2: string|null, 3: string}>
	 */
	protected function get_announced_saves_of( $post_id ) {
		$saves = [];
		foreach ( $this->announced_saves as $save ) {
			if ( $save[1] === $post_id ) {
				$saves[] = $save;
			}
		}

		return $saves;
	}

	/**
	 * Lets WordPress refuse every change of a post from now on.
	 *
	 * @param WP_Post $post The post.
	 *
	 * @return void
	 */
	protected function let_wordpress_refuse_to_store( WP_Post $post ) {
		\add_filter(
			'wp_insert_post_empty_content',
			static function ( $is_empty, $fields ) use ( $post ) {
				return ( $is_empty || (int) $fields['ID'] === $post->ID );
			},
			10,
			2,
		);
	}

	/**
	 * Lets WordPress answer with an error to every request of the REST API that saves a post and carries the field `refused_field`,
	 * after it stored the post.
	 *
	 * @return void
	 */
	protected function let_wordpress_refuse_a_field() {
		\add_action(
			'rest_api_init',
			static function () {
				$field = [
					'update_callback' => static function () {
						return new WP_Error( 'refused_field', 'The field is refused.', [ 'status' => 403 ] );
					},
					'schema'          => [ 'type' => 'string' ],
				];

				\register_rest_field( 'post', 'refused_field', $field );
			},
		);
	}

	/**
	 * Stores an earlier version of a post, the way WordPress does when a post is changed.
	 *
	 * @param WP_Post $post The post.
	 * @param string  $text The text of the post in that version.
	 *
	 * @return int The ID of the version.
	 */
	protected function store_revision( WP_Post $post, $text ) {
		return \_wp_put_post_revision( \array_merge( $post->to_array(), [ 'post_content' => $text ] ) );
	}

	/**
	 * Gives the rewrite copy the tags of the original before the republish, with the example of the developer documentation.
	 *
	 * @return void
	 */
	protected function keep_the_tags_of_the_original() {
		\add_action(
			'duplicate_post_before_republish',
			static function ( $copy, $original ) {
				$terms = \wp_get_object_terms( $original->ID, 'post_tag', [ 'fields' => 'ids' ] );
				\wp_set_object_terms( $copy->ID, $terms, 'post_tag' );
			},
			10,
			2,
		);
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
