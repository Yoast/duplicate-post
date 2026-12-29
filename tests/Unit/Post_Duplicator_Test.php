<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit;

use Brain\Monkey;
use Mockery;
use WP_Error;
use WP_Post;
use WP_User;
use Yoast\WP\Duplicate_Post\Copy_Links;
use Yoast\WP\Duplicate_Post\Copy_Permissions;
use Yoast\WP\Duplicate_Post\Post_Duplicator;

/**
 * Test the Post_Duplicator class.
 */
final class Post_Duplicator_Test extends TestCase {

	/**
	 * The names of the custom fields of a post, with all of those that belong to that post alone.
	 *
	 * @var array<string>
	 */
	private const FIELDS = [
		'_edit_lock',
		'_edit_last',
		'_wp_desired_post_slug',
		'_dp_original',
		'_dp_is_rewrite_republish_copy',
		'_dp_has_rewrite_republish_copy',
		'_dp_has_been_republished',
		'_dp_creation_date_gmt',
		'_wp_page_template',
		'_thumbnail_id',
		'a_field',
		'another_field',
	];

	/**
	 * The instance.
	 *
	 * @var Post_Duplicator
	 */
	protected $instance;

	/**
	 * What the user may copy. It allows every copy, unless a test says otherwise.
	 *
	 * @var Copy_Permissions|Mockery\MockInterface
	 */
	private $copy_permissions;

	/**
	 * The links between a post and its copies.
	 *
	 * @var Copy_Links|Mockery\MockInterface
	 */
	private $copy_links;

	/**
	 * Sets the instance.
	 *
	 * @return void
	 */
	protected function set_up() {
		parent::set_up();

		$this->copy_permissions = Mockery::mock( Copy_Permissions::class );
		$this->copy_permissions
			->allows( 'check_copy' )
			->andReturn( true )
			->byDefault();

		// Each copy of a post of the type "post" asks whether its original is sticky.
		Monkey\Functions\when( '\is_sticky' )->justReturn( false );

				$this->copy_links = Mockery::mock( Copy_Links::class );

		$this->instance = new Post_Duplicator( null, $this->copy_permissions, $this->copy_links );
	}

	/**
	 * Makes a copy of a post and returns the values that WordPress receives for the new post.
	 *
	 * The current user has the ID 2. The author of the original has the ID 1.
	 *
	 * @param string                    $method       The method that makes the copy.
	 * @param array<string, string|int> $post_values  The values of the original post that differ from the ones below.
	 * @param array<string, string>     $settings     The settings that do not have their default value, by name.
	 * @param array<string, bool>       $capabilities What the current user is allowed to do.
	 *
	 * @return array<string, int|string> The values for the new post.
	 */
	private function get_new_post_values( $method, array $post_values, array $settings, array $capabilities = [] ) {
		$this->stub_wordpress_for_a_copy_from_settings( $settings );

		Monkey\Functions\when( '\current_time' )->justReturn( '2026-01-02 03:04:05' );
		Monkey\Functions\when( '\update_post_meta' )->justReturn( true );

		Monkey\Functions\when( '\is_post_type_hierarchical' )->alias(
			static function ( $post_type ) {
				return ( $post_type === 'page' );
			},
		);

		Monkey\Functions\when( '\current_user_can' )->alias(
			static function ( $capability ) use ( $capabilities ) {
				return ! empty( $capabilities[ $capability ] );
			},
		);

		$new_posts = [];
		Monkey\Functions\when( '\wp_insert_post' )->alias(
			static function ( $values ) use ( &$new_posts ) {
				$new_posts[] = $values;

				return 999;
			},
		);

		$this->assertSame( 999, $this->instance->$method( $this->mock_post( ( $post_values + [ 'post_parent' => 7 ] ) ) ) );
		$this->assertCount( 1, $new_posts );

		return $new_posts[0];
	}

	/**
	 * Returns what a user is allowed to do: one capability for the type of the post, and the opposite for the other type.
	 *
	 * @param string $post_type  The type of the post.
	 * @param bool   $capability Whether the user has the capability for the type of the post.
	 *
	 * @return array<string, bool> The capabilities.
	 */
	private static function get_capabilities( $post_type, $capability ) {
		$for_posts = ( $post_type === 'post' ) ? $capability : ! $capability;

		return [
			'publish_posts'     => $for_posts,
			'edit_others_posts' => $for_posts,
			'publish_pages'     => ! $for_posts,
			'edit_others_pages' => ! $for_posts,
		];
	}

	/**
	 * Tests the values of a rewrite copy: those of the original without its slug, as a draft, whatever the settings say.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::store_rewrite_copy
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::insert_copy
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::get_new_post_from_settings
	 *
	 * @return void
	 */
	public function test_rewrite_copy_has_the_values_of_the_original() {
		Monkey\Filters\expectApplied( 'duplicate_post_new_post' )
			->never();
		Monkey\Filters\expectApplied( 'duplicate_post_copy_options' )
			->never();

		$settings = [
			'duplicate_post_copytitle'              => '0',
			'duplicate_post_copydate'               => '0',
			'duplicate_post_copystatus'             => '1',
			'duplicate_post_copyslug'               => '1',
			'duplicate_post_copyexcerpt'            => '0',
			'duplicate_post_copycontent'            => '0',
			'duplicate_post_copyauthor'             => '0',
			'duplicate_post_copypassword'           => '0',
			'duplicate_post_copymenuorder'          => '0',
			'duplicate_post_title_prefix'           => 'Copy of',
			'duplicate_post_title_suffix'           => '(dup)',
			'duplicate_post_increase_menu_order_by' => '5',
		];

		$new_post = $this->get_new_post_values( 'create_duplicate_for_rewrite_and_republish', [], $settings, self::get_capabilities( 'post', true ) );
		\ksort( $new_post );

		$this->assertSame(
			[
				'comment_status'        => 'open',
				'menu_order'            => 3,
				'ping_status'           => 'closed',
				'post_author'           => 1,
				'post_content'          => 'Content',
				'post_content_filtered' => 'Filtered content',
				'post_date'             => '2020-12-01 10:00:00',
				'post_date_gmt'         => '2020-12-01 10:00:00',
				'post_excerpt'          => 'Excerpt',
				'post_mime_type'        => '',
				'post_name'             => '',
				'post_parent'           => 7,
				'post_password'         => 'secret',
				'post_status'           => 'draft',
				'post_title'            => 'Title',
				'post_type'             => 'post',
			],
			$new_post,
		);
	}

	/**
	 * Tests the author of a rewrite copy.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::store_rewrite_copy
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::get_copy_author_id
	 *
	 * @dataProvider provide_authors_of_a_rewrite_copy
	 *
	 * @param string $post_type  The type of the post.
	 * @param bool   $capability Whether the user can edit the posts or the pages of others, according to the type of the post.
	 * @param int    $expected   The ID of the author.
	 *
	 * @return void
	 */
	public function test_rewrite_copy_author( $post_type, $capability, $expected ) {
		$new_post = $this->get_new_post_values(
			'create_duplicate_for_rewrite_and_republish',
			[ 'post_type' => $post_type ],
			[],
			self::get_capabilities( $post_type, $capability ),
		);

		$this->assertSame( $expected, $new_post['post_author'] );
	}

	/**
	 * Provides types of posts and capabilities, with the author of the rewrite copy.
	 *
	 * @return array<string, array{0: string, 1: bool, 2: int}>
	 */
	public static function provide_authors_of_a_rewrite_copy() {
		return [
			'A post, for a user who can edit the posts of others'    => [ 'post', true, 1 ],
			'A post, for a user who cannot edit the posts of others' => [ 'post', false, 2 ],
			'A page, for a user who can edit the pages of others'    => [ 'page', true, 1 ],
			'A page, for a user who cannot edit the pages of others' => [ 'page', false, 2 ],
		];
	}

	/**
	 * Tests the title of the copy.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::create_duplicate_from_settings
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::get_new_post_from_settings
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::build_copy_title
	 * @dataProvider generate_copy_title_provider
	 *
	 * @param array<string, string> $original Input value.
	 * @param string                $expected Expected output.
	 *
	 * @return void
	 */
	public function test_create_duplicate_from_settings_title( $original, $expected ) {
		$new_post = $this->get_new_post_values( 'create_duplicate_from_settings', [], $original );

		$this->assertSame( $expected, $new_post['post_title'] );
	}

