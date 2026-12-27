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

	/**
	 * Tests whether WooCommerce counts as active, on one site and on a network.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Post_Types::is_woocommerce_active
	 *
	 * @dataProvider provide_active_plugins
	 *
	 * @param array<int, string>|string $active_plugins   The plugins that are active on the site.
	 * @param bool                      $is_multisite     Whether the site is part of a network.
	 * @param array<string, int>|false  $sitewide_plugins The plugins that are active for the whole network.
	 * @param bool                      $expected         The expected answer.
	 *
	 * @return void
	 */
	public function test_is_woocommerce_active( $active_plugins, $is_multisite, $sitewide_plugins, $expected ) {
		Functions\expect( 'get_option' )
			->once()
			->with( 'active_plugins', [] )
			->andReturn( $active_plugins );

		Functions\when( 'is_multisite' )->justReturn( $is_multisite );

		Functions\when( 'get_site_option' )->alias(
			static function ( $name ) use ( $sitewide_plugins ) {
				return ( $name === 'active_sitewide_plugins' ) ? $sitewide_plugins : false;
			},
		);

		$this->assertSame( $expected, $this->instance->is_woocommerce_active() );
	}

	/**
	 * Provides the active plugins of a site and of its network.
	 *
	 * @return array<string, array<int, array<int|string, string|int>|string|bool>>
	 */
	public static function provide_active_plugins() {
		$for_the_network = [ 'woocommerce/woocommerce.php' => 1 ];

		return [
			'active on the site'                          => [ [ 'other/other.php', 'woocommerce/woocommerce.php' ], false, false, true ],
			'not active on the site'                      => [ [ 'other/other.php' ], false, false, false ],
			'a stored value that is no list'              => [ '', false, false, false ],
			'another plugin in a folder with the name'    => [ [ 'woocommerce/other.php' ], false, false, false ],
			'active for the network, not asked on a site' => [ [], false, $for_the_network, false ],
			'active for the whole network'                => [ [], true, $for_the_network, true ],
			'active on one site of a network'             => [ [ 'woocommerce/woocommerce.php' ], true, false, true ],
			'not active anywhere on a network'            => [ [], true, [ 'other/other.php' => 1 ], false ],
			'a network without a stored list'             => [ [], true, false, false ],
		];
	}
}
