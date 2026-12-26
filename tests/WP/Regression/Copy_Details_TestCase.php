<?php

namespace Yoast\WP\Duplicate_Post\Tests\WP\Regression;

use WP_Error;
use WP_Post;
use WPDieException;

/**
 * Describes details of a copy that do not follow from one setting alone.
 *
 * Every case is one wp-admin request to a site that was prepared earlier: the settings,
 * the rights of the roles and the role of the user.
 *
 * The classes `Copy_Details_Function_Test` and `Copy_Details_Bulk_Test` run these tests: the first with the copies made
 * by the documented function, the second with the copies made by the bulk action "Clone".
 *
 * @coversNothing
 */
abstract class Copy_Details_TestCase extends Separate_Request_TestCase {

	/**
	 * What the plugin told or asked other code during the copy: the name of each hook and what it passed along.
	 *
	 * @var array<int, array<int, mixed>>
	 */
	private $announced = [];

	/**
	 * The files that WordPress finds when it downloads an attachment, by the address of the attachment.
	 *
	 * @var array<string, string>
	 */
	private $files_to_download = [];

	/**
	 * The role of the user who makes the request.
	 *
	 * @return string
	 */
	protected function get_user_role() {
		return ( $this->getProvidedData()[0]['role of the user'] ?? 'administrator' );
	}

	/**
	 * The rights that differ from those of an installed site.
	 *
	 * @return array<string, array<string, bool>>
	 */
	protected function get_changed_rights() {
		return ( $this->getProvidedData()[0]['rights'] ?? [] );
	}

	/**
	 * The settings that were changed before the request.
	 *
	 * @return array<string, mixed>
	 */
	protected function get_stored_settings() {
		return ( $this->getProvidedData()[0]['settings'] ?? [] );
	}

	/**
	 * Tests that the custom fields that belong to one post only are never copied.
	 *
	 * @return void
	 */
	public function test_fields_that_belong_to_one_post_are_left_out() {
		$original = self::factory()->post->create_and_get( [ 'post_status' => 'draft' ] );
		\update_post_meta( $original->ID, '_edit_lock', '1700000000:1' );
		\update_post_meta( $original->ID, '_edit_last', '1' );
		\update_post_meta( $original->ID, '_dp_is_rewrite_republish_copy', '1' );
		\update_post_meta( $original->ID, '_dp_has_rewrite_republish_copy', '999' );
		\update_post_meta( $original->ID, '_dp_original', '998' );
		\update_post_meta( $original->ID, '_other_plugin_field', 'kept' );

		$copy = \get_post( $this->copy_post_with_documented_function( $original ) );

		$this->assertSame(
			[
				'_dp_original'        => [ (string) $original->ID ],
				'_other_plugin_field' => [ 'kept' ],
			],
			$this->get_fields( $copy->ID ),
		);
	}

	/**
	 * Tests which author and which status a copy gets, for users with different rights.
	 *
	 * @dataProvider provide_users_with_different_rights
	 *
	 * @param array<string, mixed> $request         The request: who makes it and what is stored.
	 * @param string               $post_type       The post type of the published post that is copied. Someone else wrote it.
	 * @param string               $expected_author The author of the copy.
	 * @param string               $expected_status The status of the copy.
	 *
	 * @return void
	 */
	public function test_author_and_status_follow_the_rights_of_the_user( array $request, $post_type, $expected_author, $expected_status ) {
		$original = self::factory()->post->create_and_get(
			[
				'post_type'   => $post_type,
				'post_status' => 'publish',
				'post_author' => self::factory()->user->create( [ 'role' => 'editor' ] ),
			],
		);

		$copy = $this->copy( $original );

		$this->assertSame( $expected_author, ( $copy->post_author === $original->post_author ) ? 'of the original' : 'the user who copies' );
		$this->assertSame( $expected_status, $copy->post_status );
	}

	/**
	 * Provides users with different rights, with "Author" and "Status" ticked.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string, 2: string, 3: string}>
	 */
	public static function provide_users_with_different_rights() {
		$settings = [
			'duplicate_post_copyauthor' => '1',
			'duplicate_post_copystatus' => '1',
		];

		$author_who_edits_posts_of_others = [
			'role of the user' => 'author',
			'settings'         => $settings,
			'rights'           => [
				'author' => [
					'copy_posts'        => true,
					'edit_others_posts' => true,
				],
			],
		];

		return [
			'an administrator, a post' => [
				[ 'settings' => $settings ],
				'post',
				'of the original',
				'publish',
			],
			'an administrator, a page' => [
				[ 'settings' => $settings ],
				'page',
				'of the original',
				'publish',
			],
			'a user who may edit and publish posts but not pages, a post' => [
				$author_who_edits_posts_of_others,
				'post',
				'of the original',
				'publish',
			],
			'a user who may edit posts of others but not publish, a post' => [
				[
					'role of the user' => 'contributor',
					'settings'         => $settings,
					'rights'           => [
						'contributor' => [
							'copy_posts'           => true,
							'edit_others_posts'    => true,
							'edit_published_posts' => true,
						],
					],
				],
				'post',
				'of the original',
				'pending',
			],
		];
	}

	/**
	 * Tests which author and which status a copy gets when the rights for posts or for pages are not the rights of its post type.
	 *
	 * The bulk action asks for the rights of the post type of the copy. The documented function asks
	 * for the rights for pages when the post type can have child posts, and for the rights for posts otherwise.
	 *
	 * @dataProvider provide_post_types_with_other_rights
	 *
	 * @param array<string, mixed>                 $request  The request: who makes it and what is stored.
	 * @param array<string, string>                $original The post type and the status of the post that is copied. Someone else wrote it.
	 * @param array<string, array<string, string>> $expected The author and the status of the copy, by the way in which the copy is made.
	 *
	 * @return void
	 */
	public function test_author_and_status_follow_the_rights_of_the_post_type( array $request, array $original, array $expected ) {
		$this->register_post_types_with_other_rights();

		$post = self::factory()->post->create_and_get(
			( $original + [ 'post_author' => self::factory()->user->create( [ 'role' => 'editor' ] ) ] ),
		);
		$this->assertSame( $original['post_status'], $post->post_status );
		$this->assertTrue( \current_user_can( 'edit_post', $post->ID ) );

		$copy = $this->copy( $post );

		$this->assertSame(
			$expected[ $this->get_way_to_copy() ],
			[
				'author' => ( $copy->post_author === $post->post_author ) ? 'of the original' : 'the user who copies',
				'status' => $copy->post_status,
			],
		);
	}

