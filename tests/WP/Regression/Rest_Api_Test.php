<?php

namespace Yoast\WP\Duplicate_Post\Tests\WP\Regression;

use WP_Post;

/**
 * Describes what the plugin does in a request to the REST API of WordPress, such as the block editor sends.
 *
 * Every test is one such request, with the user of the case logged in.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 *
 * @coversNothing
 */
final class Rest_Api_Test extends Separate_Request_TestCase {

	use Stored_Rewrites;

	/**
	 * What the plugin told other code about a rewrite: the name of each hook, the copy and the original.
	 *
	 * @var array<int, array<int, mixed>>
	 */
	private $announced = [];

	/**
	 * The kind of request.
	 *
	 * @return string
	 */
	protected function get_request_kind() {
		return Test_Request::REST_API;
	}

	/**
	 * The role of the user who makes the request.
	 *
	 * @return string
	 */
	protected function get_user_role() {
		if ( \strpos( $this->getName( false ), 'user_who_may_not_edit_the_original' ) !== false ) {
			return 'author';
		}

		return ( $this->getProvidedData()[0]['role of the user'] ?? 'administrator' );
	}

	/**
	 * Tests that the original gets the contents of its rewrite copy when the block editor publishes the copy.
	 *
	 * The copy stays, marked as republished: it is deleted when the editor goes back to the original.
	 *
	 * @return void
	 */
	public function test_publishing_a_rewrite_copy_replaces_the_original() {
		$original = $this->create_original();
		$copy     = $this->store_rewrite_copy_of( $original );
		\wp_set_object_terms( $copy->ID, [ 'fresh' ], 'post_tag' );
		\update_post_meta( $copy->ID, 'colour', \wp_slash( 'blue, with a \\ sign' ) );

		$this->listen_to_the_rewrite();

		$answer = $this->send_to_rest_api(
			'PUT',
			'/wp/v2/posts/' . $copy->ID,
			[
				'title'   => 'The rewritten title, with a \\ sign',
				'content' => 'The rewritten text, with a \\ sign.',
				'excerpt' => 'The rewritten summary, with a \\ sign.',
				'status'  => 'publish',
			],
		);

		$this->assertSame( 200, $answer['status'] );

		$this->assertSame(
			[
				'title'             => 'The rewritten title, with a \\ sign',
				'content'           => 'The rewritten text, with a \\ sign.',
				'excerpt'           => 'The rewritten summary, with a \\ sign.',
				'status'            => 'publish',
				'slug'              => 'the-original-address',
				'author'            => $original->post_author,
				'tags'              => [ 'fresh' ],
				'colour'            => [ 'blue, with a \\ sign' ],
				'marks'             => [ '_dp_has_rewrite_republish_copy' => [ (string) $copy->ID ] ],
				'earlier versions'  => 0,
			],
			$this->describe( $original->ID ),
		);

		$this->assertSame( 'dp-rewrite-republish', \get_post( $copy->ID )->post_status );
		$this->assertSame( '1', \get_post_meta( $copy->ID, '_dp_has_been_republished', true ) );
		$this->assertSame(
			[
				[ 'duplicate_post_before_republish', $copy->ID, $original->ID ],
				[ 'duplicate_post_after_republish', $copy->ID, $original->ID ],
			],
			$this->announced,
		);
	}

	/**
	 * Tests that WordPress keeps earlier versions of the original again after a rewrite replaced it.
	 *
	 * The republish itself leaves no earlier version.
	 *
	 * @return void
	 */
	public function test_later_change_of_the_original_is_kept_as_an_earlier_version() {
		$original = $this->create_original();
		$copy     = $this->store_rewrite_copy_of( $original );

		$this->send_to_rest_api(
			'PUT',
			'/wp/v2/posts/' . $copy->ID,
			[
				'content' => 'The rewritten text.',
				'status'  => 'publish',
			],
		);

		$this->assertCount( 0, \wp_get_post_revisions( $original->ID ) );

		\wp_update_post(
			[
				'ID'           => $original->ID,
				'post_content' => 'A later change.',
			],
		);

		$texts = \wp_list_pluck( \wp_get_post_revisions( $original->ID ), 'post_content' );

		$this->assertContains( 'A later change.', $texts );
	}

