<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit;

use Brain\Monkey\Functions;
use Mockery;
use WP_Post;
use Yoast\WP\Duplicate_Post\Copy_Permissions;

/**
 * Test the Copy_Permissions class.
 */
final class Copy_Permissions_Test extends TestCase {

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

		$instance = new Copy_Permissions();

		$this->assertTrue( $instance->can_user_copy() );
		$this->assertFalse( $instance->can_user_copy() );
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

		$instance = new Copy_Permissions();

		$this->assertSame( $expected, $instance->can_user_copy_post( $this->get_post() ) );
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

		$instance = new Copy_Permissions();

		$this->assertSame( $can_edit, $instance->can_user_republish( $this->get_post() ) );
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
	 * Makes WordPress answer the two questions about the user. A question about another post gets a no.
	 *
	 * @param bool $can_copy Whether the role of the user is allowed to copy.
	 * @param bool $can_edit Whether the user is allowed to edit the post with the ID 123.
	 *
	 * @return void
	 */
	private function stub_rights_of_the_user( $can_copy, $can_edit ) {
		Functions\when( 'current_user_can' )->alias(
			static function ( $capability, $post_id = null ) use ( $can_copy, $can_edit ) {
				if ( $capability === 'copy_posts' ) {
					return $can_copy;
				}

				return ( $capability === 'edit_post' && $post_id === 123 && $can_edit );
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
