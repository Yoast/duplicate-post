<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit\Admin;

use Brain\Monkey;
use Mockery;
use WP_Role;
use WP_Roles;
use Yoast\WP\Duplicate_Post\Admin\Options;
use Yoast\WP\Duplicate_Post\Admin\Options_Form_Generator;
use Yoast\WP\Duplicate_Post\Admin\Options_Page;
use Yoast\WP\Duplicate_Post\Plugin_Options;
use Yoast\WP\Duplicate_Post\Tests\Unit\TestCase;
use Yoast\WP\Duplicate_Post\UI\Asset_Manager;

/**
 * Test the Options_Page class.
 */
final class Options_Page_Test extends TestCase {

	/**
	 * The instance.
	 *
	 * @var Mockery\LegacyMockInterface|Mockery\MockInterface|Options_Page
	 */
	protected $instance;

	/**
	 * The Options instance.
	 *
	 * @var Mockery\LegacyMockInterface|Mockery\MockInterface|Options
	 */
	protected $options;

	/**
	 * The Options_Form_Generator instance.
	 *
	 * @var Mockery\LegacyMockInterface|Mockery\MockInterface|Options_Form_Generator
	 */
	protected $form_generator;

	/**
	 * The Asset_Manager instance.
	 *
	 * @var Mockery\LegacyMockInterface|Mockery\MockInterface|Asset_Manager
	 */
	protected $asset_manager;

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

		$this->options        = Mockery::mock( Options::class )->makePartial();
		$this->form_generator = Mockery::mock( Options_Form_Generator::class )->makePartial();
		$this->asset_manager  = Mockery::mock( Asset_Manager::class );
		$this->plugin_options = Mockery::mock( Plugin_Options::class );