	/**
	 * Tests that the original stays as it is when the block editor saves its rewrite copy as a draft.
	 *
	 * @return void
	 */
	public function test_saving_a_rewrite_copy_as_a_draft_leaves_the_original() {
		$original = $this->create_original();
		$copy     = $this->store_rewrite_copy_of( $original );
		$before   = $this->describe( $original->ID );

		$this->listen_to_the_rewrite();

		$answer = $this->send_to_rest_api(
			'PUT',
			'/wp/v2/posts/' . $copy->ID,
			[
				'title'  => 'The rewritten title',
				'status' => 'draft',
			],
		);

		$this->assertSame( 200, $answer['status'] );
		$this->assertSame( $before, $this->describe( $original->ID ) );
		$this->assertSame( 'draft', \get_post( $copy->ID )->post_status );
		$this->assertSame( 'The rewritten title', \get_post( $copy->ID )->post_title );
		$this->assertSame( '', \get_post_meta( $copy->ID, '_dp_has_been_republished', true ) );
		$this->assertSame( [], $this->announced );
	}

	/**
	 * Tests that the original also gets the contents of its rewrite copy for a page, for a copy
	 * that is published as private, and for an original that is in the trash.
	 *
	 * @dataProvider provide_other_published_rewrite_copies
	 *
	 * @param array<string, mixed> $request         The request: who makes it.
	 * @param string               $post_type       The post type of the original and of the copy.
	 * @param bool                 $is_in_the_trash Whether the original is in the trash.
	 * @param string               $sent_status     The status that the block editor sends for the copy.
	 * @param string               $original_status The status of the original afterwards.
	 * @param string               $copy_status     The status of the copy afterwards.
	 *
	 * @return void
	 */
	public function test_other_published_rewrite_copies_replace_the_original( array $request, $post_type, $is_in_the_trash, $sent_status, $original_status, $copy_status ) {
		$original = $this->create_original( 'publish', $post_type );
		$copy     = $this->store_rewrite_copy_of( $original );

		if ( $is_in_the_trash ) {
			\wp_trash_post( $original->ID );
		}

		$address = \get_post( $original->ID )->post_name;

		$answer = $this->send_to_rest_api(
			'PUT',
			'/wp/v2/' . $post_type . 's/' . $copy->ID,
			[
				'title'   => 'The rewritten title',
				'content' => 'The rewritten text.',
				'status'  => $sent_status,
			],
		);

		$this->assertSame( 200, $answer['status'] );

		\clean_post_cache( $original->ID );
		$stored = \get_post( $original->ID );

		$this->assertSame(
			[
				'title'   => 'The rewritten title',
				'content' => 'The rewritten text.',
				'status'  => $original_status,
				'slug'    => $address,
			],
			[
				'title'   => $stored->post_title,
				'content' => $stored->post_content,
				'status'  => $stored->post_status,
				'slug'    => $stored->post_name,
			],
		);

		$this->assertSame( $copy_status, \get_post( $copy->ID )->post_status );
		$this->assertSame( '1', \get_post_meta( $copy->ID, '_dp_has_been_republished', true ) );
	}

	/**
	 * Provides rewrite copies that the block editor publishes, besides the usual one.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string, 2: bool, 3: string, 4: string, 5: string}>
	 */
	public static function provide_other_published_rewrite_copies() {
		return [
			'a page'                              => [ [], 'page', false, 'publish', 'publish', 'dp-rewrite-republish' ],
			'a copy that is published as private' => [ [], 'post', false, 'private', 'private', 'private' ],
			'an original that is in the trash'    => [ [], 'post', true, 'publish', 'trash', 'dp-rewrite-republish' ],
		];
	}

