<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit;

use Brain\Monkey\Functions;
use Mockery;
use WP_Post;
use Yoast\WP\Duplicate_Post\Copy_Links;

/**
 * Test the Copy_Links class.
 */
final class Copy_Links_Test extends TestCase {

	/**
	 * The instance.
	 *
	 * @var Copy_Links
	 */
	protected $instance;

	/**
	 * A post.
	 *
	 * @var WP_Post|Mockery\MockInterface
	 */
	protected $post;

	/**
	 * Sets the instance.
	 *
	 * @return void
	 */
	protected function set_up() {
		parent::set_up();

		$this->instance = new Copy_Links();

		$this->post     = Mockery::mock( WP_Post::class );
		$this->post->ID = 123;
	}

	/**
	 * Tests the is_rewrite_copy function.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Copy_Links::is_rewrite_copy
	 *
	 * @dataProvider provide_stored_copy_marks
	 *
	 * @param mixed $stored   The stored mark.
	 * @param bool  $expected The expected answer.
	 *
	 * @return void
	 */
	public function test_is_rewrite_copy( $stored, $expected ) {
		Functions\expect( 'get_post_meta' )
			->once()
			->with( 123, '_dp_is_rewrite_republish_copy', true )
			->andReturn( $stored );

		$this->assertSame( $expected, $this->instance->is_rewrite_copy( $this->post ) );
	}

	/**
	 * Provides stored marks of a copy.
	 *
	 * @return array<string, array{0: mixed, 1: bool}>
	 */
	public static function provide_stored_copy_marks() {
		return [
			'the mark as text'   => [ '1', true ],
			'the mark as number' => [ 1, true ],
			'no mark'            => [ '', false ],
			'a zero'             => [ '0', false ],
			'another value'      => [ '2', false ],
		];
	}

	/**
	 * Tests that get_rewrite_copy returns the post that the stored ID points to.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Copy_Links::get_rewrite_copy
	 * @covers \Yoast\WP\Duplicate_Post\Copy_Links::get_rewrite_copy_id
	 *
	 * @return void
	 */
	public function test_get_rewrite_copy() {
		$copy = Mockery::mock( WP_Post::class );

		Functions\expect( 'get_post_meta' )
			->once()
			->with( 123, '_dp_has_rewrite_republish_copy', true )
			->andReturn( '124' );

		Functions\expect( 'get_post' )
			->once()
			->with( '124' )
			->andReturn( $copy );

		$this->assertSame( $copy, $this->instance->get_rewrite_copy( $this->post ) );
	}

	/**
	 * Tests that get_rewrite_copy returns null and does not look for a post when no ID is stored.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Copy_Links::get_rewrite_copy
	 * @covers \Yoast\WP\Duplicate_Post\Copy_Links::get_rewrite_copy_id
	 *
	 * @return void
	 */
	public function test_get_rewrite_copy_without_a_stored_id() {
		Functions\expect( 'get_post_meta' )
			->once()
			->with( 123, '_dp_has_rewrite_republish_copy', true )
			->andReturn( '' );

		Functions\expect( 'get_post' )->never();

		$this->assertNull( $this->instance->get_rewrite_copy( $this->post ) );
	}

	/**
	 * Tests that get_rewrite_copy returns null when the stored ID points to a post that is gone.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Copy_Links::get_rewrite_copy
	 *
	 * @return void
	 */
	public function test_get_rewrite_copy_of_a_deleted_copy() {
		Functions\expect( 'get_post_meta' )
			->once()
			->with( 123, '_dp_has_rewrite_republish_copy', true )
			->andReturn( '124' );

		Functions\expect( 'get_post' )
			->once()
			->with( '124' )
			->andReturn( null );

		$this->assertNull( $this->instance->get_rewrite_copy( $this->post ) );
	}

	/**
	 * Tests the has_rewrite_copy function.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Copy_Links::has_rewrite_copy
	 * @covers \Yoast\WP\Duplicate_Post\Copy_Links::get_rewrite_copy_id
	 *
	 * @dataProvider provide_stored_copy_ids
	 *
	 * @param mixed $stored   The stored ID of the copy.
	 * @param bool  $expected The expected answer.
	 *
	 * @return void
	 */
	public function test_has_rewrite_copy( $stored, $expected ) {
		Functions\expect( 'get_post_meta' )
			->once()
			->with( 123, '_dp_has_rewrite_republish_copy', true )
			->andReturn( $stored );

		Functions\expect( 'get_post' )->never();

		$this->assertSame( $expected, $this->instance->has_rewrite_copy( $this->post ) );
	}

	/**
	 * Provides stored IDs of a copy.
	 *
	 * @return array<string, array{0: mixed, 1: bool}>
	 */
	public static function provide_stored_copy_ids() {
		return [
			'an ID'  => [ '124', true ],
			'no ID'  => [ '', false ],
			'a zero' => [ '0', false ],
		];
	}

	/**
	 * Tests the can_be_rewritten function.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Copy_Links::can_be_rewritten
	 *
	 * @dataProvider provide_posts_to_rewrite
	 *
	 * @param string $post_status The status of the post.
	 * @param string $is_copy     The stored mark of a copy.
	 * @param string $copy_id     The stored ID of the copy of the post.
	 * @param bool   $expected    The expected answer.
	 *
	 * @return void
	 */
	public function test_can_be_rewritten( $post_status, $is_copy, $copy_id, $expected ) {
		$this->post->post_status = $post_status;

		Functions\when( 'get_post_meta' )->alias(
			static function ( $post_id, $key, $single ) use ( $is_copy, $copy_id ) {
				$stored = [
					'_dp_is_rewrite_republish_copy'  => $is_copy,
					'_dp_has_rewrite_republish_copy' => $copy_id,
				];

				return ( $post_id === 123 && $single === true ) ? $stored[ $key ] : null;
			},
		);

		$this->assertSame( $expected, $this->instance->can_be_rewritten( $this->post ) );
	}

	/**
	 * Provides posts for which Rewrite & Republish is asked.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string, 3: bool}>
	 */
	public static function provide_posts_to_rewrite() {
		return [
			'a published post'                     => [ 'publish', '', '', true ],
			'a draft'                              => [ 'draft', '', '', false ],
			'a private post'                       => [ 'private', '', '', false ],
			'a published post that is a copy'      => [ 'publish', '1', '', false ],
			'a published post that has a copy'     => [ 'publish', '', '124', false ],
		];
	}

	/**
	 * Tests that can_be_rewritten reads nothing from the database for a post that is not published.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Copy_Links::can_be_rewritten
	 *
	 * @return void
	 */
	public function test_can_be_rewritten_reads_nothing_for_a_draft() {
		$this->post->post_status = 'draft';

		Functions\expect( 'get_post_meta' )->never();

		$this->assertFalse( $this->instance->can_be_rewritten( $this->post ) );
	}
}
