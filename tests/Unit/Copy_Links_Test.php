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

	/**
	 * Tests that get_original returns the post that the stored ID points to, in the format that was asked for.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Copy_Links::get_original
	 * @covers \Yoast\WP\Duplicate_Post\Copy_Links::get_original_id
	 *
	 * @dataProvider provide_ways_to_ask_for_the_original
	 *
	 * @param array<int, int|string> $arguments       The arguments of the call, without the post.
	 * @param string                 $expected_output The expected format.
	 *
	 * @return void
	 */
	public function test_get_original( array $arguments, $expected_output ) {
		$original = Mockery::mock( WP_Post::class );

		Functions\expect( 'get_post' )
			->once()
			->with( 123 )
			->andReturn( $this->post );
		Functions\expect( 'get_post_meta' )
			->once()
			->with( 123, '_dp_original', true )
			->andReturn( '7' );
		Functions\expect( 'get_post' )
			->once()
			->with( 7, $expected_output )
			->andReturn( $original );

		$this->assertSame( $original, $this->instance->get_original( 123, ...$arguments ) );
	}

	/**
	 * Provides the ways to ask for the original.
	 *
	 * @return array<string, array{0: array<int, string>, 1: string}>
	 */
	public static function provide_ways_to_ask_for_the_original() {
		return [
			'without a format' => [ [], 'OBJECT' ],
			'as an array'      => [ [ 'ARRAY_A' ], 'ARRAY_A' ],
		];
	}

	/**
	 * Tests that get_original returns null for a post that does not exist, and reads nothing else.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Copy_Links::get_original
	 *
	 * @return void
	 */
	public function test_get_original_of_a_missing_post() {
		Functions\expect( 'get_post' )
			->once()
			->with( null )
			->andReturn( null );
		Functions\expect( 'get_post_meta' )->never();

		$this->assertNull( $this->instance->get_original() );
	}

	/**
	 * Tests that get_original returns null and does not look for a post when no original is stored.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Copy_Links::get_original
	 * @covers \Yoast\WP\Duplicate_Post\Copy_Links::get_original_id
	 *
	 * @dataProvider provide_stored_values_without_an_original
	 *
	 * @param mixed $stored The stored value.
	 *
	 * @return void
	 */
	public function test_get_original_without_a_stored_id( $stored ) {
		Functions\expect( 'get_post' )
			->once()
			->with( $this->post )
			->andReturn( $this->post );
		Functions\expect( 'get_post_meta' )
			->once()
			->with( 123, '_dp_original', true )
			->andReturn( $stored );

		$this->assertNull( $this->instance->get_original( $this->post ) );
	}

	/**
	 * Provides stored values that name no original.
	 *
	 * @return array<string, array<int, mixed>>
	 */
	public static function provide_stored_values_without_an_original() {
		return [
			'nothing stored' => [ '' ],
			'a zero'         => [ '0' ],
			'a text'         => [ 'none' ],
		];
	}

	/**
	 * Tests that get_original_id returns the stored ID as a number.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Copy_Links::get_original_id
	 *
	 * @dataProvider provide_stored_original_ids
	 *
	 * @param mixed $stored   The stored value.
	 * @param int   $expected The expected ID.
	 *
	 * @return void
	 */
	public function test_get_original_id( $stored, $expected ) {
		Functions\expect( 'get_post_meta' )
			->once()
			->with( 123, '_dp_original', true )
			->andReturn( $stored );

		$this->assertSame( $expected, $this->instance->get_original_id( 123 ) );
	}

	/**
	 * Provides stored IDs of an original.
	 *
	 * @return array<string, array{0: mixed, 1: int}>
	 */
	public static function provide_stored_original_ids() {
		return [
			'an ID as text'   => [ '7', 7 ],
			'an ID as number' => [ 7, 7 ],
			'nothing stored'  => [ '', 0 ],
		];
	}
}