	/**
	 * Tests that scheduling a rewrite copy from the block editor asks WordPress to publish the copy
	 * at that moment, and leaves the original as it is.
	 *
	 * @return void
	 */
	public function test_scheduling_a_rewrite_copy_leaves_the_original() {
		$original = $this->create_original();
		$copy     = $this->store_rewrite_copy_of( $original );
		$before   = $this->describe( $original->ID );
		$moment   = ( \time() + \DAY_IN_SECONDS );

		$this->listen_to_the_rewrite();

		$answer = $this->send_to_rest_api(
			'PUT',
			'/wp/v2/posts/' . $copy->ID,
			[
				'title'    => 'The rewritten title',
				'status'   => 'future',
				'date_gmt' => \gmdate( 'Y-m-d\TH:i:s', $moment ),
			],
		);

		$this->assertSame( 200, $answer['status'] );
		$this->assertSame( $before, $this->describe( $original->ID ) );
		$this->assertSame( 'future', \get_post( $copy->ID )->post_status );
		$this->assertSame( $moment, \wp_next_scheduled( 'publish_future_post', [ $copy->ID ] ) );
		$this->assertSame( '', \get_post_meta( $copy->ID, '_dp_has_been_republished', true ) );
		$this->assertSame( [], $this->announced );
	}

	/**
	 * Tests that a user who may edit a rewrite copy and may not edit its original cannot replace
	 * the original: the request is refused before anything is saved, so the original and the copy stay as they are.
	 *
	 * @dataProvider provide_requests_that_would_replace_the_original
	 *
	 * @param array<string, mixed> $request       The request: who makes it.
	 * @param string|null          $status        The status that the request sends for the copy. Null when it sends none.
	 * @param string               $stored_status The status that the copy has before the request.
	 *
	 * @return void
	 */
	public function test_original_stays_for_a_user_who_may_not_edit_it( array $request, $status, $stored_status ) {
		$moment   = \gmdate( 'Y-m-d H:i:s', ( \time() + \DAY_IN_SECONDS ) );
		$original = $this->create_original();
		$copy     = $this->store_rewrite_copy_of(
			$original,
			[
				'post_author'   => Test_Request::USER_ID,
				'post_content'  => 'The text before the request.',
				'post_status'   => $stored_status,
				'post_date'     => \get_date_from_gmt( $moment ),
				'post_date_gmt' => $moment,
			],
		);
		$before   = $this->describe( $original->ID );

		$this->assertTrue( \current_user_can( 'edit_post', $copy->ID ) );
		$this->assertFalse( \current_user_can( 'edit_post', $original->ID ) );

		$this->listen_to_the_rewrite();

		$fields = [
			'title'   => 'The rewritten title',
			'content' => 'The rewritten text.',
		];
		if ( $status !== null ) {
			$fields['status'] = $status;
		}
		if ( $status === 'future' ) {
			$fields['date_gmt'] = \gmdate( 'Y-m-d\TH:i:s', ( \time() + \DAY_IN_SECONDS ) );
		}

		$answer = $this->send_to_rest_api( 'PUT', '/wp/v2/posts/' . $copy->ID, $fields );
		$this->end_request();

		$this->assertSame( 403, $answer['status'] );
		$this->assertSame( 'duplicate_post_cannot_republish', $answer['data']['code'] );
		$this->assertSame( 'You are not allowed to republish this post.', $answer['data']['message'] );
		$this->assertSame( $before, $this->describe( $original->ID ) );

		\clean_post_cache( $copy->ID );
		$stored = \get_post( $copy->ID );

		$this->assertSame( $stored_status, $stored->post_status );
		$this->assertSame( 'The original title', $stored->post_title );
		$this->assertSame( 'The text before the request.', $stored->post_content );
		$this->assertSame( '', \get_post_meta( $copy->ID, '_dp_has_been_republished', true ) );
		$this->assertSame( ( $stored_status === 'future' ), ( \wp_next_scheduled( 'publish_future_post', [ $copy->ID ] ) !== false ) );
		$this->assertSame( [], $this->announced );
	}

	/**
	 * Provides the requests with which the block editor would replace the original, now or later.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string|null, 2: string}>
	 */
	public static function provide_requests_that_would_replace_the_original() {
		$author = [ 'role of the user' => 'author' ];

		return [
			'the copy is published'            => [ $author, 'publish', 'draft' ],
			'the copy is published as private' => [ $author, 'private', 'draft' ],
			'the copy is scheduled'            => [ $author, 'future', 'draft' ],
			'the text of a copy that is scheduled is saved' => [ $author, null, 'future' ],
		];
	}