	/**
	 * Data provider for test_create_duplicate_from_settings_title.
	 *
	 * @return array<array<string|array<string, string>>>
	 */
	public static function generate_copy_title_provider() {
		$data = [];

		$data[] = [
			[
				'duplicate_post_title_prefix' => '',
				'duplicate_post_title_suffix' => '',
				'duplicate_post_copytitle'    => '1',
			],
			'Title',
		];

		$data[] = [
			[
				'duplicate_post_title_prefix' => 'Copy of',
				'duplicate_post_title_suffix' => '',
				'duplicate_post_copytitle'    => '1',
			],
			'Copy of Title',
		];

		$data[] = [
			[
				'duplicate_post_title_prefix' => '',
				'duplicate_post_title_suffix' => '(dup)',
				'duplicate_post_copytitle'    => '1',
			],
			'Title (dup)',
		];

		$data[] = [
			[
				'duplicate_post_title_prefix' => 'Copy of',
				'duplicate_post_title_suffix' => '(dup)',
				'duplicate_post_copytitle'    => '1',
			],
			'Copy of Title (dup)',
		];

		$data[] = [
			[
				'duplicate_post_title_prefix' => '',
				'duplicate_post_title_suffix' => '',
				'duplicate_post_copytitle'    => '0',
			],
			'',
		];

		$data[] = [
			[
				'duplicate_post_title_prefix' => 'Copy of',
				'duplicate_post_title_suffix' => '(dup)',
				'duplicate_post_copytitle'    => '0',
			],
			'Copy of (dup)',
		];

		return $data;
	}

	/**
	 * Tests the status of the copy.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::create_duplicate_from_settings
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::get_new_post_from_settings
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::limit_status_to_capabilities
	 * @dataProvider generate_copy_status_provider
	 *
	 * @param array<string, string|bool> $original Input value.
	 * @param string                     $expected Expected output.
	 *
	 * @return void
	 */
	public function test_create_duplicate_from_settings_status( $original, $expected ) {
		$new_post = $this->get_new_post_values(
			'create_duplicate_from_settings',
			[
				'post_status' => $original['post_status'],
				'post_type'   => $original['post_type'],
			],
			[ 'duplicate_post_copystatus' => ( $original['copy_status'] ) ? '1' : '0' ],
			self::get_capabilities( $original['post_type'], $original['capability'] ),
		);

		$this->assertSame( $expected, $new_post['post_status'] );
	}

	/**
	 * Data provider for test_create_duplicate_from_settings_status.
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
	 * Tests the author of the copy.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::create_duplicate_from_settings
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::get_new_post_from_settings
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::get_copy_author_id
	 * @dataProvider generate_copy_author_provider
	 *
	 * @param array<string, string|bool> $original Input value.
	 * @param int                        $expected Expected output.
	 *
	 * @return void
	 */
	public function test_create_duplicate_from_settings_author( $original, $expected ) {
		$new_post = $this->get_new_post_values(
			'create_duplicate_from_settings',
			[ 'post_type' => $original['post_type'] ],
			[ 'duplicate_post_copyauthor' => ( $original['copy_author'] ) ? '1' : '0' ],
			self::get_capabilities( $original['post_type'], $original['capability'] ),
		);

		$this->assertSame( $expected, $new_post['post_author'] );
	}

	/**
	 * Data provider for test_create_duplicate_from_settings_author.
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
			'The copy was refused by other code'    => [ 'duplicate_post_refused', true ],
			'The user may not copy posts'           => [ 'duplicate_post_cannot_copy', true ],
			'The user may not edit the post'        => [ 'duplicate_post_cannot_edit', true ],
			'The user may not create such posts'    => [ 'duplicate_post_cannot_create', true ],
			'The post is a rewrite copy'            => [ 'duplicate_post_is_rewrite_copy', true ],
			'The post type is not enabled'          => [ 'duplicate_post_post_type_not_enabled', true ],
			'The post is not published'             => [ 'duplicate_post_not_published', true ],
			'The post has a rewrite copy'           => [ 'duplicate_post_has_rewrite_copy', true ],
			'The status is not accepted'            => [ 'duplicate_post_invalid_status', false ],
			'The post was not created'              => [ 'db_insert_error', false ],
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
	 * Returns a post with the given values.
	 *
	 * @param array<string, string|int> $post_values The values of the post that differ from the ones below.
	 *
	 * @return WP_Post The post.
	 */
	private function mock_post( array $post_values = [] ) {
		$post_values += [
			'ID'                    => 123,
			'post_author'           => 1,
			'post_content'          => 'Content',
			'post_content_filtered' => 'Filtered content',
			'post_title'            => 'Title',
			'post_excerpt'          => 'Excerpt',
			'post_status'           => 'publish',
			'post_type'             => 'post',
			'comment_status'        => 'open',
			'ping_status'           => 'closed',
			'post_password'         => 'secret',
			'post_name'             => 'title',
			'post_parent'           => 0,
			'menu_order'            => 3,
			'post_mime_type'        => '',
			'post_date'             => '2020-12-01 10:00:00',
		];

		$post = Mockery::mock( WP_Post::class );
		foreach ( $post_values as $name => $value ) {
			$post->$name = $value;
		}

		return $post;
	}

	/**
	 * Lets WordPress answer what a copy that follows the settings asks for.
	 *
	 * The original has no custom fields, taxonomies, child posts or attachments. A test that copies comments
	 * says itself what get_comments() returns. Nobody is logged in. The new post gets the ID 999.
	 *
	 * @param array<string, string> $settings The settings that do not have their default value, by name.
	 *
	 * @return void
	 */
	private function stub_wordpress_for_a_copy_from_settings( array $settings = [] ) {
		$this->stub_the_settings( $settings );

		$user     = Mockery::mock( WP_User::class );
		$user->ID = 2;

		Monkey\Functions\when( '\wp_get_current_user' )->justReturn( $user );
		Monkey\Functions\when( '\is_user_logged_in' )->justReturn( false );
		Monkey\Functions\when( '\current_user_can' )->justReturn( false );
		Monkey\Functions\when( '\wp_slash' )->returnArg();
		Monkey\Functions\when( '\is_wp_error' )->justReturn( false );
		Monkey\Functions\when( '\is_post_type_hierarchical' )->justReturn( false );
		Monkey\Functions\when( '\get_post_type_object' )->justReturn( null );
		Monkey\Functions\when( '\do_action_deprecated' )->justReturn( null );
		Monkey\Functions\when( '\delete_post_meta' )->justReturn( true );
		Monkey\Functions\when( '\add_post_meta' )->justReturn( true );
		Monkey\Functions\when( '\get_post_custom_keys' )->justReturn( [] );
		Monkey\Functions\when( '\wp_set_object_terms' )->justReturn( [] );
		Monkey\Functions\when( '\get_object_taxonomies' )->justReturn( [] );
		Monkey\Functions\when( '\post_type_supports' )->justReturn( false );
		Monkey\Functions\when( '\get_posts' )->justReturn( [] );
		Monkey\Functions\when( '\get_gmt_from_date' )->returnArg();
		Monkey\Functions\when( '\wp_insert_post' )->justReturn( 999 );
	}

	/**
	 * Tests that a rewrite copy that Copy_Permissions refuses gives its error back, and that nothing is stored.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::create_rewrite_copy
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::is_refusal
	 *
	 * @return void
	 */
	public function test_create_rewrite_copy_is_refused_by_the_rules() {
		Monkey\Functions\when( '\is_wp_error' )->justReturn( true );

		$post  = $this->mock_post();
		$error = new WP_Error( 'duplicate_post_has_rewrite_copy', 'The reason' );

		$this->copy_permissions
			->expects( 'check_rewrite' )
			->once()
			->with( $post )
			->andReturn( $error );
		$this->copy_links->expects( 'delete_republished_copy' )->never();

		Monkey\Actions\expectDone( 'duplicate_post_before_rewriting' )->never();
		Monkey\Functions\expect( '\wp_insert_post' )->never();
		Monkey\Functions\expect( '\update_post_meta' )->never();

		$result = $this->instance->create_rewrite_copy( $post );

		$this->assertSame( $error, $result );
		$this->assertTrue( $this->instance->is_refusal( $result ) );
	}

