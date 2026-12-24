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
	 * Sets the instance.
	 *
	 * @return void
	 */
	protected function set_up() {
		parent::set_up();

		$this->instance = new Plugin_Options();
	}

	/**
	 * Tests that the value of an option is returned as WordPress gives it.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Plugin_Options::get
	 *
	 * @return void
	 */
	public function test_get() {
		Monkey\Functions\expect( 'get_option' )
			->once()
			->with( 'duplicate_post_copytitle', false )
			->andReturn( '1' );

		$this->assertSame( '1', $this->instance->get( 'duplicate_post_copytitle' ) );
	}

	/**
	 * Tests that the given default value is handed to WordPress, for an option that does not exist.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Plugin_Options::get
	 *
	 * @return void
	 */
	public function test_get_with_a_default_value() {
		Monkey\Functions\expect( 'get_option' )
			->once()
			->with( 'duplicate_post_types_enabled', [ 'post', 'page' ] )
			->andReturn( [ 'post', 'page' ] );

		$this->assertSame(
			[ 'post', 'page' ],
			$this->instance->get( 'duplicate_post_types_enabled', [ 'post', 'page' ] ),
		);
	}

	/**
	 * Tests the entry that is returned for an option and a key.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Plugin_Options::get_key
	 *
	 * @dataProvider provide_get_key
	 *
	 * @param mixed  $stored   The stored value of the option.
	 * @param string $key      The key that is asked for.
	 * @param mixed  $expected The expected result.
	 *
	 * @return void
	 */
	public function test_get_key( $stored, $key, $expected ) {
		Monkey\Functions\expect( 'get_option' )
			->once()
			->with( 'duplicate_post_show_link', false )
			->andReturn( $stored );

		$this->assertSame( $expected, $this->instance->get_key( 'duplicate_post_show_link', $key ) );
	}

	/**
	 * Provides the stored values, the keys and the expected results for test_get_key().
	 *
	 * @return array<string, array{0: mixed, 1: string, 2: mixed}>
	 */
	public static function provide_get_key() {
		$stored = [
			'new_draft' => '1',
			'clone'     => '0',
		];

		return [
			'An entry of the list'                 => [ $stored, 'new_draft', '1' ],
			'An entry that the list does not have' => [ $stored, 'rewrite_republish', '' ],
			'A list and no key'                    => [ $stored, '', $stored ],
			'A value that is not a list'           => [ '1', 'new_draft', '1' ],
			'An option that does not exist'        => [ false, 'new_draft', false ],
		];
	}
}