	/**
	 * Tests that a user who may not edit the original can still save the rewrite copy as a draft.
	 *
	 * @return void
	 */
	public function test_user_who_may_not_edit_the_original_can_save_a_draft() {
		$original = $this->create_original();
		$copy     = $this->store_rewrite_copy_of( $original, [ 'post_author' => Test_Request::USER_ID ] );

		$this->assertFalse( \current_user_can( 'edit_post', $original->ID ) );

		$answer = $this->send_to_rest_api( 'PUT', '/wp/v2/posts/' . $copy->ID, [ 'title' => 'The rewritten title' ] );

		$this->assertSame( 200, $answer['status'] );
		$this->assertSame( 'draft', \get_post( $copy->ID )->post_status );
		$this->assertSame( 'The rewritten title', \get_post( $copy->ID )->post_title );
	}

	/**
	 * Tests that the block editor can still store what a user types in a scheduled rewrite copy, also when the
	 * user may not edit the original.
	 *
	 * @return void
	 */
	public function test_autosave_of_a_scheduled_copy_by_a_user_who_may_not_edit_the_original_is_stored() {
		$moment   = \gmdate( 'Y-m-d H:i:s', ( \time() + \DAY_IN_SECONDS ) );
		$original = $this->create_original();
		$copy     = $this->store_rewrite_copy_of(
			$original,
			[
				'post_author'   => Test_Request::USER_ID,
				'post_content'  => 'The text before the request.',
				'post_status'   => 'future',
				'post_date'     => \get_date_from_gmt( $moment ),
				'post_date_gmt' => $moment,
			],
		);

		$answer = $this->send_to_rest_api( 'POST', '/wp/v2/posts/' . $copy->ID . '/autosaves', [ 'content' => 'The typed text.' ] );

		$this->assertSame( 200, $answer['status'] );
		$this->assertSame( 'The typed text.', \wp_get_post_autosave( $copy->ID )->post_content );
		$this->assertSame( 'future', \get_post( $copy->ID )->post_status );
		$this->assertSame( 'The text before the request.', \get_post( $copy->ID )->post_content );
	}

	/**
	 * Tests that a copy is deleted when the request ends if the request shows that a program sends it, and is kept otherwise.
	 *
	 * @dataProvider provide_signs_of_a_program
	 *
	 * @param array<string, mixed> $fields                   The fields of the request besides the text and the status.
	 * @param bool                 $has_application_password Whether the user logged in with an application password.
	 * @param bool                 $is_deleted               Whether the copy is deleted.
	 *
	 * @return void
	 */
	public function test_copy_is_deleted_for_a_program( array $fields, $has_application_password, $is_deleted ) {
		$original = $this->create_original();
		$copy     = $this->store_rewrite_copy_of( $original );

		$this->listen_to_the_rewrite();
		if ( $has_application_password ) {
			$this->log_in_with_application_password();
		}

		$answer = $this->send_to_rest_api(
			'POST',
			'/wp/v2/posts/' . $copy->ID,
			\array_merge(
				[
					'content' => 'The rewritten text.',
					'status'  => 'publish',
				],
				$fields,
			),
		);

		$this->assertSame( 200, $answer['status'] );
		$this->assertSame( $copy->ID, $answer['data']['id'] );
		$this->assertInstanceOf( WP_Post::class, \get_post( $copy->ID ) );
		$this->assertSame( 'The rewritten text.', $this->describe( $original->ID )['content'] );

		$this->end_request();

		$this->assertSame( $is_deleted, ( \get_post( $copy->ID ) === null ) );
		$this->assertSame( $is_deleted, ( $this->get_marks( $original->ID ) === [] ) );
		$this->assertSame( $is_deleted, \in_array( [ 'duplicate_post_after_rewriting', $copy->ID, $original->ID ], $this->announced, true ) );
	}

