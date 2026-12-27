<?php

namespace Yoast\WP\Duplicate_Post\Tests\WP\Regression;

use WP_Post;

/**
 * Describes the copy that other software asks for: what the plugin answers, what it stores,
 * and which requests it refuses.
 *
 * Every test is one request to the REST API, with the user of the case logged in. Each case runs
 * once for every way in which other software can ask.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 *
 * @coversNothing
 */
final class Copy_Request_Test extends Separate_Request_TestCase {

	use Stored_Rewrites;

	/**
	 * The ways in which other software can ask for a copy.
	 *
	 * @var array<int, string>
	 */
	private const WAYS_TO_ASK = [
		'the REST route',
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
	 * Tests that a request makes one copy that follows the settings of the site, the word "draft" and the choices
	 * of the request, and that the answer names the copy.
	 *
	 * @dataProvider provide_requests_that_make_a_copy
	 *
	 * @param array<string, mixed> $request  The request: who makes it and what is stored.
	 * @param string               $way      The way to ask.
	 * @param array<string, mixed> $input    What the request gives besides the post.
	 * @param array<string, mixed> $expected The parts of the copy that differ from a copy made with the installed settings.
	 *
	 * @return void
	 */
	public function test_request_makes_a_copy( array $request, $way, array $input, array $expected ) {
		$original = $this->create_original();

		$answer = $this->ask_for_copy( $way, $original->ID, $input );

		$copy = $this->get_only_copy_of( $original );

		$this->assertSame( $this->get_status_of_a_made_copy( $way ), $answer['status'] );
		$this->assertSame(
			[
				'id'          => $copy->ID,
				'original_id' => $original->ID,
				'status'      => $copy->post_status,
				'edit_link'   => \admin_url( 'post.php?post=' . $copy->ID . '&action=edit' ),
			],
			$answer['data'],
		);
		$this->assertSame(
			\array_merge(
				[
					'title'   => 'The original title',
					'status'  => 'draft',
					'summary' => 'The original summary.',
					'author'  => Test_Request::USER_ID,
				],
				$expected,
			),
			[
				'title'   => $copy->post_title,
				'status'  => $copy->post_status,
				'summary' => $copy->post_excerpt,
				'author'  => (int) $copy->post_author,
			],
		);
	}

	/**
	 * Provides requests that make a copy, with the parts of the copy that differ from a copy made with the installed settings.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string, 2: array<string, mixed>, 3: array<string, mixed>}>
	 */
	public static function provide_requests_that_make_a_copy() {
		$status_ticked = [ 'settings' => [ 'duplicate_post_copystatus' => '1' ] ];

		$cases = [
			'nothing more than the post'                   => [ [], [], [] ],
			'nothing more, "Status" ticked in the settings' => [ $status_ticked, [], [ 'status' => 'publish' ] ],
			'a draft, "Status" ticked in the settings'     => [ $status_ticked, [ 'draft' => true ], [] ],
			'not a draft, "Status" ticked in the settings' => [ $status_ticked, [ 'draft' => false ], [ 'status' => 'publish' ] ],
			'two choices of an administrator'              => [
				[],
				[
					'copy_status'  => true,
					'copy_excerpt' => false,
				],
				[
					'status'  => 'publish',
					'summary' => '',
				],
			],
			'a choice that is the same as the setting'     => [ [], [ 'copy_status' => false ], [] ],
			'a draft and the choice for the status of the original' => [
				[],
				[
					'draft'       => true,
					'copy_status' => true,
				],
				[],
			],
		];

		return self::repeat_for_every_way_to_ask( $cases );
	}

	/**
	 * Tests that the REST route takes the five choices that are not a yes or a no.
	 *
	 * @return void
	 */
	public function test_route_takes_the_choices_that_are_not_yes_or_no() {
		$original = $this->create_original();
		\update_post_meta( $original->ID, 'size', 'large' );
		\wp_set_object_terms( $original->ID, [ 'A category' ], 'category' );

		$answer = $this->ask_for_copy(
			'the REST route',
			$original->ID,
			[
				'title_prefix'           => 'Copy of',
				'title_suffix'           => '(second version)',
				'increase_menu_order_by' => 5,
				'meta_excludelist'       => [ 'colour' ],
				'taxonomies_excludelist' => [ 'post_tag' ],
			],
		);

		$copy = $this->get_only_copy_of( $original );

		$this->assertSame( 201, $answer['status'] );
		$this->assertSame( 'Copy of The original title (second version)', $copy->post_title );
		$this->assertSame( ( $original->menu_order + 5 ), $copy->menu_order );
		$this->assertSame( '', \get_post_meta( $copy->ID, 'colour', true ) );
		$this->assertSame( 'large', \get_post_meta( $copy->ID, 'size', true ) );
		$this->assertSame( [], \wp_get_object_terms( $copy->ID, 'post_tag', [ 'fields' => 'names' ] ) );
		$this->assertSame( [ 'A category' ], \wp_get_object_terms( $copy->ID, 'category', [ 'fields' => 'names' ] ) );
	}

	/**
	 * Tests that a role can change the settings for one copy after other code gave it the right to do so.
	 *
	 * @dataProvider provide_an_editor
	 *
	 * @param array<string, mixed> $request The request: who makes it.
	 * @param string               $way     The way to ask.
	 *
	 * @return void
	 */
	public function test_other_code_can_give_the_right_to_change_the_settings( array $request, $way ) {
		$original = $this->create_original();

		\add_filter(
			'map_meta_cap',
			static function ( $caps, $cap ) {
				return ( $cap === 'duplicate_post_override_settings' ) ? [ 'edit_others_posts' ] : $caps;
			},
			20,
			2,
		);

		$answer = $this->ask_for_copy( $way, $original->ID, [ 'copy_status' => true ] );

		$this->assertSame( $this->get_status_of_a_made_copy( $way ), $answer['status'] );
		$this->assertSame( 'publish', $this->get_only_copy_of( $original )->post_status );
	}

	/**
	 * Provides a request of an editor.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function provide_an_editor() {
		return self::repeat_for_every_way_to_ask( [ 'an editor' => [ [ 'role of the user' => 'editor' ] ] ] );
	}

	/**
	 * Tests that a request is refused with the right status and the right code, and that no post is added.
	 *
	 * @dataProvider provide_requests_to_refuse
	 *
	 * @param array<string, mixed> $request         The request: who makes it and what is stored.
	 * @param string               $way             The way to ask.
	 * @param string               $kind            The kind of post that the request is about.
	 * @param array<string, mixed> $input           What the request gives besides the post.
	 * @param int                  $expected_status The expected status of the answer.
	 * @param string               $expected_code   The expected code of the error. Empty when WordPress refuses the request itself,
	 *                                              before the plugin looks at the post.
	 *
	 * @return void
	 */
	public function test_request_is_refused( array $request, $way, $kind, array $input, $expected_status, $expected_code ) {
		$post         = $this->create_post_of_kind( $kind );
		$posts_before = $this->get_all_post_ids();

		$answer = $this->ask_for_copy( $way, ( $post instanceof WP_Post ) ? $post->ID : 999_999, $input );

		$this->assertSame( $expected_status, $answer['status'] );
		$this->assertArrayNotHasKey( 'id', $answer['data'] );
		if ( $expected_code !== '' ) {
			$this->assertSame( $expected_code, $answer['data']['code'] );
		}
		else {
			$this->assertStringStartsNotWith( 'duplicate_post_', $answer['data']['code'] );
		}
		$this->assertSame( $posts_before, $this->get_all_post_ids() );
	}

	/**
	 * Provides requests that are refused, with the expected status and code.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string, 2: string, 3: array<string, mixed>, 4: int, 5: string}>
	 */
	public static function provide_requests_to_refuse() {
		$author_who_may_copy = [
			'role of the user' => 'author',
			'rights'           => [
				'author' => [ 'copy_posts' => true ],
			],
		];

		$cases = [
			'nobody is logged in'                          => [ [ 'role of the user' => '' ], 'a post of somebody else', [], 401, '' ],
			'a user who may not copy posts'                => [ [ 'role of the user' => 'author' ], 'a post of the user', [], 403, '' ],
			'a post that the user cannot edit'             => [ $author_who_may_copy, 'a post of somebody else', [], 403, 'duplicate_post_cannot_edit' ],
			'a post that does not exist'                   => [ [], 'no post', [], 404, 'duplicate_post_post_not_found' ],
			'a rewrite copy'                               => [ [], 'a rewrite copy', [], 400, 'duplicate_post_is_rewrite_copy' ],
			'a post, on a site that only copies pages'     => [
				[ 'settings' => [ 'duplicate_post_types_enabled' => [ 'page' ] ] ],
				'a post of somebody else',
				[],
				400,
				'duplicate_post_post_type_not_enabled',
			],
			'an attachment'                                => [ [], 'an attachment', [], 400, 'duplicate_post_post_type_not_enabled' ],
			'a choice of a user without the right for it'  => [
				[ 'role of the user' => 'editor' ],
				'a post of somebody else',
				[ 'copy_excerpt' => false ],
				403,
				'duplicate_post_cannot_override_settings',
			],
			'a choice and a draft, of a user without the right for the choice' => [
				[ 'role of the user' => 'editor' ],
				'a post of somebody else',
				[
					'draft'        => true,
					'copy_excerpt' => false,
				],
				403,
				'duplicate_post_cannot_override_settings',
			],
			'a choice that is the same as the setting, of a user without the right for it' => [
				[ 'role of the user' => 'editor' ],
				'a post of somebody else',
				[ 'copy_excerpt' => true ],
				403,
				'duplicate_post_cannot_override_settings',
			],
		];

		return self::repeat_for_every_way_to_ask( $cases );
	}

	/**
	 * Tests that the copy of a page leaves out a page under it that the user may not edit.
	 *
	 * @dataProvider provide_a_user_who_may_edit_only_their_own_pages
	 *
	 * @param array<string, mixed> $request The request: who makes it and what is stored.
	 * @param string               $way     The way to ask.
	 *
	 * @return void
	 */
	public function test_child_that_the_user_may_not_edit_is_left_out( array $request, $way ) {
		$parent = self::factory()->post->create_and_get(
			[
				'post_type'   => 'page',
				'post_title'  => 'The parent',
				'post_author' => Test_Request::USER_ID,
			],
		);
		foreach ( [
			'The child of the user'      => Test_Request::USER_ID,
			'The child of somebody else' => self::factory()->user->create( [ 'role' => 'editor' ] ),
		] as $title => $author ) {
			self::factory()->post->create(
				[
					'post_type'   => 'page',
					'post_title'  => $title,
					'post_parent' => $parent->ID,
					'post_author' => $author,
				],
			);
		}
		$posts_before = \count( $this->get_all_post_ids() );

		$answer = $this->ask_for_copy( $way, $parent->ID );

		$this->assertSame( $this->get_status_of_a_made_copy( $way ), $answer['status'] );
		$this->assertSame( ( $posts_before + 2 ), \count( $this->get_all_post_ids() ) );
		$this->assertSame(
			[ 'The child of the user' ],
			\wp_list_pluck(
				\get_posts(
					[
						'post_type'   => 'page',
						'post_status' => 'any',
						'post_parent' => $answer['data']['id'],
					],
				),
				'post_title',
			),
		);
	}

	/**
	 * Provides a request of a user who may copy posts and edit their own pages, on a site that copies children.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function provide_a_user_who_may_edit_only_their_own_pages() {
		$cases = [
			'an author who may edit their own pages' => [
				[
					'role of the user' => 'author',
					'settings'         => [ 'duplicate_post_copychildren' => '1' ],
					'rights'           => [
						'author' => [
							'copy_posts'           => true,
							'edit_pages'           => true,
							'edit_published_pages' => true,
						],
					],
				],
			],
		];

		return self::repeat_for_every_way_to_ask( $cases );
	}

	/**
	 * Tests that a request of a logged-in user brings a site up to date on which the plugin was never installed
	 * and makes the copy, and that a request of nobody stores nothing.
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

		$this->ask_for_copy( $way, $original->ID );

		Site_State::forget_cached_values();

		$is_logged_in = ( $request['role of the user'] !== '' );

		$this->assertSame( ( $is_logged_in ) ? Site_State::get_installed_settings() : [], Site_State::get_plugin_settings() );
		$this->assertSame( ( $is_logged_in ) ? Site_State::INSTALLED_ROLES : [], Site_State::get_roles_that_can_copy() );
		$this->assertSame( ( $is_logged_in ) ? ( $posts_before + 1 ) : $posts_before, \count( $this->get_all_post_ids() ) );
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
	 * Tells which status the answer has when a copy was made.
	 *
	 * @param string $way The way to ask.
	 *
	 * @return int
	 */
	private function get_status_of_a_made_copy( $way ) {
		return ( $way === 'the REST route' ) ? 201 : 200;
	}

	/**
	 * Reads the one post that names a post as its original.
	 *
	 * @param WP_Post $original The original.
	 *
	 * @return WP_Post The copy.
	 */
	private function get_only_copy_of( WP_Post $original ) {
		$copies = [];
		foreach ( $this->get_all_post_ids() as $post_id ) {
			if ( (int) \get_post_meta( $post_id, '_dp_original', true ) === $original->ID ) {
				$copies[] = \get_post( $post_id );
			}
		}

		$this->assertCount( 1, $copies );

		return $copies[0];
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
			case 'a post of somebody else':
				return $this->create_original();
			case 'a post of the user':
				return self::factory()->post->create_and_get( [ 'post_author' => Test_Request::USER_ID ] );
			case 'a rewrite copy':
				return $this->store_rewrite_copy_of( $this->create_original() );
			case 'an attachment':
				return \get_post( self::factory()->attachment->create() );
		}

		return null;
	}
}
