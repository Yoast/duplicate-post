<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit\Tasks;

use Brain\Monkey\Functions;
use Mockery;
use WP_Error;
use WP_Post;
use Yoast\WP\Duplicate_Post\Copy_Permissions;
use Yoast\WP\Duplicate_Post\Post_Duplicator;
use Yoast\WP\Duplicate_Post\Tasks\Clone_Task;
use Yoast\WP\Duplicate_Post\Tests\Unit\TestCase;

/**
 * Test the Clone_Task class.
 */
final class Clone_Task_Test extends TestCase {

	/**
	 * The class that makes the copy.
	 *
	 * @var Post_Duplicator|Mockery\MockInterface
	 */
	private $post_duplicator;

	/**
	 * What the user may copy.
	 *
	 * @var Copy_Permissions|Mockery\MockInterface
	 */
	private $copy_permissions;

	/**
	 * The instance.
	 *
	 * @var Clone_Task
	 */
	private $instance;

	/**
	 * Sets the instance.
	 *
	 * @return void
	 */
	protected function set_up() {
		parent::set_up();

		$this->post_duplicator  = Mockery::mock( Post_Duplicator::class );
		$this->copy_permissions = Mockery::mock( Copy_Permissions::class );
		$this->instance         = new Clone_Task( $this->post_duplicator, $this->copy_permissions );

		$this->stub_translations_of_the_plugin();
	}

	/**
	 * Tests that the task hands the post, the choices and the wish for a draft to the class that makes the copy,
	 * and answers with the copy that was made. That class checks what the user may do, so the task does not check it too.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Tasks\Clone_Task::__construct
	 * @covers \Yoast\WP\Duplicate_Post\Tasks\Clone_Task::run
	 * @covers \Yoast\WP\Duplicate_Post\Tasks\Clone_Task::get_edit_link
	 *
	 * @dataProvider provide_requests_that_give_a_copy
	 *
	 * @param bool                 $draft           Whether the caller asks for a draft.
	 * @param array<string, mixed> $choices         The choices of the caller for this copy.
	 * @param string               $expected_status The status that the class that makes the copy is asked for.
	 * @param string|false         $status_of_copy  The status that WordPress gives for the copy.
	 * @param string|null          $edit_link       The edit link that WordPress gives for the copy.
	 * @param string|null          $expected_link   The edit link in the answer.
	 *
	 * @return void
	 */
	public function test_run( $draft, array $choices, $expected_status, $status_of_copy, $edit_link, $expected_link ) {
		$post = $this->get_post( 123, 'post' );

		Functions\expect( 'get_post' )
			->once()
			->with( 123 )
			->andReturn( $post );
		Functions\when( 'current_user_can' )->alias(
			static function ( $capability ) {
				return ( $capability === 'duplicate_post_override_settings' );
			},
		);
		Functions\expect( 'is_wp_error' )
			->once()
			->with( 456 )
			->andReturn( false );
		Functions\expect( 'get_post_status' )
			->once()
			->with( 456 )
			->andReturn( $status_of_copy );
		Functions\expect( 'get_edit_post_link' )
			->once()
			->with( 456, 'raw' )
			->andReturn( $edit_link );

		$this->copy_permissions->expects( 'check_copy' )->never();
		$this->post_duplicator->expects( 'create_copy' )
			->once()
			->with( $post, $choices, $expected_status )
			->andReturn( 456 );

		$this->assertSame(
			[
				'id'          => 456,
				'original_id' => 123,
				'status'      => $status_of_copy,
				'edit_link'   => $expected_link,
			],
			$this->instance->run( 123, $draft, $choices ),
		);
	}

