<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit\Admin;

use Brain\Monkey;
use Mockery;
use Yoast\WP\Duplicate_Post\Admin\Options;
use Yoast\WP\Duplicate_Post\Plugin_Options;
use Yoast\WP\Duplicate_Post\Tests\Unit\TestCase;

/**
 * Test the Options class.
 */
final class Options_Test extends TestCase {

	/**
	 * The instance.
	 *
	 * @var Options
	 */
	protected $instance;

	/**
	 * Sets the instance.
	 *
	 * @return void
	 */
	protected function set_up() {
		parent::set_up();

		$this->stubTranslationFunctions();

		$plugin_options = Mockery::mock( Plugin_Options::class );
		$plugin_options->allows( 'get' )->andReturnUsing(
			static function ( $name ) {
				return 'the saved value of ' . $name;
			},
		);

		$this->instance = new Options( $plugin_options );
	}

	/**
	 * Tests that every setting of the plugin is registered.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Options::register_settings
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Options::get_all_options
	 *
	 * @return void
	 */
	public function test_register_settings() {
		$registered = [];

		Monkey\Functions\expect( '\register_setting' )
			->times( 29 )
			->andReturnUsing(
				static function ( $group, $name ) use ( &$registered ) {
					$registered[ $name ] = $group;
				},
			);

		$this->instance->register_settings();

		$this->assertSame(
			[
				'duplicate_post_copytitle',
				'duplicate_post_copydate',
				'duplicate_post_copystatus',
				'duplicate_post_copyslug',
				'duplicate_post_copyexcerpt',
				'duplicate_post_copycontent',
				'duplicate_post_copythumbnail',
				'duplicate_post_copytemplate',
				'duplicate_post_copyformat',
				'duplicate_post_copyauthor',
				'duplicate_post_copypassword',
				'duplicate_post_copyattachments',
				'duplicate_post_copychildren',
				'duplicate_post_copycomments',
				'duplicate_post_preserve_date_on_scheduled_republish',
				'duplicate_post_copymenuorder',
				'duplicate_post_title_prefix',
				'duplicate_post_title_suffix',
				'duplicate_post_increase_menu_order_by',
				'duplicate_post_blacklist',
				'duplicate_post_taxonomies_blacklist',
				'duplicate_post_roles',
				'duplicate_post_types_enabled',
				'duplicate_post_show_original_meta_box',
				'duplicate_post_show_original_column',
				'duplicate_post_show_original_in_post_states',
				'duplicate_post_show_notice',
				'duplicate_post_show_link',
				'duplicate_post_show_link_in',
			],
			\array_keys( $registered ),
		);
		$this->assertSame( [ 'duplicate_post_group' ], \array_values( \array_unique( $registered ) ) );
	}

	/**
	 * Tests that only the options of a tab are retrieved, with and without a fieldset.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Options::get_options_for_tab
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Options::get_all_options
	 *
	 * @return void
	 */
	public function test_get_options_for_tab() {
		$this->assertSame(
			[
				'duplicate_post_show_original_meta_box',
				'duplicate_post_show_original_column',
				'duplicate_post_show_original_in_post_states',
				'duplicate_post_show_notice',
				'duplicate_post_show_link',
				'duplicate_post_show_link_in',
			],
			\array_keys( $this->instance->get_options_for_tab( 'display' ) ),
		);
	}

	/**
	 * Tests that only the options of a tab and a fieldset are retrieved.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Options::get_options_for_tab
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Options::get_all_options
	 *
	 * @return void
	 */
	public function test_get_options_for_tab_and_fieldset() {
		$this->assertSame(
			[
				'duplicate_post_show_original_meta_box',
				'duplicate_post_show_original_column',
				'duplicate_post_show_original_in_post_states',
			],
			\array_keys( $this->instance->get_options_for_tab( 'display', 'show-original' ) ),
		);
	}

	/**
	 * Tests that no options are retrieved for a tab or a fieldset that does not exist.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Options::get_options_for_tab
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Options::get_all_options
	 *
	 * @return void
	 */
	public function test_get_options_for_non_existing_tab_or_fieldset() {
		$this->assertSame( [], $this->instance->get_options_for_tab( 'tab3' ) );
		$this->assertSame( [], $this->instance->get_options_for_tab( 'display', 'fieldset2' ) );
		$this->assertSame( [], $this->instance->get_options_for_tab( 'permissions', 'show-original' ) );
	}

	/**
	 * Tests that retrieving a single, existing option, returns the option with its saved value.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Options::get_option
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Options::get_all_options
	 *
	 * @return void
	 */
	public function test_get_valid_option() {
		$this->assertSame(
			[
				'duplicate_post_title_prefix' => [
					'tab'         => 'what-to-copy',
					'type'        => 'text',
					'label'       => 'Title prefix',
					'value'       => 'the saved value of duplicate_post_title_prefix',
					'description' => [ 'Prefix to be added before the title, e.g. "Copy of" (blank for no prefix)' ],
				],
			],
			$this->instance->get_option( 'duplicate_post_title_prefix' ),
		);
	}

	/**
	 * Tests that the option for the password says what happens to a copy that does not get the password.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Options::get_option
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Options::get_all_options
	 *
	 * @return void
	 */
	public function test_get_option_for_the_password() {
		$this->assertSame(
			[
				'duplicate_post_copypassword' => [
					'tab'         => 'what-to-copy',
					'fieldset'    => 'elements-to-copy',
					'type'        => 'checkbox',
					'label'       => 'Password',
					'value'       => 1,
					'description' => 'if unchecked, copies of password-protected posts are saved as drafts',
				],
			],
			$this->instance->get_option( 'duplicate_post_copypassword' ),
		);
	}

	/**
	 * Tests that retrieving a single, non-existent option, returns an empty array.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Options::get_option
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Options::get_all_options
	 *
	 * @return void
	 */
	public function test_get_invalid_option() {
		$this->assertSame( [], $this->instance->get_option( 'option_4' ) );
	}
}
