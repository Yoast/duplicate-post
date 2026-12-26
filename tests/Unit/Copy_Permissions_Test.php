<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit;

use Brain\Monkey\Functions;
use Mockery;
use WP_Error;
use WP_Post;
use Yoast\WP\Duplicate_Post\Copy_Links;
use Yoast\WP\Duplicate_Post\Copy_Permissions;
use Yoast\WP\Duplicate_Post\Post_Types;

/**
 * Test the Copy_Permissions class.
 */
final class Copy_Permissions_Test extends TestCase {

	/**
	 * The post types that the plugin works on.
	 *
	 * @var Post_Types|Mockery\MockInterface
	 */
	private $post_types;

	/**
	 * The links between a post and its copies.
	 *
	 * @var Copy_Links|Mockery\MockInterface
	 */
	private $copy_links;

	/**
	 * The instance.
	 *
	 * @var Copy_Permissions
	 */
	private $instance;

	/**
	 * Sets the instance.
	 *
	 * @return void
	 */
	protected function set_up() {
		parent::set_up();

		$this->post_types = Mockery::mock( Post_Types::class );
		$this->copy_links = Mockery::mock( Copy_Links::class );
		$this->instance   = new Copy_Permissions( $this->post_types, $this->copy_links );
	}

	/**
	 * Tests the can_user_copy function.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Copy_Permissions::can_user_copy
	 *
	 * @return void
	 */
	public function test_can_user_copy() {
		Functions\expect( 'current_user_can' )
			->twice()
			->with( 'copy_posts' )
			->andReturn( true, false );

		$this->assertTrue( $this->instance->can_user_copy() );
		$this->assertFalse( $this->instance->can_user_copy() );
	}

	/**
	 * Tests that copying a post needs the right to copy and the right to edit that post.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Copy_Permissions::can_user_copy_post
	 *
	 * @dataProvider provide_rights_of_the_user
	 *
	 * @param bool $can_copy Whether the role of the user is allowed to copy.
	 * @param bool $can_edit Whether the user is allowed to edit the post.
	 * @param bool $expected The expected answer.
	 *
	 * @return void
	 */
	public function test_can_user_copy_post( $can_copy, $can_edit, $expected ) {
		$this->stub_rights_of_the_user( $can_copy, $can_edit );

		$this->assertSame( $expected, $this->instance->can_user_copy_post( $this->get_post() ) );
	}

	/**
	 * Tests that republishing needs the right to edit the original, and not the right to copy.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Copy_Permissions::can_user_republish
	 *
	 * @dataProvider provide_rights_of_the_user
	 *
	 * @param bool $can_copy Whether the role of the user is allowed to copy.
	 * @param bool $can_edit Whether the user is allowed to edit the original.
	 *
	 * @return void
	 */
	public function test_can_user_republish( $can_copy, $can_edit ) {
		$this->stub_rights_of_the_user( $can_copy, $can_edit );

		$this->assertSame( $can_edit, $this->instance->can_user_republish( $this->get_post() ) );
	}

	/**
	 * Tests that a post can be copied when every rule allows it, and that the first rule that fails gives the reason.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Copy_Permissions::check_copy
	 *
	 * @dataProvider provide_posts_to_check
	 *
	 * @param array<string, bool|string> $situation        What differs from a post that the user can copy.
	 * @param string                     $expected_code    The code of the expected error. Empty when the post can be copied.
	 * @param string                     $expected_message The message of the expected error.
	 *
	 * @return void
	 */
	public function test_check_copy( array $situation, $expected_code, $expected_message ) {
		$situation = \array_merge(
			[
				'can copy'             => true,
				'can edit'             => true,
				'can create'           => true,
				'is a rewrite copy'    => false,
				'post type'            => 'post',
				'is post type enabled' => true,
			],
			$situation,
		);

		$this->stub_translations_of_the_plugin();
		$this->stub_rights_of_the_user(
			$situation['can copy'],
			$situation['can edit'],
			( $situation['can create'] ) ? [ 'create_' . $situation['post type'] . 's' ] : [],
		);
		$this->stub_post_types_with_their_own_capability();

		$post            = $this->get_post();
		$post->post_type = $situation['post type'];

		$this->copy_links
			->allows( 'is_rewrite_copy' )
			->with( $post )
			->andReturn( $situation['is a rewrite copy'] );
		$this->post_types
			->allows( 'is_enabled' )
			->with( $situation['post type'] )
			->andReturn( $situation['is post type enabled'] );

		$result = $this->instance->check_copy( $post );

		if ( $expected_code === '' ) {
			$this->assertTrue( $result );

			return;
		}

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( $expected_code, $result->get_error_code() );
		$this->assertSame( $expected_message, $result->get_error_message() );
	}

	/**
	 * Tests that creating posts of a post type needs the capability that the post type names for it,
	 * and the capability to edit posts for a post type that is not registered.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Copy_Permissions::can_user_create_posts
	 *
	 * @dataProvider provide_capabilities_to_create
	 *
	 * @param string             $post_type    The post type.
	 * @param array<int, string> $capabilities The capabilities that the user has.
	 * @param bool               $expected     The expected answer.
	 *
	 * @return void
	 */
	public function test_can_user_create_posts( $post_type, array $capabilities, $expected ) {
		$this->stub_rights_of_the_user( true, true, $capabilities );
		$this->stub_post_types_with_their_own_capability();

		$this->assertSame( $expected, $this->instance->can_user_create_posts( $post_type ) );
	}

