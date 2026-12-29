<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit;

use Brain\Monkey;
use Mockery;
use Yoast\WP\Duplicate_Post\Admin\Options_Page;
use Yoast\WP\Duplicate_Post\Admin\Plugin_Upgrade;
use Yoast\WP\Duplicate_Post\Compat\Elementor;
use Yoast\WP\Duplicate_Post\Compat\Jetpack;
use Yoast\WP\Duplicate_Post\Compat\Legacy_Copy_Hooks;
use Yoast\WP\Duplicate_Post\Compat\WPML_Translations;
use Yoast\WP\Duplicate_Post\Copy_Permissions;
use Yoast\WP\Duplicate_Post\Duplicate_Post;
use Yoast\WP\Duplicate_Post\Handlers\Handler;
use Yoast\WP\Duplicate_Post\Post_Republisher;
use Yoast\WP\Duplicate_Post\Revisions_Migrator;
use Yoast\WP\Duplicate_Post\UI\Plugin_Links;
use Yoast\WP\Duplicate_Post\UI\User_Interface;
use Yoast\WP\Duplicate_Post\UI\Welcome_Notice;
use Yoast\WP\Duplicate_Post\Watchers\Watchers;

/**
 * Test the Duplicate_Post class.
 */
final class Duplicate_Post_Test extends TestCase {

	/**
	 * The parts of the plugin that were started, in the order in which they were started.
	 *
	 * @var array<int, string>
	 */
	private $started = [];

	/**
	 * For each started part, the priority at which the start of the wp-admin parts was attached at that moment.
	 * False when it was not attached.
	 *
	 * @var array<string, int|false>
	 */
	private $admin_start_at = [];

	/**
	 * The instance.
	 *
	 * @var Duplicate_Post
	 */
	protected $instance;

	/**
	 * Sets the instance.
	 *
	 * @return void
	 */
	protected function set_up() {
		parent::set_up();

		$this->instance = new Duplicate_Post(
			$this->mock_part( User_Interface::class, 'the user interface' ),
			$this->mock_part( Handler::class, 'the handlers' ),
			$this->mock_part( Watchers::class, 'the watchers' ),
			$this->mock_part( Post_Republisher::class, 'the republisher' ),
			$this->mock_part( Revisions_Migrator::class, 'the revisions migrator' ),
			$this->mock_part( Options_Page::class, 'the settings page' ),
			$this->mock_part( WPML_Translations::class, 'WPML' ),
			$this->mock_part( Jetpack::class, 'Jetpack' ),
			$this->mock_part( Plugin_Upgrade::class, 'the update routine', 'upgrade' ),
			$this->mock_part( Welcome_Notice::class, 'the welcome notice' ),
			$this->mock_part( Legacy_Copy_Hooks::class, 'the old copy functions' ),
			$this->mock_part( Plugin_Links::class, 'the links on the Plugins screen' ),
			$this->mock_part( Copy_Permissions::class, 'the rights' ),
			$this->mock_part( Elementor::class, 'Elementor' ),
		);
	}

	/**
	 * Tests that, in wp-admin, the settings page and the start of the wp-admin parts come before the other parts.
	 *
	 * The other parts attach code to admin_init as well. WordPress runs that code in the order in which it was attached.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Duplicate_Post::__construct
	 * @covers \Yoast\WP\Duplicate_Post\Duplicate_Post::register_hooks
	 *
	 * @return void
	 */
	public function test_register_hooks_in_wp_admin() {
		Monkey\Functions\when( 'is_admin' )->justReturn( true );

		$this->instance->register_hooks();

		$this->assertSame( $this->get_parts_of_every_request(), $this->started );
		$this->assertSame( 10, $this->admin_start_at['the user interface'] );
	}