	/**
	 * Tests that a rewrite copy gets the password of the original and that the marks are stored,
	 * that only create_rewrite_copy() asks whether the post can be rewritten and deletes a republished copy that stayed behind before it
	 * makes the new one, that neither method asks whether it can be copied, and that both tell other code about the start and the end.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::create_rewrite_copy
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::create_duplicate_for_rewrite_and_republish
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::store_rewrite_copy
	 *
	 * @dataProvider provide_methods_that_make_a_rewrite_copy
	 *
	 * @param string $method          The method that makes the rewrite copy.
	 * @param int    $number_of_times How many times the method asks whether the post can be rewritten and deletes a republished copy.
	 *
	 * @return void
	 */
	public function test_rewrite_copy_has_the_password_and_the_marks( $method, $number_of_times ) {
		$this->stub_wordpress_for_a_copy_from_settings();

		$post = $this->mock_post();

		$this->copy_permissions
			->expects( 'check_rewrite' )
			->times( $number_of_times )
			->with( $post )
			->andReturnTrue();
		$this->copy_permissions->expects( 'check_copy' )->never();

		$new_posts = [];
		Monkey\Functions\when( '\wp_insert_post' )->alias(
			static function ( $values ) use ( &$new_posts ) {
				$new_posts[] = $values;

				return 999;
			},
		);

		$this->copy_links
			->expects( 'delete_republished_copy' )
			->times( $number_of_times )
			->with( $post )
			->andReturnUsing(
				function () use ( &$new_posts ) {
					$this->assertSame( [], $new_posts );
				},
			);

		$marks = [];
		Monkey\Functions\when( '\current_time' )->justReturn( '2026-01-02 03:04:05' );
		Monkey\Functions\when( '\update_post_meta' )->alias(
			static function ( $post_id, $name, $value ) use ( &$marks ) {
				$marks[] = [ $post_id, $name, $value ];
			},
		);

		Monkey\Actions\expectDone( 'duplicate_post_before_rewriting' )
			->once()
			->with( $post )
			->whenHappen(
				function () use ( &$new_posts ) {
					$this->assertSame( [], $new_posts );
				},
			);
		Monkey\Filters\expectApplied( 'duplicate_post_rewrite_excludelist_filter' )
			->once()
			->with( [], $post )
			->andReturnFirstArg();
		Monkey\Filters\expectApplied( 'duplicate_post_rewrite_taxonomies_excludelist_filter' )
			->once()
			->with( [], $post )
			->andReturnFirstArg();
		Monkey\Actions\expectDone( 'duplicate_post_rewrite_copy_created' )
			->once()
			->with( 999, $post )
			->whenHappen(
				function () use ( &$marks ) {
					$this->assertCount( 3, $marks );
				},
			);

		$this->assertSame( 999, $this->instance->$method( $post ) );
		$this->assertCount( 1, $new_posts );
		$this->assertSame( 'secret', $new_posts[0]['post_password'] );
		$this->assertSame( 'draft', $new_posts[0]['post_status'] );
		$this->assertSame(
			[
				[ 999, '_dp_is_rewrite_republish_copy', 1 ],
				[ 123, '_dp_has_rewrite_republish_copy', 999 ],
				[ 999, '_dp_creation_date_gmt', '2026-01-02 03:04:05' ],
			],
			$marks,
		);
	}

	/**
	 * Tests that the error of WordPress comes back and that no mark is stored when WordPress does not store the rewrite copy.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::create_rewrite_copy
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::create_duplicate_for_rewrite_and_republish
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::store_rewrite_copy
	 *
	 * @dataProvider provide_methods_that_make_a_rewrite_copy
	 *
	 * @param string $method          The method that makes the rewrite copy.
	 * @param int    $number_of_times How many times the method asks whether the post can be rewritten and deletes a republished copy.
	 *
	 * @return void
	 */
	public function test_rewrite_copy_that_is_not_stored_leaves_no_marks( $method, $number_of_times ) {
		$this->stub_wordpress_for_a_copy_from_settings();

		$post  = $this->mock_post();
		$error = new WP_Error( 'db_insert_error', 'The reason of WordPress' );

		$this->copy_permissions
			->expects( 'check_rewrite' )
			->times( $number_of_times )
			->with( $post )
			->andReturnTrue();
		$this->copy_links
			->expects( 'delete_republished_copy' )
			->times( $number_of_times )
			->with( $post );

		Monkey\Functions\when( '\is_wp_error' )->alias(
			static function ( $value ) {
				return $value instanceof WP_Error;
			},
		);
		Monkey\Functions\when( '\wp_insert_post' )->justReturn( $error );
		Monkey\Functions\when( '\current_time' )->justReturn( '2026-01-02 03:04:05' );

		$marks = [];
		foreach ( [ '\add_post_meta', '\update_post_meta' ] as $function_name ) {
			Monkey\Functions\when( $function_name )->alias(
				static function ( $post_id, $name ) use ( &$marks ) {
					$marks[] = $name;
				},
			);
		}

		Monkey\Actions\expectDone( 'duplicate_post_before_rewriting' )
			->once()
			->with( $post );
		Monkey\Actions\expectDone( 'duplicate_post_rewrite_copy_created' )->never();

		$this->assertSame( $error, $this->instance->$method( $post ) );
		$this->assertSame( [], $marks );
	}

	/**
	 * Tests what is stored for a rewrite copy after the post itself, in order: which post it was made from, the terms, the custom
	 * fields and the marks of a rewrite. What other code leaves out is not there, and an answer of other code that is not a list is ignored.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::store_rewrite_copy
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::insert_copy
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::replace_taxonomies
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::copy_terms
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::replace_custom_fields
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::remove_excluded_meta_keys
	 *
	 * @dataProvider provide_what_other_code_leaves_out
	 *
	 * @param array<int, string>|null $fields          The answer of other code for the custom fields.
	 * @param array<int, string>|null $taxonomies      The answer of other code for the taxonomies.
	 * @param array<int, string>      $expected_terms  The taxonomies that are written.
	 * @param array<int, string>      $expected_fields The custom fields that are written.
	 *
	 * @return void
	 */
	public function test_rewrite_copy_gets_its_parts_in_order( $fields, $taxonomies, array $expected_terms, array $expected_fields ) {
		$this->stub_wordpress_for_a_copy_from_settings();
		$this->stub_map_deep();

		Monkey\Filters\expectApplied( 'duplicate_post_rewrite_excludelist_filter' )
			->once()
			->andReturn( $fields );
		Monkey\Filters\expectApplied( 'duplicate_post_rewrite_taxonomies_excludelist_filter' )
			->once()
			->andReturn( $taxonomies );

		Monkey\Functions\when( '\current_time' )->justReturn( '2026-01-02 03:04:05' );
		Monkey\Functions\when( '\maybe_unserialize' )->returnArg();
		Monkey\Functions\when( '\get_object_taxonomies' )->justReturn( [ 'category', 'post_tag' ] );
		Monkey\Functions\when( '\wp_get_object_terms' )->justReturn( [ (object) [ 'slug' => 'a-term' ] ] );
		Monkey\Functions\when( '\get_post_custom_values' )->justReturn( [ 'a value' ] );
		Monkey\Functions\when( '\get_post_custom_keys' )->justReturn( self::FIELDS );

		$written = [];
		Monkey\Functions\when( '\wp_set_object_terms' )->alias(
			static function ( $post_id, $terms, $taxonomy ) use ( &$written ) {
				$written[] = [ $post_id, 'terms', $taxonomy, $terms ];

				return [];
			},
		);
		foreach ( [ 'delete_post_meta', 'add_post_meta', 'update_post_meta' ] as $function_name ) {
			Monkey\Functions\when( '\\' . $function_name )->alias(
				static function ( $post_id, $name ) use ( $function_name, &$written ) {
					$written[] = [ $post_id, $function_name, $name ];

					return true;
				},
			);
		}

		$expected = [
			[ 999, 'delete_post_meta', '_dp_original' ],
			[ 999, 'add_post_meta', '_dp_original' ],
			[ 999, 'terms', 'category', [] ],
		];
		foreach ( $expected_terms as $taxonomy ) {
			$expected[] = [ 999, 'terms', $taxonomy, [ 'a-term' ] ];
		}
		foreach ( $expected_fields as $name ) {
			$expected[] = [ 999, 'delete_post_meta', $name ];
			$expected[] = [ 999, 'add_post_meta', $name ];
		}
		$expected[] = [ 999, 'update_post_meta', '_dp_is_rewrite_republish_copy' ];
		$expected[] = [ 123, 'update_post_meta', '_dp_has_rewrite_republish_copy' ];
		$expected[] = [ 999, 'update_post_meta', '_dp_creation_date_gmt' ];

		$this->instance->create_duplicate_for_rewrite_and_republish( $this->mock_post() );

		$this->assertSame( $expected, $written );
	}