	/**
	 * Provides users whose rights for a post type differ from their rights for posts or pages, with "Author" and "Status" ticked.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: array<string, string>, 2: array<string, array<string, string>>}>
	 */
	public static function provide_post_types_with_other_rights() {
		$settings = [
			'duplicate_post_copyauthor'    => '1',
			'duplicate_post_copystatus'    => '1',
			'duplicate_post_types_enabled' => [ 'post', 'page', 'dp_book', 'dp_chapter' ],
		];

		return [
			'a post type with rights of its own, a user who may publish posts but not posts of that type' => [
				[
					'role of the user' => 'author',
					'settings'         => $settings,
					'rights'           => [
						'author' => [
							'copy_posts'              => true,
							'edit_dp_books'           => true,
							'edit_others_dp_books'    => true,
							'edit_published_dp_books' => true,
						],
					],
				],
				[
					'post_type'   => 'dp_book',
					'post_status' => 'publish',
				],
				[
					'the documented function' => [
						'author' => 'the user who copies',
						'status' => 'publish',
					],
					'the bulk action'         => [
						'author' => 'of the original',
						'status' => 'pending',
					],
				],
			],
			'a post type with child posts and the rights for posts, a user who may publish posts but not pages' => [
				[
					'role of the user' => 'author',
					'settings'         => $settings,
					'rights'           => [
						'author' => [
							'copy_posts'        => true,
							'edit_others_posts' => true,
						],
					],
				],
				[
					'post_type'   => 'dp_chapter',
					'post_status' => 'publish',
				],
				[
					'the documented function' => [
						'author' => 'the user who copies',
						'status' => 'pending',
					],
					'the bulk action'         => [
						'author' => 'of the original',
						'status' => 'publish',
					],
				],
			],
			'a private post, a user who may not publish posts' => [
				[
					'role of the user' => 'contributor',
					'settings'         => $settings,
					'rights'           => [
						'contributor' => [
							'copy_posts'         => true,
							'edit_others_posts'  => true,
							'edit_private_posts' => true,
						],
					],
				],
				[
					'post_type'   => 'post',
					'post_status' => 'private',
				],
				[
					'the documented function' => [
						'author' => 'of the original',
						'status' => 'private',
					],
					'the bulk action'         => [
						'author' => 'of the original',
						'status' => 'pending',
					],
				],
			],
		];
	}

	/**
	 * Registers a post type with rights of its own, and a post type with child posts that has the rights for posts.
	 *
	 * @return void
	 */
	private function register_post_types_with_other_rights() {
		\register_post_type(
			'dp_book',
			[
				'public'          => true,
				'capability_type' => 'dp_book',
				'map_meta_cap'    => true,
			],
		);
		\register_post_type(
			'dp_chapter',
			[
				'public'       => true,
				'hierarchical' => true,
			],
		);
	}

	/**
	 * Tests that a logged-in user gets no copy of a post that the user may not edit.
	 *
	 * @dataProvider provide_users_who_may_not_edit_the_post
	 *
	 * @param array<string, mixed> $request   The request: who makes it and what is stored.
	 * @param string               $post_type The post type of the published post. Someone else wrote it.
	 *
	 * @return void
	 */
	public function test_post_that_the_user_may_not_edit_is_not_copied( array $request, $post_type ) {
		$original = self::factory()->post->create_and_get(
			[
				'post_type'   => $post_type,
				'post_status' => 'publish',
				'post_author' => self::factory()->user->create( [ 'role' => 'editor' ] ),
			],
		);

		$this->assertFalse( \current_user_can( 'edit_post', $original->ID ) );

		$posts_before = $this->count_all_posts();

		$refusal = '';
		try {
			$this->copy_post_with_documented_function( $original );
		} catch ( WPDieException $exception ) {
			$refusal = $exception->getMessage();
		}

		$this->assertSame( 'You aren&#039;t allowed to duplicate this post', $refusal );
		$this->assertSame( $posts_before, $this->count_all_posts() );
	}

	/**
	 * Provides users who may copy, and a post type of which they may not edit the posts of others.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function provide_users_who_may_not_edit_the_post() {
		return [
			'a user who may edit posts of others but not pages, a page' => [
				[
					'role of the user' => 'author',
					'rights'           => [
						'author' => [
							'copy_posts'        => true,
							'edit_others_posts' => true,
						],
					],
				],
				'page',
			],
			'a user who may edit only their own posts, a post' => [
				[
					'role of the user' => 'contributor',
					'rights'           => [
						'contributor' => [ 'copy_posts' => true ],
					],
				],
				'post',
			],
		];
	}

	/**
	 * Tests that the copy of a scheduled post waits for review when the user may not publish, and stays scheduled otherwise.
	 *
	 * @dataProvider provide_users_who_copy_a_scheduled_post
	 *
	 * @param array<string, mixed> $request         The request: who makes it and what is stored.
	 * @param string               $expected_status The status of the copy.
	 *
	 * @return void
	 */
	public function test_copy_of_a_scheduled_post_follows_the_rights_of_the_user( array $request, $expected_status ) {
		$moment   = \gmdate( 'Y-m-d H:i:s', ( \time() + \DAY_IN_SECONDS ) );
		$original = self::factory()->post->create_and_get(
			[
				'post_status'   => 'future',
				'post_date'     => \get_date_from_gmt( $moment ),
				'post_date_gmt' => $moment,
				'post_author'   => self::factory()->user->create( [ 'role' => 'editor' ] ),
			],
		);

		$this->assertSame( 'future', $original->post_status );

		$copy = $this->copy( $original );

		$this->assertSame( $expected_status, $copy->post_status );
		$this->assertSame( $original->post_date, $copy->post_date );
	}