	/**
	 * Provides post types, the capabilities of the user, and whether the user can create posts of the post type.
	 *
	 * @return array<string, array{0: string, 1: array<int, string>, 2: bool}>
	 */
	public static function provide_capabilities_to_create() {
		return [
			'the user has the capability of the post type' => [ 'book', [ 'create_books' ], true ],
			'the user has the capability for posts only'   => [ 'book', [ 'edit_posts', 'create_posts' ], false ],
			'a post type that is not registered, with the capability to edit posts' => [ 'not_registered', [ 'edit_posts' ], true ],
			'a post type that is not registered, without the capability to edit posts' => [ 'not_registered', [ 'create_not_registereds' ], false ],
		];
	}

	/**
	 * Provides posts to check, each with the expected answer.
	 *
	 * @return array<string, array{0: array<string, bool|string>, 1: string, 2: string}>
	 */
	public static function provide_posts_to_check() {
		$book = [
			'post type'            => 'book',
			'is post type enabled' => false,
		];

		return [
			'a post that the user can copy'  => [ [], '', '' ],
			'the user may not copy posts'    => [
				[ 'can copy' => false ],
				'duplicate_post_cannot_copy',
				'translated: Current user is not allowed to copy posts.',
			],
			'the user may not edit the post' => [
				[ 'can edit' => false ],
				'duplicate_post_cannot_edit',
				'translated: You aren\'t allowed to duplicate this post',
			],
			'the user may not create posts of that post type' => [
				[ 'can create' => false ],
				'duplicate_post_cannot_create',
				'translated: You aren\'t allowed to create posts of this type',
			],
			'the post is a rewrite copy'     => [
				[ 'is a rewrite copy' => true ],
				'duplicate_post_is_rewrite_copy',
				'translated: You cannot create a copy of a post which is intended for Rewrite & Republish.',
			],
			'the post type is not enabled'   => [
				$book,
				'duplicate_post_post_type_not_enabled',
				'translated: Copy features for this post type are not enabled in options page: book',
			],
			'an attachment, which needs no enabled post type' => [
				[
					'post type'            => 'attachment',
					'is post type enabled' => false,
				],
				'',
				'',
			],
			'no rule allows the copy: the right to copy comes first' => [
				\array_merge(
					$book,
					[
						'can copy'          => false,
						'can edit'          => false,
						'can create'        => false,
						'is a rewrite copy' => true,
					],
				),
				'duplicate_post_cannot_copy',
				'translated: Current user is not allowed to copy posts.',
			],
			'the right to edit comes before the right to create and the rules about the post' => [
				\array_merge(
					$book,
					[
						'can edit'          => false,
						'can create'        => false,
						'is a rewrite copy' => true,
					],
				),
				'duplicate_post_cannot_edit',
				'translated: You aren\'t allowed to duplicate this post',
			],
			'the right to create comes before the rules about the post' => [
				\array_merge(
					$book,
					[
						'can create'        => false,
						'is a rewrite copy' => true,
					],
				),
				'duplicate_post_cannot_create',
				'translated: You aren\'t allowed to create posts of this type',
			],
			'a rewrite copy of a post type that is not enabled' => [
				\array_merge( $book, [ 'is a rewrite copy' => true ] ),
				'duplicate_post_is_rewrite_copy',
				'translated: You cannot create a copy of a post which is intended for Rewrite & Republish.',
			],
		];
	}

	/**
	 * Provides the combinations of the two rights.
	 *
	 * @return array<string, array<bool>> The right to copy, the right to edit the post, whether both are there.
	 */
	public static function provide_rights_of_the_user() {
		return [
			'both rights'              => [ true, true, true ],
			'only the right to copy'   => [ true, false, false ],
			'only the right to edit'   => [ false, true, false ],
			'neither of the two'       => [ false, false, false ],
		];
	}

	/**
	 * Makes WordPress answer the questions about the user. A question about another post gets a no.
	 *
	 * @param bool               $can_copy           Whether the role of the user is allowed to copy.
	 * @param bool               $can_edit           Whether the user is allowed to edit the post with the ID 123.
	 * @param array<int, string> $other_capabilities The other capabilities that the user has.
	 *
	 * @return void
	 */
	private function stub_rights_of_the_user( $can_copy, $can_edit, array $other_capabilities = [] ) {
		Functions\when( 'current_user_can' )->alias(
			static function ( $capability, $post_id = null ) use ( $can_copy, $can_edit, $other_capabilities ) {
				if ( $capability === 'copy_posts' ) {
					return $can_copy;
				}

				if ( $capability === 'edit_post' ) {
					return ( $post_id === 123 && $can_edit );
				}

				return \in_array( $capability, $other_capabilities, true );
			},
		);
	}

	/**
	 * Makes WordPress know every post type apart from "not_registered", each with a capability of its own to create posts.
	 *
	 * @return void
	 */
	private function stub_post_types_with_their_own_capability() {
		Functions\when( 'get_post_type_object' )->alias(
			static function ( $post_type ) {
				if ( $post_type === 'not_registered' ) {
					return null;
				}

				return (object) [ 'cap' => (object) [ 'create_posts' => 'create_' . $post_type . 's' ] ];
			},
		);
	}

	/**
	 * Returns a post with the ID 123.
	 *
	 * @return WP_Post The post.
	 */
	private function get_post() {
		$post     = Mockery::mock( WP_Post::class );
		$post->ID = 123;

		return $post;
	}
}
