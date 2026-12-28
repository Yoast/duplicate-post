<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit\UI;

use Brain\Monkey;
use Mockery;
use Yoast\WP\Duplicate_Post\Tests\Unit\TestCase;
use Yoast\WP\Duplicate_Post\UI\Asset_Manager;

/**
 * Test the Asset_Manager class.
 */
final class Asset_Manager_Test extends TestCase {

	/**
	 * The instance.
	 *
	 * @var Asset_Manager
	 */
	protected $instance;

	/**
	 * Sets the instance.
	 *
	 * @return void
	 */
	protected function set_up() {
		parent::set_up();

		$this->instance = Mockery::mock( Asset_Manager::class )->makePartial();
	}

	/**
	 * Tests the registration of the hooks.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Asset_Manager::register_hooks
	 *
	 * @return void
	 */
	public function test_register_hooks() {
		$this->instance->register_hooks();

		$this->assertNotFalse( \has_action( 'init', [ $this->instance, 'register_styles' ] ), 'Does not have expected init action (styles)' );
		$this->assertNotFalse( \has_action( 'init', [ $this->instance, 'register_scripts' ] ), 'Does not have expected init action (scripts)' );
	}

	/**
	 * Tests the register_styles function.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Asset_Manager::register_styles
	 *
	 * @return void
	 */
	public function test_register_styles() {
		$styles_url         = 'http://basic.wordpress.test/wp-content/plugins/duplicate-post/css/duplicate-post.css';
		$options_styles_url = 'http://basic.wordpress.test/wp-content/plugins/duplicate-post/css/duplicate-post-options.css';

		Monkey\Functions\expect( '\plugins_url' )
			->once()
			->with( '/css/duplicate-post.css', \DUPLICATE_POST_FILE )
			->andReturn( $styles_url );

		Monkey\Functions\expect( '\plugins_url' )
			->once()
			->with( '/css/duplicate-post-options.css', \DUPLICATE_POST_FILE )
			->andReturn( $options_styles_url );

		Monkey\Functions\expect( '\wp_register_style' )
			->once()
			->with(
				'duplicate-post',
				$styles_url,
				[],
				\DUPLICATE_POST_CURRENT_VERSION,
			);

		Monkey\Functions\expect( '\wp_register_style' )
			->once()
			->with(
				'duplicate-post-options',
				$options_styles_url,
				[],
				\DUPLICATE_POST_CURRENT_VERSION,
			);

		$this->instance->register_styles();
	}

	/**
	 * Tests the register_scripts function.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Asset_Manager::register_scripts
	 *
	 * @return void
	 */
	public function test_register_scripts() {
		$edit_script_url       = 'http://basic.wordpress.test/wp-content/plugins/duplicate-post/js/dist/duplicate-post-edit.js';
		$strings_script_url    = 'http://basic.wordpress.test/wp-content/plugins/duplicate-post/js/dist/duplicate-post-strings.js';
		$quick_edit_script_url = 'http://basic.wordpress.test/wp-content/plugins/duplicate-post/js/dist/duplicate-post-quick-edit.js';
		$options_script_url    = 'http://basic.wordpress.test/wp-content/plugins/duplicate-post/js/dist/duplicate-post-options.js';

		Monkey\Functions\expect( '\plugins_url' )
			->once()
			->with( 'js/dist/duplicate-post-edit.js', \DUPLICATE_POST_FILE )
			->andReturn( $edit_script_url );

		Monkey\Functions\expect( '\plugins_url' )
			->once()
			->with( 'js/dist/duplicate-post-strings.js', \DUPLICATE_POST_FILE )
			->andReturn( $strings_script_url );

		Monkey\Functions\expect( '\plugins_url' )
			->once()
			->with( 'js/dist/duplicate-post-quick-edit.js', \DUPLICATE_POST_FILE )
			->andReturn( $quick_edit_script_url );

		Monkey\Functions\expect( '\plugins_url' )
			->once()
			->with( 'js/dist/duplicate-post-options.js', \DUPLICATE_POST_FILE )
			->andReturn( $options_script_url );

		Monkey\Functions\expect( '\wp_register_script' )
			->once()
			->with(
				'duplicate_post_edit_script',
				$edit_script_url,
				[
					'wp-api-fetch',
					'wp-components',
					'wp-element',
					'wp-i18n',
				],
				\DUPLICATE_POST_CURRENT_VERSION,
				true,
			);
		Monkey\Functions\expect( '\wp_set_script_translations' )
			->once()
			->with(
				'duplicate_post_edit_script',
				'duplicate-post',
			);

		Monkey\Functions\expect( '\wp_register_script' )
			->once()
			->with(
				'duplicate_post_strings',
				$strings_script_url,
				[
					'wp-components',
					'wp-element',
					'wp-i18n',
				],
				\DUPLICATE_POST_CURRENT_VERSION,
				true,
			);
		Monkey\Functions\expect( '\wp_set_script_translations' )
			->once()
			->with(
				'duplicate_post_strings',
				'duplicate-post',
			);

		Monkey\Functions\expect( '\wp_register_script' )
			->once()
			->with(
				'duplicate_post_quick_edit_script',
				$quick_edit_script_url,
				[ 'jquery' ],
				\DUPLICATE_POST_CURRENT_VERSION,
				true,
			);

		Monkey\Functions\expect( '\wp_register_script' )
			->once()
			->with(
				'duplicate_post_options_script',
				$options_script_url,
				[ 'jquery' ],
				\DUPLICATE_POST_CURRENT_VERSION,
				true,
			);

		$this->instance->register_scripts();
	}

	/**
	 * Tests the enqueue_styles function.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Asset_Manager::enqueue_styles
	 *
	 * @return void
	 */
	public function test_enqueue_styles() {
		Monkey\Functions\expect( '\wp_enqueue_style' )
			->once()
			->with( 'duplicate-post' );

		$this->instance->enqueue_styles();
	}

	/**
	 * Tests the enqueue_edit_script function.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Asset_Manager::enqueue_edit_script
	 *
	 * @return void
	 */
	public function test_enqueue_edit_script() {
		Monkey\Functions\expect( '\wp_enqueue_script' )
			->once()
			->with( 'duplicate_post_edit_script' );

		Monkey\Functions\expect( '\wp_add_inline_script' )
			->once()
			->with( 'duplicate_post_edit_script', 'let duplicatePostNotices = {};', 'before' );

		Monkey\Functions\expect( '\wp_localize_script' )
			->once()
			->with( 'duplicate_post_edit_script', 'duplicatePost', [] );

		$this->instance->enqueue_edit_script();
	}

	/**
	 * Tests the enqueue_strings_script function.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Asset_Manager::enqueue_strings_script
	 *
	 * @return void
	 */
	public function test_enqueue_strings_script() {
		Monkey\Functions\expect( '\wp_enqueue_script' )
			->once()
			->with( 'duplicate_post_strings' );

		Monkey\Functions\expect( '\wp_localize_script' )
			->once()
			->with( 'duplicate_post_strings', 'duplicatePostStrings', [] );

		$this->instance->enqueue_strings_script();
	}

	/**
	 * Tests the enqueue_quick_edit_script function.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Asset_Manager::enqueue_quick_edit_script
	 *
	 * @return void
	 */
	public function test_enqueue_quick_edit_script() {
		Monkey\Functions\expect( '\wp_enqueue_script' )
			->once()
			->with( 'duplicate_post_quick_edit_script' );

		$this->instance->enqueue_quick_edit_script();
	}
}
