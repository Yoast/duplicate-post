<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit\UI;

use Brain\Monkey;
use Yoast\WP\Duplicate_Post\Tests\Unit\TestCase;
use Yoast\WP\Duplicate_Post\UI\Plugin_Links;

/**
 * Test the Plugin_Links class.
 */
final class Plugin_Links_Test extends TestCase {

	/**
	 * The instance.
	 *
	 * @var Plugin_Links
	 */
	protected $instance;

	/**
	 * Sets the instance.
	 *
	 * @return void
	 */
	protected function set_up() {
		parent::set_up();

		$this->stub_translations_of_the_plugin();

		$this->instance = new Plugin_Links();
	}

	/**
	 * Tests that both links are attached to the Plugins list, and that the 'Documentation' link receives the file name.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Plugin_Links::register_hooks
	 *
	 * @return void
	 */
	public function test_register_hooks() {
		Monkey\Functions\expect( 'plugin_basename' )
			->once()
			->with( \DUPLICATE_POST_FILE )
			->andReturn( 'duplicate-post/duplicate-post.php' );

		Monkey\Filters\expectAdded( 'plugin_action_links_duplicate-post/duplicate-post.php' )
			->once()
			->with( [ $this->instance, 'add_settings_link' ], 10, 1 );

		Monkey\Filters\expectAdded( 'plugin_row_meta' )
			->once()
			->with( [ $this->instance, 'add_documentation_link' ], 10, 2 );

		$this->instance->register_hooks();
	}

	/**
	 * Tests that the 'Settings' link is put before the other action links, and that it replaces a link with the same key.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Plugin_Links::add_settings_link
	 *
	 * @return void
	 */
	public function test_add_settings_link() {
		Monkey\Functions\expect( 'menu_page_url' )
			->once()
			->with( 'duplicatepost', false )
			->andReturn( 'https://example.org/wp-admin/options-general.php?page=duplicatepost' );

		$this->assertSame(
			[
				'settings'   => '<a href="https://example.org/wp-admin/options-general.php?page=duplicatepost" aria-label="translated: Settings for Duplicate Post">translated and escaped: Settings</a>',
				'deactivate' => '<a href="#">Deactivate</a>',
			],
			$this->instance->add_settings_link(
				[
					'deactivate' => '<a href="#">Deactivate</a>',
					'settings'   => '<a href="#">The settings link of another filter</a>',
				],
			),
		);
	}

	/**
	 * Tests that the 'Documentation' link is added to the row of the plugin.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Plugin_Links::add_documentation_link
	 *
	 * @return void
	 */
	public function test_add_documentation_link() {
		Monkey\Functions\expect( 'plugin_basename' )
			->once()
			->with( \DUPLICATE_POST_FILE )
			->andReturn( 'duplicate-post/duplicate-post.php' );

		$this->assertSame(
			[
				'Version 4.0',
				'<a href="https://yoa.st/4jr">translated and escaped: Documentation</a>',
			],
			$this->instance->add_documentation_link( [ 'Version 4.0' ], 'duplicate-post/duplicate-post.php' ),
		);
	}

	/**
	 * Tests that the 'Documentation' link is not added to the row of another plugin.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Plugin_Links::add_documentation_link
	 *
	 * @return void
	 */
	public function test_add_documentation_link_for_another_plugin() {
		Monkey\Functions\expect( 'plugin_basename' )
			->once()
			->with( \DUPLICATE_POST_FILE )
			->andReturn( 'duplicate-post/duplicate-post.php' );

		$this->assertSame(
			[ 'Version 1.0' ],
			$this->instance->add_documentation_link( [ 'Version 1.0' ], 'another-plugin/another-plugin.php' ),
		);
	}
}