	/**
	 * Provides requests with and without a sign of a program.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: bool, 2: bool}>
	 */
	public static function provide_signs_of_a_program() {
		return [
			'no sign'                               => [ [], false, false ],
			'the parameter with the value true'     => [ [ 'duplicate_post_delete_copy' => true ], false, true ],
			'the parameter with the value false'    => [ [ 'duplicate_post_delete_copy' => false ], false, false ],
			'an application password'               => [ [], true, true ],
		];
	}

	/**
	 * Tests that the parameter that asks to delete the copy is refused for a value that is not true or false, and that nothing is saved.
	 *
	 * @return void
	 */
	public function test_wrong_value_of_the_parameter_is_refused() {
		$original = $this->create_original();
		$copy     = $this->store_rewrite_copy_of( $original );
		$before   = $this->describe( $original->ID );

		$answer = $this->send_to_rest_api(
			'POST',
			'/wp/v2/posts/' . $copy->ID,
			[
				'title'                      => 'The rewritten title',
				'status'                     => 'publish',
				'duplicate_post_delete_copy' => 'banana',
			],
		);
		$this->end_request();

		$this->assertSame( 400, $answer['status'] );
		$this->assertSame( 'rest_invalid_param', $answer['data']['code'] );
		$this->assertSame( $before, $this->describe( $original->ID ) );
		$this->assertSame( 'draft', \get_post( $copy->ID )->post_status );
		$this->assertSame( 'The original title', \get_post( $copy->ID )->post_title );
	}

	/**
	 * Tests that WordPress lists the parameter that asks to delete the copy in the description of the routes of the enabled post types.
	 *
	 * @return void
	 */
	public function test_parameter_is_in_the_description_of_the_route() {
		foreach ( [ 'posts', 'pages' ] as $name ) {
			$answer = $this->send_to_rest_api( 'OPTIONS', '/wp/v2/' . $name );

			$this->assertSame( 'boolean', $answer['data']['schema']['properties']['duplicate_post_delete_copy']['type'] );
		}
	}

	/**
	 * Tests that the original gets the contents of its rewrite copy when other code publishes the copy inside a request to another
	 * REST route, and that the copy is deleted when the request ends.
	 *
	 * @return void
	 */
	public function test_copy_published_by_other_code_in_a_rest_request_replaces_the_original() {
		$original = $this->create_original();
		$copy     = $this->store_rewrite_copy_of( $original );

		$publish = function () use ( $copy ) {
			$fields = [
				'post_content' => 'The rewritten text.',
				'post_status'  => 'publish',
			];

			return $this->save_from_other_code( $copy, $fields );
		};

		\add_action(
			'rest_api_init',
			static function () use ( $publish ) {
				$route = [
					'methods'             => 'POST',
					'permission_callback' => '__return_true',
					'callback'            => $publish,
				];

				\register_rest_route( 'dp-tests/v1', '/publish', $route );
			},
		);

		$answer = $this->send_to_rest_api( 'POST', '/dp-tests/v1/publish' );

		$this->assertSame( 200, $answer['status'] );
		$this->assertSame( $copy->ID, $answer['data'] );
		$this->assertSame( 'The rewritten text.', $this->describe( $original->ID )['content'] );

		$this->end_request();

		$this->assertNull( \get_post( $copy->ID ) );
		$this->assertSame( [], $this->get_marks( $original->ID ) );
	}

	/**
	 * Tests that an ability that runs while the block editor saves a copy does not delete that copy, and that the
	 * original gets what the ability changed in the copy.
	 *
	 * @return void
	 */
	public function test_ability_inside_a_save_of_the_editor_deletes_nothing() {
		$original = $this->create_original();
		$copy     = $this->store_rewrite_copy_of( $original );
		$has_run  = false;

		$this->offer_ability(
			'dp-tests/look',
			function () use ( $copy ) {
				$this->save_from_other_code( $copy, [ 'post_excerpt' => 'The summary of the ability.' ] );

				return true;
			},
		);
		\add_action(
			'rest_after_insert_post',
			function () use ( &$has_run ) {
				$has_run = $this->run_ability_of_another_plugin( 'dp-tests/look' );
			},
		);

		$answer = $this->send_to_rest_api( 'PUT', '/wp/v2/posts/' . $copy->ID, [ 'status' => 'publish' ] );
		$this->end_request();

		$this->assertTrue( $has_run );
		$this->assertSame( 200, $answer['status'] );
		$this->assertInstanceOf( WP_Post::class, \get_post( $copy->ID ) );
		$this->assertSame( '1', \get_post_meta( $copy->ID, '_dp_has_been_republished', true ) );
		$this->assertSame( 'The summary of the ability.', $this->describe( $original->ID )['excerpt'] );
	}