	/**
	 * Provides answers of other code, with the taxonomies and the custom fields that the rewrite copy gets.
	 *
	 * @return array<string, array<int, array<int, string>|null>>
	 */
	public static function provide_what_other_code_leaves_out() {
		$all_taxonomies = [ 'category', 'post_tag' ];
		$all_fields     = [ '_wp_page_template', '_thumbnail_id', 'a_field', 'another_field' ];

		return [
			'nothing'                  => [ [], [], $all_taxonomies, $all_fields ],
			'answers that are no list' => [ null, null, $all_taxonomies, $all_fields ],
			'a field and a taxonomy'   => [ [ 'a_field' ], [ 'post_tag' ], [ 'category' ], [ '_wp_page_template', '_thumbnail_id', 'another_field' ] ],
			'a name with a wildcard'   => [ [ 'a*' ], [], $all_taxonomies, [ '_wp_page_template', '_thumbnail_id' ] ],
			'the categories'           => [ [], [ 'category' ], [ 'post_tag' ], $all_fields ],
		];
	}

	/**
	 * Provides the methods that make a rewrite copy, and how many times each one asks whether the post can be rewritten and deletes a republished copy.
	 *
	 * @return array<string, array{0: string, 1: int}>
	 */
	public static function provide_methods_that_make_a_rewrite_copy() {
		return [
			'the method with the checks'    => [ 'create_rewrite_copy', 1 ],
			'the method without the checks' => [ 'create_duplicate_for_rewrite_and_republish', 0 ],
		];
	}

	/**
	 * Tests that a copy that Copy_Permissions refuses gives its error back, before other code is told or asked anything.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::create_copy
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::copy_with_checks
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::is_refusal
	 *
	 * @return void
	 */
	public function test_create_copy_is_refused_by_the_rules_before_any_hook() {
		$post  = $this->mock_post();
		$error = new WP_Error( 'duplicate_post_cannot_edit', 'The reason' );

		$this->copy_permissions
			->expects( 'check_copy' )
			->once()
			->with( $post )
			->andReturn( $error );

		Monkey\Actions\expectDone( 'duplicate_post_pre_copy' )->never();
		Monkey\Filters\expectApplied( 'duplicate_post_allow' )->never();
		Monkey\Filters\expectApplied( 'duplicate_post_new_post' )->never();
		Monkey\Actions\expectDone( 'duplicate_post_post_copy' )->never();

		$result = $this->instance->create_copy( $post );

		$this->assertSame( $error, $result );
		$this->assertTrue( $this->instance->is_refusal( $result ) );
	}

