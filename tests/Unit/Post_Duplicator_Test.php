<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit;

use Brain\Monkey;
use Mockery;
use WP_Post;
use WP_User;
use Yoast\WP\Duplicate_Post\Post_Duplicator;

/**
 * Test the Post_Duplicator class.
 */
final class Post_Duplicator_Test extends TestCase {

	/**
	 * The instance.
	 *
	 * @var Post_Duplicator
	 */
	protected $instance;

	/**
	 * Sets the instance.
	 *
	 * @return void
	 */
	protected function set_up() {
		parent::set_up();

		$this->instance = new Post_Duplicator();
	}

	/**
	 * Tests the get_default_options function.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::get_default_options
	 *
	 * @return void
	 */
	public function test_get_default_options() {
		$this->assertSame(
			[
				'copy_title'             => true,
				'copy_date'              => false,
				'copy_status'            => false,
				'copy_name'              => false,
				'copy_excerpt'           => true,
				'copy_content'           => true,
				'copy_thumbnail'         => true,
				'copy_template'          => true,
				'copy_format'            => true,
				'copy_author'            => false,
				'copy_password'          => false,
				'copy_attachments'       => false,
				'copy_children'          => false,
				'copy_comments'          => false,
				'copy_menu_order'        => true,
				'title_prefix'           => '',
				'title_suffix'           => '',
				'increase_menu_order_by' => null,
				'parent_id'              => null,
				'meta_excludelist'       => [],
				'taxonomies_excludelist' => [],
				'use_filters'            => true,
			],
			$this->instance->get_default_options(),
		);
	}

	/**
	 * Tests the generate_copy_title function.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::generate_copy_title
	 * @dataProvider generate_copy_title_provider
	 *
	 * @param array<string, string|bool> $original Input value.
	 * @param string                     $expected Expected output.
	 *
	 * @return void
	 */
	public function test_generate_copy_title( $original, $expected ) {
		$post             = Mockery::mock( WP_Post::class );
		$post->post_title = 'Title';

		$this->assertSame( $expected, $this->instance->generate_copy_title( $post, $original ) );
	}

	/**
	 * Data provider for test_generate_copy_title.
	 *
	 * @return array<array<string|array<string, string|bool>>>
	 */
	public static function generate_copy_title_provider() {
		$data = [];

		$data[] = [
			[
				'title_prefix' => '',
				'title_suffix' => '',
				'copy_title'   => true,
			],
			'Title',
		];

		$data[] = [
			[
				'title_prefix' => 'Copy of',
				'title_suffix' => '',
				'copy_title'   => true,
			],
			'Copy of Title',
		];

		$data[] = [
			[
				'title_prefix' => '',
				'title_suffix' => '(dup)',
				'copy_title'   => true,
			],
			'Title (dup)',
		];

		$data[] = [
			[
				'title_prefix' => 'Copy of',
				'title_suffix' => '(dup)',
				'copy_title'   => true,
			],
			'Copy of Title (dup)',
		];

		$data[] = [
			[
				'title_prefix' => '',
				'title_suffix' => '',
				'copy_title'   => false,
			],
			'',
		];

		$data[] = [
			[
				'title_prefix' => 'Copy of',
				'title_suffix' => '(dup)',
				'copy_title'   => false,
			],
			'Copy of(dup)',
		];

		return $data;
	}

	/**
	 * Tests the generate_copy_status function.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::generate_copy_status
	 * @dataProvider generate_copy_status_provider
	 *
	 * @param array<string, string|bool> $original Input value.
	 * @param string                     $expected Expected output.
	 *
	 * @return void
	 */
	public function test_generate_copy_status( $original, $expected ) {
		$post              = Mockery::mock( WP_Post::class );
		$post->post_status = $original['post_status'];
		$post->post_type   = $original['post_type'];

		$options                = [];
		$options['copy_status'] = $original['copy_status'];

		Monkey\Functions\expect( '\is_post_type_hierarchical' )
			->with( $post->post_type )
			->andReturnUsing(
				static function ( $post_type ) {
					return $post_type !== 'post' && $post_type === 'page';
				},
			);

		Monkey\Functions\expect( '\current_user_can' )
			->with( 'publish_posts' )
			->andReturn( $original['capability'] );

		Monkey\Functions\expect( '\current_user_can' )
			->with( 'publish_pages' )
			->andReturn( $original['capability'] );

		$this->assertSame( $expected, $this->instance->generate_copy_status( $post, $options ) );
	}

