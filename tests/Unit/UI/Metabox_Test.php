<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit\UI;

use Brain\Monkey;
use Mockery;
use WP_Post;
use Yoast\WP\Duplicate_Post\Plugin_Options;
use Yoast\WP\Duplicate_Post\Post_Types;
use Yoast\WP\Duplicate_Post\Rewrite_Copies;
use Yoast\WP\Duplicate_Post\Tests\Unit\TestCase;
use Yoast\WP\Duplicate_Post\UI\Metabox;

/**
 * Test the Metabox class.
 */
final class Metabox_Test extends TestCase {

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
	 * The instance.
	 *
	 * @var Metabox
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

		$this->post_types     = Mockery::mock( Post_Types::class );
		$this->rewrite_copies = Mockery::mock( Rewrite_Copies::class );

		$this->plugin_options->allows( 'get' )
			->with( 'duplicate_post_show_original_meta_box' )
			->andReturn( '1' );
		$this->instance = new Metabox( $this->post_types, $this->rewrite_copies, $this->plugin_options );
	}

	/**
	 * Tests if the needed attributes are set correctly.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Metabox::__construct
	 *
	 * @return void
	 */
	public function test_constructor() {
		$this->assertInstanceOf(
			Post_Types::class,
			$this->getPropertyValue( $this->instance, 'post_types' ),
		);

		$this->assertInstanceOf(
			Rewrite_Copies::class,
			$this->getPropertyValue( $this->instance, 'rewrite_copies' ),
		);
	}

	/**
	 * Tests the registration of the hooks.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Metabox::register_hooks
	 *
	 * @return void
	 */
	public function test_register_hooks() {
		$this->plugin_options->allows( 'get' )
			->with( 'duplicate_post_show_original_meta_box' )
			->andReturn( '1' );

		$this->instance->register_hooks();

		$this->assertNotFalse( \has_action( 'add_meta_boxes', [ $this->instance, 'add_custom_metabox' ] ), 'Does not have expected add_meta_boxes action' );
	}

	/**
	 * Tests the successfull call to the add_custom_metabox function.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Metabox::add_custom_metabox
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	public function test_add_custom_metabox() {
		$this->stubTranslationFunctions();

		$utils              = Mockery::mock( 'alias:\Yoast\WP\Duplicate_Post\Utils' );
		$enabled_post_types = [ 'post', 'page' ];
		$post               = Mockery::mock( WP_Post::class );
		$original_item      = Mockery::mock( WP_Post::class );

		Monkey\Functions\expect( '\use_block_editor_for_post' )
			->with( $post )
			->andReturn( false );

		$this->post_types->expects( 'get_enabled' )
			->andReturn( $enabled_post_types );

		$utils->expects( 'get_original' )
			->with( $post )
			->andReturn( $original_item );

		Monkey\Functions\expect( 'add_meta_box' )
			->with(
				'duplicate_post_show_original',
				'Duplicate Post',
				[ $this->instance, 'custom_metabox_html' ],
				'post',
				'side',
				'default',
				[ 'original' => $original_item ],
			);

		$this->instance->add_custom_metabox( 'post', $post );
	}

	/**
	 * Tests the call to the add_custom_metabox function when a post type is not enabled
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Metabox::add_custom_metabox
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	public function test_add_custom_metabox_post_type_not_enabled() {
		$enabled_post_types = [ 'post' ];
		$post               = Mockery::mock( WP_Post::class );

		Monkey\Functions\expect( '\use_block_editor_for_post' )
			->with( $post )
			->andReturn( false );

		$this->post_types
			->expects( 'get_enabled' )
			->andReturn( $enabled_post_types );

		Monkey\Functions\expect( 'add_meta_box' )
			->never();

		$this->instance->add_custom_metabox( 'page', $post );
	}

	/**
	 * Tests the call to the add_custom_metabox function when the post is not a copy.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Metabox::add_custom_metabox
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	public function test_add_custom_metabox_not_copy() {
		$utils              = Mockery::mock( 'alias:\Yoast\WP\Duplicate_Post\Utils' );
		$enabled_post_types = [ 'post', 'page' ];
		$post               = Mockery::mock( WP_Post::class );

		Monkey\Functions\expect( '\use_block_editor_for_post' )
			->with( $post )
			->andReturn( false );

		$this->post_types
			->expects( 'get_enabled' )
			->andReturn( $enabled_post_types );

		$utils->expects( 'get_original' )
			->with( $post )
			->andReturn( null );

		Monkey\Functions\expect( 'add_meta_box' )
			->never();

		$this->instance->add_custom_metabox( 'post', $post );
	}

	/**
	 * Tests the call to the add_custom_metabox function when using block editor.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Metabox::add_custom_metabox
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	public function test_add_custom_metabox_block_editor() {
		$post = Mockery::mock( WP_Post::class );

		Monkey\Functions\expect( '\use_block_editor_for_post' )
			->with( $post )
			->andReturn( true );

		Monkey\Functions\expect( 'add_meta_box' )
			->never();

		$this->instance->add_custom_metabox( 'post', $post );
	}
}
