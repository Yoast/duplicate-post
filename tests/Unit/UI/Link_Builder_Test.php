<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit\UI;

use Brain\Monkey;
use Mockery;
use WP_Post;
use Yoast\WP\Duplicate_Post\Copy_Links;
use Yoast\WP\Duplicate_Post\Copy_Permissions;
use Yoast\WP\Duplicate_Post\Post_Types;
use Yoast\WP\Duplicate_Post\Tests\Unit\TestCase;
use Yoast\WP\Duplicate_Post\UI\Link_Builder;

/**
 * Test the Link_Builder class.
 */
final class Link_Builder_Test extends TestCase {

	/**
	 * The instance.
	 *
	 * @var Link_Builder
	 */
	protected $instance;

	/**
	 * The post types that the plugin works on.
	 *
	 * @var Post_Types|Mockery\MockInterface
	 */
	protected $post_types;

	/**
	 * The links between a post and its copies.
	 *
	 * @var Copy_Links|Mockery\MockInterface
	 */
	protected $copy_links;

	/**
	 * What the user may copy.
	 *
	 * @var Copy_Permissions|Mockery\MockInterface
	 */
	protected $copy_permissions;

	/**
	 * Sets the instance.
	 *
	 * @return void
	 */
	protected function set_up() {
		parent::set_up();

		$this->post_types       = Mockery::mock( Post_Types::class );
		$this->copy_links       = Mockery::mock( Copy_Links::class );
		$this->copy_permissions = Mockery::mock( Copy_Permissions::class );

		$this->instance = new Link_Builder( $this->post_types, $this->copy_links, $this->copy_permissions );
	}

	/**
	 * Tests the constructor.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Link_Builder::__construct
	 *
	 * @return void
	 */
	public function test_constructor() {
		$this->assertSame( $this->post_types, $this->getPropertyValue( $this->instance, 'post_types' ) );
		$this->assertSame( $this->copy_links, $this->getPropertyValue( $this->instance, 'copy_links' ) );
		$this->assertSame( $this->copy_permissions, $this->getPropertyValue( $this->instance, 'copy_permissions' ) );
	}

	/**
	 * Tests the should_links_be_displayed function.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Link_Builder::should_links_be_displayed
	 *
	 * @dataProvider provide_posts_for_links
	 *
	 * @param bool      $can_user_copy   Whether the user may copy the post.
	 * @param bool|null $is_type_enabled Whether the post type is enabled. Null when nobody may ask.
	 * @param bool      $is_copy         Whether the post is a Rewrite & Republish copy.
	 * @param bool      $expected        The expected answer.
	 *
	 * @return void
	 */
	public function test_should_links_be_displayed( $can_user_copy, $is_type_enabled, $is_copy, $expected ) {
		$post            = Mockery::mock( WP_Post::class );
		$post->post_type = 'post';

		$this->copy_permissions
			->expects( 'can_user_copy_post' )
			->once()
			->with( $post )
			->andReturn( $can_user_copy );

		if ( $is_type_enabled === null ) {
			$this->post_types->expects( 'is_enabled' )->never();
		}
		else {
			$this->post_types
				->expects( 'is_enabled' )
				->with( 'post' )
				->andReturn( $is_type_enabled );
		}

		$this->copy_links
			->expects( 'is_rewrite_copy' )
			->with( $post )
			->andReturn( $is_copy );

		$this->assertSame( $expected, $this->instance->should_links_be_displayed( $post ) );
	}