	/**
	 * Data provider for test_generate_copy_status.
	 *
	 * @return array<array<string|array<string, string|bool>>>
	 */
	public static function generate_copy_status_provider() {
		$data = [];

		$data[] = [
			[
				'post_status' => 'publish',
				'post_type'   => 'post',
				'copy_status' => true,
				'capability'  => true,
			],
			'publish',
		];

		$data[] = [
			[
				'post_status' => 'publish',
				'post_type'   => 'post',
				'copy_status' => false,
				'capability'  => true,
			],
			'draft',
		];

		$data[] = [
			[
				'post_status' => 'publish',
				'post_type'   => 'post',
				'copy_status' => true,
				'capability'  => false,
			],
			'pending',
		];

		$data[] = [
			[
				'post_status' => 'future',
				'post_type'   => 'page',
				'copy_status' => true,
				'capability'  => false,
			],
			'pending',
		];

		$data[] = [
			[
				'post_status' => 'draft',
				'post_type'   => 'post',
				'copy_status' => true,
				'capability'  => false,
			],
			'draft',
		];

		return $data;
	}

	/**
	 * Tests the generate_copy_author function.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::generate_copy_author
	 * @dataProvider generate_copy_author_provider
	 *
	 * @param array<string, string|bool> $original Input value.
	 * @param int                        $expected Expected output.
	 *
	 * @return void
	 */
	public function test_generate_copy_author( $original, $expected ) {
		$post              = Mockery::mock( WP_Post::class );
		$post->post_author = 1;
		$post->post_type   = $original['post_type'];

		$options                = [];
		$options['copy_author'] = $original['copy_author'];

		$user     = Mockery::mock( WP_User::class );
		$user->ID = 2;

		Monkey\Functions\expect( '\wp_get_current_user' )
			->once()
			->andReturn( $user );

		Monkey\Functions\expect( '\is_post_type_hierarchical' )
			->with( $post->post_type )
			->andReturnUsing(
				static function ( $post_type ) {
					return $post_type !== 'post' && $post_type === 'page';
				},
			);

		Monkey\Functions\expect( '\current_user_can' )
			->with( 'edit_others_pages' )
			->andReturn( $original['capability'] );

		Monkey\Functions\expect( '\current_user_can' )
			->with( 'edit_others_posts' )
			->andReturn( $original['capability'] );

		$this->assertSame( $expected, $this->instance->generate_copy_author( $post, $options ) );
	}

	/**
	 * Data provider for test_generate_copy_author.
	 *
	 * @return array<array<int|array<string, string|bool>>>
	 */
	public static function generate_copy_author_provider() {
		$data = [];

		$data[] = [
			[
				'post_type'   => 'post',
				'copy_author' => false,
				'capability'  => true,
			],
			2,
		];

		$data[] = [
			[
				'post_type'   => 'post',
				'copy_author' => true,
				'capability'  => true,
			],
			1,
		];

		$data[] = [
			[
				'post_type'   => 'post',
				'copy_author' => true,
				'capability'  => false,
			],
			2,
		];

		$data[] = [
			[
				'post_type'   => 'page',
				'copy_author' => true,
				'capability'  => true,
			],
			1,
		];

		$data[] = [
			[
				'post_type'   => 'page',
				'copy_author' => true,
				'capability'  => false,
			],
			2,
		];

		return $data;
	}

	/**
	 * Tests that a result that is not an error is not a refusal.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::is_refusal
	 *
	 * @return void
	 */
	public function test_is_refusal_for_a_copy_that_was_made() {
		$this->assertFalse( $this->instance->is_refusal( 123 ) );
	}

	/**
	 * Tests that only the error of a refused copy is a refusal.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::is_refusal
	 *
	 * @dataProvider provide_error_codes
	 *
	 * @param string $error_code The code of the error.
	 * @param bool   $expected   Whether the error is a refusal.
	 *
	 * @return void
	 */
	public function test_is_refusal_for_an_error( $error_code, $expected ) {
		$wp_error = Mockery::mock( 'WP_Error' );
		$wp_error
			->expects( 'get_error_code' )
			->andReturn( $error_code );

		$this->assertSame( $expected, $this->instance->is_refusal( $wp_error ) );
	}

	/**
	 * Provides error codes for the is_refusal test.
	 *
	 * @return array<string, array<string|bool>> The error codes, each with the expected result.
	 */
	public static function provide_error_codes() {
		return [
			'The copy was refused'     => [ 'duplicate_post_refused', true ],
			'The post was not created' => [ 'db_insert_error', false ],
		];
	}