	/**
	 * Tests that the request answers with an error when WordPress does not store the original, and that the copy is a draft with the text of the user.
	 *
	 * @return void
	 */
	public function test_failed_republish_answers_with_an_error() {
		$original = $this->create_original();
		$copy     = $this->store_rewrite_copy_of( $original );
		$this->let_wordpress_refuse_to_store( $original );
		$this->listen_to_the_rewrite();

		$answer = $this->send_to_rest_api(
			'PUT',
			'/wp/v2/posts/' . $copy->ID,
			[
				'content' => 'The rewritten text.',
				'status'  => 'publish',
			],
		);
		$this->end_request();

		$this->assertSame( 500, $answer['status'] );
		$this->assertSame( 'duplicate_post_republish_failed', $answer['data']['code'] );
		$this->assertSame( 'An error occurred while republishing the post.', $answer['data']['message'] );
		$this->assertSame( 'The original text.', $this->describe( $original->ID )['content'] );
		$this->assertSame( [ '_dp_has_rewrite_republish_copy' => [ (string) $copy->ID ] ], $this->get_marks( $original->ID ) );
		$this->assertSame( 'draft', \get_post( $copy->ID )->post_status );
		$this->assertSame( 'The rewritten text.', \get_post( $copy->ID )->post_content );
		$this->assertSame( '', \get_post_meta( $copy->ID, '_dp_has_been_republished', true ) );
		$this->assertSame( [ [ 'duplicate_post_before_republish', $copy->ID, $original->ID ] ], $this->announced );
	}

	/**
	 * Tests that a copy that WordPress stored before it answered with an error is not lost: it is a draft again when its original is opened.
	 *
	 * @return void
	 */
	public function test_copy_of_a_save_that_wordpress_refused_halfway_becomes_a_draft() {
		$original = $this->create_original();
		$copy     = $this->store_rewrite_copy_of( $original );
		$before   = $this->describe( $original->ID );

		$this->let_wordpress_refuse_a_field();

		$answer = $this->send_to_rest_api(
			'PUT',
			'/wp/v2/posts/' . $copy->ID,
			[
				'content'       => 'The rewritten text.',
				'status'        => 'publish',
				'refused_field' => 'a value',
			],
		);
		$this->end_request();

		$this->assertSame( 403, $answer['status'] );
		$this->assertSame( 'refused_field', $answer['data']['code'] );
		$this->assertSame( 'dp-rewrite-republish', \get_post( $copy->ID )->post_status );
		$this->assertSame( $before, $this->describe( $original->ID ) );

		$this->open_edit_screen( $original );

		$this->assertSame( $before, $this->describe( $original->ID ) );
		$this->assertSame( 'draft', \get_post( $copy->ID )->post_status );
		$this->assertSame( 'The rewritten text.', \get_post( $copy->ID )->post_content );
	}

	/**
	 * Tests for which posts and which users the request of the block editor removes the link from a copy to its original.
	 *
	 * @dataProvider provide_requests_that_remove_the_link
	 *
	 * @param array<string, mixed> $request         The request: who makes it.
	 * @param string               $kind_of_post    The post that the request is about.
	 * @param int                  $expected_status The status of the answer.
	 * @param bool                 $is_link_removed Whether the post has no link to an original afterwards.
	 *
	 * @return void
	 */
	public function test_link_to_the_original_is_removed_on_request( array $request, $kind_of_post, $expected_status, $is_link_removed ) {
		$original = $this->create_original();
		$post     = $this->create_post_of_kind( $kind_of_post, $original );
		$post_id  = ( $post instanceof WP_Post ) ? $post->ID : ( $original->ID + 1000 );

		$answer = $this->send_to_rest_api( 'DELETE', '/duplicate-post/v1/original/' . $post_id );

		$this->assertSame( $expected_status, $answer['status'] );

		if ( $expected_status === 200 ) {
			$this->assertTrue( $answer['data']['success'] );
		}

		if ( $post instanceof WP_Post ) {
			$this->assertSame( $is_link_removed, ( \get_post_meta( $post->ID, '_dp_original', true ) === '' ) );
		}
	}

