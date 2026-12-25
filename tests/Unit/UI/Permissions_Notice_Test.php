<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit\UI;

use Brain\Monkey;
use Yoast\WP\Duplicate_Post\Tests\Unit\TestCase;
use Yoast\WP\Duplicate_Post\UI\Permissions_Notice;

/**
 * Test the Permissions_Notice class.
 */
final class Permissions_Notice_Test extends TestCase {

	/**
	 * The instance.
	 *
	 * @var Permissions_Notice
	 */
	protected $instance;

	/**
	 * Sets the instance.
	 *
	 * @return void
	 */
	protected function set_up() {
		parent::set_up();

		$this->instance = new Permissions_Notice();
	}

	/**
	 * Tests the registration of the hooks.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Permissions_Notice::register_hooks
	 *
	 * @return void
	 */
	public function test_register_hooks() {
		$this->instance->register_hooks();

		$this->assertSame( 10, \has_action( 'admin_notices', [ $this->instance, 'show' ] ) );
		$this->assertSame( 10, \has_action( 'wp_ajax_duplicate_post_dismiss_permissions_notice', [ $this->instance, 'dismiss' ] ) );
	}

	/**
	 * Tests that the notice is shown, with a link to the settings and the script that dismisses it.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Permissions_Notice::show
	 *
	 * @dataProvider provide_screens_with_the_notice
	 *
	 * @param string $screen_base The base of the screen.
	 *
	 * @return void
	 */
	public function test_show( $screen_base ) {
		$this->stub_translations_of_the_plugin();

		Monkey\Functions\expect( 'get_option' )
			->once()
			->with( 'duplicate_post_show_permissions_notice' )
			->andReturn( '1' );

		Monkey\Functions\expect( 'current_user_can' )
			->once()
			->with( 'manage_options' )
			->andReturn( true );

		Monkey\Functions\expect( 'get_current_screen' )
			->once()
			->andReturn( (object) [ 'base' => $screen_base ] );

		Monkey\Functions\expect( 'menu_page_url' )
			->once()
			->with( 'duplicatepost', false )
			->andReturn( 'https://example.org/settings' );

		Monkey\Functions\expect( 'wp_create_nonce' )
			->once()
			->with( 'duplicate_post_dismiss_permissions_notice' )
			->andReturn( 'the-nonce' );

		Monkey\Functions\expect( 'esc_js' )
			->once()
			->with( 'the-nonce' )
			->andReturn( 'the escaped nonce' );

		Monkey\Functions\when( 'esc_url' )->alias(
			static function ( $url ) {
				return 'escaped: ' . $url;
			},
		);

		\ob_start();
		$this->instance->show();
		$output = \ob_get_clean();

		$this->assertStringContainsString( '<div id="duplicate-post-permissions-notice" class="notice notice-warning is-dismissible">', $output );
		$this->assertStringContainsString( 'translated and escaped: Users can copy, or rewrite and republish, only the posts that they are allowed to edit.', $output );
		$this->assertStringContainsString( 'translated and escaped: On this site, at least one role is allowed to copy posts and is not allowed to edit the posts of other users.', $output );
		$this->assertStringContainsString( '<a href="escaped: https://example.org/settings">translated and escaped: Check the roles that are allowed to copy</a>', $output );
		$this->assertStringContainsString( "jQuery( '#duplicate-post-permissions-notice' ).on( 'click', '.notice-dismiss',", $output );
		$this->assertStringContainsString( "'action': 'duplicate_post_dismiss_permissions_notice',", $output );
		$this->assertStringContainsString( "'nonce': 'the escaped nonce',", $output );
	}

	/**
	 * Provides the screens that show the notice.
	 *
	 * @return array<string, array<string>> The base of each screen.
	 */
	public static function provide_screens_with_the_notice() {
		return [
			'Dashboard'                   => [ 'dashboard' ],
			'Plugins screen'              => [ 'plugins' ],
			'Settings page of the plugin' => [ 'settings_page_duplicatepost' ],
		];
	}

