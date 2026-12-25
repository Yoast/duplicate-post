<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit;

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Mockery;
use Yoast\WP\Duplicate_Post\Plugin_Options;
use Yoast\WP\Duplicate_Post\Post_Types;

/**
 * Test the Post_Types class.
 */
final class Post_Types_Test extends TestCase {

	/**
	 * The instance.
	 *
	 * @var Post_Types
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
		$this->instance       = new Post_Types( $this->plugin_options );
	}

	/**
	 * Tests the constructor.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Types::__construct
	 *
	 * @return void
	 */
	public function test_constructor() {
		$this->assertSame( $this->plugin_options, $this->getPropertyValue( $this->instance, 'plugin_options' ) );
	}

	/**
	 * Tests the get_enabled function.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Types::get_enabled
	 *
	 * @dataProvider provide_stored_post_types
	 *
	 * @param mixed              $stored         The stored setting.
	 * @param array<int, string> $active_plugins The active plugins.
	 * @param array<int, string> $expected       The expected post types.
	 *
	 * @return void
	 */
	public function test_get_enabled( $stored, array $active_plugins, array $expected ) {
		$this->plugin_options->expects( 'get' )
			->once()
			->with( 'duplicate_post_types_enabled' )
			->andReturn( $stored );

		Functions\expect( 'get_option' )
			->once()
			->with( 'active_plugins', [] )
			->andReturn( $active_plugins );

		Functions\when( 'is_multisite' )->justReturn( false );

		$this->assertSame( $expected, \array_values( $this->instance->get_enabled() ) );
	}

	/**
	 * Provides stored settings and active plugins.
	 *
	 * @return array<string, array{0: mixed, 1: array<int, string>, 2: array<int, string>}>
	 */
	public static function provide_stored_post_types() {
		return [
			'a list'                                  => [ [ 'post', 'page', 'book' ], [], [ 'post', 'page', 'book' ] ],
			'one post type that is not in a list'     => [ 'post', [], [ 'post' ] ],
			'products without WooCommerce'            => [ [ 'post', 'product' ], [ 'other/other.php' ], [ 'post', 'product' ] ],
			'products are left out with WooCommerce'  => [ [ 'post', 'product', 'page' ], [ 'woocommerce/woocommerce.php' ], [ 'post', 'page' ] ],
		];
	}

	/**
	 * Tests that the filter receives the list without products and that its answer is handed back.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Types::get_enabled
	 *
	 * @return void
	 */
	public function test_get_enabled_applies_the_filter_after_products_are_left_out() {
		$this->plugin_options->expects( 'get' )
			->once()
			->with( 'duplicate_post_types_enabled' )
			->andReturn( [ 'post', 'product' ] );

		Functions\expect( 'get_option' )
			->once()
			->with( 'active_plugins', [] )
			->andReturn( [ 'woocommerce/woocommerce.php' ] );

		Filters\expectApplied( 'duplicate_post_enabled_post_types' )
			->once()
			->with( [ 'post' ] )
			->andReturn( [ 'post', 'product', 'book' ] );

		$this->assertSame( [ 'post', 'product', 'book' ], $this->instance->get_enabled() );
	}

	/**
	 * Tests the is_enabled function.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Types::is_enabled
	 *
	 * @return void
	 */
	public function test_is_enabled() {
		$this->plugin_options->expects( 'get' )
			->times( 3 )
			->with( 'duplicate_post_types_enabled' )
			->andReturn( [ 'post', 'page', '1' ] );

		Functions\when( 'get_option' )->justReturn( [] );
		Functions\when( 'is_multisite' )->justReturn( false );

		$this->assertTrue( $this->instance->is_enabled( 'page' ) );
		$this->assertFalse( $this->instance->is_enabled( 'product' ) );
		$this->assertFalse( $this->instance->is_enabled( 1 ) );
	}
}
