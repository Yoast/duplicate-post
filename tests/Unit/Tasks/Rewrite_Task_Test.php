<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit\Tasks;

use Brain\Monkey\Functions;
use Mockery;
use WP_Error;
use WP_Post;
use Yoast\WP\Duplicate_Post\Post_Duplicator;
use Yoast\WP\Duplicate_Post\Tasks\Info_Task;
use Yoast\WP\Duplicate_Post\Tasks\Rewrite_Task;
use Yoast\WP\Duplicate_Post\Tests\Unit\TestCase;

/**
 * Test the Rewrite_Task class.
 */
final class Rewrite_Task_Test extends TestCase {

	/**
	 * The class that makes the rewrite copy.
	 *
	 * @var Post_Duplicator|Mockery\MockInterface
	 */
	private $post_duplicator;

	/**
	 * The task that describes the rewrite copy of a post.
	 *
	 * @var Info_Task|Mockery\MockInterface
	 */
	private $info_task;

	/**
	 * The instance.
	 *
	 * @var Rewrite_Task
	 */
	private $instance;

	/**
	 * Sets the instance.
	 *
	 * @return void
	 */
	protected function set_up() {
		parent::set_up();

		$this->post_duplicator = Mockery::mock( Post_Duplicator::class );
		$this->info_task       = Mockery::mock( Info_Task::class );
		$this->instance        = new Rewrite_Task( $this->post_duplicator, $this->info_task );

		$this->stub_translations_of_the_plugin();
		Functions\when( 'is_wp_error' )->alias(
			static function ( $thing ) {
				return ( $thing instanceof WP_Error );
			},
		);
	}

	/**
	 * Tests that the task hands the post to the class that makes the rewrite copy, and answers with the rewrite copy that was made.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Tasks\Rewrite_Task::__construct
	 * @covers \Yoast\WP\Duplicate_Post\Tasks\Rewrite_Task::run
	 * @covers \Yoast\WP\Duplicate_Post\Tasks\Rewrite_Task::get_edit_link
	 *
	 * @dataProvider provide_edit_links
	 *
	 * @param string|null $edit_link     The edit link that WordPress gives for the rewrite copy.
	 * @param string|null $expected_link The edit link in the answer.
	 *
	 * @return void
	 */
	public function test_run( $edit_link, $expected_link ) {
		$post = $this->expect_a_post();

		Functions\expect( 'get_post_status' )
			->once()
			->with( 456 )
			->andReturn( 'draft' );
		Functions\expect( 'get_edit_post_link' )
			->once()
			->with( 456, 'raw' )
			->andReturn( $edit_link );

		$this->info_task->expects( 'run' )->never();
		$this->post_duplicator->expects( 'create_rewrite_copy' )
			->once()
			->with( $post )
			->andReturn( 456 );

		$this->assertSame(
			[
				'id'          => 456,
				'original_id' => 123,
				'status'      => 'draft',
				'edit_link'   => $expected_link,
			],
			$this->instance->run( 123 ),
		);
	}

	/**
	 * Provides the edit links that WordPress can give, with the edit link in the answer.
	 *
	 * @return array<string, array{0: string|null, 1: string|null}>
	 */
	public static function provide_edit_links() {
		$link = 'https://example.org/wp-admin/post.php?post=456&action=edit';

		return [
			'a rewrite copy that the user can edit'    => [ $link, $link ],
			'a rewrite copy that the user cannot edit' => [ null, null ],
			'a post type without an edit screen'       => [ '', null ],
		];
	}

	/**
	 * Tests that a number below 1 is answered with "not found" without asking WordPress for a post.
	 *
	 * WordPress answers a request for post 0 with the post of the current page.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Tasks\Rewrite_Task::run
	 *
	 * @dataProvider provide_numbers_below_one
	 *
	 * @param int $post_id A number that no post has.
	 *
	 * @return void
	 */
	public function test_run_with_a_number_below_one( $post_id ) {
		Functions\expect( 'get_post' )->never();
		$this->post_duplicator->expects( 'create_rewrite_copy' )->never();

		$this->assert_error(
			'duplicate_post_post_not_found',
			'translated: Post not found.',
			[ 'status' => 404 ],
			$this->instance->run( $post_id ),
		);
	}

