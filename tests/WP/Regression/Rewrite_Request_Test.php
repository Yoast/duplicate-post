<?php

namespace Yoast\WP\Duplicate_Post\Tests\WP\Regression;

use WP_Post;

/**
 * Describes the rewrite that other software asks for: what the plugin answers, and which requests it refuses.
 *
 * Every test is one request to the REST API, with the user of the case logged in. Each case runs
 * once for every way in which other software can ask.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 *
 * @coversNothing
 */
final class Rewrite_Request_Test extends Separate_Request_TestCase {

	use Stored_Rewrites;

	/**
	 * The ways in which other software can ask for a rewrite.
	 *
	 * @var array<int, string>
	 */
	private const WAYS_TO_ASK = [
		'the REST route',
		'the ability over REST',
		'the ability from PHP',
	];

	/**
	 * The kind of request.
	 *
	 * @return string
	 */
	protected function get_request_kind() {
		return Test_Request::REST_API;
	}

	/**
	 * The role of the user who makes the request, or an empty text when nobody is logged in.
	 *
	 * @return string
	 */
	protected function get_user_role() {
		return ( $this->getProvidedData()[0]['role of the user'] ?? 'administrator' );
	}

	/**
	 * Whether the plugin was installed in an earlier request.
	 *
	 * @return bool
	 */
	protected function is_plugin_installed() {
		return ( $this->getProvidedData()[0]['is installed'] ?? true );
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
	 * The rights that differ from those of an installed site.
	 *
	 * @return array<string, array<string, bool>>
	 */
	protected function get_changed_rights() {
		return ( $this->getProvidedData()[0]['rights'] ?? [] );
	}

	/**
	 * Tests that a request starts a rewrite, and that the answer names the rewrite copy.
	 *
	 * @dataProvider provide_an_administrator
	 *
	 * @param array<string, mixed> $request The request: who makes it.
	 * @param string               $way     The way to ask.
	 *
	 * @return void
	 */
	public function test_request_starts_a_rewrite( array $request, $way ) {
		$original     = $this->create_original();
		$posts_before = $this->get_all_post_ids();

		$answer = $this->ask_for_rewrite( $way, $original->ID );

		$this->assert_answer_names_the_rewrite_copy( $original, $way, $answer );
		$this->assertCount( ( \count( $posts_before ) + 1 ), $this->get_all_post_ids() );
	}

	/**
	 * Tests that a request starts a rewrite of a post whose earlier rewrite copy was republished and stayed behind,
	 * and that the earlier rewrite copy is deleted.
	 *
	 * @dataProvider provide_an_administrator
	 *
	 * @param array<string, mixed> $request The request: who makes it.
	 * @param string               $way     The way to ask.
	 *
	 * @return void
	 */
	public function test_request_starts_a_rewrite_after_a_republished_copy_stayed_behind( array $request, $way ) {
		$original = $this->create_original();
		$first_id = $this->ask_for_rewrite( $way, $original->ID )['data']['id'];
		\update_post_meta( $first_id, '_dp_has_been_republished', '1' );

		$answer = $this->ask_for_rewrite( $way, $original->ID );

		$this->assert_answer_names_the_rewrite_copy( $original, $way, $answer );
		$this->assertNotSame( $first_id, $answer['data']['id'] );
		$this->assertNull( \get_post( $first_id ) );
	}

	/**
	 * Provides a request of an administrator.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function provide_an_administrator() {
		return self::repeat_for_every_way_to_ask( [ 'an administrator' => [ [] ] ] );
	}

	/**
	 * Tests that a request is refused with the right status and the right code, and that no post is added.
	 *
	 * @dataProvider provide_requests_to_refuse
	 *
	 * @param array<string, mixed> $request         The request: who makes it and what is stored.
	 * @param string               $way             The way to ask.
	 * @param string               $kind            The kind of post that the request is about.
	 * @param int                  $expected_status The expected status of the answer.
	 * @param string               $expected_code   The expected code of the error. Empty when WordPress refuses the request itself,
	 *                                              before the plugin looks at the post.
	 *
	 * @return void
	 */
	public function test_request_is_refused( array $request, $way, $kind, $expected_status, $expected_code ) {
		$post         = $this->create_post_of_kind( $kind );
		$posts_before = $this->get_all_post_ids();

		$answer = $this->ask_for_rewrite( $way, ( $post instanceof WP_Post ) ? $post->ID : 999_999 );

		// A refusal of WordPress itself has no status when the ability is run from PHP.
		if ( $expected_code === '' && $way === 'the ability from PHP' ) {
			$expected_status = 0;
		}

		$this->assertSame( $expected_status, $answer['status'] );
		$this->assertArrayNotHasKey( 'id', $answer['data'] );
		if ( $expected_code !== '' ) {
			$this->assertSame( $expected_code, $answer['data']['code'] );
			$this->assertSame( [ 'status' => $expected_status ], $answer['data']['data'] );
		}
		else {
			$this->assertStringStartsNotWith( 'duplicate_post_', $answer['data']['code'] );
		}
		$this->assertSame( $posts_before, $this->get_all_post_ids() );
	}

	/**
	 * Provides requests that are refused, with the expected status and code.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string, 2: string, 3: int, 4: string}>
	 */
	public static function provide_requests_to_refuse() {
		$cases = [
			'nobody is logged in'                      => [ [ 'role of the user' => '' ], 'a published post of somebody else', 401, '' ],
			'a user who may not copy posts'            => [ [ 'role of the user' => 'author' ], 'a published post of the user', 403, '' ],
			'a post that the user cannot edit'         => [
				self::get_author_who_may_copy(),
				'a published post of somebody else',
				403,
				'duplicate_post_cannot_edit',
			],
			'a post that does not exist'               => [ [], 'no post', 404, 'duplicate_post_post_not_found' ],
			'a rewrite copy'                           => [ [], 'a rewrite copy', 400, 'duplicate_post_is_rewrite_copy' ],
			'a post that is not published'             => [ [], 'a draft of somebody else', 400, 'duplicate_post_not_published' ],
			'a post, on a site that only copies pages' => [
				[ 'settings' => [ 'duplicate_post_types_enabled' => [ 'page' ] ] ],
				'a published post of somebody else',
				400,
				'duplicate_post_post_type_not_enabled',
			],
		];

		return self::repeat_for_every_way_to_ask( $cases );
	}

	/**
	 * Tests that a request gets an error when WordPress does not store the rewrite copy, and that nothing is left behind.
	 *
	 * @dataProvider provide_an_administrator
	 *
	 * @param array<string, mixed> $request The request: who makes it.
	 * @param string               $way     The way to ask.
	 *
	 * @return void
	 */
	public function test_request_gets_an_error_when_wordpress_does_not_store_the_rewrite_copy( array $request, $way ) {
		$original     = $this->create_post_of_kind( 'a published post of the user' );
		$posts_before = $this->get_all_post_ids();

		\add_filter( 'wp_insert_post_empty_content', '__return_true' );

		$answer = $this->ask_for_rewrite( $way, $original->ID );

		$this->assertSame( 500, $answer['status'] );
		$this->assertSame( 'empty_content', $answer['data']['code'] );
		$this->assertSame( [ 'status' => 500 ], $answer['data']['data'] );
		$this->assertSame( $posts_before, $this->get_all_post_ids() );
		$this->assertSame( [], $this->get_marks( $original->ID ) );
	}

	/**
	 * Tests that the refusal for a post that has a rewrite copy describes that copy, in the same way as the copy information
	 * of the post, and that no post is added.
	 *
	 * @dataProvider provide_posts_that_have_a_rewrite_copy
	 *
	 * @param array<string, mixed> $request          The request: who makes it.
	 * @param string               $way              The way to ask.
	 * @param array<string, mixed> $fields           The fields of the rewrite copy that differ from a draft.
	 * @param bool                 $is_in_the_trash  Whether the rewrite copy is in the trash.
	 * @param array<string, mixed> $expected         The expected description of the rewrite copy. The text "the ID" stands for its ID.
	 * @param string               $expected_message What the message says after its first sentence. "%d" stands for the ID of the rewrite copy.
	 *
	 * @return void
	 */
	public function test_refusal_describes_the_rewrite_copy_that_exists( array $request, $way, array $fields, $is_in_the_trash, array $expected, $expected_message ) {
		$original = $this->create_post_of_kind( 'a published post of the user' );
		$copy     = $this->store_rewrite_copy_of(
			$original,
			\array_merge(
				[
					'post_title'  => 'The rewritten title',
					'post_author' => self::factory()->user->create( [ 'role' => 'editor' ] ),
				],
				$fields,
			),
		);
		if ( $is_in_the_trash ) {
			\wp_trash_post( $copy->ID );
		}
		if ( $expected['id'] === 'the ID' ) {
			$expected['id'] = $copy->ID;
		}
		$posts_before = $this->get_all_post_ids();

		$answer = $this->ask_for_rewrite( $way, $original->ID );

		$this->assertSame( 409, $answer['status'] );
		$this->assertSame(
			[
				'code'    => 'duplicate_post_has_rewrite_copy',
				'message' => 'You cannot create a copy for Rewrite & Republish if the original already has a copy.' . \sprintf( $expected_message, $copy->ID ),
				'data'    => [
					'status'       => 409,
					'rewrite_copy' => $expected,
				],
			],
			$answer['data'],
		);
		$this->assertSame( $this->get_copy_info( $way, $original->ID )['data']['rewrite_copy'], $answer['data']['data']['rewrite_copy'] );
		$this->assertSame( $posts_before, $this->get_all_post_ids() );
	}

	/**
	 * Provides rewrite copies of a post of the user that somebody else wrote, with what the refusal says about each.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string, 2: array<string, mixed>, 3: bool, 4: array<string, mixed>, 5: string}>
	 */
	public static function provide_posts_that_have_a_rewrite_copy() {
		$author       = self::get_author_who_may_copy();
		$scheduled    = [
			'post_status'   => 'future',
			'post_date'     => '2037-01-10 09:00:00',
			'post_date_gmt' => '2037-01-10 08:00:00',
		];
		$editable     = [
			'id'                 => 'the ID',
			'title'              => 'The rewritten title',
			'status'             => 'trash',
			'scheduled_date'     => null,
			'scheduled_date_gmt' => null,
			'can_edit'           => true,
		];
		$not_editable = \array_merge(
			$editable,
			[
				'id'       => null,
				'title'    => null,
				'can_edit' => false,
			],
		);
		$number       = ' The ID of that copy is %d.';
		$trash        = ' That copy is in the trash: delete it permanently to start a new rewrite.';

		$cases = [
			'a scheduled copy that the user can edit'    => [
				[],
				$scheduled,
				false,
				\array_merge(
					$editable,
					[
						'status'             => 'future',
						'scheduled_date'     => '2037-01-10T09:00:00',
						'scheduled_date_gmt' => '2037-01-10T08:00:00',
					],
				),
				$number,
			],
			'a draft that the user cannot edit'          => [ $author, [], false, \array_merge( $not_editable, [ 'status' => 'draft' ] ), '' ],
			'a copy in the trash that the user can edit' => [ [], [], true, $editable, $number . $trash ],
			'a copy in the trash that the user cannot edit' => [ $author, [], true, $not_editable, $trash ],
		];

		return self::repeat_for_every_way_to_ask( $cases );
	}

	/**
	 * Tests that a request starts a rewrite of a post whose mark does not name a rewrite copy of that post,
	 * and that the copy information of the post names no rewrite copy before the rewrite starts and the new one afterwards.
	 *
	 * @dataProvider provide_marks_without_a_rewrite_copy
	 *
	 * @param array<string, mixed> $request The request: who makes it.
	 * @param string               $way     The way to ask.
	 * @param string               $named   What the mark names.
	 *
	 * @return void
	 */
	public function test_request_starts_a_rewrite_when_the_mark_names_no_rewrite_copy_of_the_post( array $request, $way, $named ) {
		$original = $this->create_original();
		$this->store_mark_that_names( $original, $named );
		$posts_before = $this->get_all_post_ids();

		$info = $this->get_copy_info( $way, $original->ID );

		$this->assertSame( 200, $info['status'] );
		$this->assertFalse( $info['data']['has_rewrite_copy'] );
		$this->assertNull( $info['data']['rewrite_copy'] );
		$this->assertTrue( $info['data']['can_be_rewritten'] );

		$answer = $this->ask_for_rewrite( $way, $original->ID );

		$this->assert_answer_names_the_rewrite_copy( $original, $way, $answer );
		$this->assertCount( ( \count( $posts_before ) + 1 ), $this->get_all_post_ids() );

		$info = $this->get_copy_info( $way, $original->ID );

		$this->assertSame( 200, $info['status'] );
		$this->assertTrue( $info['data']['has_rewrite_copy'] );
		$this->assertSame( $answer['data']['id'], $info['data']['rewrite_copy']['id'] );
		$this->assertFalse( $info['data']['can_be_rewritten'] );
	}

	/**
	 * Provides marks that do not name a rewrite copy of the post.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string, 2: string}>
	 */
	public static function provide_marks_without_a_rewrite_copy() {
		return self::repeat_for_every_way_to_ask(
			[
				'a post that does not exist'     => [ [], 'no post' ],
				'an unrelated post'              => [ [], 'an unrelated post' ],
				'a rewrite copy of another post' => [ [], 'a rewrite copy of another post' ],
			],
		);
	}

	/**
	 * Tests that the REST route refuses an ID with a fraction in the body of the request. An ID there goes before the one in the address.
	 *
	 * @return void
	 */
	public function test_route_refuses_an_id_with_a_fraction() {
		$original     = $this->create_original();
		$another_post = self::factory()->post->create();
		$posts_before = $this->get_all_post_ids();

		$answer = $this->ask_for_rewrite( 'the REST route', $original->ID, [ 'post_id' => $another_post . '.7' ] );

		$this->assertSame( 400, $answer['status'] );
		$this->assertSame( 'rest_invalid_param', $answer['data']['code'] );
		$this->assertSame( $posts_before, $this->get_all_post_ids() );
	}

	/**
	 * Tests that the ability takes nothing besides the post: WordPress refuses the request.
	 *
	 * @return void
	 */
	public function test_ability_refuses_a_choice() {
		$original     = $this->create_original();
		$posts_before = $this->get_all_post_ids();

		$answer = $this->ask_for_rewrite( 'the ability over REST', $original->ID, [ 'copy_title' => false ] );

		$this->assertSame( 400, $answer['status'] );
		$this->assertSame( 'ability_invalid_input', $answer['data']['code'] );
		$this->assertStringContainsString( 'copy_title', $answer['data']['message'] );
		$this->assertSame( $posts_before, $this->get_all_post_ids() );
	}

	/**
	 * Tests that the ability starts the rewrite too when PHP code runs it with an object as input.
	 *
	 * @return void
	 */
	public function test_ability_takes_an_object_as_input() {
		$original = $this->create_original();
		$way      = 'the ability from PHP, with an object as input';

		$this->assert_answer_names_the_rewrite_copy( $original, $way, $this->ask_for_rewrite( $way, $original->ID ) );
	}

	/**
	 * Tests that a request of a logged-in user brings a site up to date on which the plugin was never installed
	 * and starts the rewrite, and that a request of nobody stores nothing.
	 *
	 * @dataProvider provide_requests_to_a_site_without_the_plugin
	 *
	 * @param array<string, mixed> $request The request: who makes it, and that the plugin was never installed.
	 * @param string               $way     The way to ask.
	 *
	 * @return void
	 */
	public function test_request_brings_the_site_up_to_date( array $request, $way ) {
		$original     = $this->create_original();
		$posts_before = \count( $this->get_all_post_ids() );

		$this->ask_for_rewrite( $way, $original->ID );

		Site_State::forget_cached_values();

		$is_logged_in = ( $request['role of the user'] !== '' );

		$this->assertSame( ( $is_logged_in ) ? Site_State::get_installed_settings() : [], Site_State::get_plugin_settings() );
		$this->assertSame( ( $is_logged_in ) ? Site_State::INSTALLED_ROLES : [], Site_State::get_roles_that_can_copy() );
		$this->assertCount( ( $is_logged_in ) ? ( $posts_before + 1 ) : $posts_before, $this->get_all_post_ids() );
		$this->assertCount( ( $is_logged_in ) ? 1 : 0, $this->get_marks( $original->ID ) );
	}

	/**
	 * Provides requests to a site that never had the plugin.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function provide_requests_to_a_site_without_the_plugin() {
		$cases = [
			'an administrator'    => [
				[
					'is installed'     => false,
					'role of the user' => 'administrator',
				],
			],
			'nobody is logged in' => [
				[
					'is installed'     => false,
					'role of the user' => '',
				],
			],
		];

		return self::repeat_for_every_way_to_ask( $cases );
	}

	/**
	 * Repeats every case for every way to ask.
	 *
	 * @param array<string, array<int, mixed>> $cases The cases: the request first, then the other values.
	 *
	 * @return array<string, array<int, mixed>> The cases, each with the way to ask after the request.
	 */
	private static function repeat_for_every_way_to_ask( array $cases ) {
		$repeated = [];
		foreach ( self::WAYS_TO_ASK as $way ) {
			foreach ( $cases as $name => $values ) {
				$request                         = \array_shift( $values );
				$repeated[ $way . ': ' . $name ] = \array_merge( [ $request, $way ], $values );
			}
		}

		return $repeated;
	}

	/**
	 * Describes a request of an author, on a site where authors may copy posts.
	 *
	 * @return array<string, mixed>
	 */
	private static function get_author_who_may_copy() {
		return [
			'role of the user' => 'author',
			'rights'           => [
				'author' => [ 'copy_posts' => true ],
			],
		];
	}

	/**
	 * Checks that an answer says that a rewrite was started, and names the draft that the post names as its rewrite copy.
	 *
	 * @param WP_Post                         $original The post.
	 * @param string                          $way      The way that was used to ask.
	 * @param array{status: int, data: mixed} $answer   The answer.
	 *
	 * @return void
	 */
	private function assert_answer_names_the_rewrite_copy( WP_Post $original, $way, array $answer ) {
		$this->assertSame( ( $way === 'the REST route' ) ? 201 : 200, $answer['status'] );

		$marks = $this->get_marks( $original->ID );
		$this->assertSame( [ '_dp_has_rewrite_republish_copy' => [ (string) $answer['data']['id'] ] ], $marks );

		$copy = \get_post( $answer['data']['id'] );

		$this->assertInstanceOf( WP_Post::class, $copy );
		$this->assertNotSame( $original->ID, $copy->ID );
		$this->assertSame( 'draft', $copy->post_status );
		$this->assertSame(
			[
				'id'          => $copy->ID,
				'original_id' => $original->ID,
				'status'      => 'draft',
				'edit_link'   => \admin_url( 'post.php?post=' . $copy->ID . '&action=edit' ),
			],
			$answer['data'],
		);
	}

	/**
	 * Creates the post that a request is about.
	 *
	 * @param string $kind The kind of post.
	 *
	 * @return WP_Post|null The post, or nothing for a post that does not exist.
	 */
	private function create_post_of_kind( $kind ) {
		switch ( $kind ) {
			case 'a published post of somebody else':
				return $this->create_original();
			case 'a draft of somebody else':
				return $this->create_original( 'draft' );
			case 'a published post of the user':
				return self::factory()->post->create_and_get(
					[
						'post_status' => 'publish',
						'post_author' => Test_Request::USER_ID,
					],
				);
			case 'a rewrite copy':
				return $this->store_rewrite_copy_of( $this->create_original() );
		}

		return null;
	}
}
