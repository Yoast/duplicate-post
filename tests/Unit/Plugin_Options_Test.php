<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit;

use Brain\Monkey;
use Yoast\WP\Duplicate_Post\Plugin_Options;

/**
 * Test the Plugin_Options class.
 */
final class Plugin_Options_Test extends TestCase {

	/**
	 * The instance.
	 *
	 * @var Plugin_Options
	 */
	protected $instance;

	/**
	 * The options that exist in the database, by name.
	 *
	 * @var array<string, string|array<string, string>>
	 */
	private $stored_options = [];

	/**
	 * Sets the instance, and lets get_option() answer as WordPress does.
	 *
	 * @return void
	 */
	protected function set_up() {
		parent::set_up();

		Monkey\Functions\when( 'get_option' )->alias(
			function ( $name, $default_value = false ) {
				return \array_key_exists( $name, $this->stored_options ) ? $this->stored_options[ $name ] : $default_value;
			},
		);

		$this->instance = new Plugin_Options();
	}

	/**
	 * Tests that an option that exists has its stored value, also when that value is empty.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Plugin_Options::get
	 *
	 * @return void
	 */
	public function test_get_an_option_that_exists() {
		$this->stored_options = [
			'duplicate_post_copydate'  => '1',
			'duplicate_post_copytitle' => '',
		];

		$this->assertSame( '1', $this->instance->get( 'duplicate_post_copydate' ) );
		$this->assertSame( '', $this->instance->get( 'duplicate_post_copytitle' ) );
	}

	/**
	 * Tests that an option that does not exist has the value that it gets when the plugin is installed.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Plugin_Options::get
	 * @covers \Yoast\WP\Duplicate_Post\Plugin_Options::get_defaults
	 *
	 * @return void
	 */
	public function test_get_an_option_that_does_not_exist() {
		$this->assertSame( '1', $this->instance->get( 'duplicate_post_copytitle' ) );
		$this->assertSame( '0', $this->instance->get( 'duplicate_post_copydate' ) );
		$this->assertSame( [ 'post', 'page' ], $this->instance->get( 'duplicate_post_types_enabled' ) );
		$this->assertSame( '', $this->instance->get( 'duplicate_post_title_prefix' ) );
		$this->assertSame( '', $this->instance->get( 'duplicate_post_title_suffix' ) );
		$this->assertSame( '', $this->instance->get( 'duplicate_post_increase_menu_order_by' ) );

		$defaults = $this->instance->get_defaults();

		$this->assertCount( 27, $defaults );
		foreach ( $defaults as $name => $value ) {
			$this->assertSame( $value, $this->instance->get( $name ), 'The option ' . $name . ' does not have its value at install.' );
		}
	}

	/**
	 * Tests that a name that is not an option of the plugin gives false.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Plugin_Options::get
	 *
	 * @return void
	 */
	public function test_get_a_name_that_is_not_an_option_of_the_plugin() {
		$this->assertFalse( $this->instance->get( 'duplicate_post_not_an_option' ) );
	}

	/**
	 * Tests the entry that is returned for an option and a key.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Plugin_Options::get_key
	 *
	 * @dataProvider provide_get_key
	 *
	 * @param array<string, string|array<string, string>> $stored_options The options that exist.
	 * @param string                                      $key            The key that is asked for.
	 * @param string|array<string, string>                $expected       The expected result.
	 *
	 * @return void
	 */
	public function test_get_key( $stored_options, $key, $expected ) {
		$this->stored_options = $stored_options;

		$this->assertSame( $expected, $this->instance->get_key( 'duplicate_post_show_link', $key ) );
	}

	/**
	 * Provides the options that exist, the keys and the expected results for test_get_key().
	 *
	 * @return array<string, array{0: array<string, string|array<string, string>>, 1: string, 2: string|array<string, string>}>
	 */
	public static function provide_get_key() {
		$stored = [
			'new_draft' => '1',
			'clone'     => '0',
		];

		return [
			'An entry of the list'                 => [ [ 'duplicate_post_show_link' => $stored ], 'clone', '0' ],
			'An entry that the list does not have' => [ [ 'duplicate_post_show_link' => $stored ], 'rewrite_republish', '' ],
			'A list and no key'                    => [ [ 'duplicate_post_show_link' => $stored ], '', $stored ],
			'A value that is not a list'           => [ [ 'duplicate_post_show_link' => '1' ], 'new_draft', '1' ],
			'An entry of a missing option'         => [ [], 'rewrite_republish', '1' ],
			'An unknown entry of a missing option' => [ [], 'unknown', '' ],
		];
	}
}