	/**
	 * Provides numbers that no post has.
	 *
	 * @return array<string, array<int>>
	 */
	public static function provide_numbers_below_one() {
		return [
			'zero'              => [ 0 ],
			'a negative number' => [ -5 ],
		];
	}

	/**
	 * Tests that a post that does not exist is answered with "not found".
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Tasks\Rewrite_Task::run
	 *
	 * @return void
	 */
	public function test_run_with_a_post_that_does_not_exist() {
		Functions\expect( 'get_post' )
			->once()
			->with( 123 )
			->andReturn( null );
		$this->post_duplicator->expects( 'create_rewrite_copy' )->never();

		$this->assert_error(
			'duplicate_post_post_not_found',
			'translated: Post not found.',
			[ 'status' => 404 ],
			$this->instance->run( 123 ),
		);
	}

	/**
	 * Tests that a refusal or a failure of the rewrite gets the status that a REST answer needs, and keeps its code and its message.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Tasks\Rewrite_Task::run
	 * @covers \Yoast\WP\Duplicate_Post\Tasks\Rewrite_Task::describe_refusal
	 *
	 * @dataProvider provide_errors
	 *
	 * @param string $code            The code of the error.
	 * @param int    $expected_status The expected status of a REST answer.
	 *
	 * @return void
	 */
	public function test_run_with_a_rewrite_that_is_not_started( $code, $expected_status ) {
		$this->expect_a_refusal( $code );
		$this->info_task->expects( 'run' )->never();

		$this->assert_error( $code, 'The reason.', [ 'status' => $expected_status ], $this->instance->run( 123 ) );
	}

	/**
	 * Provides the errors that the class that makes the rewrite copy can answer with, and the status of each.
	 *
	 * @return array<string, array{0: string, 1: int}>
	 */
	public static function provide_errors() {
		return [
			'the user may not copy posts'      => [ 'duplicate_post_cannot_copy', 403 ],
			'the user may not edit the post'   => [ 'duplicate_post_cannot_edit', 403 ],
			'the post type is not enabled'     => [ 'duplicate_post_post_type_not_enabled', 400 ],
			'the post is a rewrite copy'       => [ 'duplicate_post_is_rewrite_copy', 400 ],
			'the post is not published'        => [ 'duplicate_post_not_published', 400 ],
			'WordPress did not store the copy' => [ 'db_insert_error', 500 ],
		];
	}

	/**
	 * Tests that the refusal for a post that has a rewrite copy describes that copy: with its ID in the message only for a user
	 * who can edit it, and with a sentence of its own for a copy in the trash.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Tasks\Rewrite_Task::run
	 * @covers \Yoast\WP\Duplicate_Post\Tasks\Rewrite_Task::describe_refusal
	 * @covers \Yoast\WP\Duplicate_Post\Tasks\Rewrite_Task::describe_existing_rewrite
	 *
	 * @dataProvider provide_existing_rewrite_copies
	 *
	 * @param array<string, int|string|bool|null>|null $rewrite_copy     The description of the rewrite copy.
	 * @param string                                   $expected_message The expected message.
	 *
	 * @return void
	 */
	public function test_run_with_a_post_that_has_a_rewrite_copy( $rewrite_copy, $expected_message ) {
		$this->expect_a_refusal( 'duplicate_post_has_rewrite_copy' );
		$this->info_task->expects( 'run' )
			->once()
			->with( 123 )
			->andReturn(
				[
					'id'           => 123,
					'rewrite_copy' => $rewrite_copy,
				],
			);

		$this->assert_error(
			'duplicate_post_has_rewrite_copy',
			$expected_message,
			[
				'status'       => 409,
				'rewrite_copy' => $rewrite_copy,
			],
			$this->instance->run( 123 ),
		);
	}