	/**
	 * Provides users who copy a scheduled post, with "Status" and "Date" ticked.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function provide_users_who_copy_a_scheduled_post() {
		$settings = [
			'duplicate_post_copystatus' => '1',
			'duplicate_post_copydate'   => '1',
		];

		return [
			'an administrator'                 => [ [ 'settings' => $settings ], 'future' ],
			'a user who may not publish posts' => [
				[
					'role of the user' => 'contributor',
					'settings'         => $settings,
					'rights'           => [
						'contributor' => [
							'copy_posts'           => true,
							'edit_others_posts'    => true,
							'edit_published_posts' => true,
						],
					],
				],
				'pending',
			],
		];
	}

	/**
	 * Tests that the copies of the pages under a page get the status that other code asks for the copy.
	 *
	 * @dataProvider provide_statuses_that_other_code_asks_for
	 *
	 * @param array<string, mixed> $request         The request: what is stored.
	 * @param string               $status          The status that the other code asks for, or an empty text.
	 * @param string               $expected_status The status of the copy and of the copy of the page under it.
	 *
	 * @return void
	 */
	public function test_copied_children_get_the_status_that_other_code_asks_for( array $request, $status, $expected_status ) {
		$parent = self::factory()->post->create_and_get( [ 'post_type' => 'page' ] );
		self::factory()->post->create(
			[
				'post_type'   => 'page',
				'post_parent' => $parent->ID,
			],
		);

		$copy_id = $this->copy_post( $parent, $status );

		$this->assertIsInt( $copy_id );

		$children = \get_posts(
			[
				'post_type'   => 'page',
				'post_status' => 'any',
				'post_parent' => $copy_id,
			],
		);

		$this->assertCount( 1, $children );
		$this->assertSame( $expected_status, \get_post( $copy_id )->post_status );
		$this->assertSame( $expected_status, $children[0]->post_status );
	}

	/**
	 * Tests the status of the copy of a page under a page, when that page has a password and the copy does not get it.
	 *
	 * The bulk action does not publish a copy that lost the password of its original. The documented function does.
	 *
	 * @dataProvider provide_status_and_children_ticked
	 *
	 * @param array<string, mixed>  $request  The request: what is stored.
	 * @param array<string, string> $expected The status of the copy of the page under the page, by the way in which the copy is made.
	 *
	 * @return void
	 */
	public function test_copied_child_that_loses_its_password_is_not_published( array $request, array $expected ) {
		$parent = self::factory()->post->create_and_get( [ 'post_type' => 'page' ] );
		self::factory()->post->create(
			[
				'post_type'     => 'page',
				'post_parent'   => $parent->ID,
				'post_password' => 'secret',
			],
		);

		$copy     = $this->copy( $parent );
		$children = \get_posts(
			[
				'post_type'   => 'page',
				'post_status' => 'any',
				'post_parent' => $copy->ID,
			],
		);

		$this->assertSame( 'publish', $copy->post_status );
		$this->assertCount( 1, $children );
		$this->assertSame( '', $children[0]->post_password );
		$this->assertSame( $expected[ $this->get_way_to_copy() ], $children[0]->post_status );
	}

	/**
	 * Provides a site with "Status" and "Children" ticked, and the status of the copy of a child that loses its password.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: array<string, string>}>
	 */
	public static function provide_status_and_children_ticked() {
		return [
			'"Status" and "Children" ticked, "Password" not ticked' => [
				[
					'settings' => [
						'duplicate_post_copystatus'   => '1',
						'duplicate_post_copychildren' => '1',
					],
				],
				[
					'the documented function' => 'publish',
					'the bulk action'         => 'draft',
				],
			],
		];
	}

	/**
	 * Tests that every page under a page is copied along, also when there are more of them than WordPress lists by default.
	 *
	 * @dataProvider provide_children_ticked
	 *
	 * @param array<string, mixed> $request The request: what is stored.
	 *
	 * @return void
	 */
	public function test_every_child_is_copied_along( array $request ) {
		$this->assertSame( $request['settings']['duplicate_post_copychildren'], \get_option( 'duplicate_post_copychildren' ) );

		$parent = self::factory()->post->create_and_get( [ 'post_type' => 'page' ] );
		$titles = [ 'Child 1', 'Child 2', 'Child 3', 'Child 4', 'Child 5', 'Child 6' ];

		foreach ( $titles as $title ) {
			self::factory()->post->create(
				[
					'post_type'   => 'page',
					'post_title'  => $title,
					'post_parent' => $parent->ID,
				],
			);
		}

		$copy_id = $this->copy_post( $parent );

		$this->assertIsInt( $copy_id );

		$copied = \get_posts(
			[
				'post_type'   => 'page',
				'post_status' => 'any',
				'post_parent' => $copy_id,
				'numberposts' => -1,
				'orderby'     => 'title',
				'order'       => 'ASC',
			],
		);

		$this->assertSame( $titles, \wp_list_pluck( $copied, 'post_title' ) );
	}

	/**
	 * Provides a site with "Children" ticked.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function provide_children_ticked() {
		return [
			'"Children" ticked' => [ [ 'settings' => [ 'duplicate_post_copychildren' => '1' ] ] ],
		];
	}

	/**
	 * Provides the statuses that other code asks for, with "Children" and "Status" ticked.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string, 2: string}>
	 */
	public static function provide_statuses_that_other_code_asks_for() {
		$request = [
			'settings' => [
				'duplicate_post_copychildren' => '1',
				'duplicate_post_copystatus'   => '1',
			],
		];

		return [
			'the other code asks for "pending"'  => [ $request, 'pending', 'pending' ],
			'the other code asks for no status'  => [ $request, '', 'publish' ],
		];
	}