	/**
	 * Tests that a copy that other code refuses is not stored, and that the error has the code of a refusal by other code.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::create_copy
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::copy_with_checks
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::is_refusal
	 *
	 * @return void
	 */
	public function test_create_copy_is_refused_by_other_code() {
		$this->stub_wordpress_for_a_copy_from_settings();
		$this->stub_translations_of_the_plugin();

		$post = $this->mock_post();

		Monkey\Actions\expectDone( 'duplicate_post_pre_copy' )
			->once()
			->with( $post, '', '' );
		Monkey\Filters\expectApplied( 'duplicate_post_allow' )
			->once()
			->with( true, $post, '', '' )
			->andReturn( false );
		Monkey\Filters\expectApplied( 'duplicate_post_new_post' )->never();
		Monkey\Actions\expectDone( 'duplicate_post_post_copy' )->never();

		$result = $this->instance->create_copy( $post );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'duplicate_post_refused', $result->get_error_code() );
		$this->assertSame( 'translated: You aren\'t allowed to duplicate this post', $result->get_error_message() );
		$this->assertTrue( $this->instance->is_refusal( $result ) );
	}

	/**
	 * Tests that each child post is asked about on its own, that a child post that is refused is left out without a word
	 * to other code, and that the child posts are copied after the parts of their parent and before other code is told
	 * that the parent is copied.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::create_copy
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::copy_with_checks
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::store_copy
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::finish_copy
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::get_child_posts
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::copy_attachments_comments_and_taxonomies
	 *
	 * @return void
	 */
	public function test_create_copy_asks_about_each_child_post() {
		$this->stub_wordpress_for_a_copy_from_settings(
			[
				'duplicate_post_copychildren' => '1',
				'duplicate_post_copycomments' => '1',
			],
		);

		$parent     = $this->mock_post( [ 'post_title' => 'The parent' ] );
		$allowed    = $this->mock_post(
			[
				'ID'          => 124,
				'post_title'  => 'The child that is allowed',
				'post_parent' => 123,
			],
		);
		$refused    = $this->mock_post(
			[
				'ID'          => 125,
				'post_title'  => 'The child that is refused',
				'post_parent' => 123,
			],
		);
		$attachment = $this->mock_post(
			[
				'ID'          => 126,
				'post_type'   => 'attachment',
				'post_parent' => 123,
			],
		);

		$steps = [];

		$this->copy_permissions
			->allows( 'check_copy' )
			->andReturnUsing(
				static function ( $post ) use ( &$steps ) {
					$steps[] = 'asked about ' . $post->ID;

					return ( $post->ID === 125 ) ? new WP_Error( 'duplicate_post_cannot_edit', 'The reason' ) : true;
				},
			);

		Monkey\Functions\when( '\get_posts' )->alias(
			static function ( $query ) use ( $allowed, $refused, $attachment ) {
				return ( $query['post_parent'] === 123 ) ? [ $allowed, $refused, $attachment ] : [];
			},
		);
		Monkey\Functions\when( '\get_comments' )->alias(
			static function ( $query ) use ( &$steps ) {
				$steps[] = 'comments of ' . $query['post_id'] . ' read';

				return [];
			},
		);

		$new_ids = [ 999, 1000 ];
		Monkey\Functions\when( '\wp_insert_post' )->alias(
			static function ( $values ) use ( &$steps, &$new_ids ) {
				$new_id  = \array_shift( $new_ids );
				$steps[] = $values['post_title'] . ' stored as ' . $new_id . ' under ' . $values['post_parent'];

				return $new_id;
			},
		);

		foreach ( [ 'duplicate_post_pre_copy', 'duplicate_post_after_duplicated', 'duplicate_post_post_copy' ] as $hook_name ) {
			Monkey\Actions\expectDone( $hook_name )
				->twice()
				->whenHappen(
					static function ( $first ) use ( &$steps, $hook_name ) {
						$steps[] = $hook_name . ' ' . ( ( $first instanceof WP_Post ) ? $first->ID : $first );
					},
				);
		}

		$this->assertSame( 999, $this->instance->create_copy( $parent ) );
		$this->assertSame(
			[
				'asked about 123',
				'duplicate_post_pre_copy 123',
				'The parent stored as 999 under 0',
				'comments of 123 read',
				'asked about 124',
				'duplicate_post_pre_copy 124',
				'The child that is allowed stored as 1000 under 999',
				'comments of 124 read',
				'duplicate_post_after_duplicated 1000',
				'duplicate_post_post_copy 1000',
				'asked about 125',
				'duplicate_post_after_duplicated 999',
				'duplicate_post_post_copy 999',
			],
			$steps,
		);
	}

	/**
	 * Tests that the attachments of a post are not copied for a user who cannot upload files,
	 * also when the setting and other code ask for them.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::create_copy
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::copy_with_checks
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::store_copy
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::copy_attachments_comments_and_taxonomies
	 *
	 * @return void
	 */
	public function test_create_copy_leaves_the_attachments_out_for_a_user_who_cannot_upload_files() {
		$this->stub_wordpress_for_a_copy_from_settings( [ 'duplicate_post_copyattachments' => '1' ] );

		$asked = [];
		Monkey\Functions\when( '\current_user_can' )->alias(
			static function ( $capability ) use ( &$asked ) {
				$asked[] = $capability;

				return false;
			},
		);

		Monkey\Filters\expectApplied( 'duplicate_post_copy_options' )
			->once()
			->andReturnUsing(
				function ( $options ) {
					$this->assertTrue( $options['copy_attachments'] );

					return $options;
				},
			);

		Monkey\Functions\expect( '\get_post_thumbnail_id' )->never();

		$this->assertSame( 999, $this->instance->create_copy( $this->mock_post() ) );
		$this->assertContains( 'upload_files', $asked );
	}

	/**
	 * Tests that create_copy() returns the ID of the new post, as the old method does for the same copy.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::create_copy
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::create_duplicate_from_settings
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::copy_from_settings
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::finish_copy
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::copy_with_checks
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::store_copy
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::merge_copy_options
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::get_options_from_settings
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::get_new_post_from_settings
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::copy_parts
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::copy_custom_fields
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::copy_attachments_comments_and_taxonomies
	 *
	 * @return void
	 */
	public function test_create_copy_returns_the_id_of_the_new_post() {
		$this->stub_wordpress_for_a_copy_from_settings();

		$post = $this->mock_post();

		$this->assertSame( 999, $this->instance->create_copy( $post ) );
		$this->assertSame( 999, $this->instance->create_duplicate_from_settings( $post ) );
	}

	/**
	 * Tests that the copy of create_copy() gets its status and its author by the capabilities of its own post type,
	 * and that other code sees these values in the filter for the new post.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::create_copy
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::copy_with_checks
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::store_copy
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::limit_new_post_to_post_type_capabilities
	 *
	 * @dataProvider provide_capabilities_of_a_post_type
	 *
	 * @param array<string, string>      $post_values       The post type and the status of the original.
	 * @param array<string, string>|null $post_type_caps    The capabilities that the post type names. Null for a post type that is not registered.
	 * @param array<int, string>         $user_capabilities The capabilities that the current user has.
	 * @param string                     $status            The status that the caller asks for.
	 * @param array<string, string|int>  $expected          The status and the author of the copy.
	 *
	 * @return void
	 */
	public function test_create_copy_follows_the_capabilities_of_the_post_type( $post_values, $post_type_caps, $user_capabilities, $status, $expected ) {
		$this->stub_wordpress_for_a_copy_from_settings(
			[
				'duplicate_post_copystatus' => '1',
				'duplicate_post_copyauthor' => '1',
			],
		);

		Monkey\Functions\when( '\get_post_type_object' )->justReturn(
			( $post_type_caps === null ) ? null : (object) [ 'cap' => (object) $post_type_caps ],
		);
		Monkey\Functions\when( '\current_user_can' )->alias(
			static function ( $capability ) use ( $user_capabilities ) {
				return \in_array( $capability, $user_capabilities, true );
			},
		);

		$received = null;
		Monkey\Filters\expectApplied( 'duplicate_post_new_post' )
			->once()
			->andReturnUsing(
				static function ( $new_post ) use ( &$received ) {
					$received = $new_post;

					return $new_post;
				},
			);

		$post = $this->mock_post( ( $post_values + [ 'post_password' => '' ] ) );

		$this->assertSame( 999, $this->instance->create_copy( $post, [], $status ) );
		$this->assertSame(
			$expected,
			[
				'post_status' => $received['post_status'],
				'post_author' => $received['post_author'],
			],
		);
	}

	/**
	 * Provides originals, the capabilities of their post type and of the user, and the status and the author of the copy.
	 *
	 * The current user has the ID 2. The author of the original has the ID 1.
	 *
	 * @return array<string, array<int, array<int|string, int|string>|string|null>> The cases.
	 */
	public static function provide_capabilities_of_a_post_type() {
		$book            = [
			'post_type'   => 'book',
			'post_status' => 'publish',
		];
		$book_caps       = [
			'publish_posts'     => 'publish_books',
			'edit_others_posts' => 'edit_others_books',
		];
		$posts_and_pages = [ 'publish_posts', 'edit_others_posts', 'publish_pages', 'edit_others_pages' ];

		return [
			'The user has the capabilities for posts and pages, not for the post type' => [
				$book,
				$book_caps,
				$posts_and_pages,
				'',
				[
					'post_status' => 'pending',
					'post_author' => 2,
				],
			],
			'The user has the capabilities of the post type' => [
				$book,
				$book_caps,
				[ 'publish_books', 'edit_others_books' ],
				'',
				[
					'post_status' => 'publish',
					'post_author' => 1,
				],
			],
			'A scheduled original, the user cannot publish' => [
				( [ 'post_status' => 'future' ] + $book ),
				$book_caps,
				[ 'edit_others_books' ],
				'',
				[
					'post_status' => 'pending',
					'post_author' => 1,
				],
			],
			'A private original, the user cannot publish' => [
				( [ 'post_status' => 'private' ] + $book ),
				$book_caps,
				[],
				'',
				[
					'post_status' => 'pending',
					'post_author' => 2,
				],
			],
			'A private original, the user can publish' => [
				( [ 'post_status' => 'private' ] + $book ),
				$book_caps,
				[ 'publish_books' ],
				'',
				[
					'post_status' => 'private',
					'post_author' => 2,
				],
			],
			'A draft original, the user cannot publish' => [
				( [ 'post_status' => 'draft' ] + $book ),
				$book_caps,
				[],
				'',
				[
					'post_status' => 'draft',
					'post_author' => 2,
				],
			],
			'The caller asks for a draft' => [
				$book,
				$book_caps,
				[ 'publish_books', 'edit_others_books' ],
				'draft',
				[
					'post_status' => 'draft',
					'post_author' => 1,
				],
			],
			'The post type is not registered, the user has the capabilities for posts' => [
				$book,
				null,
				[ 'publish_posts', 'edit_others_posts' ],
				'',
				[
					'post_status' => 'publish',
					'post_author' => 1,
				],
			],
			'The post type is not registered, the user has the capabilities for pages' => [
				$book,
				null,
				[ 'publish_pages', 'edit_others_pages' ],
				'',
				[
					'post_status' => 'pending',
					'post_author' => 2,
				],
			],
			'The post type is not registered, a private post, the user cannot publish posts' => [
				[
					'post_type'   => 'book',
					'post_status' => 'private',
				],
				null,
				[ 'edit_others_posts' ],
				'',
				[
					'post_status' => 'pending',
					'post_author' => 1,
				],
			],
			'An attachment keeps its status' => [
				[
					'post_type'   => 'attachment',
					'post_status' => 'inherit',
				],
				[
					'publish_posts'     => 'upload_files',
					'edit_others_posts' => 'edit_others_posts',
				],
				[],
				'',
				[
					'post_status' => 'inherit',
					'post_author' => 2,
				],
			],
		];
	}

	/**
	 * Tests that create_copy() makes a draft of a copy that would be published or scheduled without the password of its original.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::create_copy
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::store_copy
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::keep_copy_without_password_unpublished
	 *
	 * @dataProvider provide_copies_of_a_post_with_a_password
	 *
	 * @param array<string, string> $post_values    The status and the password of the original.
	 * @param string                $setting        The value of the setting for the password.
	 * @param array<string, bool>   $caller_options The options of the caller.
	 * @param bool                  $can_publish    Whether the current user can publish.
	 * @param array<string, string> $expected       The status and the password of the copy.
	 *
	 * @return void
	 */
	public function test_create_copy_does_not_publish_a_copy_that_loses_its_password( $post_values, $setting, $caller_options, $can_publish, $expected ) {
		$this->stub_wordpress_for_a_copy_from_settings(
			[
				'duplicate_post_copystatus'   => '1',
				'duplicate_post_copypassword' => $setting,
			],
		);

		Monkey\Functions\when( '\current_user_can' )->justReturn( $can_publish );

		$received = null;
		Monkey\Filters\expectApplied( 'duplicate_post_new_post' )
			->once()
			->andReturnUsing(
				static function ( $new_post ) use ( &$received ) {
					$received = $new_post;

					return $new_post;
				},
			);

		$this->assertSame( 999, $this->instance->create_copy( $this->mock_post( $post_values ), $caller_options ) );
		$this->assertSame(
			$expected,
			[
				'post_status'   => $received['post_status'],
				'post_password' => $received['post_password'],
			],
		);
	}

	/**
	 * Provides originals with and without a password, and the status and the password of the copy.
	 *
	 * @return array<string, array<int, array<string, string|bool>|string|bool>> The cases.
	 */
	public static function provide_copies_of_a_post_with_a_password() {
		$published = [
			'post_status'   => 'publish',
			'post_password' => 'secret',
		];

		return [
			'A published original, the password is not copied' => [
				$published,
				'0',
				[],
				true,
				[
					'post_status'   => 'draft',
					'post_password' => '',
				],
			],
			'A scheduled original, the password is not copied' => [
				( [ 'post_status' => 'future' ] + $published ),
				'0',
				[],
				true,
				[
					'post_status'   => 'draft',
					'post_password' => '',
				],
			],
			'A private original, the password is not copied' => [
				( [ 'post_status' => 'private' ] + $published ),
				'0',
				[],
				true,
				[
					'post_status'   => 'private',
					'post_password' => '',
				],
			],
			'A published original, the user cannot publish' => [
				$published,
				'0',
				[],
				false,
				[
					'post_status'   => 'pending',
					'post_password' => '',
				],
			],
			'A published original, the password is copied' => [
				$published,
				'1',
				[],
				true,
				[
					'post_status'   => 'publish',
					'post_password' => 'secret',
				],
			],
			'A published original, the caller leaves the password out' => [
				$published,
				'1',
				[ 'copy_password' => false ],
				true,
				[
					'post_status'   => 'draft',
					'post_password' => '',
				],
			],
			'A published original without a password' => [
				( [ 'post_password' => '' ] + $published ),
				'0',
				[],
				true,
				[
					'post_status'   => 'publish',
					'post_password' => '',
				],
			],
		];
	}

	/**
	 * Tests which value an option gets when the settings, the caller and the filter name it,
	 * and that the comments are copied or not accordingly.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::create_copy
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::copy_with_checks
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::store_copy
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::finish_copy
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::merge_copy_options
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::copy_custom_fields
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::copy_attachments_comments_and_taxonomies
	 *
	 * @dataProvider provide_sources_of_an_option
	 *
	 * @param string                   $setting        The value of the setting for the comments.
	 * @param array<string, bool>      $caller_options The options of the caller.
	 * @param array<string, bool>|null $filtered       The entries that the filter changes. Null when no code uses the filter.
	 * @param bool                     $expected       Whether the comments are copied.
	 *
	 * @return void
	 */
	public function test_create_copy_sources_of_an_option( $setting, $caller_options, $filtered, $expected ) {
		$this->stub_wordpress_for_a_copy_from_settings( [ 'duplicate_post_copycomments' => $setting ] );

		$post = $this->mock_post();

		$received = null;
		if ( $filtered !== null ) {
			Monkey\Filters\expectApplied( 'duplicate_post_copy_options' )
				->once()
				->andReturnUsing(
					static function ( $options ) use ( $filtered, &$received ) {
						$received = $options;

						return \array_merge( $options, $filtered );
					},
				);
		}

		Monkey\Functions\expect( '\get_comments' )
			->times( ( $expected ) ? 1 : 0 )
			->andReturn( [] );

		$this->assertSame( 999, $this->instance->create_copy( $post, $caller_options ) );

		if ( $filtered !== null ) {
			$this->assertSame( ( $caller_options['copy_comments'] ?? ( $setting === '1' ) ), $received['copy_comments'] );
		}
	}

	/**
	 * Provides the settings, the options of the caller and the answer of the filter for the comments.
	 *
	 * @return array<string, array<string|bool|array<string, bool>|null>> The cases.
	 */
	public static function provide_sources_of_an_option() {
		return [
			'Only the setting names the option' => [ '1', [], null, true ],
			'The caller wins over the setting'  => [ '1', [ 'copy_comments' => false ], null, false ],
			'The filter wins over the caller'   => [ '1', [ 'copy_comments' => false ], [ 'copy_comments' => true ], true ],
			'The filter wins over the caller, the other way' => [ '0', [ 'copy_comments' => true ], [ 'copy_comments' => false ], false ],
		];
	}

	/**
	 * Tests that create_copy() ignores entries with a name that is not an option.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::create_copy
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::merge_copy_options
	 *
	 * @return void
	 */
	public function test_create_copy_ignores_entries_that_it_does_not_accept() {
		$this->stub_wordpress_for_a_copy_from_settings();

		$received = null;
		Monkey\Filters\expectApplied( 'duplicate_post_copy_options' )
			->once()
			->andReturnUsing(
				static function ( $options ) use ( &$received ) {
					$received = $options;

					return $options;
				},
			);

		$this->instance->create_copy(
			$this->mock_post(),
			[
				'use_filters'  => false,
				'not_a_option' => 'a value',
				'copy_date'    => true,
			],
		);

		$this->assertArrayNotHasKey( 'use_filters', $received );
		$this->assertTrue( $received['copy_date'] );
		$this->assertArrayNotHasKey( 'not_a_option', $received );
		$this->assertCount( 22, $received );
	}

	/**
	 * Tests that the actions and the filters receive the status that the caller asks for, and no parent.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::create_copy
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::copy_with_checks
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::store_copy
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::finish_copy
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::merge_copy_options
	 *
	 * @dataProvider provide_accepted_statuses
	 *
	 * @param string $status The status that the caller asks for.
	 *
	 * @return void
	 */
	public function test_create_copy_passes_the_status_to_the_hooks( $status ) {
		$this->stub_wordpress_for_a_copy_from_settings();

		$post = $this->mock_post();

		Monkey\Actions\expectDone( 'duplicate_post_pre_copy' )
			->once()
			->with( $post, $status, '' );
		Monkey\Filters\expectApplied( 'duplicate_post_allow' )
			->once()
			->with( true, $post, $status, '' )
			->andReturn( true );
		Monkey\Filters\expectApplied( 'duplicate_post_copy_options' )
			->once()
			->with( Mockery::type( 'array' ), $post, $status, '' )
			->andReturnFirstArg();
		Monkey\Actions\expectDone( 'duplicate_post_after_duplicated' )
			->once()
			->with( 999, $post, $status, 'post' );
		Monkey\Actions\expectDone( 'duplicate_post_post_copy' )
			->once()
			->with( 999, $post, $status, '' );

		$this->assertSame( 999, $this->instance->create_copy( $post, [], $status ) );
	}

	/**
	 * Provides the statuses that create_copy() accepts.
	 *
	 * @return array<string, array<string>> The statuses.
	 */
	public static function provide_accepted_statuses() {
		return [
			'No status' => [ '' ],
			'A draft'   => [ 'draft' ],
		];
	}

	/**
	 * Tests that the featured image and the page template are copied by their own options when the custom fields
	 * are not copied, and that the filters receive what they receive for a copy with all custom fields.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::create_copy
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::store_copy
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::copy_custom_fields
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::copy_attachments_comments_and_taxonomies
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::copy_post_meta_info_from_settings
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::copy_meta_from_settings
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::get_meta_keys_to_copy
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::remove_excluded_meta_keys
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::copy_meta_values
	 *
	 * @dataProvider provide_options_for_the_custom_fields
	 *
	 * @param array<string, bool>     $caller_options The options of the caller.
	 * @param array<int, string>      $removed        The names that the filter on the names takes out.
	 * @param array<int, string>      $added          The names that the filter on the names puts in.
	 * @param array<int, string>|null $received       The names that the filter on the names receives. Null when it does not run.
	 * @param array<int, string>      $expected       The names of the custom fields that are copied.
	 *
	 * @return void
	 */
	public function test_create_copy_custom_fields_by_their_own_options( $caller_options, $removed, $added, $received, $expected ) {
		$this->stub_wordpress_for_a_copy_from_settings();

		$post = $this->mock_post();

		Monkey\Functions\when( '\get_post_custom_keys' )
			->justReturn( [ '_edit_lock', '_wp_desired_post_slug', '_thumbnail_id', '_wp_page_template', 'price' ] );
		Monkey\Functions\when( '\get_post_custom_values' )->alias(
			static function ( $name ) {
				return [ 'The value of ' . $name ];
			},
		);
		Monkey\Functions\when( '\maybe_unserialize' )->returnArg();
		$this->stub_map_deep();

		$copied = [];
		Monkey\Functions\when( '\add_post_meta' )->alias(
			static function ( $post_id, $name, $value ) use ( &$copied ) {
				if ( $name !== '_dp_original' ) {
					$copied[] = [ $post_id, $name, $value ];
				}

				return true;
			},
		);

		$filter_received = null;
		if ( $received === null ) {
			Monkey\Filters\expectApplied( 'duplicate_post_excludelist_filter' )->never();
			Monkey\Filters\expectApplied( 'duplicate_post_meta_keys_filter' )->never();
		}
		else {
			Monkey\Filters\expectApplied( 'duplicate_post_excludelist_filter' )
				->once()
				->with( Mockery::type( 'array' ), $post )
				->andReturnFirstArg();
			Monkey\Filters\expectApplied( 'duplicate_post_meta_keys_filter' )
				->once()
				->with( Mockery::type( 'array' ), $post )
				->andReturnUsing(
					static function ( $names ) use ( $removed, $added, &$filter_received ) {
						$filter_received = \array_values( $names );

						return \array_merge( \array_diff( $names, $removed ), $added );
					},
				);
		}

		$this->instance->create_copy( $post, $caller_options );

		$expected_copies = [];
		foreach ( $expected as $name ) {
			$expected_copies[] = [ 999, $name, 'The value of ' . $name ];
		}

		$this->assertSame( $received, $filter_received );
		$this->assertSame( $expected_copies, $copied );
	}

	/**
	 * Provides options of the caller and changes by the filter, with the custom fields that are copied.
	 *
	 * @return array<string, array<array<string, bool>|array<int, string>|null>> The cases.
	 */
	public static function provide_options_for_the_custom_fields() {
		$all = [ '_thumbnail_id', '_wp_page_template', 'price' ];

		return [
			'The settings: all custom fields' => [
				[],
				[],
				[],
				$all,
				$all,
			],
			'No custom fields: the featured image and the template' => [
				[ 'copy_meta' => false ],
				[],
				[],
				$all,
				[ '_thumbnail_id', '_wp_page_template' ],
			],
			'No custom fields and no featured image: the template' => [
				[
					'copy_meta'      => false,
					'copy_thumbnail' => false,
				],
				[],
				[],
				[ '_wp_page_template', 'price' ],
				[ '_wp_page_template' ],
			],
			'No custom fields and no template: the featured image' => [
				[
					'copy_meta'     => false,
					'copy_template' => false,
				],
				[],
				[],
				[ '_thumbnail_id', 'price' ],
				[ '_thumbnail_id' ],
			],
			'No custom fields, no featured image and no template: nothing' => [
				[
					'copy_meta'      => false,
					'copy_thumbnail' => false,
					'copy_template'  => false,
				],
				[],
				[],
				null,
				[],
			],
			'No custom fields, and the filter takes the featured image out' => [
				[ 'copy_meta' => false ],
				[ '_thumbnail_id' ],
				[],
				$all,
				[ '_wp_page_template' ],
			],
			'No custom fields, and the filter puts another name in' => [
				[ 'copy_meta' => false ],
				[],
				[ 'color' ],
				$all,
				[ '_thumbnail_id', '_wp_page_template' ],
			],
			'A list of names to leave out that is not a list counts as an empty list' => [
				[ 'meta_excludelist' => 'price' ],
				[],
				[],
				$all,
				$all,
			],
			'All custom fields, and the filter puts another name in' => [
				[],
				[],
				[ 'color' ],
				$all,
				[ '_thumbnail_id', '_wp_page_template', 'price', 'color' ],
			],
		];
	}

	/**
	 * Tests that the post format is copied by its own option when the taxonomies are not copied,
	 * and that the filter on the taxonomies to leave out runs only when something can be copied.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::create_copy
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::store_copy
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::copy_custom_fields
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::copy_attachments_comments_and_taxonomies
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::copy_taxonomies_from_settings
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::get_taxonomies_of_post_type
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::copy_terms
	 *
	 * @dataProvider provide_options_for_the_taxonomies
	 *
	 * @param array<string, bool|array<int, string>>       $caller_options The options of the caller.
	 * @param array<int, string>                           $taxonomies     The taxonomies of the post type.
	 * @param int                                          $filter_runs    How often the filter on the taxonomies to leave out runs.
	 * @param array<int, array<int, string|array<string>>> $expected       The taxonomies that get terms, each with its terms, in order.
	 *
	 * @return void
	 */
	public function test_create_copy_post_format_by_its_own_option( $caller_options, $taxonomies, $filter_runs, $expected ) {
		$this->stub_wordpress_for_a_copy_from_settings();

		$post = $this->mock_post();

		if ( $filter_runs === 0 ) {
			Monkey\Filters\expectApplied( 'duplicate_post_taxonomies_excludelist_filter' )->never();
		}
		else {
			Monkey\Filters\expectApplied( 'duplicate_post_taxonomies_excludelist_filter' )
				->once()
				->with( Mockery::type( 'array' ), $post )
				->andReturnFirstArg();
		}

		Monkey\Functions\when( '\get_object_taxonomies' )->justReturn( $taxonomies );
		Monkey\Functions\when( '\wp_get_object_terms' )->alias(
			static function ( $post_id, $taxonomy ) {
				return [ (object) [ 'slug' => 'a-term-of-' . $taxonomy ] ];
			},
		);

		$stored = [];
		Monkey\Functions\when( '\wp_set_object_terms' )->alias(
			static function ( $post_id, $terms, $taxonomy ) use ( &$stored ) {
				$stored[] = [ $taxonomy, $terms ];

				return [];
			},
		);

		$this->instance->create_copy( $post, $caller_options );

		$this->assertSame( $expected, $stored );
	}

	/**
	 * Provides options of the caller and the taxonomies of the post type, with the terms that are stored for the copy.
	 *
	 * @return array<string, array<int|array<string, bool|array<int, string>>|array<int, string>|array<int, array<int, string|array<string>>>>> The cases.
	 */
	public static function provide_options_for_the_taxonomies() {
		$with_format = [ 'category', 'post_format' ];

		return [
			'The settings: all taxonomies' => [
				[],
				$with_format,
				1,
				[
					[ 'category', [] ],
					[ 'category', [ 'a-term-of-category' ] ],
					[ 'post_format', [ 'a-term-of-post_format' ] ],
				],
			],
			'No taxonomies: the format' => [
				[ 'copy_taxonomies' => false ],
				$with_format,
				1,
				[
					[ 'post_format', [ 'a-term-of-post_format' ] ],
				],
			],
			'No taxonomies and no format: nothing' => [
				[
					'copy_taxonomies' => false,
					'copy_format'     => false,
				],
				$with_format,
				0,
				[],
			],
			'No taxonomies, and the format is in the list of taxonomies to leave out' => [
				[
					'copy_taxonomies'        => false,
					'taxonomies_excludelist' => [ 'post_format' ],
				],
				$with_format,
				1,
				[],
			],
			'No taxonomies, for a post type without formats' => [
				[ 'copy_taxonomies' => false ],
				[ 'category' ],
				1,
				[],
			],
		];
	}

	/**
	 * Tests that the default category of the copy is removed before the filter on the taxonomies to leave out runs.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::create_copy
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::copy_attachments_comments_and_taxonomies
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::copy_taxonomies_from_settings
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::get_taxonomies_excludelist
	 *
	 * @return void
	 */
	public function test_create_copy_removes_the_default_category_before_the_filter_runs() {
		$this->stub_wordpress_for_a_copy_from_settings();

		Monkey\Functions\when( '\get_object_taxonomies' )->justReturn( [ 'category' ] );
		Monkey\Functions\when( '\wp_get_object_terms' )->justReturn( [ (object) [ 'slug' => 'a-category' ] ] );

		$steps = [];
		Monkey\Functions\when( '\wp_set_object_terms' )->alias(
			static function ( $post_id, $terms, $taxonomy ) use ( &$steps ) {
				$steps[] = [ $post_id, $taxonomy, $terms ];

				return [];
			},
		);
		Monkey\Filters\expectApplied( 'duplicate_post_taxonomies_excludelist_filter' )
			->once()
			->andReturnUsing(
				static function ( $taxonomies_excludelist ) use ( &$steps ) {
					$steps[] = 'the filter';

					return $taxonomies_excludelist;
				},
			);

		$this->instance->create_copy( $this->mock_post() );

		$this->assertSame(
			[
				[ 999, 'category', [] ],
				'the filter',
				[ 999, 'category', [ 'a-category' ] ],
			],
			$steps,
		);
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

	/**
	 * Tests that a custom field that the original gets from its rewrite copy has slashes in its texts only, so that WordPress stores the value unchanged.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::copy_to_original
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::replace_custom_fields
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::remove_excluded_meta_keys
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::copy_meta_values
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::slash_strings
	 *
	 * @dataProvider provide_values_to_slash
	 *
	 * @param string|int|float|bool|array<string|int, string|int|array<string|int>> $stored   The value of the field.
	 * @param string|int|float|bool|array<string|int, string|int|array<string|int>> $expected The value that is handed to WordPress.
	 *
	 * @return void
	 */
	public function test_copy_to_original_slashes_texts_only( $stored, $expected ) {
		$post = $this->mock_post();

		$this->stub_map_deep();

		Monkey\Functions\when( '\wp_set_object_terms' )->justReturn( [] );
		Monkey\Functions\when( '\get_object_taxonomies' )->justReturn( [] );
		Monkey\Functions\when( '\post_type_supports' )->justReturn( false );

		Monkey\Functions\when( '\maybe_unserialize' )->returnArg();
		Monkey\Functions\expect( '\get_post_custom_keys' )
			->once()
			->with( 123 )
			->andReturn( [ 'field' ] );
		Monkey\Functions\expect( '\get_post_custom_values' )
			->once()
			->with( 'field', 123 )
			->andReturn( [ $stored ] );
		Monkey\Functions\expect( '\delete_post_meta' )
			->once()
			->with( 999, 'field' );
		Monkey\Functions\expect( '\add_post_meta' )
			->once()
			->with( 999, 'field', $expected );

		$this->instance->copy_to_original( $post, $this->mock_post( [ 'ID' => 999 ] ) );
	}

	/**
	 * Tests that a custom field of a copied comment gets slashes in its texts only.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::copy_post_comments
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::slash_strings
	 *
	 * @dataProvider provide_values_to_slash
	 *
	 * @param string|int|float|bool|array<string|int, string|int|array<string|int>> $stored   The value of the field.
	 * @param string|int|float|bool|array<string|int, string|int|array<string|int>> $expected The value that is handed to WordPress.
	 *
	 * @return void
	 */
	public function test_copy_post_comments_slashes_texts_only( $stored, $expected ) {
		$post     = Mockery::mock( WP_Post::class );
		$post->ID = 123;

		$comment = (object) [
			'comment_ID'           => '5',
			'comment_type'         => 'comment',
			'comment_parent'       => '0',
			'comment_author'       => 'A reader',
			'comment_author_email' => 'reader@example.org',
			'comment_author_url'   => '',
			'comment_content'      => 'A comment.',
			'user_id'              => '0',
			'comment_author_IP'    => '127.0.0.1',
			'comment_agent'        => '',
			'comment_karma'        => '0',
			'comment_approved'     => '1',
			'comment_date'         => '2020-12-01 10:00:00',
		];

		$this->stub_map_deep();

		Monkey\Functions\expect( '\get_comments' )
			->once()
			->with(
				[
					'post_id' => 123,
					'order'   => 'ASC',
					'orderby' => 'comment_date_gmt',
				],
			)
			->andReturn( [ $comment ] );
		Monkey\Functions\expect( '\wp_insert_comment' )
			->once()
			->with( Mockery::subset( [ 'comment_post_ID' => 999 ] ) )
			->andReturn( 77 );
		Monkey\Functions\expect( '\get_comment_meta' )
			->once()
			->with( 77 )
			->andReturn( [ 'field' => [ $stored ] ] );
		Monkey\Functions\expect( '\add_comment_meta' )
			->once()
			->with( 77, 'field', [ $expected ] );

		$this->instance->copy_post_comments( 999, $post, [ 'copy_date' => false ] );
	}

	/**
	 * Provides values of a custom field, and the same values with slashes in their texts.
	 *
	 * @return array<string, array<int, string|int|float|bool|array<string|int, string|int|array<string|int>>>>
	 */
	public static function provide_values_to_slash() {
		return [
			'a text with a single quote' => [ "O'Reilly", "O\'Reilly" ],
			'a text with double quotes'  => [ 'A string with "quotes"', 'A string with \"quotes\"' ],
			'a text with a backslash'    => [ 'C:\\Windows', 'C:\\\\Windows' ],
			'a text with a NUL byte'     => [ "A string with NUL \0 in the middle", 'A string with NUL \\0 in the middle' ],
			'a whole number'             => [ 1000, 1000 ],
			'a number with decimals'     => [ 999.99, 999.99 ],
			'a boolean'                  => [ true, true ],
			'a list of texts'            => [ [ 'must', 'remain', 'array' ], [ 'must', 'remain', 'array' ] ],
			'a list in a list'           => [
				[
					'name'  => "O'Reilly",
					'count' => 5,
					'more'  => [ 7, 'C:\\Windows' ],
				],
				[
					'name'  => "O\'Reilly",
					'count' => 5,
					'more'  => [ 7, 'C:\\\\Windows' ],
				],
			],
		];
	}

	/**
	 * Tests that the original gets the terms of its rewrite copy for every taxonomy, also when the rewrite copy has none, and then its
	 * custom fields without the ones that belong to one post alone, and that no filter runs.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::copy_to_original
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::replace_taxonomies
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::get_taxonomies_of_post_type
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::copy_terms
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::replace_custom_fields
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::remove_excluded_meta_keys
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::copy_meta_values
	 *
	 * @return void
	 */
	public function test_copy_to_original() {
		$this->stub_map_deep();

		foreach (
			[
				'duplicate_post_excludelist_filter',
				'duplicate_post_meta_keys_filter',
				'duplicate_post_taxonomies_excludelist_filter',
				'duplicate_post_rewrite_excludelist_filter',
				'duplicate_post_rewrite_taxonomies_excludelist_filter',
			] as $hook_name
		) {
			Monkey\Filters\expectApplied( $hook_name )->never();
		}

		Monkey\Functions\when( '\maybe_unserialize' )->returnArg();
		Monkey\Functions\when( '\get_object_taxonomies' )->justReturn( [ 'category', 'post_tag' ] );
		Monkey\Functions\when( '\post_type_supports' )->justReturn( true );
		Monkey\Functions\when( '\wp_get_object_terms' )->alias(
			static function ( $post_id, $taxonomy ) {
				return ( $post_id === 123 && $taxonomy !== 'post_tag' ) ? [ (object) [ 'slug' => 'a-term-of-' . $taxonomy ] ] : [];
			},
		);
		Monkey\Functions\when( '\get_post_custom_values' )->alias(
			static function ( $name, $post_id ) {
				return [ 'the ' . $name . ' of post ' . $post_id ];
			},
		);
		Monkey\Functions\expect( '\get_post_custom_keys' )
			->once()
			->with( 123 )
			->andReturn( self::FIELDS );

		$written = [];
		Monkey\Functions\when( '\wp_set_object_terms' )->alias(
			static function ( $post_id, $terms, $taxonomy ) use ( &$written ) {
				$written[] = [ $post_id, $taxonomy, $terms ];

				return [];
			},
		);
		Monkey\Functions\when( '\delete_post_meta' )->alias(
			static function ( $post_id, $name ) use ( &$written ) {
				$written[] = [ $post_id, $name ];

				return true;
			},
		);
		Monkey\Functions\when( '\add_post_meta' )->alias(
			static function ( $post_id, $name, $value ) use ( &$written ) {
				$written[] = [ $post_id, $name, $value ];

				return true;
			},
		);

		$this->instance->copy_to_original( $this->mock_post(), $this->mock_post( [ 'ID' => 999 ] ) );

		$this->assertSame(
			[
				[ 999, 'category', [] ],
				[ 999, 'category', [ 'a-term-of-category' ] ],
				[ 999, 'post_tag', [] ],
				[ 999, 'post_format', [ 'a-term-of-post_format' ] ],
				[ 999, '_wp_page_template' ],
				[ 999, '_wp_page_template', 'the _wp_page_template of post 123' ],
				[ 999, '_thumbnail_id' ],
				[ 999, '_thumbnail_id', 'the _thumbnail_id of post 123' ],
				[ 999, 'a_field' ],
				[ 999, 'a_field', 'the a_field of post 123' ],
				[ 999, 'another_field' ],
				[ 999, 'another_field', 'the another_field of post 123' ],
			],
			$written,
		);
	}

	/**
	 * Replaces map_deep() of WordPress, which applies a function to every value in a list, also in the lists inside it.
	 *
	 * @return void
	 */
	private function stub_map_deep() {
		$map_deep = static function ( $value, $callback ) use ( &$map_deep ) {
			if ( ! \is_array( $value ) ) {
				return $callback( $value );
			}

			foreach ( $value as $key => $item ) {
				$value[ $key ] = $map_deep( $item, $callback );
			}

			return $value;
		};

		Monkey\Functions\when( '\map_deep' )->alias( $map_deep );
	}
}
