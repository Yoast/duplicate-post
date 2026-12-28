<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit\Tasks;

use Brain\Monkey\Functions;
use Mockery;
use WP_Error;
use WP_Post;
use Yoast\WP\Duplicate_Post\Copy_Links;
use Yoast\WP\Duplicate_Post\Copy_Permissions;
use Yoast\WP\Duplicate_Post\Tasks\Info_Task;
use Yoast\WP\Duplicate_Post\Tests\Unit\TestCase;

/**
 * Test the Info_Task class.
 */
final class Info_Task_Test extends TestCase {

	/**
	 * The links between a post and its copies.
	 *
	 * @var Copy_Links|Mockery\MockInterface
	 */
	private $copy_links;

	/**
	 * What the user may copy.
	 *
	 * @var Copy_Permissions|Mockery\MockInterface
	 */
	private $copy_permissions;

	/**
	 * The instance.
	 *
	 * @var Info_Task
	 */
	private $instance;

	/**
	 * Sets the instance.
	 *
	 * @return void
	 */
	protected function set_up() {
		parent::set_up();

		$this->copy_links       = Mockery::mock( Copy_Links::class );
		$this->copy_permissions = Mockery::mock( Copy_Permissions::class );
		$this->instance         = new Info_Task( $this->copy_links, $this->copy_permissions );

		$this->stub_translations_of_the_plugin();
		Functions\when( 'is_post_type_viewable' )->alias(
			static function ( $post_type ) {
				return ( $post_type !== 'without_public_pages' );
			},
		);
		Functions\when( 'mysql_to_rfc3339' )->alias(
			static function ( $date ) {
				return \str_replace( ' ', 'T', $date );
			},
		);
	}