	/**
	 * Tests that the values inside a custom field keep their kind: numbers, yes and no, nothing, texts and objects.
	 *
	 * @return void
	 */
	public function test_values_inside_a_custom_field_keep_their_kind() {
		$original = self::factory()->post->create_and_get( [ 'post_status' => 'draft' ] );
		$value    = [
			'number'  => 5,
			'decimal' => 1.5,
			'yes'     => true,
			'no'      => false,
			'nothing' => null,
			'text'    => 'A text with "quotes", an apostrophe (it\'s) and a \\ in it',
			'object'  => (object) [
				'number' => 7,
				'list'   => [ 1, 2 ],
			],
			'list'    => [ 1, [ 'deep' => false ] ],
		];

		\update_post_meta( $original->ID, 'nested', \wp_slash( $value ) );

		$this->assertSame( \maybe_serialize( $value ), \maybe_serialize( \get_post_meta( $original->ID, 'nested', true ) ) );

		$copy = $this->copy( $original );

		$this->assertSame( \maybe_serialize( $value ), \maybe_serialize( \get_post_meta( $copy->ID, 'nested', true ) ) );
	}

	/**
	 * Tests that the format is copied for a post type that supports formats but is not tied to the list of formats.
	 *
	 * @dataProvider provide_post_type_with_formats
	 *
	 * @param array<string, mixed> $request The request: what is stored.
	 * @param string               $format  The format of the post, as WordPress stores it.
	 *
	 * @return void
	 */
	public function test_format_is_copied_for_a_post_type_that_only_supports_formats( array $request, $format ) {
		\register_post_type(
			'dp_note',
			[
				'public'   => true,
				'supports' => [ 'title', 'editor', 'post-formats' ],
			],
		);

		$this->assertNotContains( 'post_format', \get_object_taxonomies( 'dp_note' ) );

		$original = self::factory()->post->create_and_get( [ 'post_type' => 'dp_note' ] );
		\wp_set_object_terms( $original->ID, $format, 'post_format' );

		$copy = $this->copy( $original );

		$this->assertSame( [ $format ], \wp_get_object_terms( $copy->ID, 'post_format', [ 'fields' => 'slugs' ] ) );
	}

	/**
	 * Provides a site on which posts of another post type can be copied.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function provide_post_type_with_formats() {
		return [
			'a post with the format "Aside"' => [
				[
					'settings' => [ 'duplicate_post_types_enabled' => [ 'post', 'page', 'dp_note' ] ],
				],
				'post-format-aside',
			],
		];
	}

	/**
	 * Tests that the terms of a taxonomy that keeps the order of its terms have the same order on the copy.
	 *
	 * @return void
	 */
	public function test_terms_keep_their_order_in_a_taxonomy_that_keeps_an_order() {
		\register_taxonomy( 'dp_step', 'post', [ 'sort' => true ] );

		foreach ( [ 'apple', 'mango', 'zebra' ] as $name ) {
			\wp_insert_term( $name, 'dp_step' );
		}

		$original = self::factory()->post->create_and_get();
		$order    = [ 'mango', 'zebra', 'apple' ];
		$read     = [
			'orderby' => 'term_order',
			'fields'  => 'slugs',
		];

		\wp_set_object_terms( $original->ID, $order, 'dp_step' );

		$this->assertSame( $order, \wp_get_object_terms( $original->ID, 'dp_step', $read ) );

		$copy = $this->copy( $original );

		$this->assertSame( $order, \wp_get_object_terms( $copy->ID, 'dp_step', $read ) );
	}

	/**
	 * Tests that a copied comment keeps who wrote it and what it answers, and gets the date its setting asks for.
	 *
	 * @dataProvider provide_settings_for_comments
	 *
	 * @param array<string, mixed> $request       The request: what is stored.
	 * @param string               $expected_date The date of the copied comments.
	 *
	 * @return void
	 */
	public function test_copied_comment_keeps_its_details( array $request, $expected_date ) {
		$original = self::factory()->post->create_and_get();
		$writer   = self::factory()->user->create( [ 'role' => 'subscriber' ] );

		$first_id = self::factory()->comment->create(
			[
				'comment_post_ID'      => $original->ID,
				'comment_content'      => 'The first comment',
				'comment_author'       => 'A reader',
				'comment_author_email' => 'reader@example.org',
				'comment_author_url'   => 'https://example.org/reader',
				'comment_author_IP'    => '192.0.2.1',
				'comment_agent'        => 'A browser',
				'comment_approved'     => '0',
				'comment_date'         => '2020-02-01 10:00:00',
				'user_id'              => $writer,
			],
		);
		self::factory()->comment->create(
			[
				'comment_post_ID' => $original->ID,
				'comment_content' => 'The answer',
				'comment_parent'  => $first_id,
				'comment_date'    => '2020-02-02 10:00:00',
			],
		);

		$copy     = $this->copy( $original );
		$comments = \get_comments(
			[
				'post_id' => $copy->ID,
				'orderby' => 'comment_ID',
				'order'   => 'ASC',
				'status'  => 'all',
			],
		);

		$this->assertCount( 2, $comments );
		$this->assertSame(
			[
				'content'  => 'The first comment',
				'author'   => 'A reader',
				'email'    => 'reader@example.org',
				'website'  => 'https://example.org/reader',
				'IP'       => '192.0.2.1',
				'browser'  => 'A browser',
				'approved' => '0',
				'user'     => (string) $writer,
				'answers'  => '0',
			],
			[
				'content'  => $comments[0]->comment_content,
				'author'   => $comments[0]->comment_author,
				'email'    => $comments[0]->comment_author_email,
				'website'  => $comments[0]->comment_author_url,
				'IP'       => $comments[0]->comment_author_IP,
				'browser'  => $comments[0]->comment_agent,
				'approved' => $comments[0]->comment_approved,
				'user'     => $comments[0]->user_id,
				'answers'  => $comments[0]->comment_parent,
			],
		);
		$this->assertSame( 'The answer', $comments[1]->comment_content );
		$this->assertSame( $comments[0]->comment_ID, $comments[1]->comment_parent );

		if ( $expected_date === 'of the original' ) {
			$this->assertSame( '2020-02-01 10:00:00', $comments[0]->comment_date );
			$this->assertSame( '2020-02-02 10:00:00', $comments[1]->comment_date );
			$this->assertSame( \get_gmt_from_date( '2020-02-01 10:00:00' ), $comments[0]->comment_date_gmt );

			return;
		}

		$this->assertLessThan( ( 5 * \MINUTE_IN_SECONDS ), \abs( \time() - \strtotime( $comments[0]->comment_date_gmt . ' GMT' ) ) );
	}