	/**
	 * Tests that the links that make a copy need what every link needs, and the right to create posts of the post type.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Link_Builder::should_copy_links_be_displayed
	 *
	 * @dataProvider provide_posts_for_copy_links
	 *
	 * @param bool      $is_shown_by_filter Whether the filter for the links says that they are shown.
	 * @param bool|null $can_create         Whether the user may create posts of the post type. Null when nobody may ask.
	 * @param bool      $expected           The expected answer.
	 *
	 * @return void
	 */
	public function test_should_copy_links_be_displayed( $is_shown_by_filter, $can_create, $expected ) {
		$post            = Mockery::mock( WP_Post::class );
		$post->post_type = 'book';

		$this->copy_permissions->allows( 'can_user_copy_post' )->andReturn( false );
		$this->post_types->allows( 'is_enabled' )->andReturn( false );
		$this->copy_links->allows( 'is_rewrite_copy' )->andReturn( false );

		Monkey\Filters\expectApplied( 'duplicate_post_show_link' )
			->once()
			->with( false, $post )
			->andReturn( $is_shown_by_filter );

		$this->copy_permissions
			->expects( 'can_user_create_posts' )
			->times( ( $can_create === null ) ? 0 : 1 )
			->with( 'book' )
			->andReturn( $can_create );

		$this->assertSame( $expected, $this->instance->should_copy_links_be_displayed( $post ) );
	}

	/**
	 * Provides posts for which the links that make a copy are asked.
	 *
	 * @return array<string, array{0: bool, 1: bool|null, 2: bool}>
	 */
	public static function provide_posts_for_copy_links() {
		return [
			'the links are shown and the user may create' => [ true, true, true ],
			'the links are shown and the user may not create: other code cannot bring the links back' => [ true, false, false ],
			'the links are not shown'                     => [ false, null, false ],
		];
	}

	/**
	 * Provides posts for which the links are asked.
	 *
	 * @return array<string, array{0: bool, 1: bool|null, 2: bool, 3: bool}>
	 */
	public static function provide_posts_for_links() {
		return [
			'a post the user may copy'     => [ true, true, false, true ],
			'the user may not copy it'     => [ false, null, false, false ],
			'the post type is not enabled' => [ true, false, false, false ],
			'the post is a rewrite copy'   => [ true, true, true, false ],
		];
	}

	/**
	 * Tests that the filter receives the answer and the post, and that it can switch the links on and off.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Link_Builder::should_links_be_displayed
	 *
	 * @dataProvider provide_filter_answers
	 *
	 * @param bool $can_user_copy Whether the user may copy the post.
	 * @param bool $filtered      The answer of the filter.
	 * @param bool $is_copy       Whether the post is a Rewrite & Republish copy.
	 * @param bool $expected      The expected answer.
	 *
	 * @return void
	 */
	public function test_should_links_be_displayed_applies_the_filter( $can_user_copy, $filtered, $is_copy, $expected ) {
		$post            = Mockery::mock( WP_Post::class );
		$post->post_type = 'post';

		$this->copy_permissions->allows( 'can_user_copy_post' )->andReturn( $can_user_copy );
		$this->post_types->allows( 'is_enabled' )->andReturn( true );
		$this->copy_links->allows( 'is_rewrite_copy' )->andReturn( $is_copy );

		Monkey\Filters\expectApplied( 'duplicate_post_show_link' )
			->once()
			->with( $can_user_copy, $post )
			->andReturn( $filtered );

		$this->assertSame( $expected, $this->instance->should_links_be_displayed( $post ) );
	}

	/**
	 * Provides answers of the filter.
	 *
	 * @return array<string, array{0: bool, 1: bool, 2: bool, 3: bool}>
	 */
	public static function provide_filter_answers() {
		return [
			'the filter switches the links off'  => [ true, false, false, false ],
			'the filter switches the links on'   => [ false, true, false, true ],
			'a rewrite copy stays without links' => [ false, true, true, false ],
		];
	}