	/**
	 * Tests whether a post type is enabled in the settings.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::is_post_type_enabled
	 *
	 * @dataProvider provide_enabled_post_types
	 *
	 * @param array<string>|string $setting   The value of the setting.
	 * @param string               $post_type The post type to check.
	 * @param bool                 $expected  Whether the post type is enabled.
	 *
	 * @return void
	 */
	public function test_is_post_type_enabled( $setting, $post_type, $expected ) {
		Monkey\Functions\expect( 'get_option' )
			->once()
			->with( 'duplicate_post_types_enabled', [ 'post', 'page' ] )
			->andReturn( $setting );

		$this->assertSame( $expected, $this->instance->is_post_type_enabled( $post_type ) );
	}

	/**
	 * Provides values of the setting for the is_post_type_enabled test.
	 *
	 * @return array<string, array<array<string>|string|bool>> The setting, the post type and the expected result.
	 */
	public static function provide_enabled_post_types() {
		return [
			'A post type in the list'             => [ [ 'post', 'page' ], 'page', true ],
			'A post type that is not in the list' => [ [ 'post', 'page' ], 'product', false ],
			'A setting stored as text'            => [ 'post', 'post', true ],
		];
	}

	/**
	 * Tests that a filter can change the post types that are enabled,
	 * and that it receives a list also when the setting is stored as text.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::is_post_type_enabled
	 *
	 * @return void
	 */
	public function test_is_post_type_enabled_with_a_filter() {
		Monkey\Functions\expect( 'get_option' )
			->once()
			->with( 'duplicate_post_types_enabled', [ 'post', 'page' ] )
			->andReturn( 'post' );

		Monkey\Filters\expectApplied( 'duplicate_post_enabled_post_types' )
			->once()
			->with( [ 'post' ] )
			->andReturn( [ 'post', 'book' ] );

		$this->assertTrue( $this->instance->is_post_type_enabled( 'book' ) );
	}

	/**
	 * Tests that the options of a copy come from the settings, with a part for each of the five kinds of content,
	 * and that the answer of the filter replaces the entries that it names.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::get_copy_options
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::get_options_from_settings
	 *
	 * @return void
	 */
	public function test_get_copy_options() {
		$post = Mockery::mock( WP_Post::class );

		$this->stub_the_settings( [ 'duplicate_post_copychildren' => '1' ] );

		Monkey\Filters\expectApplied( 'duplicate_post_copy_options' )
			->once()
			->with( Mockery::subset( [ 'copy_comments' => false ] ), $post, 'draft', 5 )
			->andReturn( [ 'copy_comments' => true ] );

		$options = $this->instance->get_copy_options( $post, 'draft', 5 );

		$this->assertSame(
			[
				'copy_meta'        => true,
				'copy_taxonomies'  => true,
				'copy_children'    => true,
				'copy_attachments' => false,
				'copy_comments'    => true,
			],
			\array_intersect_key(
				$options,
				\array_flip( [ 'copy_meta', 'copy_taxonomies', 'copy_children', 'copy_attachments', 'copy_comments' ] ),
			),
		);
		$this->assertTrue( $options['copy_title'] );
	}

	/**
	 * Tests that an answer of the filter that is not a list is ignored,
	 * and that the status and the parent are empty when none is given.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::get_copy_options
	 *
	 * @return void
	 */
	public function test_get_copy_options_when_the_filter_returns_no_list() {
		$post = Mockery::mock( WP_Post::class );

		$this->stub_the_settings( [ 'duplicate_post_copyattachments' => '1' ] );

		Monkey\Filters\expectApplied( 'duplicate_post_copy_options' )
			->once()
			->with( Mockery::type( 'array' ), $post, '', '' )
			->andReturn( false );

		$options = $this->instance->get_copy_options( $post );

		$this->assertTrue( $options['copy_attachments'] );
		$this->assertTrue( $options['copy_meta'] );
		$this->assertFalse( $options['copy_children'] );
	}

	/**
	 * Lets every setting have its default value, apart from the given ones.
	 *
	 * @param array<string, string> $settings The settings that have another value, by name.
	 *
	 * @return void
	 */
	private function stub_the_settings( array $settings ) {
		Monkey\Functions\when( 'get_option' )->alias(
			static function ( $name, $default_value ) use ( $settings ) {
				return ( $settings[ $name ] ?? $default_value );
			},
		);
	}
}
