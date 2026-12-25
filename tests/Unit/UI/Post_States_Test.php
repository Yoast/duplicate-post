<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit\UI;

use Mockery;
use WP_Post;
use Yoast\WP\Duplicate_Post\Copy_Links;
use Yoast\WP\Duplicate_Post\Plugin_Options;
use Yoast\WP\Duplicate_Post\Tests\Unit\TestCase;
use Yoast\WP\Duplicate_Post\UI\Link_Builder;
use Yoast\WP\Duplicate_Post\UI\Post_States;

/**
 * Test the Post_States class.
 */
final class Post_States_Test extends TestCase {

	/**
	 * The links between a post and its copies.
	 *
	 * @var Copy_Links|Mockery\MockInterface
	 */
	protected $copy_links;

	/**
	 * Builds the links of the plugin.
	 *
	 * @var Link_Builder|Mockery\MockInterface
	 */
	protected $link_builder;

	/**
	 * The instance.
	 *
	 * @var Post_States
	 */
	protected $instance;

	/**
	 * The options of the plugin.
	 *
	 * @var Plugin_Options|Mockery\MockInterface
	 */
	protected $plugin_options;

	/**
	 * Sets the instance.
	 *
	 * @return void
	 */
	protected function set_up() {
		parent::set_up();

		$this->plugin_options = Mockery::mock( Plugin_Options::class );

		$this->copy_links = Mockery::mock( Copy_Links::class );

		$this->link_builder = Mockery::mock( Link_Builder::class );

		$this->instance = new Post_States( $this->copy_links, $this->link_builder, $this->plugin_options );
	}

	/**
	 * Tests the constructor.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Post_States::__construct
	 *
	 * @return void
	 */
	public function test_constructor() {
		$this->assertInstanceOf(
			Copy_Links::class,
			$this->getPropertyValue( $this->instance, 'copy_links' ),
		);
	}

	/**
	 * Tests the registration of the hooks.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Post_States::register_hooks
	 *
	 * @return void
	 */
	public function test_register_hooks() {
		$this->instance->register_hooks();

		$this->assertNotFalse( \has_filter( 'display_post_states', [ $this->instance, 'show_original_in_post_states' ] ), 'Does not have expected display_post_states filter' );
	}

	/**
	 * Tests the show_original_in_post_states function when a post state is added.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Post_States::show_original_in_post_states
	 *
	 * @return void
	 */
	public function test_show_original_in_post_states_successful() {
		$this->stubTranslationFunctions();

		$post        = Mockery::mock( WP_Post::class );
		$original    = Mockery::mock( WP_Post::class );
		$post_states = [
			'draft' => 'Draft',
		];

		$this->plugin_options->allows( 'get' )
			->with( 'duplicate_post_show_original_in_post_states' )
			->andReturn( '1' );

		$this->copy_links->expects( 'get_original' )
			->with( $post )
			->andReturn( $original );

		$this->copy_links
			->expects( 'is_rewrite_copy' )
			->with( $post )
			->andReturnFalse();

		$this->link_builder->expects( 'get_edit_or_view_link' )
			->with( $original )
			->andReturn( '<a href="http://basic.wordpress.test/wp-admin/post.php?post=373&amp;action=edit" aria-label="Edit “Original post”">Original post</a>' );

		$this->assertSame(
			[
				'draft'                        => 'Draft',
				'duplicate_post_original_item' => 'Original: <a href="http://basic.wordpress.test/wp-admin/post.php?post=373&amp;action=edit" aria-label="Edit “Original post”">Original post</a>',
			],
			$this->instance->show_original_in_post_states( $post_states, $post ),
		);
	}

	/**
	 * Tests the show_original_in_post_states function when a post state is not added.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Post_States::show_original_in_post_states
	 *
	 * @return void
	 */
	public function test_show_original_in_post_states_unsuccessful() {
		$post        = Mockery::mock( WP_Post::class );
		$post_states = [
			'draft' => 'Draft',
		];

		$this->copy_links->expects( 'get_original' )
			->with( $post )
			->andReturnNull();

		$this->copy_links
			->expects( 'is_rewrite_copy' )
			->never();

		$this->plugin_options->expects( 'get' )
			->with( 'duplicate_post_show_original_in_post_states' )
			->never();

		$this->link_builder->expects( 'get_edit_or_view_link' )
			->never();

		$this->assertSame(
			[
				'draft' => 'Draft',
			],
			$this->instance->show_original_in_post_states( $post_states, $post ),
		);
	}

	/**
	 * Tests the show_original_in_post_states function when a post is a copy for Rewrite & Republish.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Post_States::show_original_in_post_states
	 *
	 * @return void
	 */
	public function test_show_original_in_rewrite_republish_post_successful() {
		$this->stubTranslationFunctions();

		$post        = Mockery::mock( WP_Post::class );
		$original    = Mockery::mock( WP_Post::class );
		$post_states = [
			'draft' => 'Draft',
		];

		$this->plugin_options->allows( 'get' )
			->with( 'duplicate_post_show_original_in_post_states' )
			->andReturn( '0' );

		$this->copy_links->expects( 'get_original' )
			->with( $post )
			->andReturn( $original );

		$this->copy_links
			->expects( 'is_rewrite_copy' )
			->with( $post )
			->andReturnTrue();

		$this->link_builder->expects( 'get_edit_or_view_link' )
			->with( $original )
			->andReturn( '<a href="http://basic.wordpress.test/wp-admin/post.php?post=373&amp;action=edit" aria-label="Edit “Original post”">Original post</a>' );

		$this->assertSame(
			[
				'draft'                        => 'Draft',
				'duplicate_post_original_item' => 'Rewrite & Republish of <a href="http://basic.wordpress.test/wp-admin/post.php?post=373&amp;action=edit" aria-label="Edit “Original post”">Original post</a>',
			],
			$this->instance->show_original_in_post_states( $post_states, $post ),
		);
	}

	/**
	 * Tests the show_original_in_post_states function when a post is not a copy for Rewrite & Republish.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Post_States::show_original_in_post_states
	 *
	 * @return void
	 */
	public function test_show_original_in_rewrite_republish_post_unsuccessful() {
		$post        = Mockery::mock( WP_Post::class );
		$post_states = [
			'draft' => 'Draft',
		];

		$this->plugin_options->allows( 'get' )
			->with( 'duplicate_post_show_original_in_post_states' )
			->andReturn( '0' );

		$this->copy_links->expects( 'get_original' )
			->with( $post )
			->andReturnNull();

		$this->copy_links
			->expects( 'is_rewrite_copy' )
			->never();

		$this->link_builder->expects( 'get_edit_or_view_link' )
			->never();

		$this->assertSame(
			[
				'draft' => 'Draft',
			],
			$this->instance->show_original_in_post_states( $post_states, $post ),
		);
	}
}