	/**
	 * Provides requests that give a copy, with what the answer says about the copy.
	 *
	 * @return array<string, array{0: bool, 1: array<string, mixed>, 2: string, 3: string|false, 4: string|null, 5: string|null}>
	 */
	public static function provide_requests_that_give_a_copy() {
		$link = 'https://example.org/wp-admin/post.php?post=456&action=edit';

		return [
			'nothing more than the post'           => [ false, [], '', 'publish', $link, $link ],
			'a draft'                              => [ true, [], 'draft', 'draft', $link, $link ],
			'choices'                              => [
				false,
				[
					'copy_comments' => false,
					'title_prefix'  => 'Copy of',
				],
				'',
				'pending',
				$link,
				$link,
			],
			'a draft and choices'                  => [ true, [ 'copy_status' => true ], 'draft', 'draft', $link, $link ],
			'a copy that the user cannot edit'     => [ false, [], '', 'pending', null, null ],
			'a post type without an edit screen'   => [ false, [], '', 'draft', '', null ],
		];
	}

	/**
	 * Tests that the task describes the 22 choices of a copy: 17 that are yes or no, two texts, a number and two lists of names.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Tasks\Clone_Task::get_choices
	 *
	 * @return void
	 */
	public function test_get_choices() {
		$choices = $this->instance->get_choices();

		$types = [];
		foreach ( $choices as $name => $choice ) {
			$types[ $name ] = $choice['type'];

			$this->assertStringStartsWith( 'translated: ', $choice['description'], $name );
			$this->assertStringEndsWith(
				' translated: It needs the right to change the copy settings for a single copy.',
				$choice['description'],
				$name,
			);
			$this->assertSame(
				( $choice['type'] === 'array' ) ? [ 'type', 'items', 'description' ] : [ 'type', 'description' ],
				\array_keys( $choice ),
				$name,
			);
		}

		$this->assertSame(
			[
				'copy_title'             => 'boolean',
				'copy_date'              => 'boolean',
				'copy_status'            => 'boolean',
				'copy_name'              => 'boolean',
				'copy_excerpt'           => 'boolean',
				'copy_content'           => 'boolean',
				'copy_thumbnail'         => 'boolean',
				'copy_template'          => 'boolean',
				'copy_format'            => 'boolean',
				'copy_author'            => 'boolean',
				'copy_password'          => 'boolean',
				'copy_menu_order'        => 'boolean',
				'copy_meta'              => 'boolean',
				'copy_taxonomies'        => 'boolean',
				'copy_children'          => 'boolean',
				'copy_attachments'       => 'boolean',
				'copy_comments'          => 'boolean',
				'title_prefix'           => 'string',
				'title_suffix'           => 'string',
				'increase_menu_order_by' => 'integer',
				'meta_excludelist'       => 'array',
				'taxonomies_excludelist' => 'array',
			],
			$types,
		);
		$this->assertSame( [ 'type' => 'string' ], $choices['meta_excludelist']['items'] );
		$this->assertSame( [ 'type' => 'string' ], $choices['taxonomies_excludelist']['items'] );
	}

	/**
	 * Tests that a user without the right to change the copy settings for a single copy gets a copy that follows the settings,
	 * and is not asked for that right.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Tasks\Clone_Task::run
	 *
	 * @return void
	 */
	public function test_run_without_choices_does_not_need_the_right_to_change_the_settings() {
		$post = $this->get_post( 123, 'post' );

		Functions\expect( 'get_post' )
			->once()
			->with( 123 )
			->andReturn( $post );
		Functions\expect( 'current_user_can' )->never();
		Functions\when( 'is_wp_error' )->justReturn( false );
		Functions\when( 'get_post_status' )->justReturn( 'draft' );
		Functions\when( 'get_edit_post_link' )->justReturn( null );

		$this->post_duplicator->expects( 'create_copy' )
			->once()
			->with( $post, [], 'draft' )
			->andReturn( 456 );

		$this->assertSame( 456, $this->instance->run( 123, true, [] )['id'] );
	}