	/**
	 * Provides descriptions of a rewrite copy, with the message that is expected for each.
	 *
	 * @return array<string, array{0: array<string, int|string|bool|null>|null, 1: string}>
	 */
	public static function provide_existing_rewrite_copies() {
		$editable     = [
			'id'                 => 456,
			'title'              => 'Price list',
			'status'             => 'draft',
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
		$in_the_trash = [ 'status' => 'trash' ];

		$number = ' translated: The ID of that copy is 456.';
		$trash  = ' translated: That copy is in the trash: delete it permanently to start a new rewrite.';

		return [
			'the user can edit the copy'       => [ $editable, 'The reason.' . $number ],
			'the user cannot edit the copy'    => [ $not_editable, 'The reason.' ],
			'the user can edit the copy, it is in the trash' => [
				\array_merge( $editable, $in_the_trash ),
				'The reason.' . $number . $trash,
			],
			'the user cannot edit the copy, it is in the trash' => [
				\array_merge( $not_editable, $in_the_trash ),
				'The reason.' . $trash,
			],
			'the copy does not exist any more' => [ null, 'The reason.' ],
		];
	}

	/**
	 * Tests that the refusal for a post that has a rewrite copy keeps its own reason when the copy cannot be described.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Tasks\Rewrite_Task::describe_existing_rewrite
	 *
	 * @return void
	 */
	public function test_run_with_a_rewrite_copy_that_cannot_be_described() {
		$this->expect_a_refusal( 'duplicate_post_has_rewrite_copy' );
		$this->info_task->expects( 'run' )
			->once()
			->with( 123 )
			->andReturn( new WP_Error( 'duplicate_post_cannot_edit', 'Another reason.', [ 'status' => 403 ] ) );

		$this->assert_error(
			'duplicate_post_has_rewrite_copy',
			'The reason.',
			[
				'status'       => 409,
				'rewrite_copy' => null,
			],
			$this->instance->run( 123 ),
		);
	}

	/**
	 * Expects that WordPress is asked once for the post 123.
	 *
	 * @return WP_Post|Mockery\MockInterface The post.
	 */
	private function expect_a_post() {
		$post     = Mockery::mock( WP_Post::class );
		$post->ID = 123;

		Functions\expect( 'get_post' )
			->once()
			->with( 123 )
			->andReturn( $post );

		return $post;
	}

	/**
	 * Expects that a rewrite of the post 123 is asked for once and refused, and that nothing is read of a copy.
	 *
	 * @param string $code The code of the error.
	 *
	 * @return void
	 */
	private function expect_a_refusal( $code ) {
		$post = $this->expect_a_post();

		Functions\expect( 'get_post_status' )->never();
		Functions\expect( 'get_edit_post_link' )->never();

		$this->post_duplicator->expects( 'create_rewrite_copy' )
			->once()
			->with( $post )
			->andReturn( new WP_Error( $code, 'The reason.' ) );
	}

	/**
	 * Checks the code, the message and the data of an error.
	 *
	 * @param string               $expected_code    The expected code.
	 * @param string               $expected_message The expected message.
	 * @param array<string, mixed> $expected_data    The expected data: the status of a REST answer, and what else the error tells.
	 * @param mixed                $actual           What the task returned.
	 *
	 * @return void
	 */
	private function assert_error( $expected_code, $expected_message, array $expected_data, $actual ) {
		$this->assertInstanceOf( WP_Error::class, $actual );
		$this->assertSame( $expected_code, $actual->get_error_code() );
		$this->assertSame( $expected_message, $actual->get_error_message() );
		$this->assertSame( $expected_data, $actual->get_error_data() );
	}
}
