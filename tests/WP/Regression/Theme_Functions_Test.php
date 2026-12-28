<?php

namespace Yoast\WP\Duplicate_Post\Tests\WP\Regression;

use WP_Post;

/**
 * Describes the functions that the plugin documents for theme authors.
 *
 * Every test is one request for a page of the site, the place where a theme calls these
 * functions. No wp-admin code is loaded. Copies and rewrite copies are stored the way the
 * plugin stores them on a site, so that no test needs wp-admin to make one.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 *
 * @coversNothing
 */
final class Theme_Functions_Test extends Separate_Request_TestCase {

	/**
	 * The kind of request.
	 *
	 * @return string
	 */
	protected function get_request_kind() {
		return Test_Request::FRONT_END;
	}

	/**
	 * The role of the user who makes the request: the first value of a case, or an administrator.
	 *
	 * @return string
	 */
	protected function get_user_role() {
		return ( $this->getProvidedData()[0] ?? 'administrator' );
	}

	/**
	 * The settings that were changed before the request: the second value of a case.
	 *
	 * @return array<string, mixed>
	 */
	protected function get_stored_settings() {
		return ( $this->getProvidedData()[1] ?? [] );
	}

	/**
	 * Tests who gets a link, and for which posts.
	 *
	 * @dataProvider provide_who_gets_a_link
	 *
	 * @param string               $role             The role of the user, or an empty text when nobody is logged in.
	 * @param array<string, mixed> $settings         The settings that were changed before the request.
	 * @param string               $kind_of_post     The kind of post the link is asked for.
	 * @param bool                 $is_link_expected Whether the user gets a link.
	 *
	 * @return void
	 */
	public function test_link_is_only_handed_out_when_copying_is_possible( $role, array $settings, $kind_of_post, $is_link_expected ) {
		$this->assertSame( ( $role !== '' ), \is_user_logged_in() );

		$post_id = $this->create_post_of_kind( $kind_of_post );

		$this->assertSame( $is_link_expected, ( $this->get_copy_link( $post_id ) !== '' ) );
		$this->assertSame( $is_link_expected, ( $this->print_copy_link( null, '<li>', '</li>', $post_id ) !== '' ) );
	}

	/**
	 * Provides users, settings and posts, and whether there is a link.
	 *
	 * @return array<string, array{0: string, 1: array<string, mixed>, 2: string, 3: bool}>
	 */
	public static function provide_who_gets_a_link() {
		return [
			'an administrator, for a post'     => [ 'administrator', [], 'post', true ],
			'an editor, for a post'            => [ 'editor', [], 'post', true ],
			'an administrator, for a page'     => [ 'administrator', [], 'page', true ],
			'an author: the role may not copy' => [ 'author', [], 'post', false ],
			'a visitor who is not logged in'   => [ '', [], 'post', false ],
			'a post type that is not ticked on the Permissions tab' => [ 'administrator', [ 'duplicate_post_types_enabled' => [ 'page' ] ], 'post', false ],
			'the ticked post types stored as one name: that type' => [ 'administrator', [ 'duplicate_post_types_enabled' => 'post' ], 'post', true ],
			'the ticked post types stored as one name: another type' => [ 'administrator', [ 'duplicate_post_types_enabled' => 'post' ], 'page', false ],
			'a rewrite copy'                   => [ 'administrator', [], 'rewrite copy', false ],
			'a post that does not exist'       => [ 'administrator', [], 'missing', false ],
		];
	}

	/**
	 * Tests that the link function hands back the address that makes a new draft, with a check that only fits that post.
	 *
	 * @return void
	 */
	public function test_link_makes_a_new_draft() {
		$post_id = $this->create_post_of_kind( 'post' );
		$link    = $this->read_link( $this->get_copy_link( $post_id ) );

		$this->assertSame( \admin_url( 'admin.php' ), $link['address'] );
		$this->assertSame( [ '_wpnonce', 'action', 'post' ], $this->get_sorted_names( $link['fields'] ) );
		$this->assertSame( 'duplicate_post_new_draft', $link['fields']['action'] );
		$this->assertSame( (string) $post_id, $link['fields']['post'] );
		$this->assertSame( 1, \wp_verify_nonce( $link['fields']['_wpnonce'], 'duplicate_post_new_draft_' . $post_id ) );
		$this->assertFalse( \wp_verify_nonce( $link['fields']['_wpnonce'], 'duplicate_post_new_draft_' . ( $post_id + 1 ) ) );
		$this->assertFalse( \wp_verify_nonce( $link['fields']['_wpnonce'], 'duplicate_post_clone_' . $post_id ) );
	}