	/**
	 * Provides the settings that decide the date of a copied comment.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function provide_settings_for_comments() {
		return [
			'"Comments" ticked' => [
				[
					'settings' => [ 'duplicate_post_copycomments' => '1' ],
				],
				'the moment of the copy',
			],
			'"Comments" and "Date" ticked' => [
				[
					'settings' => [
						'duplicate_post_copycomments' => '1',
						'duplicate_post_copydate'     => '1',
					],
				],
				'of the original',
			],
		];
	}

	/**
	 * Tests that a copied attachment is a file of its own with the same contents and the same texts.
	 *
	 * @dataProvider provide_settings_for_attachments
	 *
	 * @param array<string, mixed> $request              The request: what is stored.
	 * @param bool                 $is_download_possible Whether WordPress can download the file of the attachment.
	 * @param string               $featured_image       The featured image that is expected for the copy.
	 *
	 * @return void
	 */
	public function test_copied_attachment_is_a_file_of_its_own( array $request, $is_download_possible, $featured_image ) {
		$original      = self::factory()->post->create_and_get();
		$attachment_id = $this->attach_image_to( $original->ID, 'test-image.jpg', '2020-03-01 10:00:00', $is_download_possible );

		\wp_update_post(
			\wp_slash(
				[
					'ID'           => $attachment_id,
					'post_title'   => 'The attached image, with a \\ sign',
					'post_excerpt' => 'The caption, with a \\ sign',
					'post_content' => 'The description, with a \\ sign',
					'post_author'  => self::factory()->user->create( [ 'role' => 'editor' ] ),
				],
			),
		);
		\update_post_meta( $attachment_id, '_wp_attachment_image_alt', \wp_slash( 'The text for screen readers, with a \\ sign' ) );
		\update_post_meta( $original->ID, '_thumbnail_id', $attachment_id );

		$copy        = $this->copy( $original );
		$attachments = $this->get_attachments_of( $copy->ID );

		if ( ! $is_download_possible ) {
			$this->assertSame( [], $attachments );
			$this->assertSame( (string) $attachment_id, \get_post_meta( $copy->ID, '_thumbnail_id', true ), 'The copy lost its featured image.' );

			return;
		}

		$this->assertCount( 1, $attachments );

		$file          = \get_attached_file( $attachments[0]->ID );
		$original_file = \get_attached_file( $attachment_id );
		$images        = [
			'none'             => '',
			'of the original'  => (string) $attachment_id,
			'the copied image' => (string) $attachments[0]->ID,
		];

		$this->assertSame(
			[
				'title'                   => 'The attached image, with a \\ sign',
				'caption'                 => 'The caption, with a \\ sign',
				'description'             => 'The description, with a \\ sign',
				'text for screen readers' => 'The text for screen readers, with a \\ sign',
				'author'                  => \get_current_user_id(),
				'has the same contents'   => true,
				'is another file'         => true,
				'featured image'          => $images[ $featured_image ],
			],
			[
				'title'                   => $attachments[0]->post_title,
				'caption'                 => $attachments[0]->post_excerpt,
				'description'             => $attachments[0]->post_content,
				'text for screen readers' => \get_post_meta( $attachments[0]->ID, '_wp_attachment_image_alt', true ),
				'author'                  => (int) $attachments[0]->post_author,
				'has the same contents'   => ( \hash_file( 'sha256', $file ) === \hash_file( 'sha256', $original_file ) ),
				'is another file'         => ( $file !== $original_file ),
				'featured image'          => (string) \get_post_meta( $copy->ID, '_thumbnail_id', true ),
			],
		);
	}

	/**
	 * Provides the settings for a copy with attachments, whether the download works, and the featured image of the copy.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: bool, 2: string}>
	 */
	public static function provide_settings_for_attachments() {
		$request = [
			'settings' => [ 'duplicate_post_copyattachments' => '1' ],
		];

		return [
			'the file of the attachment can be downloaded' => [ $request, true, 'the copied image' ],
			'the download fails: the copy is made without the attachment' => [ $request, false, 'of the original' ],
			'"Featured image" not ticked: the attachment is copied, the copy has no featured image' => [
				[
					'settings' => [
						'duplicate_post_copyattachments' => '1',
						'duplicate_post_copythumbnail'   => '0',
					],
				],
				true,
				'none',
			],
		];
	}

	/**
	 * Tests that the attachments are copied only for a user who may upload files.
	 * The documented function copies them for every user.
	 *
	 * @dataProvider provide_users_with_and_without_the_right_to_upload
	 *
	 * @param array<string, mixed> $request  The request: who makes it and what is stored.
	 * @param array<string, int>   $expected The number of attachments of the copy, for each way to copy.
	 *
	 * @return void
	 */
	public function test_attachments_are_copied_only_for_a_user_who_may_upload_files( array $request, array $expected ) {
		$original = self::factory()->post->create_and_get(
			[
				'post_status' => 'draft',
				'post_author' => \get_current_user_id(),
			],
		);
		$this->attach_image_to( $original->ID, 'test-image.jpg', '2020-03-01 10:00:00', true );

		$copy = $this->copy( $original );

		$this->assertCount( $expected[ $this->get_way_to_copy() ], $this->get_attachments_of( $copy->ID ) );
	}

	/**
	 * Provides a user who may not upload files and a user who may, each with the number of attachments of the copy.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: array<string, int>}>
	 */
	public static function provide_users_with_and_without_the_right_to_upload() {
		$settings = [ 'duplicate_post_copyattachments' => '1' ];

		return [
			'a contributor who may copy posts: may not upload files' => [
				[
					'role of the user' => 'contributor',
					'rights'           => [
						'contributor' => [ 'copy_posts' => true ],
					],
					'settings'         => $settings,
				],
				[
					'the documented function' => 1,
					'the bulk action'         => 0,
				],
			],
			'an author who may copy posts: may upload files' => [
				[
					'role of the user' => 'author',
					'rights'           => [
						'author' => [ 'copy_posts' => true ],
					],
					'settings'         => $settings,
				],
				[
					'the documented function' => 1,
					'the bulk action'         => 1,
				],
			],
		];
	}

