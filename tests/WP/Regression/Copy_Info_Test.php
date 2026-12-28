<?php

namespace Yoast\WP\Duplicate_Post\Tests\WP\Regression;

use WP_Post;

/**
 * Describes what the plugin tells other software about a post: whether it is a copy, of which post,
 * whether it has a Rewrite & Republish copy, and whether the user can start a rewrite of it.
 *
 * Every test is one request to the REST API, with the user of the case logged in. Each case runs
 * once for every way in which other software can ask.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 *
 * @coversNothing
 */
final class Copy_Info_Test extends Separate_Request_TestCase {

	use Stored_Rewrites;

	/**
	 * The ways in which other software can ask for the copy information.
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
	 * Tests that the answer says about the original and the rewrite copy what wp-admin shows to the same user.
	 *
	 * @dataProvider provide_posts_to_ask_about
	 *
	 * @param array<string, mixed> $request  The request: who makes it.
	 * @param string               $way      The way to ask.
	 * @param string               $kind     The kind of post that the request is about.
	 * @param array<string, mixed> $expected The values of the expected answer that differ from those of a draft that is no copy and has no rewrite copy.
	 *
	 * @return void
	 */
	public function test_answer_says_what_wp_admin_shows( array $request, $way, $kind, array $expected ) {
		$posts = $this->create_posts_of_kind( $kind );

		$answer = $this->get_copy_info( $way, $posts['the post']->ID );

		$this->assertSame( 200, $answer['status'] );
		$this->assertSame(
			$this->fill_in_the_ids(
				\array_merge(
					[
						'id'               => 'the post',
						'type'             => 'post',
						'status'           => 'draft',
						'is_copy'          => false,
						'is_rewrite_copy'  => false,
						'original'         => null,
						'has_rewrite_copy' => false,
						'rewrite_copy'     => null,
						'can_be_rewritten' => false,
					],
					$expected,
				),
				$posts,
			),
			$answer['data'],
		);
	}

	/**
	 * Provides kinds of posts, who asks about them, and the expected answer.
	 *
	 * In an expected answer, the name of a post stands for its ID.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string, 2: string, 3: array<string, mixed>}>
	 */
	public static function provide_posts_to_ask_about() {
		$author = [ 'role of the user' => 'author' ];

		$original_of_an_administrator  = [
			'id'       => 'the original',
			'title'    => 'The original title',
			'can_edit' => true,
		];
		$rewrite_that_is_not_scheduled = [
			'id'                 => 'the rewrite copy',
			'title'              => 'The rewritten title',
			'status'             => 'draft',
			'scheduled_date'     => null,
			'scheduled_date_gmt' => null,
			'can_edit'           => true,
		];
		$rewrite_of_somebody_else      = [
			'id'                 => null,
			'title'              => null,
			'status'             => 'draft',
			'scheduled_date'     => null,
			'scheduled_date_gmt' => null,
			'can_edit'           => false,
		];
		$scheduled                     = [
			'status'             => 'future',
			'scheduled_date'     => '2037-01-10T09:00:00',
			'scheduled_date_gmt' => '2037-01-10T08:00:00',
		];

		$cases = [
			'a post that is no copy and has no rewrite copy' => [ [], 'an ordinary post', [] ],
			'a page'                                  => [ [], 'an ordinary page', [ 'type' => 'page' ] ],
			'a published post'                        => [
				[],
				'a published post',
				[
					'status'           => 'publish',
					'can_be_rewritten' => true,
				],
			],
			'a published post whose republished rewrite copy stayed behind' => [
				[],
				'a post with a republished rewrite',
				[
					'status'           => 'publish',
					'can_be_rewritten' => true,
				],
			],
			'a published post of a type that is not enabled' => [
				[],
				'a published post of a type that is not enabled',
				[
					'type'   => 'book',
					'status' => 'publish',
				],
			],
			'an author without the right to copy posts, a published post' => [
				$author,
				'a published post',
				[ 'status' => 'publish' ],
			],
			'a copy'                                  => [
				[],
				'a copy',
				[
					'is_copy'  => true,
					'original' => $original_of_an_administrator,
				],
			],
			'a copy whose original was deleted counts as no copy' => [ [], 'a copy of a deleted post', [] ],
			'a rewrite copy'                          => [
				[],
				'a rewrite copy',
				[
					'is_copy'         => true,
					'is_rewrite_copy' => true,
					'original'        => $original_of_an_administrator,
				],
			],
			'a post with a rewrite copy'              => [
				[],
				'a post that is being rewritten',
				[
					'status'           => 'publish',
					'has_rewrite_copy' => true,
					'rewrite_copy'     => $rewrite_that_is_not_scheduled,
				],
			],
			'a post with a scheduled rewrite copy'    => [
				[],
				'a post with a scheduled rewrite',
				[
					'status'           => 'publish',
					'has_rewrite_copy' => true,
					'rewrite_copy'     => \array_merge( $rewrite_that_is_not_scheduled, $scheduled ),
				],
			],
			'a post with a rewrite copy in the trash' => [
				[],
				'a post with a rewrite in the trash',
				[
					'status'           => 'publish',
					'has_rewrite_copy' => true,
					'rewrite_copy'     => \array_merge( $rewrite_that_is_not_scheduled, [ 'status' => 'trash' ] ),
				],
			],
			'an author with a copy of a published post of somebody else gets the ID of the original' => [
				$author,
				'a copy',
				[
					'is_copy'  => true,
					'original' => [
						'id'       => 'the original',
						'title'    => 'The original title',
						'can_edit' => false,
					],
				],
			],
			'an author with a copy of a draft of somebody else gets only the title of the original' => [
				$author,
				'a copy of a draft',
				[
					'is_copy'  => true,
					'original' => [
						'id'       => null,
						'title'    => 'The original title',
						'can_edit' => false,
					],
				],
			],
			'an author whose post somebody else rewrites gets no ID and no title of the rewrite copy' => [
				$author,
				'a post that is being rewritten',
				[
					'status'           => 'publish',
					'has_rewrite_copy' => true,
					'rewrite_copy'     => $rewrite_of_somebody_else,
				],
			],
			'an author whose post somebody else rewrites gets the scheduled date' => [
				$author,
				'a post with a scheduled rewrite',
				[
					'status'           => 'publish',
					'has_rewrite_copy' => true,
					'rewrite_copy'     => \array_merge( $rewrite_of_somebody_else, $scheduled ),
				],
			],
		];

		return self::repeat_for_every_way_to_ask( $cases );
	}