		$this->instance = new Options_Page( $this->options, $this->form_generator, $this->asset_manager, $this->plugin_options );
	}

	/**
	 * Tests the constructor of the class.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Options_Page::__construct
	 *
	 * @return void
	 */
	public function test_constructor() {
		$this->assertInstanceOf(
			Options::class,
			$this->getPropertyValue( $this->instance, 'options' ),
		);

		$this->assertInstanceOf(
			Options_Form_Generator::class,
			$this->getPropertyValue( $this->instance, 'generator' ),
		);
	}

	/**
	 * Tests the registration of the hooks when in the admin.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Options_Page::register_hooks
	 *
	 * @return void
	 */
	public function test_register_hooks_when_in_admin() {
		Monkey\Functions\stubs( [ 'is_admin' => true ] );

		Monkey\Actions\expectAdded( 'admin_menu' )
			->with( [ $this->instance, 'register_menu' ] )
			->once();
		Monkey\Actions\expectAdded( 'admin_init' )
			->with( [ $this->options, 'register_settings' ] )
			->once();

		$this->instance->register_hooks();
	}

	/**
	 * Tests the registration of the hooks doesn't fire when not in the admin.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Options_Page::register_hooks
	 *
	 * @return void
	 */
	public function test_no_register_hooks_when_not_in_admin() {
		Monkey\Functions\stubs( [ 'is_admin' => false ] );

		Monkey\Actions\expectAdded( 'admin_menu' )
			->with( [ $this->instance, 'register_menu' ] )
			->never();
		Monkey\Actions\expectAdded( 'admin_init' )
			->with( [ $this->options, 'register_settings' ] )
			->never();

		$this->instance->register_hooks();
	}

	/**
	 * Tests the loading of the assets.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Options_Page::enqueue_assets
	 *
	 * @return void
	 */
	public function test_loading_of_assets() {
		$this->asset_manager
			->expects( 'enqueue_options_styles' );

		$this->asset_manager
			->expects( 'enqueue_options_script' );

		$this->instance->enqueue_assets();
	}

	/**
	 * Tests the loading of the assets.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Options_Page::register_menu
	 *
	 * @return void
	 */
	public function test_register_menu() {
		$this->stubTranslationFunctions();

		Monkey\Functions\expect( '\add_options_page' )
			->with(
				[
					\__( 'Duplicate Post Options', 'duplicate-post' ),
					\__( 'Duplicate Post', 'duplicate-post' ),
					'manage_options',
					'duplicatepost',
					[ $this->instance, 'generate_page' ],
				],
			)
			->once()
			->andReturn( 'duplicatepost_page_hook' );

		Monkey\Actions\expectAdded( 'duplicatepost_page_hook' )
			->with( [ $this->instance, 'enqueue_assets' ] )
			->once();

		$this->instance->register_menu();
	}

	/**
	 * Tests that showing the page gives and takes the right to copy, after the settings were saved.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Options_Page::generate_page
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Options_Page::update_role_capabilities
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Options_Page::settings_updated
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Options_Page::get_duplicate_post_roles
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @dataProvider provide_requests_for_the_page
	 *
	 * @param bool                 $can_promote_users Whether the user is allowed to change the roles of users.
	 * @param string|null          $settings_updated  The value of the query argument that WordPress adds after a save.
	 * @param array<string>|string $saved_roles       The saved list of roles that are allowed to copy.
	 * @param array<string>        $expected_added    The roles that get the right to copy.
	 * @param array<string>        $expected_removed  The roles that lose the right to copy.
	 *
	 * @return void
	 */
	public function test_generate_page( $can_promote_users, $settings_updated, $saved_roles, $expected_added, $expected_removed ) {
		$this->stubTranslationFunctions();
		$this->stubEscapeFunctions();

		\define( 'DUPLICATE_POST_PATH', \dirname( __DIR__, 3 ) . '/' );

		if ( $settings_updated !== null ) {
			$_GET['settings-updated'] = $settings_updated;
		}

		Monkey\Functions\when( '\current_user_can' )->alias(
			static function ( $capability ) use ( $can_promote_users ) {
				return ( $capability === 'promote_users' && $can_promote_users );
			},
		);

		$this->plugin_options
			->allows( 'get' )
			->with( 'duplicate_post_roles' )
			->andReturn( $saved_roles );

		$roles_with_the_right = [
			'editor'        => true,
			'administrator' => false,
			'subscriber'    => false,
		];

		$roles = [];
		foreach ( $roles_with_the_right as $name => $has_the_right ) {
			$roles[ $name ] = Mockery::mock( WP_Role::class );
			$roles[ $name ]->allows( 'has_cap' )->with( 'copy_posts' )->andReturn( $has_the_right );
			$roles[ $name ]
				->expects( 'add_cap' )
				->times( (int) \in_array( $name, $expected_added, true ) )
				->with( 'copy_posts' );
			$roles[ $name ]
				->expects( 'remove_cap' )
				->times( (int) \in_array( $name, $expected_removed, true ) )
				->with( 'copy_posts' );
		}

		$wp_roles = Mockery::mock( WP_Roles::class );
		$wp_roles
			->allows( 'get_names' )
			->andReturn(
				[
					'editor'        => 'Editor',
					'administrator' => 'Administrator',
					'subscriber'    => 'Subscriber',
				],
			);
		Monkey\Functions\when( '\wp_roles' )->justReturn( $wp_roles );

		Monkey\Functions\when( '\get_role' )->alias(
			static function ( $name ) use ( $roles ) {
				return $roles[ $name ];
			},
		);

		Monkey\Functions\when( '\settings_fields' )->justReturn( null );
		$this->options->allows( 'get_options_for_tab' )->andReturn( [] );
		$this->options->allows( 'get_option' )->andReturn( [] );
		$this->form_generator->allows( 'generate_options_input' )->andReturn( '' );

		$this->expectOutputRegex( '/<form id="duplicate_post_settings_form" method="post" action="options.php"/' );

		$this->instance->generate_page();
	}

	/**
	 * Provides requests for the settings page.
	 *
	 * Before each request the Editor has the right to copy, and the Administrator and the Subscriber do not.
	 *
	 * @return array<string, array<string, bool|string|array<string>|null>>
	 */
	public static function provide_requests_for_the_page() {
		return [
			'after a save that names the Administrator only' => [
				'can_promote_users' => true,
				'settings_updated'  => 'true',
				'saved_roles'       => [ 'administrator' ],
				'expected_added'    => [ 'administrator' ],
				'expected_removed'  => [ 'editor' ],
			],
			'after a save that names both roles' => [
				'can_promote_users' => true,
				'settings_updated'  => 'true',
				'saved_roles'       => [ 'administrator', 'editor' ],
				'expected_added'    => [ 'administrator' ],
				'expected_removed'  => [],
			],
			'after a save that names no role' => [
				'can_promote_users' => true,
				'settings_updated'  => 'true',
				'saved_roles'       => '',
				'expected_added'    => [],
				'expected_removed'  => [ 'editor' ],
			],
			'without a save' => [
				'can_promote_users' => true,
				'settings_updated'  => null,
				'saved_roles'       => [ 'administrator' ],
				'expected_added'    => [],
				'expected_removed'  => [],
			],
			'after a save that failed' => [
				'can_promote_users' => true,
				'settings_updated'  => 'false',
				'saved_roles'       => [ 'administrator' ],
				'expected_added'    => [],
				'expected_removed'  => [],
			],
			'for a user who is not allowed to change roles' => [
				'can_promote_users' => false,
				'settings_updated'  => 'true',
				'saved_roles'       => [ 'administrator' ],
				'expected_added'    => [],
				'expected_removed'  => [],
			],
		];
	}
}