	/**
	 * Tests that each link method builds the address of its action.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Link_Builder::build_rewrite_and_republish_link
	 * @covers \Yoast\WP\Duplicate_Post\UI\Link_Builder::build_clone_link
	 * @covers \Yoast\WP\Duplicate_Post\UI\Link_Builder::build_new_draft_link
	 * @covers \Yoast\WP\Duplicate_Post\UI\Link_Builder::build_check_link
	 * @covers \Yoast\WP\Duplicate_Post\UI\Link_Builder::build_action_link
	 *
	 * @dataProvider provide_links
	 *
	 * @param string      $method       The link method.
	 * @param string      $action_name  The action that the link starts.
	 * @param string|null $context      The context in which the link is used. Null to call the method without it.
	 * @param string      $expected_url The address before the filter and the nonce.
	 *
	 * @return void
	 */
	public function test_build_links( $method, $action_name, $context, $expected_url ) {
		$post     = Mockery::mock( WP_Post::class );
		$post->ID = 123;

		Monkey\Functions\expect( '\get_post' )
			->once()
			->with( $post )
			->andReturn( $post );

		Monkey\Functions\expect( '\admin_url' )
			->once()
			->andReturnUsing(
				static function ( $path ) {
					return 'http://basic.wordpress.test/wp-admin/' . $path;
				},
			);

		Monkey\Filters\expectApplied( 'duplicate_post_get_clone_post_link' )
			->once()
			->with( $expected_url, 123, ( $context ?? 'display' ), $action_name )
			->andReturn( 'http://basic.wordpress.test/filtered' );

		Monkey\Functions\expect( '\wp_nonce_url' )
			->once()
			->with( 'http://basic.wordpress.test/filtered', $action_name . '_123' )
			->andReturn( 'http://basic.wordpress.test/filtered?_wpnonce=abc' );

		$link = ( $context === null ) ? $this->instance->$method( $post ) : $this->instance->$method( $post, $context );

		$this->assertSame( 'http://basic.wordpress.test/filtered?_wpnonce=abc', $link );
	}

	/**
	 * Provides each link method with each context.
	 *
	 * @return array<string, array<string, string|null>>
	 */
	public static function provide_links() {
		$links = [];

		foreach ( self::provide_link_methods() as $name => $method ) {
			$url = 'http://basic.wordpress.test/wp-admin/admin.php?action=' . $method['action_name'];

			$links[ $name . ', to display' ]          = ( $method + [
				'context'      => 'display',
				'expected_url' => $url . '&amp;post=123',
			] );
			$links[ $name . ', without a context' ]   = ( $method + [
				'context'      => null,
				'expected_url' => $url . '&amp;post=123',
			] );
			$links[ $name . ', not for the display' ] = ( $method + [
				'context'      => 'raw',
				'expected_url' => $url . '&post=123',
			] );
		}

		return $links;
	}

	/**
	 * Tests that each link method returns an empty text when there is no post.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Link_Builder::build_rewrite_and_republish_link
	 * @covers \Yoast\WP\Duplicate_Post\UI\Link_Builder::build_clone_link
	 * @covers \Yoast\WP\Duplicate_Post\UI\Link_Builder::build_new_draft_link
	 * @covers \Yoast\WP\Duplicate_Post\UI\Link_Builder::build_check_link
	 * @covers \Yoast\WP\Duplicate_Post\UI\Link_Builder::build_action_link
	 *
	 * @dataProvider provide_link_methods
	 *
	 * @param string $method The link method.
	 *
	 * @return void
	 */
	public function test_build_links_without_a_post( $method ) {
		Monkey\Functions\expect( '\get_post' )
			->once()
			->with( 123 )
			->andReturnNull();

		Monkey\Functions\expect( '\admin_url' )
			->never();

		Monkey\Functions\expect( '\wp_nonce_url' )
			->never();

		$this->assertSame( '', $this->instance->$method( 123 ) );
		$this->assertSame( 0, Monkey\Filters\applied( 'duplicate_post_get_clone_post_link' ) );
	}

