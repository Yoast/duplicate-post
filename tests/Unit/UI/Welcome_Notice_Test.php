<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit\UI;

use Brain\Monkey;
use Yoast\WP\Duplicate_Post\Tests\Unit\TestCase;
use Yoast\WP\Duplicate_Post\UI\Welcome_Notice;

/**
 * Test the Welcome_Notice class.
 */
final class Welcome_Notice_Test extends TestCase {

	/**
	 * The instance.
	 *
	 * @var Welcome_Notice
	 */
	protected $instance;

	/**
	 * Sets the instance.
	 *
	 * @return void
	 */
	protected function set_up() {
		parent::set_up();

		$this->instance = new Welcome_Notice();
	}

	/**
	 * Tests that the notice is shown on the Dashboard and on the Plugins screen.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Welcome_Notice::show
	 *
	 * @dataProvider provide_screens_with_the_notice
	 *
	 * @param string $screen_base The base of the screen.
	 *
	 * @return void
	 */
	public function test_show( $screen_base ) {
		$this->stub_translations_of_the_plugin();

		Monkey\Functions\expect( 'current_user_can' )
			->once()
			->with( 'manage_options' )
			->andReturn( true );

		Monkey\Functions\expect( 'get_current_screen' )
			->once()
			->andReturn( (object) [ 'base' => $screen_base ] );

		Monkey\Functions\expect( 'plugins_url' )
			->once()
			->with( '/duplicate_post_yoast_icon-125x125.png', \DUPLICATE_POST_FILE )
			->andReturn( 'https://example.org/icon.png' );

		Monkey\Functions\expect( 'wp_nonce_field' )
			->once()
			->andReturn( '' );

		Monkey\Functions\expect( 'wp_create_nonce' )
			->once()
			->with( 'duplicate_post_dismiss_notice' )
			->andReturn( 'the-nonce' );

		Monkey\Functions\expect( 'esc_url' )
			->once()
			->with( 'https://example.org/icon.png' )
			->andReturn( 'the escaped address' );

		Monkey\Functions\expect( 'esc_js' )
			->once()
			->with( 'the-nonce' )
			->andReturn( 'the escaped nonce' );

		\ob_start();
		$this->instance->show();
		$output = \ob_get_clean();

		$this->assertStringContainsString( '<div id="duplicate-post-notice" class="notice is-dismissible"', $output );
		$this->assertStringContainsString( '<img src="the escaped address" alt=""', $output );
		$this->assertStringContainsString( '>translated and escaped: You\'ve successfully installed Yoast Duplicate Post!</h1>', $output );
		$this->assertStringContainsString( '<form method="post" id="newsletter-subscribe-form"', $output );
		$this->assertStringContainsString( "'action': 'duplicate_post_dismiss_notice',", $output );
		$this->assertStringContainsString( "'nonce': 'the escaped nonce',", $output );
	}

	/**
	 * Provides the screens that show the notice.
	 *
	 * @return array<string, array<string>> The base of each screen.
	 */
	public static function provide_screens_with_the_notice() {
		return [
			'Dashboard'      => [ 'dashboard' ],
			'Plugins screen' => [ 'plugins' ],
		];
	}

	/**
	 * Tests that the notice is not shown to a user who cannot manage the settings.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Welcome_Notice::show
	 *
	 * @return void
	 */
	public function test_show_for_a_user_without_the_right() {
		Monkey\Functions\expect( 'current_user_can' )
			->once()
			->with( 'manage_options' )
			->andReturn( false );

		Monkey\Functions\expect( 'get_current_screen' )
			->never();

		$this->expectOutputString( '' );

		$this->instance->show();
	}

	/**
	 * Tests that the notice is not shown on other screens, or when the screen is not known.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Welcome_Notice::show
	 *
	 * @dataProvider provide_screens_without_the_notice
	 *
	 * @param object|null $screen The current screen.
	 *
	 * @return void
	 */
	public function test_show_on_another_screen( $screen ) {
		Monkey\Functions\expect( 'current_user_can' )
			->once()
			->with( 'manage_options' )
			->andReturn( true );

		Monkey\Functions\expect( 'get_current_screen' )
			->once()
			->andReturn( $screen );

		Monkey\Functions\expect( 'plugins_url' )
			->never();

		$this->expectOutputString( '' );

		$this->instance->show();
	}

	/**
	 * Provides the screens that do not show the notice.
	 *
	 * @return array<string, array<object|null>> The screens.
	 */
	public static function provide_screens_without_the_notice() {
		return [
			'No screen'             => [ null ],
			'Screen without a base' => [ (object) [ 'base' => '' ] ],
			'Posts list'            => [ (object) [ 'base' => 'edit' ] ],
		];
	}

	/**
	 * Tests that, for a user with the right and a valid nonce, the notice is switched off and the result of WordPress is returned.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Welcome_Notice::dismiss
	 *
	 * @dataProvider provide_results_of_the_update
	 *
	 * @param int  $nonce_check The result of the check of the nonce.
	 * @param bool $updated     Whether WordPress changed the setting.
	 *
	 * @return void
	 */
	public function test_dismiss( $nonce_check, $updated ) {
		Monkey\Functions\expect( 'current_user_can' )
			->once()
			->with( 'manage_options' )
			->andReturn( true );

		Monkey\Functions\expect( 'check_ajax_referer' )
			->once()
			->with( 'duplicate_post_dismiss_notice', 'nonce', false )
			->andReturn( $nonce_check );

		Monkey\Functions\expect( 'update_site_option' )
			->once()
			->with( 'duplicate_post_show_notice', 0 )
			->andReturn( $updated );

		$this->assertSame( $updated, $this->instance->dismiss() );
	}

	/**
	 * Provides the results of the check of the nonce and of the update of the setting.
	 *
	 * @return array<string, array<int|bool>> The results.
	 */
	public static function provide_results_of_the_update() {
		return [
			'A recent nonce, the setting was changed'     => [ 1, true ],
			'A recent nonce, the setting was not changed' => [ 1, false ],
			'An older nonce that is still valid'          => [ 2, true ],
		];
	}

	/**
	 * Tests that the notice is not dismissed for a user who cannot manage the settings.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Welcome_Notice::dismiss
	 *
	 * @return void
	 */
	public function test_dismiss_for_a_user_without_the_right() {
		Monkey\Functions\expect( 'current_user_can' )
			->once()
			->with( 'manage_options' )
			->andReturn( false );

		Monkey\Functions\expect( 'check_ajax_referer' )
			->never();

		Monkey\Functions\expect( 'update_site_option' )
			->never();

		$this->assertFalse( $this->instance->dismiss() );
	}

	/**
	 * Tests that the notice is not dismissed when the nonce is not valid.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Welcome_Notice::dismiss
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
			->with( 'duplicate_post_dismiss_notice', 'nonce', false )
			->andReturn( false );

		Monkey\Functions\expect( 'update_site_option' )
			->never();

		$this->assertFalse( $this->instance->dismiss() );
	}
}