	/**
	 * Tests that a request is refused with the right status and the right code, and that a refusal says nothing about the post.
	 *
	 * @dataProvider provide_requests_to_refuse
	 *
	 * @param array<string, mixed> $request         The request: who makes it.
	 * @param string               $way             The way to ask.
	 * @param string               $kind            The kind of post that the request is about.
	 * @param int                  $expected_status The expected status of the answer.
	 * @param string               $expected_code   The expected code of the error. Empty when WordPress refuses the request itself.
	 *
	 * @return void
	 */
	public function test_request_is_refused( array $request, $way, $kind, $expected_status, $expected_code ) {
		$posts   = $this->create_posts_of_kind( $kind );
		$post_id = ( $posts['the post'] instanceof WP_Post ) ? $posts['the post']->ID : 999_999;

		$answer = $this->get_copy_info( $way, $post_id );

		// A refusal of WordPress itself has no status when the ability is run from PHP.
		if ( $expected_code === '' && $way === 'the ability from PHP' ) {
			$expected_status = 0;
		}

		$this->assertSame( $expected_status, $answer['status'] );
		$this->assertArrayNotHasKey( 'id', $answer['data'] );
		if ( $expected_code !== '' ) {
			$this->assertSame( $expected_code, $answer['data']['code'] );
		}
	}

	/**
	 * Provides requests that are refused, with the expected status and code.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string, 2: string, 3: int, 4: string}>
	 */
	public static function provide_requests_to_refuse() {
		$cases = [
			'a post that does not exist'            => [ [], 'no post', 404, 'duplicate_post_post_not_found' ],
			'a post that the user cannot edit'      => [
				[ 'role of the user' => 'author' ],
				'a post of somebody else',
				403,
				'duplicate_post_cannot_edit',
			],
			'nobody is logged in'                   => [ [ 'role of the user' => '' ], 'a post of somebody else', 401, '' ],
		];

		return self::repeat_for_every_way_to_ask( $cases );
	}

	/**
	 * Tests that the REST route refuses an ID with a fraction in the query of the address. An ID there goes before the one in the path.
	 *
	 * @return void
	 */
	public function test_route_refuses_an_id_with_a_fraction() {
		$post         = $this->create_original();
		$another_post = self::factory()->post->create();

		$answer = $this->send_to_rest_api( 'GET', '/duplicate-post/v1/info/' . $post->ID, [], [ 'post_id' => $another_post . '.7' ] );

		$this->assertSame( 400, $answer['status'] );
		$this->assertSame( 'rest_invalid_param', $answer['data']['code'] );
	}

	/**
	 * Tests that the ability gives the same answer when PHP code runs it with an object as input.
	 *
	 * @return void
	 */
	public function test_ability_takes_an_object_as_input() {
		$posts = $this->create_posts_of_kind( 'a rewrite copy' );

		$answer = $this->get_copy_info( 'the ability from PHP, with an object as input', $posts['the post']->ID );

		$this->assertSame( 200, $answer['status'] );
		$this->assertSame( $this->get_copy_info( 'the ability from PHP', $posts['the post']->ID ), $answer );
	}