	/**
	 * Tests that the notice is not shown when the update did not ask for it, to a user
	 * who cannot manage the settings, or on another screen.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Permissions_Notice::show
	 *
	 * @dataProvider provide_requests_without_the_notice
	 *
	 * @param mixed       $stored     The stored value that asks for the notice.
	 * @param bool        $can_manage Whether the user can manage the settings.
	 * @param object|null $screen     The screen.
	 *
	 * @return void
	 */
	public function test_show_prints_nothing( $stored, $can_manage, $screen ) {
		Monkey\Functions\when( 'get_option' )->justReturn( $stored );
		Monkey\Functions\when( 'current_user_can' )->justReturn( $can_manage );
		Monkey\Functions\when( 'get_current_screen' )->justReturn( $screen );

		$this->expectOutputString( '' );

		$this->instance->show();
	}

	/**
	 * Provides the requests that do not show the notice.
	 *
	 * @return array<string, array<mixed>> The stored value, whether the user can manage the settings, the screen.
	 */
	public static function provide_requests_without_the_notice() {
		return [
			'the update did not ask for it' => [ false, true, (object) [ 'base' => 'dashboard' ] ],
			'the user cannot manage'        => [ '1', false, (object) [ 'base' => 'dashboard' ] ],
			'another screen'                => [ '1', true, (object) [ 'base' => 'edit' ] ],
			'no screen'                     => [ '1', true, null ],
		];
	}

	/**
	 * Tests that, for a user with the right and a valid nonce, the notice is dismissed for good and the result of WordPress is returned.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Permissions_Notice::dismiss
	 *
	 * @dataProvider provide_results_of_the_removal
	 *
	 * @param int  $nonce_check The result of the check of the nonce.
	 * @param bool $deleted     Whether WordPress removed the stored value.
	 *
	 * @return void
	 */
	public function test_dismiss( $nonce_check, $deleted ) {
		Monkey\Functions\expect( 'current_user_can' )
			->once()
			->with( 'manage_options' )
			->andReturn( true );

		Monkey\Functions\expect( 'check_ajax_referer' )
			->once()
			->with( 'duplicate_post_dismiss_permissions_notice', 'nonce', false )
			->andReturn( $nonce_check );

		Monkey\Functions\expect( 'delete_option' )
			->once()
			->with( 'duplicate_post_show_permissions_notice' )
			->andReturn( $deleted );

		$this->assertSame( $deleted, $this->instance->dismiss() );
	}

	/**
	 * Provides the results of the check of the nonce and of the removal of the stored value.
	 *
	 * @return array<string, array<int|bool>> The results.
	 */
	public static function provide_results_of_the_removal() {
		return [
			'A recent nonce, the value was removed'     => [ 1, true ],
			'A recent nonce, the value was not removed' => [ 1, false ],
			'An older nonce that is still valid'        => [ 2, true ],
		];
	}

	/**
	 * Tests that a user who cannot manage the settings does not dismiss the notice.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Permissions_Notice::dismiss
	 *
	 * @return void
	 */
	public function test_dismiss_for_a_user_without_the_right() {
		Monkey\Functions\expect( 'current_user_can' )
			->once()
			->with( 'manage_options' )
			->andReturn( false );

		Monkey\Functions\expect( 'check_ajax_referer' )->never();
		Monkey\Functions\expect( 'delete_option' )->never();

		$this->assertFalse( $this->instance->dismiss() );
	}

	/**
	 * Tests that the notice is not dismissed when the nonce is not valid.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Permissions_Notice::dismiss
	 *
	 * @return void
	 */
	public function test_dismiss_with_a_nonce_that_is_not_valid() {
		Monkey\Functions\expect( 'current_user_can' )
			->once()
			->with( 'manage_options' )
			->andReturn( true );

		Monkey\Functions\expect( 'check_ajax_referer' )
			->once()
			->with( 'duplicate_post_dismiss_permissions_notice', 'nonce', false )
			->andReturn( false );

		Monkey\Functions\expect( 'delete_option' )->never();

		$this->assertFalse( $this->instance->dismiss() );
	}
}