	/**
	 * Tests that an attachment whose file cannot be downloaded does not keep the other attachments out of the copy.
	 *
	 * @dataProvider provide_the_attachment_that_fails
	 *
	 * @param array<string, mixed> $request The request: what is stored.
	 * @param string               $failing The attachment whose file cannot be downloaded.
	 * @param string               $copied  The attachment that is expected in the copy.
	 *
	 * @return void
	 */
	public function test_failed_download_does_not_stop_the_other_attachments( array $request, $failing, $copied ) {
		$original = self::factory()->post->create_and_get();
		$attached = [
			'the newer one' => $this->attach_image_to( $original->ID, 'test-image.jpg', '2020-03-02 10:00:00', ( $failing !== 'the newer one' ) ),
			'the older one' => $this->attach_image_to( $original->ID, 'canola.jpg', '2020-03-01 10:00:00', ( $failing !== 'the older one' ) ),
		];

		$copy        = $this->copy( $original );
		$attachments = $this->get_attachments_of( $copy->ID );

		$this->assertCount( 1, $attachments );
		$this->assertSame( \get_post( $attached[ $copied ] )->post_title, $attachments[0]->post_title );
		$this->assertSame(
			\hash_file( 'sha256', \get_attached_file( $attached[ $copied ] ) ),
			\hash_file( 'sha256', \get_attached_file( $attachments[0]->ID ) ),
		);
	}

	/**
	 * Tests that every attachment of a post is copied along, also when there are more of them than WordPress lists by default.
	 *
	 * @dataProvider provide_attachments_ticked
	 *
	 * @param array<string, mixed> $request The request: what is stored.
	 *
	 * @return void
	 */
	public function test_every_attachment_is_copied_along( array $request ) {
		$this->assertSame( $request['settings']['duplicate_post_copyattachments'], \get_option( 'duplicate_post_copyattachments' ) );

		$original = self::factory()->post->create_and_get();
		$titles   = [ 'Image 1', 'Image 2', 'Image 3', 'Image 4', 'Image 5', 'Image 6' ];

		foreach ( $titles as $number => $title ) {
			\wp_update_post(
				[
					'ID'         => $this->attach_image_to( $original->ID, 'test-image.jpg', '2020-03-0' . ( $number + 1 ) . ' 10:00:00', true ),
					'post_title' => $title,
				],
			);
		}

		$copied = \wp_list_pluck( $this->get_attachments_of( $this->copy( $original )->ID ), 'post_title' );
		\sort( $copied, \SORT_STRING );

		$this->assertSame( $titles, $copied );
	}

	/**
	 * Provides a site with "Attachments" ticked.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function provide_attachments_ticked() {
		return [
			'"Attachments" ticked' => [ [ 'settings' => [ 'duplicate_post_copyattachments' => '1' ] ] ],
		];
	}

	/**
	 * Provides which of two attachments cannot be downloaded.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string, 2: string}>
	 */
	public static function provide_the_attachment_that_fails() {
		$request = [
			'settings' => [ 'duplicate_post_copyattachments' => '1' ],
		];

		return [
			'the newer attachment fails' => [ $request, 'the newer one', 'the older one' ],
			'the older attachment fails' => [ $request, 'the older one', 'the newer one' ],
		];
	}

	/**
	 * Attaches an image from the test files of WordPress to a post.
	 *
	 * @param int    $post_id              The post.
	 * @param string $image                The name of the image file.
	 * @param string $date                 The date of the attachment.
	 * @param bool   $is_download_possible Whether WordPress can download the file of the attachment.
	 *
	 * @return int The ID of the attachment.
	 */
	private function attach_image_to( $post_id, $image, $date, $is_download_possible ) {
		$attachment_id = self::factory()->attachment->create_upload_object( \DIR_TESTDATA . '/images/' . $image, $post_id );

		\wp_update_post(
			[
				'ID'            => $attachment_id,
				'post_date'     => $date,
				'post_date_gmt' => \get_gmt_from_date( $date ),
			],
		);

		if ( $is_download_possible ) {
			$this->files_to_download[ \wp_get_attachment_url( $attachment_id ) ] = \get_attached_file( $attachment_id );
		}

		if ( ! \has_filter( 'pre_http_request', [ $this, 'answer_with_the_attached_file' ] ) ) {
			\add_filter( 'pre_http_request', [ $this, 'answer_with_the_attached_file' ], 10, 3 );
		}

		return $attachment_id;
	}

	/**
	 * Reads the attachments of a post.
	 *
	 * @param int $post_id The post.
	 *
	 * @return array<int, WP_Post>
	 */
	private function get_attachments_of( $post_id ) {
		return \get_posts(
			[
				'post_parent' => $post_id,
				'post_type'   => 'attachment',
				'post_status' => 'any',
				'numberposts' => -1,
			],
		);
	}

	/**
	 * Answers the download of an attached file without the internet.
	 *
	 * @param mixed                $response    The answer so far.
	 * @param array<string, mixed> $parsed_args The request.
	 * @param string               $address     The address that is asked for.
	 *
	 * @return mixed The answer: the file when it can be downloaded, otherwise the answer so far.
	 */
	public function answer_with_the_attached_file( $response, $parsed_args, $address ) {
		if ( empty( $parsed_args['filename'] ) || ! isset( $this->files_to_download[ $address ] ) ) {
			return $response;
		}

		\copy( $this->files_to_download[ $address ], $parsed_args['filename'] );

		return [
			'headers'  => [],
			'body'     => '',
			'response' => [
				'code'    => 200,
				'message' => 'OK',
			],
			'cookies'  => [],
			'filename' => $parsed_args['filename'],
		];
	}