	/**
	 * Tests that the link function hands back the address that makes a copy and stays on the list, when asked.
	 *
	 * @return void
	 */
	public function test_link_makes_a_copy_and_stays_on_the_list() {
		$post_id = $this->create_post_of_kind( 'post' );
		$link    = $this->read_link( $this->get_copy_link( $post_id, 'display', false ) );

		$this->assertSame( \admin_url( 'admin.php' ), $link['address'] );
		$this->assertSame( [ '_wpnonce', 'action', 'post' ], $this->get_sorted_names( $link['fields'] ) );
		$this->assertSame( 'duplicate_post_clone', $link['fields']['action'] );
		$this->assertSame( (string) $post_id, $link['fields']['post'] );
		$this->assertSame( 1, \wp_verify_nonce( $link['fields']['_wpnonce'], 'duplicate_post_clone_' . $post_id ) );
		$this->assertFalse( \wp_verify_nonce( $link['fields']['_wpnonce'], 'duplicate_post_new_draft_' . $post_id ) );
	}

	/**
	 * Tests that the link is written for HTML, whatever context the theme asks for.
	 *
	 * @return void
	 */
	public function test_link_is_written_for_html_in_every_context() {
		$post_id = $this->create_post_of_kind( 'post' );

		$link = $this->get_copy_link( $post_id );

		$this->assertStringContainsString( 'action=duplicate_post_new_draft&amp;post=' . $post_id . '&amp;_wpnonce=', $link );
		$this->assertSame( $link, $this->get_copy_link( $post_id, 'display' ) );
		$this->assertSame( $link, $this->get_copy_link( $post_id, 'raw' ) );
	}

	/**
	 * Tests that the link function uses the post that is being shown when no post is named.
	 *
	 * @return void
	 */
	public function test_link_is_for_the_post_being_shown() {
		$post_id         = $this->create_post_of_kind( 'post' );
		$GLOBALS['post'] = \get_post( $post_id );

		$link = $this->read_link( $this->get_copy_link() );

		$this->assertSame( (string) $post_id, $link['fields']['post'] );
		$this->assertSame( $this->print_copy_link( null, '', '', $post_id ), $this->print_copy_link() );
	}

	/**
	 * Tests that other code can change the address of the link, and is told the post, the context and the action.
	 *
	 * @return void
	 */
	public function test_address_of_the_link_can_be_changed_by_other_code() {
		$post_id  = $this->create_post_of_kind( 'post' );
		$received = [];

		\add_filter(
			'duplicate_post_get_clone_post_link',
			static function ( $address, $id, $context, $action ) use ( &$received ) {
				$received[] = [ $address, $id, $context, $action ];

				return 'https://example.org/copy?post=' . $id;
			},
			10,
			4,
		);

		$link = $this->read_link( $this->get_copy_link( $post_id, 'raw', false ) );
		$this->get_copy_link( $post_id );

		$this->assertSame(
			[
				[ \admin_url( 'admin.php?action=duplicate_post_clone&post=' . $post_id ), $post_id, 'raw', 'duplicate_post_clone' ],
				[ \admin_url( 'admin.php?action=duplicate_post_new_draft&amp;post=' . $post_id ), $post_id, 'display', 'duplicate_post_new_draft' ],
			],
			$received,
		);
		$this->assertSame( 'https://example.org/copy', $link['address'] );
		$this->assertSame( (string) $post_id, $link['fields']['post'] );
		$this->assertSame( 1, \wp_verify_nonce( $link['fields']['_wpnonce'], 'duplicate_post_clone_' . $post_id ) );
	}

	/**
	 * Tests that other code can hide the link, or show it where the plugin would not, and is told the post.
	 *
	 * @return void
	 */
	public function test_other_code_decides_whether_there_is_a_link() {
		$post_id       = $this->create_post_of_kind( 'post' );
		$attachment_id = self::factory()->attachment->create();
		$received      = [];

		\add_filter(
			'duplicate_post_show_link',
			static function ( $is_shown, $post ) use ( &$received ) {
				$received[ $post->ID ] = $is_shown;

				return ! $is_shown;
			},
			10,
			2,
		);

		$this->assertSame( '', $this->get_copy_link( $post_id ) );
		$this->assertNotSame( '', $this->get_copy_link( $attachment_id ) );
		$this->assertSame(
			[
				$post_id       => true,
				$attachment_id => false,
			],
			$received,
		);
	}

