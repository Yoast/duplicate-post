<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit;

use Brain\Monkey\Actions;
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
	 * Stubs the marks that are stored for the post 123 and for its copy 124.
	 *
	 * @param mixed $copy_id         The stored ID of the copy.
	 * @param mixed $was_republished The stored mark of a republish of the copy.
	 * @param mixed $is_rewrite_copy The stored mark of a rewrite copy of the copy.
	 * @param mixed $original_id     The ID of the original that is stored for the copy.
	 *
	 * @return void
	 */
	private function stub_stored_marks( $copy_id, $was_republished = '', $is_rewrite_copy = '1', $original_id = '123' ) {
		Functions\when( 'get_post_meta' )->alias(
			static function ( $post_id, $key, $single = false ) use ( $copy_id, $was_republished, $is_rewrite_copy, $original_id ) {
				$stored = [
					'123 _dp_has_rewrite_republish_copy' => $copy_id,
					'124 _dp_has_been_republished'       => $was_republished,
					'124 _dp_is_rewrite_republish_copy'  => $is_rewrite_copy,
					'124 _dp_original'                   => $original_id,
				];

				return ( $single === true ) ? $stored[ $post_id . ' ' . $key ] : null;
			},
		);
	}

	/**
	 * Expects that the code looks for the post 124 once, or that it looks for no post.
	 *
	 * @param string $search What happens: "found", "not found" or "no search".
	 *
	 * @return void
	 */
	private function expect_search_for_the_copy( $search ) {
		if ( $search === 'no search' ) {
			Functions\expect( 'get_post' )->never();

			return;
		}

		$copy     = Mockery::mock( WP_Post::class );
		$copy->ID = 124;

		Functions\expect( 'get_post' )
			->once()
			->with( 124 )
			->andReturn( ( $search === 'found' ) ? $copy : null );
	}

	/**
	 * Tests that get_rewrite_copy returns the post that the stored ID points to, when it is the rewrite copy of the post.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Copy_Links::get_rewrite_copy
	 * @covers \Yoast\WP\Duplicate_Post\Copy_Links::get_original_id
	 * @covers \Yoast\WP\Duplicate_Post\Copy_Links::is_rewrite_copy
	 * @covers \Yoast\WP\Duplicate_Post\Copy_Links::get_stored_copy_id
	 * @covers \Yoast\WP\Duplicate_Post\Copy_Links::was_republished
	 *
	 * @return void
	 */
	public function test_get_rewrite_copy() {
		$copy     = Mockery::mock( WP_Post::class );
		$copy->ID = 124;

		$this->stub_stored_marks( '124' );

		Functions\expect( 'get_post' )
			->once()
			->with( 124 )
			->andReturn( $copy );

		$this->assertSame( $copy, $this->instance->get_rewrite_copy( $this->post ) );
	}

	/**
	 * Tests that get_rewrite_copy returns null and does not look for a post when the post has no copy that counts.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Copy_Links::get_rewrite_copy
	 *
	 * @dataProvider provide_marks_without_a_copy_that_counts
	 *
	 * @param string $copy_id         The stored ID of the copy.
	 * @param string $was_republished The stored mark of a republish of the copy.
	 *
	 * @return void
	 */
	public function test_get_rewrite_copy_without_a_copy_that_counts( $copy_id, $was_republished ) {
		$this->stub_stored_marks( $copy_id, $was_republished );

		Functions\expect( 'get_post' )->never();

		$this->assertNull( $this->instance->get_rewrite_copy( $this->post ) );
	}

	/**
	 * Provides the marks of a post without a copy that counts.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function provide_marks_without_a_copy_that_counts() {
		return [
			'no ID'                       => [ '', '' ],
			'a zero'                      => [ '0', '' ],
			'a text'                      => [ 'none', '' ],
			'a copy that was republished' => [ '124', '1' ],
		];
	}

	/**
	 * Tests that get_rewrite_copy returns null when WordPress has no post for the stored ID.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Copy_Links::get_rewrite_copy
	 *
	 * @dataProvider provide_answers_without_a_post
	 *
	 * @param bool|null $answer The answer of WordPress.
	 *
	 * @return void
	 */
	public function test_get_rewrite_copy_of_a_deleted_copy( $answer ) {
		$this->stub_stored_marks( '124' );

		Functions\expect( 'get_post' )
			->once()
			->with( 124 )
			->andReturn( $answer );

		$this->assertNull( $this->instance->get_rewrite_copy( $this->post ) );
	}

	/**
	 * Provides answers of WordPress that are no post.
	 *
	 * @return array<string, array{0: bool|null}>
	 */
	public static function provide_answers_without_a_post() {
		return [
			'nothing'                   => [ null ],
			'something that is no post' => [ false ],
		];
	}

	/**
	 * Tests that get_rewrite_copy returns null when the stored ID points to a post that is not the rewrite copy of the post.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Copy_Links::get_rewrite_copy
	 * @covers \Yoast\WP\Duplicate_Post\Copy_Links::get_original_id
	 * @covers \Yoast\WP\Duplicate_Post\Copy_Links::is_rewrite_copy
	 *
	 * @dataProvider provide_marks_of_another_post
	 *
	 * @param string $is_rewrite_copy The stored mark of a rewrite copy of the post that the ID points to.
	 * @param string $original_id     The ID of the original that is stored for the post that the ID points to.
	 *
	 * @return void
	 */
	public function test_get_rewrite_copy_of_another_post( $is_rewrite_copy, $original_id ) {
		$this->stub_stored_marks( '124', '', $is_rewrite_copy, $original_id );
		$this->expect_search_for_the_copy( 'found' );

		$this->assertNull( $this->instance->get_rewrite_copy( $this->post ) );
	}

	/**
	 * Provides the marks of a post that is not the rewrite copy of the post 123.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function provide_marks_of_another_post() {
		return [
			'an unrelated post'                  => [ '', '' ],
			'an ordinary copy of the post'       => [ '', '123' ],
			'a rewrite copy of another original' => [ '1', '7' ],
			'a rewrite copy without an original' => [ '1', '' ],
		];
	}

	/**
	 * Tests the has_rewrite_copy function.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Copy_Links::has_rewrite_copy
	 *
	 * @dataProvider provide_stored_copy_ids
	 *
	 * @param string $stored          The stored ID of the copy.
	 * @param string $was_republished The stored mark of a republish of the copy.
	 * @param string $is_rewrite_copy The stored mark of a rewrite copy of the copy.
	 * @param string $original_id     The ID of the original that is stored for the copy.
	 * @param string $search          Whether the code looks for the copy, and whether the copy is found.
	 * @param bool   $expected        The expected answer.
	 *
	 * @return void
	 */
	public function test_has_rewrite_copy( $stored, $was_republished, $is_rewrite_copy, $original_id, $search, $expected ) {
		$this->stub_stored_marks( $stored, $was_republished, $is_rewrite_copy, $original_id );
		$this->expect_search_for_the_copy( $search );

		$this->assertSame( $expected, $this->instance->has_rewrite_copy( $this->post ) );
	}

	/**
	 * Provides stored IDs of a copy.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string, 3: string, 4: string, 5: bool}>
	 */
	public static function provide_stored_copy_ids() {
		return [
			'an ID'                                     => [ '124', '', '1', '123', 'found', true ],
			'the ID of a copy with a zero'              => [ '124', '0', '1', '123', 'found', true ],
			'the ID of a copy that is gone'             => [ '124', '', '', '', 'not found', false ],
			'the ID of an unrelated post'               => [ '124', '', '', '', 'found', false ],
			'the ID of an ordinary copy of the post'    => [ '124', '', '', '123', 'found', false ],
			'the ID of a rewrite copy of another post'  => [ '124', '', '1', '7', 'found', false ],
			'the ID of a republished copy'              => [ '124', '1', '1', '123', 'no search', false ],
			'no ID'                                     => [ '', '', '', '', 'no search', false ],
			'a zero'                                    => [ '0', '', '', '', 'no search', false ],
		];
	}

	/**
	 * Tests that delete_republished_copy tells other code, deletes the copy for good and removes the mark that names it.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Copy_Links::delete_republished_copy
	 * @covers \Yoast\WP\Duplicate_Post\Copy_Links::was_republished
	 *
	 * @return void
	 */
	public function test_delete_republished_copy() {
		$this->stub_stored_marks( '124', '1' );

		$steps = [];
		Actions\expectDone( 'duplicate_post_after_rewriting' )
			->once()
			->with( 124, 123 )
			->whenHappen(
				static function () use ( &$steps ) {
					$steps[] = 'told';
				},
			);
		Functions\expect( 'wp_delete_post' )
			->once()
			->with( 124, true )
			->andReturnUsing(
				static function () use ( &$steps ) {
					$steps[] = 'deleted';
				},
			);
		Functions\expect( 'delete_post_meta' )
			->once()
			->with( 123, '_dp_has_rewrite_republish_copy', 124 );

		$this->instance->delete_republished_copy( $this->post );

		$this->assertSame( [ 'told', 'deleted' ], $steps );
	}

	/**
	 * Tests that delete_republished_copy deletes nothing when the post has no copy that was republished.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Copy_Links::delete_republished_copy
	 *
	 * @dataProvider provide_marks_without_a_republished_copy
	 *
	 * @param string $copy_id The stored ID of the copy.
	 *
	 * @return void
	 */
	public function test_delete_republished_copy_leaves_other_copies( $copy_id ) {
		$this->stub_stored_marks( $copy_id );

		Actions\expectDone( 'duplicate_post_after_rewriting' )->never();
		Functions\expect( 'wp_delete_post' )->never();
		Functions\expect( 'delete_post_meta' )->never();

		$this->instance->delete_republished_copy( $this->post );
	}

	/**
	 * Provides the marks of a post without a copy that was republished.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function provide_marks_without_a_republished_copy() {
		return [
			'no copy'                         => [ '' ],
			'a copy that was not republished' => [ '124' ],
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
	 * @param string $republished The stored mark of a republish of the copy of the post.
	 * @param string $copy_mark   The stored mark of a rewrite copy of the copy of the post.
	 * @param string $original_id The ID of the original that is stored for the copy of the post.
	 * @param string $search      Whether the code looks for the copy, and whether the copy is found.
	 * @param bool   $expected    The expected answer.
	 *
	 * @return void
	 */
	public function test_can_be_rewritten( $post_status, $is_copy, $copy_id, $republished, $copy_mark, $original_id, $search, $expected ) {
		$this->post->post_status = $post_status;
		$this->expect_search_for_the_copy( $search );

		Functions\when( 'get_post_meta' )->alias(
			static function ( $post_id, $key, $single ) use ( $is_copy, $copy_id, $republished, $copy_mark, $original_id ) {
				$stored = [
					'123 _dp_is_rewrite_republish_copy'  => $is_copy,
					'123 _dp_has_rewrite_republish_copy' => $copy_id,
					'124 _dp_has_been_republished'       => $republished,
					'124 _dp_is_rewrite_republish_copy'  => $copy_mark,
					'124 _dp_original'                   => $original_id,
				];

				return ( $single === true ) ? $stored[ $post_id . ' ' . $key ] : null;
			},
		);

		$this->assertSame( $expected, $this->instance->can_be_rewritten( $this->post ) );
	}

	/**
	 * Provides posts for which Rewrite & Republish is asked.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string, 3: string, 4: string, 5: string, 6: string, 7: bool}>
	 */
	public static function provide_posts_to_rewrite() {
		return [
			'a published post'                             => [ 'publish', '', '', '', '', '', 'no search', true ],
			'a draft'                                      => [ 'draft', '', '', '', '', '', 'no search', false ],
			'a private post'                               => [ 'private', '', '', '', '', '', 'no search', false ],
			'a published post that is a copy'              => [ 'publish', '1', '', '', '', '', 'no search', false ],
			'a published post that has a copy'             => [ 'publish', '', '124', '', '1', '123', 'found', false ],
			'a published post whose copy is gone'          => [ 'publish', '', '124', '', '', '', 'not found', true ],
			'a published post that names an unrelated post' => [ 'publish', '', '124', '', '', '', 'found', true ],
			'a published post that names a rewrite copy of another post' => [ 'publish', '', '124', '', '1', '7', 'found', true ],
			'a published post that has a republished copy' => [ 'publish', '', '124', '1', '1', '123', 'no search', true ],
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
