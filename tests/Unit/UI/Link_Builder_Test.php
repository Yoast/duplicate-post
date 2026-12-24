<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit\UI;

use Brain\Monkey;
use Mockery;
use WP_Post;
use Yoast\WP\Duplicate_Post\Copy_Permissions;
use Yoast\WP\Duplicate_Post\Post_Types;
use Yoast\WP\Duplicate_Post\Rewrite_Copies;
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
	 * The relationship between a post and its Rewrite & Republish copy.
	 *
	 * @var Rewrite_Copies|Mockery\MockInterface
	 */
	protected $rewrite_copies;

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
		$this->rewrite_copies   = Mockery::mock( Rewrite_Copies::class );
		$this->copy_permissions = Mockery::mock( Copy_Permissions::class );

		$this->instance = Mockery::mock(
			Link_Builder::class,
			[ $this->post_types, $this->rewrite_copies, $this->copy_permissions ],
		)->makePartial();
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
		$this->assertSame( $this->rewrite_copies, $this->getPropertyValue( $this->instance, 'rewrite_copies' ) );
		$this->assertSame( $this->copy_permissions, $this->getPropertyValue( $this->instance, 'copy_permissions' ) );
	}

	/**
	 * Tests the should_links_be_displayed function.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Link_Builder::should_links_be_displayed
	 *
	 * @dataProvider provide_posts_for_links
	 *
	 * @param bool      $can_user_copy   Whether the user may copy posts.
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
			->expects( 'can_user_copy' )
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

		$this->rewrite_copies
			->expects( 'is_copy' )
			->with( $post )
			->andReturn( $is_copy );

		$this->assertSame( $expected, $this->instance->should_links_be_displayed( $post ) );
	}

	/**
	 * Provides posts for which the links are asked.
	 *
	 * @return array<string, array{0: bool, 1: bool|null, 2: bool, 3: bool}>
	 */
	public static function provide_posts_for_links() {
		return [
			'a post the user may copy'     => [ true, true, false, true ],
			'the user may not copy posts'  => [ false, null, false, false ],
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
	 * @param bool $can_user_copy Whether the user may copy posts.
	 * @param bool $filtered      The answer of the filter.
	 * @param bool $is_copy       Whether the post is a Rewrite & Republish copy.
	 * @param bool $expected      The expected answer.
	 *
	 * @return void
	 */
	public function test_should_links_be_displayed_applies_the_filter( $can_user_copy, $filtered, $is_copy, $expected ) {
		$post            = Mockery::mock( WP_Post::class );
		$post->post_type = 'post';

		$this->copy_permissions->allows( 'can_user_copy' )->andReturn( $can_user_copy );
		$this->post_types->allows( 'is_enabled' )->andReturn( true );
		$this->rewrite_copies->allows( 'is_copy' )->andReturn( $is_copy );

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
			'the filter switches the links off'                   => [ true, false, false, false ],
			'the filter switches the links on'                    => [ false, true, false, true ],
			'the filter cannot switch them on for a rewrite copy' => [ false, true, true, false ],
		];
	}

	/**
	 * Tests the build_rewrite_and_republish_link function.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Link_Builder::build_rewrite_and_republish_link
	 *
	 * @return void
	 */
	public function test_build_rewrite_and_republish_link() {
		$post    = Mockery::mock( WP_Post::class );
		$context = 'display';
		$url     = 'http://basic.wordpress.test/wp-admin/admin.php?action=duplicate_post_rewrite&amp;post=123';

		$this->instance
			->expects( 'build_link' )
			->with( $post, $context, 'duplicate_post_rewrite' )
			->andReturn( $url );

		$this->assertSame(
			$url,
			$this->instance->build_rewrite_and_republish_link( $post, $context ),
		);
	}

	/**
	 * Tests the build_clone_link function.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Link_Builder::build_clone_link
	 *
	 * @return void
	 */
	public function test_build_clone_link() {
		$post    = Mockery::mock( WP_Post::class );
		$context = 'display';
		$url     = 'http://basic.wordpress.test/wp-admin/admin.php?action=duplicate_post_clone&amp;post=123';

		$this->instance
			->expects( 'build_link' )
			->with( $post, $context, 'duplicate_post_clone' )
			->andReturn( $url );

		$this->assertSame(
			$url,
			$this->instance->build_clone_link( $post, $context ),
		);
	}

	/**
	 * Tests the build_new_draft_link function.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Link_Builder::build_new_draft_link
	 *
	 * @return void
	 */
	public function test_build_new_draft_link() {
		$post    = Mockery::mock( WP_Post::class );
		$context = 'display';
		$url     = 'http://basic.wordpress.test/wp-admin/admin.php?action=duplicate_post_new_draft&amp;post=123';

		$this->instance
			->expects( 'build_link' )
			->with( $post, $context, 'duplicate_post_new_draft' )
			->andReturn( $url );

		$this->assertSame(
			$url,
			$this->instance->build_new_draft_link( $post, $context ),
		);
	}

	/**
	 * Tests the build_check_link function.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Link_Builder::build_check_link
	 *
	 * @return void
	 */
	public function test_build_check_link() {
		$post    = Mockery::mock( WP_Post::class );
		$context = 'display';
		$url     = 'http://basic.wordpress.test/wp-admin/admin.php?action=duplicate_post_check_changes&amp;post=123';

		$this->instance
			->expects( 'build_link' )
			->with( $post, $context, 'duplicate_post_check_changes' )
			->andReturn( $url );

		$this->assertSame(
			$url,
			$this->instance->build_check_link( $post, $context ),
		);
	}

	/**
	 * Tests the build_link function.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Link_Builder::build_link
	 *
	 * @return void
	 */
	public function test_build_link() {
		$post        = Mockery::mock( WP_Post::class );
		$post->ID    = 123;
		$context     = 'display';
		$action_name = 'duplicate_post_clone';

		Monkey\Functions\expect( '\get_post' )
			->andReturn( $post );

		Monkey\Functions\expect( '\admin_url' )
			->andReturnUsing(
				static function ( $query_string ) {
					return 'http://basic.wordpress.test/wp-admin/' . $query_string;
				},
			);

		Monkey\Functions\expect( '\wp_nonce_url' )
			->andReturnFirstArg();

		$this->assertSame(
			'http://basic.wordpress.test/wp-admin/admin.php?action=duplicate_post_clone&amp;post=123',
			$this->instance->build_link( $post, $context, $action_name ),
		);
		$this->assertTrue( Monkey\Filters\applied( 'duplicate_post_get_clone_post_link' ) > 0 );
	}

	/**
	 * Tests the build_link function when context is not 'display'.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Link_Builder::build_link
	 *
	 * @return void
	 */
	public function test_build_link_not_display() {
		$post        = Mockery::mock( WP_Post::class );
		$post->ID    = 123;
		$context     = '';
		$action_name = 'duplicate_post_clone';

		Monkey\Functions\expect( '\get_post' )
			->andReturn( $post );

		Monkey\Functions\expect( '\admin_url' )
			->andReturnUsing(
				static function ( $query_string ) {
					return 'http://basic.wordpress.test/wp-admin/' . $query_string;
				},
			);

		Monkey\Functions\expect( '\wp_nonce_url' )
			->andReturnFirstArg();

		$this->assertSame(
			'http://basic.wordpress.test/wp-admin/admin.php?action=duplicate_post_clone&post=123',
			$this->instance->build_link( $post, $context, $action_name ),
		);
		$this->assertTrue( Monkey\Filters\applied( 'duplicate_post_get_clone_post_link' ) > 0 );
	}

	/**
	 * Tests the build_link function with no valid post.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Link_Builder::build_link
	 *
	 * @return void
	 */
	public function test_build_link_no_post() {
		$post        = null;
		$context     = 'display';
		$action_name = 'duplicate_post_clone';

		Monkey\Functions\expect( '\get_post' )
			->andReturnNull();

		Monkey\Functions\expect( '\admin_url' )
			->never();

		Monkey\Functions\expect( '\wp_nonce_url' )
			->never();

		$this->assertSame(
			'',
			$this->instance->build_link( $post, $context, $action_name ),
		);
		$this->assertTrue( Monkey\Filters\applied( 'duplicate_post_get_clone_post_link' ) === 0 );
	}
}
