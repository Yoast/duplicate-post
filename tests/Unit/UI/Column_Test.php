<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit\UI;

use Mockery;
use Yoast\WP\Duplicate_Post\Copy_Links;
use Yoast\WP\Duplicate_Post\Plugin_Options;
use Yoast\WP\Duplicate_Post\Post_Types;
use Yoast\WP\Duplicate_Post\Tests\Unit\TestCase;
use Yoast\WP\Duplicate_Post\UI\Asset_Manager;
use Yoast\WP\Duplicate_Post\UI\Column;
use Yoast\WP\Duplicate_Post\UI\Link_Builder;

/**
 * Test the Column class.
 */
final class Column_Test extends TestCase {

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
	 * Holds the asset manager.
	 *
	 * @var Asset_Manager
	 */
	protected $asset_manager;

	/**
	 * Builds the links of the plugin.
	 *
	 * @var Link_Builder|Mockery\MockInterface
	 */
	protected $link_builder;

	/**
	 * The instance.
	 *
	 * @var Column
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

		$this->post_types    = Mockery::mock( Post_Types::class );
		$this->copy_links    = Mockery::mock( Copy_Links::class );
		$this->asset_manager = Mockery::mock( Asset_Manager::class );

		$this->link_builder = Mockery::mock( Link_Builder::class );

		$this->instance = new Column( $this->post_types, $this->copy_links, $this->link_builder, $this->asset_manager, $this->plugin_options );
	}

	/**
	 * Tests if the needed attributes are set correctly.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Column::__construct
	 *
	 * @return void
	 */
	public function test_constructor() {
		$this->assertInstanceOf(
			Post_Types::class,
			$this->getPropertyValue( $this->instance, 'post_types' ),
		);

		$this->assertInstanceOf(
			Copy_Links::class,
			$this->getPropertyValue( $this->instance, 'copy_links' ),
		);

		$this->assertInstanceOf(
			Asset_Manager::class,
			$this->getPropertyValue( $this->instance, 'asset_manager' ),
		);
	}

	/**
	 * Tests the registration of the hooks.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Column::register_hooks
	 *
	 * @return void
	 */
	public function test_register_hooks() {
		$enabled_post_types = [ 'post', 'page' ];

		$this->plugin_options->allows( 'get' )
			->with( 'duplicate_post_show_original_column' )
			->andReturn( '1' );

		$this->post_types
			->expects( 'get_enabled' )
			->andReturn( $enabled_post_types );

		$this->instance->register_hooks();

		$this->assertNotFalse( \has_filter( 'manage_post_posts_columns', [ $this->instance, 'add_original_column' ] ), 'Does not have expected manage_post_posts_columns filter' );
		$this->assertNotFalse( \has_action( 'manage_post_posts_custom_column', [ $this->instance, 'show_original_item' ] ), 'Does not have expected manage_post_posts_custom_column action' );
		$this->assertNotFalse( \has_filter( 'manage_page_posts_columns', [ $this->instance, 'add_original_column' ] ), 'Does not have expected manage_page_posts_columns filter' );
		$this->assertNotFalse( \has_action( 'manage_page_posts_custom_column', [ $this->instance, 'show_original_item' ] ), 'Does not have expected manage_page_posts_custom_column action' );

		$this->assertNotFalse( \has_action( 'quick_edit_custom_box', [ $this->instance, 'quick_edit_remove_original' ] ), 'Does not have expected quick_edit_custom_box action' );
		$this->assertNotFalse( \has_action( 'admin_enqueue_scripts', [ $this->instance, 'admin_enqueue_scripts' ] ), 'Does not have expected admin_enqueue_scripts action' );
		$this->assertNotFalse( \has_action( 'admin_enqueue_scripts', [ $this->instance, 'admin_enqueue_scripts' ] ), 'Does not have expected admin_enqueue_scripts action' );
	}

	/**
	 * Tests the add_original_column function.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Column::add_original_column
	 *
	 * @return void
	 */
	public function test_add_original_column_action() {
		$this->stubTranslationFunctions();

		$array = [
			'cb'         => '<input type="checkbox" />',
			'title'      => 'Title',
			'author'     => 'Author',
			'categories' => 'Categories',
			'tags'       => 'Tags',
			'comments'   => '<span class="vers comment-grey-bubble" title="Comments"><span class="screen-reader-text">Comments</span></span>',
			'date'       => 'Date',
		];

		$this->assertSame(
			[
				'cb'                           => '<input type="checkbox" />',
				'title'                        => 'Title',
				'author'                       => 'Author',
				'categories'                   => 'Categories',
				'tags'                         => 'Tags',
				'comments'                     => '<span class="vers comment-grey-bubble" title="Comments"><span class="screen-reader-text">Comments</span></span>',
				'date'                         => 'Date',
				'duplicate_post_original_item' => 'Original item',
			],
			$this->instance->add_original_column( $array ),
		);
	}
}