	/**
	 * Tests that other code cannot make a link appear for a rewrite copy.
	 *
	 * @return void
	 */
	public function test_other_code_cannot_show_a_link_for_a_rewrite_copy() {
		\add_filter( 'duplicate_post_show_link', '__return_true' );

		$this->assertSame( '', $this->get_copy_link( $this->create_post_of_kind( 'rewrite copy' ) ) );
	}

	/**
	 * Tests that the function that prints the link prints it with the default text.
	 *
	 * @return void
	 */
	public function test_printed_link_with_the_default_text() {
		$post_id = $this->create_post_of_kind( 'post' );
		$address = $this->get_copy_link( $post_id );

		$this->assertSame(
			'<a class="post-clone-link" href="' . \esc_url( $address ) . '">Copy to a new draft</a>',
			$this->print_copy_link( null, '', '', $post_id ),
		);
	}

	/**
	 * Tests that the function that prints the link uses the text and the surrounding HTML it is given.
	 *
	 * @return void
	 */
	public function test_printed_link_with_a_given_text() {
		$post_id = $this->create_post_of_kind( 'post' );
		$address = $this->get_copy_link( $post_id );

		$this->assertSame(
			'<li><a class="post-clone-link" href="' . \esc_url( $address ) . '">Copy &amp; edit</a></li>',
			$this->print_copy_link( 'Copy & edit', '<li>', '</li>', $post_id ),
		);
	}

	/**
	 * Tests that other code can change the printed link through the filter with the name of the function.
	 *
	 * @return void
	 */
	public function test_printed_link_can_be_changed_by_other_code() {
		$post_id  = $this->create_post_of_kind( 'post' );
		$received = [];

		\add_filter(
			'duplicate_post_clone_post_link',
			static function ( $link, $id ) use ( &$received ) {
				$received[] = [ $link, $id ];

				return '<button>Copy</button>';
			},
			10,
			2,
		);

		$this->assertSame( '<li><button>Copy</button></li>', $this->print_copy_link( null, '<li>', '</li>', $post_id ) );
		$this->assertSame(
			[ [ '<a class="post-clone-link" href="' . \esc_url( $this->get_copy_link( $post_id ) ) . '">Copy to a new draft</a>', $post_id ] ],
			$received,
		);
	}

	/**
	 * Tests that the function for the original hands back the post a copy was made from, in the form that is asked for.
	 *
	 * @return void
	 */
	public function test_original_of_a_copy() {
		$original_id = $this->create_post_of_kind( 'post' );
		$copy_id     = $this->create_copy_of( $original_id );

		$as_object = $this->get_original_of( $copy_id );
		$this->assertInstanceOf( WP_Post::class, $as_object );
		$this->assertSame( $original_id, $as_object->ID );

		$this->assertSame( $original_id, $this->get_original_of( \get_post( $copy_id ) )->ID );

		$by_name = $this->get_original_of( $copy_id, \ARRAY_A );
		$this->assertIsArray( $by_name );
		$this->assertSame( $original_id, $by_name['ID'] );
		$this->assertSame( 'The original title', $by_name['post_title'] );

		$by_number = $this->get_original_of( $copy_id, \ARRAY_N );
		$this->assertIsArray( $by_number );
		$this->assertSame( \array_values( $by_name ), $by_number );

		$GLOBALS['post'] = \get_post( $copy_id );

		$this->assertSame( $original_id, $this->get_original_of()->ID );
	}

	/**
	 * Tests that the function for the original hands back nothing when there is no original to hand back.
	 *
	 * @return void
	 */
	public function test_no_original_when_there_is_none() {
		$original_id = $this->create_post_of_kind( 'post' );
		$copy_id     = $this->create_copy_of( $original_id );

		$this->assertNull( $this->get_original_of( $original_id ), 'A post that is not a copy has an original.' );
		$this->assertNull( $this->get_original_of( $this->create_post_of_kind( 'missing' ) ), 'A post that does not exist has an original.' );

		\wp_delete_post( $original_id, true );

		$this->assertNull( $this->get_original_of( $copy_id ), 'A copy still has an original after the original was deleted.' );
	}