	/**
	 * Tests that a number below 1 is answered with "not found" without asking WordPress for a post.
	 *
	 * WordPress answers a request for post 0 with the post of the current page.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Tasks\Clone_Task::run
	 *
	 * @dataProvider provide_numbers_below_one
	 *
	 * @param int $post_id A number that no post has.
	 *
	 * @return void
	 */
	public function test_run_with_a_number_below_one( $post_id ) {
		Functions\expect( 'get_post' )->never();
		$this->post_duplicator->expects( 'create_copy' )->never();

		$this->assert_error(
			'duplicate_post_post_not_found',
			'translated: Post not found.',
			404,
			$this->instance->run( $post_id, false, [] ),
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
	 * @covers \Yoast\WP\Duplicate_Post\Tasks\Clone_Task::run
	 *
	 * @return void
	 */
	public function test_run_with_a_post_that_does_not_exist() {
		Functions\expect( 'get_post' )
			->once()
			->with( 123 )
			->andReturn( null );
		$this->post_duplicator->expects( 'create_copy' )->never();

		$this->assert_error(
			'duplicate_post_post_not_found',
			'translated: Post not found.',
			404,
			$this->instance->run( 123, false, [] ),
		);
	}

	/**
	 * Tests that a file of the Media Library is refused for a user who may copy it: its copy would point to the same file on the disk.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Tasks\Clone_Task::run
	 *
	 * @return void
	 */
	public function test_run_with_an_attachment() {
		$post = $this->get_post( 123, 'attachment' );

		Functions\expect( 'get_post' )
			->once()
			->with( 123 )
			->andReturn( $post );
		Functions\expect( 'is_wp_error' )
			->once()
			->with( true )
			->andReturn( false );
		$this->copy_permissions->expects( 'check_copy' )
			->once()
			->with( $post )
			->andReturn( true );
		$this->post_duplicator->expects( 'create_copy' )->never();

		$this->assert_error(
			'duplicate_post_post_type_not_enabled',
			'translated: Copy features for this post type are not enabled in options page: attachment',
			400,
			$this->instance->run( 123, false, [] ),
		);
	}

	/**
	 * Tests that a user who may not copy a file of the Media Library gets that reason, as for every other post, with its status.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Tasks\Clone_Task::run
	 * @covers \Yoast\WP\Duplicate_Post\Tasks\Clone_Task::add_status
	 *
	 * @dataProvider provide_errors_of_the_check
	 *
	 * @param string $code            The code of the error.
	 * @param int    $expected_status The expected status of a REST answer.
	 *
	 * @return void
	 */
	public function test_run_with_an_attachment_that_the_user_may_not_copy( $code, $expected_status ) {
		$post  = $this->get_post( 123, 'attachment' );
		$error = new WP_Error( $code, 'The reason.' );

		Functions\expect( 'get_post' )
			->once()
			->with( 123 )
			->andReturn( $post );
		Functions\expect( 'is_wp_error' )
			->once()
			->with( $error )
			->andReturn( true );
		$this->copy_permissions->expects( 'check_copy' )
			->once()
			->with( $post )
			->andReturn( $error );
		$this->post_duplicator->expects( 'create_copy' )->never();

		$actual = $this->instance->run( 123, false, [] );

		$this->assertSame( $error, $actual );
		$this->assert_error( $code, 'The reason.', $expected_status, $actual );
	}

	/**
	 * Provides errors that the check of what the user may copy can answer with, and the status of each.
	 *
	 * @return array<string, array{0: string, 1: int}>
	 */
	public static function provide_errors_of_the_check() {
		return [
			'the user may not copy posts'    => [ 'duplicate_post_cannot_copy', 403 ],
			'the user may not edit the file' => [ 'duplicate_post_cannot_edit', 403 ],
			'an error without a status'      => [ 'another_error', 500 ],
		];
	}

	/**
	 * Tests that a choice for a single copy is refused for a user without the right to change the copy settings,
	 * also when the copy is asked for as a draft.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Tasks\Clone_Task::run
	 *
	 * @dataProvider provide_whether_a_draft_is_asked_for
	 *
	 * @param bool $draft Whether the copy is asked for as a draft.
	 *
	 * @return void
	 */
	public function test_run_with_a_choice_and_without_the_right_to_change_the_settings( $draft ) {
		Functions\expect( 'get_post' )
			->once()
			->with( 123 )
			->andReturn( $this->get_post( 123, 'post' ) );
		Functions\expect( 'current_user_can' )
			->once()
			->with( 'duplicate_post_override_settings' )
			->andReturn( false );
		$this->post_duplicator->expects( 'create_copy' )->never();

		$this->assert_error(
			'duplicate_post_cannot_override_settings',
			'translated: You aren\'t allowed to change the copy settings for a single copy.',
			403,
			$this->instance->run( 123, $draft, [ 'copy_comments' => false ] ),
		);
	}

	/**
	 * Provides whether the copy is asked for as a draft.
	 *
	 * @return array<string, array<bool>>
	 */
	public static function provide_whether_a_draft_is_asked_for() {
		return [
			'a choice'             => [ false ],
			'a choice and a draft' => [ true ],
		];
	}

	/**
	 * Tests that a refusal or a failure of the copy gets the status that a REST answer needs, and keeps its code and its message.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Tasks\Clone_Task::run
	 * @covers \Yoast\WP\Duplicate_Post\Tasks\Clone_Task::add_status
	 *
	 * @dataProvider provide_errors_of_the_copy
	 *
	 * @param string $code            The code of the error.
	 * @param int    $expected_status The expected status of a REST answer.
	 *
	 * @return void
	 */
	public function test_run_with_a_copy_that_is_not_made( $code, $expected_status ) {
		$post  = $this->get_post( 123, 'page' );
		$error = new WP_Error( $code, 'The reason.' );

		Functions\expect( 'get_post' )
			->once()
			->with( 123 )
			->andReturn( $post );
		Functions\expect( 'is_wp_error' )
			->once()
			->with( $error )
			->andReturn( true );
		Functions\expect( 'get_post_status' )->never();
		Functions\expect( 'get_edit_post_link' )->never();

		$this->copy_permissions->expects( 'check_copy' )->never();
		$this->post_duplicator->expects( 'create_copy' )
			->once()
			->with( $post, [], '' )
			->andReturn( $error );

		$actual = $this->instance->run( 123, false, [] );

		$this->assertSame( $error, $actual );
		$this->assert_error( $code, 'The reason.', $expected_status, $actual );
	}

	/**
	 * Provides the errors that the class that makes the copy can answer with, and the status of each.
	 *
	 * @return array<string, array{0: string, 1: int}>
	 */
	public static function provide_errors_of_the_copy() {
		return [
			'the user may not copy posts'                => [ 'duplicate_post_cannot_copy', 403 ],
			'the user may not edit the post'             => [ 'duplicate_post_cannot_edit', 403 ],
			'the user may not create posts of that type' => [ 'duplicate_post_cannot_create', 403 ],
			'other code refused the copy'                => [ 'duplicate_post_refused', 403 ],
			'the post is a Rewrite & Republish copy'     => [ 'duplicate_post_is_rewrite_copy', 400 ],
			'the post type is not enabled'               => [ 'duplicate_post_post_type_not_enabled', 400 ],
			'WordPress did not store the copy'           => [ 'db_insert_error', 500 ],
		];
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
	 * Creates a post.
	 *
	 * @param int    $post_id   The ID of the post.
	 * @param string $post_type The post type of the post.
	 *
	 * @return WP_Post|Mockery\MockInterface
	 */
	private function get_post( $post_id, $post_type ) {
		$post            = Mockery::mock( WP_Post::class );
		$post->ID        = $post_id;
		$post->post_type = $post_type;

		return $post;
	}
}