	/**
	 * Tests what the plugin tells and asks other code during a copy, in which order, and what it passes along.
	 *
	 * @return void
	 */
	public function test_other_code_is_told_about_every_step_of_a_copy() {
		$original = self::factory()->post->create_and_get( [ 'post_title' => 'The original title' ] );
		$parent   = self::factory()->post->create();

		$this->listen_to_the_copy();
		$this->setExpectedDeprecated( 'dp_duplicate_post' );

		$copy_id = $this->copy_post( $original, 'pending', $parent );

		$this->assertIsInt( $copy_id );
		$this->assertSame(
			[
				[ 'duplicate_post_pre_copy', $original->ID, 'pending', $parent ],
				[ 'duplicate_post_allow', true, $original->ID, 'pending', $parent ],
				[ 'duplicate_post_new_post', 'The original title', $original->ID ],
				[ 'duplicate_post_after_duplicated', $copy_id, $original->ID, 'pending', 'post' ],
				[ 'dp_duplicate_post', $copy_id, $original->ID, 'pending' ],
				[ 'duplicate_post_post_copy', $copy_id, $original->ID, 'pending', $parent ],
			],
			$this->announced,
		);
		$this->assertSame( $parent, \get_post( $copy_id )->post_parent );
	}

	/**
	 * Tests that other code is still told that the copy ended when WordPress refused to store it.
	 *
	 * @return void
	 */
	public function test_other_code_is_told_about_a_copy_that_failed() {
		$original     = self::factory()->post->create_and_get( [ 'post_title' => 'The original title' ] );
		$posts_before = \array_sum( (array) \wp_count_posts( 'post' ) );

		$this->listen_to_the_copy();
		\add_filter( 'wp_insert_post_empty_content', '__return_true' );

		$result = $this->copy_post_with_documented_function( $original );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( $posts_before, \array_sum( (array) \wp_count_posts( 'post' ) ) );
		$this->assertSame(
			[
				[ 'duplicate_post_pre_copy', $original->ID, '', '' ],
				[ 'duplicate_post_allow', true, $original->ID, '', '' ],
				[ 'duplicate_post_new_post', 'The original title', $original->ID ],
				[ 'duplicate_post_post_copy', 'an error', $original->ID, '', '' ],
			],
			$this->announced,
		);
	}

	/**
	 * Tests that other code is told about the copy of a page with the old hook for pages.
	 *
	 * @return void
	 */
	public function test_other_code_is_told_about_the_copy_of_a_page() {
		$original = self::factory()->post->create_and_get(
			[
				'post_type'  => 'page',
				'post_title' => 'The original title',
			],
		);

		$this->listen_to_the_copy();
		$this->setExpectedDeprecated( 'dp_duplicate_page' );

		$copy_id = $this->copy_post( $original );

		$this->assertIsInt( $copy_id );
		$this->assertSame(
			[
				[ 'duplicate_post_pre_copy', $original->ID, '', '' ],
				[ 'duplicate_post_allow', true, $original->ID, '', '' ],
				[ 'duplicate_post_new_post', 'The original title', $original->ID ],
				[ 'duplicate_post_after_duplicated', $copy_id, $original->ID, '', 'page' ],
				[ 'dp_duplicate_page', $copy_id, $original->ID, '' ],
				[ 'duplicate_post_post_copy', $copy_id, $original->ID, '', '' ],
			],
			$this->announced,
		);
	}

	/**
	 * Tests what the plugin tells and asks other code when a page is copied together with the page under it, and in which order.
	 *
	 * @dataProvider provide_children_ticked
	 *
	 * @param array<string, mixed> $request The request: what is stored.
	 *
	 * @return void
	 */
	public function test_other_code_is_told_about_the_copy_of_a_page_with_a_child( array $request ) {
		$this->assertSame( $request['settings']['duplicate_post_copychildren'], \get_option( 'duplicate_post_copychildren' ) );

		$parent = self::factory()->post->create_and_get(
			[
				'post_type'  => 'page',
				'post_title' => 'The parent',
			],
		);
		$child  = self::factory()->post->create_and_get(
			[
				'post_type'   => 'page',
				'post_title'  => 'The child',
				'post_parent' => $parent->ID,
			],
		);

		$this->listen_to_the_copy();
		$this->setExpectedDeprecated( 'dp_duplicate_page' );

		$copy_id = $this->copy_post( $parent );

		$this->assertIsInt( $copy_id );

		$copied_children = \get_posts(
			[
				'post_type'   => 'page',
				'post_status' => 'any',
				'post_parent' => $copy_id,
				'fields'      => 'ids',
			],
		);

		$this->assertCount( 1, $copied_children );
		$this->assertSame(
			[
				[ 'duplicate_post_pre_copy', $parent->ID, '', '' ],
				[ 'duplicate_post_allow', true, $parent->ID, '', '' ],
				[ 'duplicate_post_new_post', 'The parent', $parent->ID ],
				[ 'duplicate_post_pre_copy', $child->ID, '', $copy_id ],
				[ 'duplicate_post_allow', true, $child->ID, '', $copy_id ],
				[ 'duplicate_post_new_post', 'The child', $child->ID ],
				[ 'duplicate_post_after_duplicated', $copied_children[0], $child->ID, '', 'page' ],
				[ 'dp_duplicate_page', $copied_children[0], $child->ID, '' ],
				[ 'duplicate_post_post_copy', $copied_children[0], $child->ID, '', $copy_id ],
				[ 'duplicate_post_after_duplicated', $copy_id, $parent->ID, '', 'page' ],
				[ 'dp_duplicate_page', $copy_id, $parent->ID, '' ],
				[ 'duplicate_post_post_copy', $copy_id, $parent->ID, '', '' ],
			],
			$this->announced,
		);
	}