	/**
	 * Provides the requests that ask to remove the link from a copy to its original.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string, 2: int, 3: bool}>
	 */
	public static function provide_requests_that_remove_the_link() {
		return [
			'a copy'                                     => [ [], 'a copy', 200, true ],
			'a rewrite copy'                             => [ [], 'a rewrite copy', 403, false ],
			'a post that is not a copy'                  => [ [], 'an ordinary post', 500, true ],
			'a post that does not exist'                 => [ [], 'no post', 404, true ],
			'a copy that the user may not edit'          => [ [ 'role of the user' => 'contributor' ], 'a copy', 403, false ],
		];
	}

	/**
	 * Tests that a request with an ID with a fraction in the query of the address is refused, and that the link
	 * from the copy to its original stays. An ID there goes before the one in the path.
	 *
	 * @return void
	 */
	public function test_link_to_the_original_stays_for_an_id_with_a_fraction() {
		$original     = $this->create_original();
		$copy         = $this->create_post_of_kind( 'a copy', $original );
		$another_post = self::factory()->post->create();

		$answer = $this->send_to_rest_api( 'DELETE', '/duplicate-post/v1/original/' . $another_post, [], [ 'post_id' => $copy->ID . '.7' ] );

		$this->assertSame( 400, $answer['status'] );
		$this->assertSame( 'rest_invalid_param', $answer['data']['code'] );
		$this->assertSame( (string) $original->ID, \get_post_meta( $copy->ID, '_dp_original', true ) );
	}

	/**
	 * Creates the post that a request is about.
	 *
	 * @param string  $kind     The kind of post.
	 * @param WP_Post $original The post that a copy is made from.
	 *
	 * @return WP_Post|null The post, or null for a post that does not exist.
	 */
	private function create_post_of_kind( $kind, WP_Post $original ) {
		if ( $kind === 'no post' ) {
			return null;
		}

		if ( $kind === 'a rewrite copy' ) {
			return $this->store_rewrite_copy_of( $original );
		}

		$post = self::factory()->post->create_and_get(
			[
				'post_status' => 'draft',
				'post_author' => $original->post_author,
			],
		);

		if ( $kind === 'a copy' ) {
			\update_post_meta( $post->ID, '_dp_original', $original->ID );
		}

		return $post;
	}

	/**
	 * Remembers what the plugin tells other code about a rewrite.
	 *
	 * @return void
	 */
	private function listen_to_the_rewrite() {
		foreach ( [ 'duplicate_post_before_republish', 'duplicate_post_after_republish', 'duplicate_post_after_rewriting' ] as $hook_name ) {
			\add_action(
				$hook_name,
				function ( $copy, $original ) use ( $hook_name ) {
					$this->announced[] = [
						$hook_name,
						( $copy instanceof WP_Post ) ? $copy->ID : $copy,
						( $original instanceof WP_Post ) ? $original->ID : $original,
					];
				},
				10,
				2,
			);
		}
	}

	/**
	 * Describes what is stored for a post.
	 *
	 * @param int $post_id The post.
	 *
	 * @return array<string, mixed>
	 */
	private function describe( $post_id ) {
		\clean_post_cache( $post_id );

		$post = \get_post( $post_id );

		return [
			'title'            => $post->post_title,
			'content'          => $post->post_content,
			'excerpt'          => $post->post_excerpt,
			'status'           => $post->post_status,
			'slug'             => $post->post_name,
			'author'           => $post->post_author,
			'tags'             => \wp_get_object_terms( $post_id, 'post_tag', [ 'fields' => 'names' ] ),
			'colour'           => \get_post_meta( $post_id, 'colour', false ),
			'marks'            => $this->get_marks( $post_id ),
			'earlier versions' => \count( \wp_get_post_revisions( $post_id ) ),
		];
	}
}