	/**
	 * Provides the link methods with the action that each link starts.
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function provide_link_methods() {
		return [
			'the Rewrite & Republish link' => [
				'method'      => 'build_rewrite_and_republish_link',
				'action_name' => 'duplicate_post_rewrite',
			],
			'the Clone link' => [
				'method'      => 'build_clone_link',
				'action_name' => 'duplicate_post_clone',
			],
			'the New Draft link' => [
				'method'      => 'build_new_draft_link',
				'action_name' => 'duplicate_post_new_draft',
			],
			'the Check Changes link' => [
				'method'      => 'build_check_link',
				'action_name' => 'duplicate_post_check_changes',
			],
		];
	}

	/**
	 * Tests the HTML link to a post, for each state of the post and each kind of user.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Link_Builder::get_edit_or_view_link
	 *
	 * @dataProvider provide_posts_to_link_to
	 *
	 * @param string $post_status The status of the post.
	 * @param bool   $can_edit    Whether the user can edit the post.
	 * @param bool   $is_viewable Whether the post type has a page on the site.
	 * @param string $expected    The expected link or title.
	 *
	 * @return void
	 */
	public function test_get_edit_or_view_link( $post_status, $can_edit, $is_viewable, $expected ) {
		$this->stubEscapeFunctions();
		$this->stubTranslationFunctions();

		$post              = Mockery::mock( WP_Post::class );
		$post->ID          = 64;
		$post->post_status = $post_status;
		$post->post_type   = 'book';

		$post_type_object = (object) [ 'name' => 'book' ];

		Monkey\Functions\expect( '\get_post' )
			->once()
			->with( 64 )
			->andReturn( $post );
		Monkey\Functions\expect( '\current_user_can' )
			->once()
			->with( 'edit_post', 64 )
			->andReturn( $can_edit );
		Monkey\Functions\expect( '\_draft_or_post_title' )
			->once()
			->with( $post )
			->andReturn( 'Tom &amp; Jerry' );
		Monkey\Functions\expect( '\get_post_type_object' )
			->once()
			->with( 'book' )
			->andReturn( $post_type_object );

		Monkey\Functions\when( '\is_post_type_viewable' )->alias(
			static function ( $post_type ) use ( $post_type_object, $is_viewable ) {
				return ( $post_type === $post_type_object && $is_viewable );
			},
		);
		Monkey\Functions\when( '\get_edit_post_link' )->alias(
			static function ( $post_id ) {
				return ( $post_id === 64 ) ? 'http://fakeu.rl/edit' : null;
			},
		);
		Monkey\Functions\when( '\get_permalink' )->alias(
			static function ( $post_id ) {
				return ( $post_id === 64 ) ? 'http://fakeu.rl/view' : false;
			},
		);

		$this->assertSame( $expected, $this->instance->get_edit_or_view_link( 64 ) );
	}

	/**
	 * Provides the states of a post, what the user can do, and the expected link or title.
	 *
	 * @return array<string, array<int, string|bool>>
	 */
	public static function provide_posts_to_link_to() {
		$edit_link = '<a href="http://fakeu.rl/edit" aria-label="Edit &#8220;Tom &amp; Jerry&#8221;">Tom &amp; Jerry</a>';
		$view_link = '<a href="http://fakeu.rl/view" rel="bookmark" aria-label="View &#8220;Tom &amp; Jerry&#8221;">Tom &amp; Jerry</a>';
		$title     = 'Tom &amp; Jerry';

		return [
			'a published post, for a user who can edit it' => [ 'publish', true, true, $edit_link ],
			'a draft, for a user who can edit it'          => [ 'draft', true, true, $edit_link ],
			'a post of a type without a page, for a user who can edit it' => [ 'publish', true, false, $edit_link ],
			'a post in the trash, for a user who can edit it' => [ 'trash', true, true, $title ],
			'a published post, for a user who cannot edit it' => [ 'publish', false, true, $view_link ],
			'a private post, for a user who cannot edit it' => [ 'private', false, true, $view_link ],
			'a draft, for a user who cannot edit it'       => [ 'draft', false, true, $title ],
			'a pending post, for a user who cannot edit it' => [ 'pending', false, true, $title ],
			'a scheduled post, for a user who cannot edit it' => [ 'future', false, true, $title ],
			'a post in the trash, for a user who cannot edit it' => [ 'trash', false, true, $title ],
			'a post of a type without a page, for a user who cannot edit it' => [ 'publish', false, false, $title ],
		];
	}

	/**
	 * Tests that the HTML link to a post that does not exist is null.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Link_Builder::get_edit_or_view_link
	 *
	 * @return void
	 */
	public function test_get_edit_or_view_link_without_a_post() {
		Monkey\Functions\expect( '\get_post' )
			->once()
			->with( 123 )
			->andReturnNull();
		Monkey\Functions\expect( '\current_user_can' )->never();

		$this->assertNull( $this->instance->get_edit_or_view_link( 123 ) );
	}
}