	/**
	 * Tests that, outside wp-admin, the same parts are started and the start of the wp-admin parts is not attached.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Duplicate_Post::__construct
	 * @covers \Yoast\WP\Duplicate_Post\Duplicate_Post::register_hooks
	 *
	 * @return void
	 */
	public function test_register_hooks_outside_wp_admin() {
		Monkey\Functions\when( 'is_admin' )->justReturn( false );

		$this->instance->register_hooks();

		$this->assertSame( $this->get_parts_of_every_request(), $this->started );
		$this->assertFalse( \has_action( 'admin_init', [ $this->instance, 'register_admin_hooks' ] ) );
	}

	/**
	 * Tests that, on a site with Elementor, the part for Elementor is started right after the republisher, also outside wp-admin.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Duplicate_Post::__construct
	 * @covers \Yoast\WP\Duplicate_Post\Duplicate_Post::register_hooks
	 *
	 * @dataProvider provide_is_admin
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @param bool $is_admin Whether the request is one in wp-admin.
	 *
	 * @return void
	 */
	public function test_register_hooks_with_elementor( $is_admin ) {
		$this->activate_elementor();

		Monkey\Functions\when( 'is_admin' )->justReturn( $is_admin );

		$this->instance->register_hooks();

		$this->assertSame(
			[
				'the settings page',
				'the user interface',
				'the handlers',
				'the watchers',
				'the republisher',
				'Elementor',
				'the revisions migrator',
				'the rights',
			],
			$this->started,
		);
	}

	/**
	 * Provides whether the request is one in wp-admin.
	 *
	 * @return array<string, array<bool>>
	 */
	public static function provide_is_admin() {
		return [
			'in wp-admin'      => [ true ],
			'outside wp-admin' => [ false ],
		];
	}

	/**
	 * Tests that the update routine runs before the welcome notice is started, because it switches the notice on,
	 * and that WPML is not started on a site without WPML.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Duplicate_Post::__construct
	 * @covers \Yoast\WP\Duplicate_Post\Duplicate_Post::register_admin_hooks
	 *
	 * @return void
	 */
	public function test_register_admin_hooks() {
		$this->instance->register_admin_hooks();

		$this->assertSame(
			[
				'Jetpack',
				'the update routine',
				'the welcome notice',
				'the old copy functions',
				'the links on the Plugins screen',
			],
			$this->started,
		);
	}

	/**
	 * Tests that WPML is started first on a site with WPML.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Duplicate_Post::__construct
	 * @covers \Yoast\WP\Duplicate_Post\Duplicate_Post::register_admin_hooks
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	public function test_register_admin_hooks_with_wpml() {
		\define( 'ICL_SITEPRESS_VERSION', '4.6.0' );

		$this->instance->register_admin_hooks();

		$this->assertSame(
			[
				'WPML',
				'Jetpack',
				'the update routine',
				'the welcome notice',
				'the old copy functions',
				'the links on the Plugins screen',
			],
			$this->started,
		);
	}

	/**
	 * The parts that are started in every request, in their order.
	 *
	 * @return array<int, string> The parts.
	 */
	private function get_parts_of_every_request() {
		return [
			'the settings page',
			'the user interface',
			'the handlers',
			'the watchers',
			'the republisher',
			'the revisions migrator',
			'the rights',
		];
	}

	/**
	 * Creates a stand-in for a part of the plugin that remembers when it is started.
	 *
	 * @param class-string $class_name The class of the part.
	 * @param string       $part       What the part is called in the list of started parts.
	 * @param string       $method     The method that starts the part.
	 *
	 * @return Mockery\MockInterface The stand-in.
	 */
	private function mock_part( $class_name, $part, $method = 'register_hooks' ) {
		$mock = Mockery::mock( $class_name );
		$mock->allows( $method )->andReturnUsing(
			function () use ( $part ) {
				$this->started[]               = $part;
				$this->admin_start_at[ $part ] = \has_action( 'admin_init', [ $this->instance, 'register_admin_hooks' ] );
			},
		);

		return $mock;
	}
}