	/**
	 * Tests that no copy is made when other code refuses it, or when the post type is not enabled, and that an attachment is always copied.
	 *
	 * @dataProvider provide_copies_that_can_be_refused
	 *
	 * @param array<string, mixed> $request                  The request: what is stored.
	 * @param string               $post_type                The post type of the post that is copied.
	 * @param bool                 $is_refused_by_other_code Whether other code refuses the copy.
	 * @param bool                 $is_copy_made             Whether a copy is made.
	 *
	 * @return void
	 */
	public function test_copy_is_refused_by_other_code_or_for_a_post_type_that_is_not_enabled( array $request, $post_type, $is_refused_by_other_code, $is_copy_made ) {
		$original     = self::factory()->post->create_and_get( [ 'post_type' => $post_type ] );
		$posts_before = $this->count_all_posts();

		if ( $is_refused_by_other_code ) {
			\add_filter( 'duplicate_post_allow', '__return_false' );
		}

		$was_refused = false;
		try {
			$this->copy_post_with_documented_function( $original );
		} catch ( WPDieException $refusal ) {
			$was_refused = true;
		}

		$this->assertSame( ! $is_copy_made, $was_refused );
		$this->assertSame( ( $is_copy_made ) ? ( $posts_before + 1 ) : $posts_before, $this->count_all_posts() );
	}

	/**
	 * Provides the copies that other code or the settings can refuse.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string, 2: bool, 3: bool}>
	 */
	public static function provide_copies_that_can_be_refused() {
		$only_pages = [
			'settings' => [ 'duplicate_post_types_enabled' => [ 'page' ] ],
		];

		return [
			'a post, nothing refuses'                      => [ [], 'post', false, true ],
			'a post, other code refuses'                   => [ [], 'post', true, false ],
			'a post, on a site that only copies pages'     => [ $only_pages, 'post', false, false ],
			'an attachment, on a site that only copies pages' => [ $only_pages, 'attachment', false, true ],
		];
	}

	/**
	 * Tests that other code can change the copy before it is stored.
	 *
	 * @return void
	 */
	public function test_other_code_can_change_the_copy_before_it_is_stored() {
		$original = self::factory()->post->create_and_get( [ 'post_title' => 'The original title' ] );

		\add_filter(
			'duplicate_post_new_post',
			static function ( $new_post, $post ) {
				$new_post['post_title'] = 'Changed for post ' . $post->ID;

				return $new_post;
			},
			10,
			2,
		);

		$this->assertSame( 'Changed for post ' . $original->ID, $this->copy( $original )->post_title );
	}

	/**
	 * Tests that other code can keep custom fields and taxonomies out of a copy.
	 *
	 * @return void
	 */
	public function test_other_code_can_keep_fields_and_taxonomies_out_of_a_copy() {
		$original = self::factory()->post->create_and_get( [ 'post_status' => 'draft' ] );
		\update_post_meta( $original->ID, 'kept', 'yes' );
		\update_post_meta( $original->ID, 'left_out_by_the_first_filter', 'yes' );
		\update_post_meta( $original->ID, 'left_out_by_the_second_filter', 'yes' );
		\wp_set_object_terms( $original->ID, [ 'a-tag' ], 'post_tag' );
		\wp_set_object_terms( $original->ID, [ self::factory()->category->create( [ 'name' => 'A category' ] ) ], 'category' );

		\add_filter(
			'duplicate_post_excludelist_filter',
			static function ( $names ) {
				$names[] = 'left_out_by_the_first_filter';

				return $names;
			},
		);
		\add_filter(
			'duplicate_post_meta_keys_filter',
			static function ( $names ) {
				return \array_diff( $names, [ 'left_out_by_the_second_filter' ] );
			},
		);
		\add_filter(
			'duplicate_post_taxonomies_excludelist_filter',
			static function ( $taxonomies ) {
				$taxonomies[] = 'post_tag';

				return $taxonomies;
			},
		);

		$copy = $this->copy( $original );

		$this->assertSame(
			[
				'_dp_original' => [ (string) $original->ID ],
				'kept'         => [ 'yes' ],
			],
			$this->get_fields( $copy->ID ),
		);
		$this->assertSame( [], \wp_get_object_terms( $copy->ID, 'post_tag', [ 'fields' => 'names' ] ) );
		$this->assertSame( [ 'A category' ], \wp_get_object_terms( $copy->ID, 'category', [ 'fields' => 'names' ] ) );
	}

	/**
	 * Counts the posts of the site, whatever their type and status.
	 *
	 * @return int
	 */
	private function count_all_posts() {
		return \count(
			\get_posts(
				[
					'post_type'   => 'any',
					'post_status' => 'any',
					'numberposts' => -1,
					'fields'      => 'ids',
				],
			),
		);
	}

	/**
	 * Remembers every hook of the plugin that fires during a copy, with what it passes along.
	 *
	 * @return void
	 */
	private function listen_to_the_copy() {
		$hooks = [
			'duplicate_post_pre_copy'         => 3,
			'duplicate_post_allow'            => 4,
			'duplicate_post_new_post'         => 2,
			'duplicate_post_after_duplicated' => 4,
			'dp_duplicate_post'               => 3,
			'dp_duplicate_page'               => 3,
			'duplicate_post_post_copy'        => 4,
		];

		foreach ( $hooks as $hook_name => $number_of_arguments ) {
			\add_filter(
				$hook_name,
				function ( ...$arguments ) use ( $hook_name ) {
					$line = [ $hook_name ];
					foreach ( $arguments as $argument ) {
						$line[] = $this->describe_argument( $argument );
					}

					$this->announced[] = $line;

					return $arguments[0];
				},
				10,
				$number_of_arguments,
			);
		}
	}

	/**
	 * Describes a value that a hook passes along.
	 *
	 * @param mixed $argument The value.
	 *
	 * @return mixed The ID for a post, the title for the description of a new post, a word for an error, or the value itself.
	 */
	private function describe_argument( $argument ) {
		if ( $argument instanceof WP_Post ) {
			return $argument->ID;
		}

		if ( $argument instanceof WP_Error ) {
			return 'an error';
		}

		return ( \is_array( $argument ) ) ? $argument['post_title'] : $argument;
	}

	/**
	 * Reads the custom fields of a post.
	 *
	 * @param int $post_id The post.
	 *
	 * @return array<string, array<int, mixed>>
	 */
	private function get_fields( $post_id ) {
		$fields = [];
		foreach ( \array_keys( \get_post_meta( $post_id ) ) as $name ) {
			$fields[ $name ] = \get_post_meta( $post_id, $name, false );
		}

		\ksort( $fields, \SORT_STRING );

		return $fields;
	}
}