	/**
	 * Tests that a request of a logged-in user brings a site up to date on which the plugin was never installed,
	 * and that a request of nobody stores nothing.
	 *
	 * @dataProvider provide_requests_to_a_site_without_the_plugin
	 *
	 * @param array<string, mixed> $request The request: who makes it, and that the plugin was never installed.
	 * @param string               $way     The way to ask.
	 *
	 * @return void
	 */
	public function test_request_brings_the_site_up_to_date( array $request, $way ) {
		$posts = $this->create_posts_of_kind( 'a post of somebody else' );

		$this->get_copy_info( $way, $posts['the post']->ID );

		Site_State::forget_cached_values();

		$is_logged_in = ( $request['role of the user'] !== '' );

		$this->assertSame( ( $is_logged_in ) ? Site_State::get_installed_settings() : [], Site_State::get_plugin_settings() );
		$this->assertSame( ( $is_logged_in ) ? Site_State::INSTALLED_ROLES : [], Site_State::get_roles_that_can_copy() );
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
	 * Creates the post that a request is about, with its original and its rewrite copy.
	 *
	 * The user of the request wrote the post, except for "a post of somebody else". Somebody else wrote the other two posts.
	 *
	 * @param string $kind The kind of post.
	 *
	 * @return array<string, WP_Post|null> The post, its original and its rewrite copy, by name. Null for a post that does not exist.
	 */
	private function create_posts_of_kind( $kind ) {
		$posts = [
			'the post'         => null,
			'the original'     => null,
			'the rewrite copy' => null,
		];

		switch ( $kind ) {
			case 'no post':
				break;
			case 'an ordinary post':
				$posts['the post'] = $this->create_post_of_the_user( 'draft' );
				break;
			case 'an ordinary page':
				$posts['the post'] = $this->create_post_of_the_user( 'draft', 'page' );
				break;
			case 'a published post':
				$posts['the post'] = $this->create_post_of_the_user( 'publish' );
				break;
			case 'a published post of a type that is not enabled':
				\register_post_type( 'book', [ 'public' => true ] );
				$posts['the post'] = $this->create_post_of_the_user( 'publish', 'book' );
				break;
			case 'a post with a republished rewrite':
				$posts['the post'] = $this->create_post_of_the_user( 'publish' );
				$republished_copy  = $this->store_rewrite_copy_of( $posts['the post'] );
				\update_post_meta( $republished_copy->ID, '_dp_has_been_republished', '1' );
				break;
			case 'a post of somebody else':
				$posts['the post'] = $this->create_original( 'draft' );
				break;
			case 'a copy':
			case 'a copy of a draft':
			case 'a copy of a deleted post':
				$original          = $this->create_original( ( $kind === 'a copy of a draft' ) ? 'draft' : 'publish' );
				$posts['the post'] = $this->create_post_of_the_user( 'draft' );
				\update_post_meta( $posts['the post']->ID, '_dp_original', $original->ID );

				if ( $kind === 'a copy of a deleted post' ) {
					\wp_delete_post( $original->ID, true );
				}
				else {
					$posts['the original'] = $original;
				}
				break;
			case 'a rewrite copy':
				$posts['the original'] = $this->create_original();
				$posts['the post']     = $this->store_rewrite_copy_of( $posts['the original'] );
				break;
			case 'a post that is being rewritten':
			case 'a post with a scheduled rewrite':
			case 'a post with a rewrite in the trash':
				$fields = [ 'post_title' => 'The rewritten title' ];
				if ( $kind === 'a post with a scheduled rewrite' ) {
					$fields += [
						'post_status'   => 'future',
						'post_date'     => '2037-01-10 09:00:00',
						'post_date_gmt' => '2037-01-10 08:00:00',
					];
				}

				$somebody_else             = $this->create_original();
				$fields['post_author']     = $somebody_else->post_author;
				$posts['the post']         = $this->create_post_of_the_user( 'publish' );
				$posts['the rewrite copy'] = $this->store_rewrite_copy_of( $posts['the post'], $fields );

				if ( $kind === 'a post with a rewrite in the trash' ) {
					\wp_trash_post( $posts['the rewrite copy']->ID );
				}
				break;
		}

		return $posts;
	}

	/**
	 * Creates a post that the user of the request wrote.
	 *
	 * @param string $status    The status of the post.
	 * @param string $post_type The post type.
	 *
	 * @return WP_Post
	 */
	private function create_post_of_the_user( $status, $post_type = 'post' ) {
		return self::factory()->post->create_and_get(
			[
				'post_type'   => $post_type,
				'post_title'  => 'The title of the post',
				'post_status' => $status,
				'post_author' => Test_Request::USER_ID,
			],
		);
	}

	/**
	 * Puts the ID of a post in the place of its name, in an expected answer.
	 *
	 * @param array<string, mixed>        $expected The expected answer.
	 * @param array<string, WP_Post|null> $posts    The posts, by name.
	 *
	 * @return array<string, mixed>
	 */
	private function fill_in_the_ids( array $expected, array $posts ) {
		$expected['id'] = $posts[ $expected['id'] ]->ID;

		foreach ( [ 'original', 'rewrite_copy' ] as $name ) {
			if ( isset( $expected[ $name ]['id'] ) ) {
				$expected[ $name ]['id'] = $posts[ $expected[ $name ]['id'] ]->ID;
			}
		}

		return $expected;
	}
}