	/**
	 * Tests that the information of a post says what wp-admin shows about its original and its rewrite copy to the same user.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Tasks\Info_Task::__construct
	 * @covers \Yoast\WP\Duplicate_Post\Tasks\Info_Task::run
	 * @covers \Yoast\WP\Duplicate_Post\Tasks\Info_Task::describe_original
	 * @covers \Yoast\WP\Duplicate_Post\Tasks\Info_Task::describe_rewrite_copy
	 *
	 * @dataProvider provide_posts_to_describe
	 *
	 * @param array<string, mixed> $situation What differs from a draft that is no copy, has no rewrite copy, and that the user can edit.
	 * @param array<string, mixed> $expected  The values of the expected information that differ from those of such a draft.
	 *
	 * @return void
	 */
	public function test_run( array $situation, array $expected ) {
		$situation = \array_merge(
			[
				'the post'                => [],
				'posts the user can edit' => [ 123, 50, 456 ],
				'original'                => null,
				'is a rewrite copy'       => false,
				'rewrite copy'            => null,
				'can be rewritten'        => false,
			],
			$situation,
		);

		$post         = $this->get_post( 123, $situation['the post'] );
		$original     = ( $situation['original'] === null ) ? null : $this->get_post( 50, $situation['original'] );
		$rewrite_copy = ( $situation['rewrite copy'] === null ) ? null : $this->get_post( 456, $situation['rewrite copy'] );

		Functions\expect( 'get_post' )
			->once()
			->with( 123 )
			->andReturn( $post );
		$this->stub_posts_the_user_can_edit( $situation['posts the user can edit'] );

		$this->copy_links->expects( 'get_original' )
			->once()
			->with( $post )
			->andReturn( $original );
		$this->copy_links->expects( 'is_rewrite_copy' )
			->once()
			->with( $post )
			->andReturn( $situation['is a rewrite copy'] );
		$this->copy_links->expects( 'get_rewrite_copy' )
			->once()
			->with( $post )
			->andReturn( $rewrite_copy );
		$this->copy_permissions->expects( 'check_rewrite' )
			->once()
			->with( $post )
			->andReturn( ( $situation['can be rewritten'] ) ? true : new WP_Error( 'duplicate_post_not_published', 'The reason.' ) );

		$this->assertSame(
			\array_merge(
				[
					'id'               => 123,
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
			$this->instance->run( 123 ),
		);
	}

	/**
	 * Provides posts with their original and their rewrite copy, and the information that is expected for each.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: array<string, mixed>}>
	 */
	public static function provide_posts_to_describe() {
		$scheduled = [
			'post_title'    => 'Price list 2027',
			'post_status'   => 'future',
			'post_date'     => '2027-01-10 09:00:00',
			'post_date_gmt' => '2027-01-10 08:00:00',
		];

		return [
			'a post that is no copy and has no rewrite copy' => [ [], [] ],
			'a published page'                        => [
				[
					'the post' => [
						'post_type'   => 'page',
						'post_status' => 'publish',
					],
				],
				[
					'type'   => 'page',
					'status' => 'publish',
				],
			],
			'a post that the user can rewrite'        => [
				[
					'the post'         => [ 'post_status' => 'publish' ],
					'can be rewritten' => true,
				],
				[
					'status'           => 'publish',
					'can_be_rewritten' => true,
				],
			],
			'a copy whose original the user can edit' => [
				[ 'original' => [ 'post_status' => 'draft' ] ],
				[
					'is_copy'  => true,
					'original' => [
						'id'       => 50,
						'title'    => 'The title of post 50',
						'can_edit' => true,
					],
				],
			],
			'a copy whose original the user cannot edit: the number is given for a published original with public pages' => [
				[
					'posts the user can edit' => [ 123 ],
					'original'                => [ 'post_status' => 'publish' ],
				],
				[
					'is_copy'  => true,
					'original' => [
						'id'       => 50,
						'title'    => 'The title of post 50',
						'can_edit' => false,
					],
				],
			],
			'a copy whose original the user cannot edit: no number for an original that is not published' => [
				[
					'posts the user can edit' => [ 123 ],
					'original'                => [ 'post_status' => 'draft' ],
				],
				[
					'is_copy'  => true,
					'original' => [
						'id'       => null,
						'title'    => 'The title of post 50',
						'can_edit' => false,
					],
				],
			],
			'a copy whose original the user cannot edit: no number for a published original without public pages' => [
				[
					'posts the user can edit' => [ 123 ],
					'original'                => [
						'post_status' => 'publish',
						'post_type'   => 'without_public_pages',
					],
				],
				[
					'is_copy'  => true,
					'original' => [
						'id'       => null,
						'title'    => 'The title of post 50',
						'can_edit' => false,
					],
				],
			],
			'a rewrite copy'                          => [
				[
					'original'          => [ 'post_status' => 'publish' ],
					'is a rewrite copy' => true,
				],
				[
					'is_copy'         => true,
					'is_rewrite_copy' => true,
					'original'        => [
						'id'       => 50,
						'title'    => 'The title of post 50',
						'can_edit' => true,
					],
				],
			],
			'a post with a rewrite copy that the user can edit' => [
				[ 'rewrite copy' => [ 'post_status' => 'draft' ] ],
				[
					'has_rewrite_copy' => true,
					'rewrite_copy'     => [
						'id'                 => 456,
						'title'              => 'The title of post 456',
						'status'             => 'draft',
						'scheduled_date'     => null,
						'scheduled_date_gmt' => null,
						'can_edit'           => true,
					],
				],
			],
			'a post with a rewrite copy that the user cannot edit: no number and no title' => [
				[
					'posts the user can edit' => [ 123 ],
					'rewrite copy'            => [ 'post_status' => 'draft' ],
				],
				[
					'has_rewrite_copy' => true,
					'rewrite_copy'     => [
						'id'                 => null,
						'title'              => null,
						'status'             => 'draft',
						'scheduled_date'     => null,
						'scheduled_date_gmt' => null,
						'can_edit'           => false,
					],
				],
			],
			'a post with a scheduled rewrite copy'    => [
				[ 'rewrite copy' => $scheduled ],
				[
					'has_rewrite_copy' => true,
					'rewrite_copy'     => [
						'id'                 => 456,
						'title'              => 'Price list 2027',
						'status'             => 'future',
						'scheduled_date'     => '2027-01-10T09:00:00',
						'scheduled_date_gmt' => '2027-01-10T08:00:00',
						'can_edit'           => true,
					],
				],
			],
			'a post with a scheduled rewrite copy that the user cannot edit: the dates are given' => [
				[
					'posts the user can edit' => [ 123 ],
					'rewrite copy'            => $scheduled,
				],
				[
					'has_rewrite_copy' => true,
					'rewrite_copy'     => [
						'id'                 => null,
						'title'              => null,
						'status'             => 'future',
						'scheduled_date'     => '2027-01-10T09:00:00',
						'scheduled_date_gmt' => '2027-01-10T08:00:00',
						'can_edit'           => false,
					],
				],
			],
			'a post with a rewrite copy in the trash' => [
				[ 'rewrite copy' => [ 'post_status' => 'trash' ] ],
				[
					'has_rewrite_copy' => true,
					'rewrite_copy'     => [
						'id'                 => 456,
						'title'              => 'The title of post 456',
						'status'             => 'trash',
						'scheduled_date'     => null,
						'scheduled_date_gmt' => null,
						'can_edit'           => true,
					],
				],
			],
		];
	}

	/**
	 * Tests that a number below 1 is answered with "not found" without asking WordPress for a post.
	 *
	 * WordPress answers a request for post 0 with the post of the current page.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Tasks\Info_Task::run
	 *
	 * @dataProvider provide_numbers_below_one
	 *
	 * @param int $post_id A number that no post has.
	 *
	 * @return void
	 */
	public function test_run_with_a_number_below_one( $post_id ) {
		Functions\expect( 'get_post' )->never();

		$this->assert_error(
			'duplicate_post_post_not_found',
			'translated: Post not found.',
			404,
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
	 * @covers \Yoast\WP\Duplicate_Post\Tasks\Info_Task::run
	 *
	 * @return void
	 */
	public function test_run_with_a_post_that_does_not_exist() {
		Functions\expect( 'get_post' )
			->once()
			->with( 123 )
			->andReturn( null );

		$this->assert_error(
			'duplicate_post_post_not_found',
			'translated: Post not found.',
			404,
			$this->instance->run( 123 ),
		);
	}

	/**
	 * Tests that a user who cannot edit the post gets a refusal and nothing about the post.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Tasks\Info_Task::run
	 *
	 * @return void
	 */
	public function test_run_with_a_post_that_the_user_cannot_edit() {
		Functions\expect( 'get_post' )
			->once()
			->with( 123 )
			->andReturn( $this->get_post( 123, [] ) );
		$this->stub_posts_the_user_can_edit( [ 50, 456 ] );

		$this->copy_links->expects( 'get_original' )->never();
		$this->copy_links->expects( 'is_rewrite_copy' )->never();
		$this->copy_links->expects( 'get_rewrite_copy' )->never();
		$this->copy_permissions->expects( 'check_rewrite' )->never();

		$this->assert_error(
			'duplicate_post_cannot_edit',
			'translated: You aren\'t allowed to edit this post',
			403,
			$this->instance->run( 123 ),
		);
	}

	/**
	 * Checks the code, the message and the status of an error.
	 *
	 * @param string $expected_code    The expected code.
	 * @param string $expected_message The expected message.
	 * @param int    $expected_status  The expected status of a REST answer.
	 * @param mixed  $actual           What the task returned.
	 *
	 * @return void
	 */
	private function assert_error( $expected_code, $expected_message, $expected_status, $actual ) {
		$this->assertInstanceOf( WP_Error::class, $actual );
		$this->assertSame( $expected_code, $actual->get_error_code() );
		$this->assertSame( $expected_message, $actual->get_error_message() );
		$this->assertSame( [ 'status' => $expected_status ], $actual->get_error_data() );
	}

	/**
	 * Lets the user edit the posts with the given IDs, and no other post.
	 *
	 * @param array<int> $post_ids The IDs of the posts that the user can edit.
	 *
	 * @return void
	 */
	private function stub_posts_the_user_can_edit( array $post_ids ) {
		Functions\when( 'current_user_can' )->alias(
			static function ( $capability, $post_id = null ) use ( $post_ids ) {
				return ( $capability === 'edit_post' && \in_array( $post_id, $post_ids, true ) );
			},
		);
	}

	/**
	 * Creates a post.
	 *
	 * @param int                   $post_id The ID of the post.
	 * @param array<string, string> $fields  The fields that differ from a draft of the post type "post".
	 *
	 * @return WP_Post|Mockery\MockInterface
	 */
	private function get_post( $post_id, array $fields ) {
		$fields = \array_merge(
			[
				'post_title'    => 'The title of post ' . $post_id,
				'post_status'   => 'draft',
				'post_type'     => 'post',
				'post_date'     => '2026-12-01 10:00:00',
				'post_date_gmt' => '2026-12-01 09:00:00',
			],
			$fields,
		);

		$post     = Mockery::mock( WP_Post::class );
		$post->ID = $post_id;
		foreach ( $fields as $name => $value ) {
			$post->$name = $value;
		}

		return $post;
	}
}