	/**
	 * Tests that the function for post types follows the Permissions tab.
	 *
	 * @dataProvider provide_enabled_post_types
	 *
	 * @param string               $role     The role of the user.
	 * @param array<string, mixed> $settings The settings that were changed before the request.
	 * @param array<string, bool>  $expected Whether each post type is enabled.
	 *
	 * @return void
	 */
	public function test_post_type_is_enabled_when_it_is_ticked( $role, array $settings, array $expected ) {
		$actual = [];
		foreach ( \array_keys( $expected ) as $post_type ) {
			$actual[ $post_type ] = $this->is_post_type_enabled( $post_type );
		}

		$this->assertSame( $expected, $actual );
	}

	/**
	 * Provides stored post types, and which post types are enabled.
	 *
	 * @return array<string, array{0: string, 1: array<string, mixed>, 2: array<string, bool>}>
	 */
	public static function provide_enabled_post_types() {
		return [
			'the settings of an installed site' => [
				'administrator',
				[],
				[
					'post'       => true,
					'page'       => true,
					'attachment' => false,
				],
			],
			'only pages ticked' => [
				'administrator',
				[ 'duplicate_post_types_enabled' => [ 'page' ] ],
				[
					'post' => false,
					'page' => true,
				],
			],
			'stored as one name and not as a list' => [
				'administrator',
				[ 'duplicate_post_types_enabled' => 'page' ],
				[
					'post' => false,
					'page' => true,
				],
			],
			'nothing stored: posts and pages' => [
				'administrator',
				[ 'duplicate_post_types_enabled' => null ],
				[
					'post'       => true,
					'page'       => true,
					'attachment' => false,
				],
			],
			'the same for a visitor who is not logged in' => [
				'',
				[ 'duplicate_post_types_enabled' => [ 'page' ] ],
				[
					'post' => false,
					'page' => true,
				],
			],
		];
	}

	/**
	 * Tests that other code can change the enabled post types, and is given the ticked ones.
	 *
	 * @return void
	 */
	public function test_enabled_post_types_can_be_changed_by_other_code() {
		$received = [];

		\add_filter(
			'duplicate_post_enabled_post_types',
			static function ( $post_types ) use ( &$received ) {
				$received[] = $post_types;

				return [ 'recipe' ];
			},
		);

		$this->assertTrue( $this->is_post_type_enabled( 'recipe' ) );
		$this->assertFalse( $this->is_post_type_enabled( 'post' ) );
		$this->assertSame( [ [ 'post', 'page' ], [ 'post', 'page' ] ], $received );
	}

	/**
	 * Creates the post a case asks for.
	 *
	 * @param string $kind The kind of post: `post`, `page`, `rewrite copy` or `missing`.
	 *
	 * @return int The ID of the post. For `missing`, an ID that no post has.
	 */
	private function create_post_of_kind( $kind ) {
		$post_id = self::factory()->post->create(
			[
				'post_title'  => 'The original title',
				'post_type'   => ( $kind === 'page' ) ? 'page' : 'post',
				'post_author' => self::factory()->user->create( [ 'role' => 'editor' ] ),
			],
		);

		if ( $kind === 'rewrite copy' ) {
			\update_post_meta( $post_id, '_dp_is_rewrite_republish_copy', '1' );
		}

		return ( $kind === 'missing' ) ? ( $post_id + 1000 ) : $post_id;
	}

	/**
	 * Stores a copy of a post the way the plugin stores one.
	 *
	 * @param int $original_id The post the copy was made from.
	 *
	 * @return int The ID of the copy.
	 */
	private function create_copy_of( $original_id ) {
		$copy_id = self::factory()->post->create(
			[
				'post_title'  => 'The copy',
				'post_status' => 'draft',
			],
		);

		\update_post_meta( $copy_id, '_dp_original', $original_id );

		return $copy_id;
	}

	/**
	 * Lists the names of the fields of a link, sorted.
	 *
	 * @param array<string, string> $fields The fields.
	 *
	 * @return array<int, string>
	 */
	private function get_sorted_names( array $fields ) {
		$names = \array_keys( $fields );
		\sort( $names, \SORT_STRING );

		return $names;
	}

	/**
	 * Splits a link into its address and its fields.
	 *
	 * @param string $link The link, as a theme would print it.
	 *
	 * @return array{address: string, fields: array<string, string>}
	 */
	private function read_link( $link ) {
		$this->assertNotSame( '', $link, 'No link was handed back.' );

		$parts  = \explode( '?', \html_entity_decode( $link, \ENT_QUOTES ), 2 );
		$fields = [];
		\parse_str( ( $parts[1] ?? '' ), $fields );

		return [
			'address' => $parts[0],
			'fields'  => $fields,
		];
	}
}
