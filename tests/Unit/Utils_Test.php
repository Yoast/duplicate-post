<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit;

use Brain\Monkey;
use Yoast\WP\Duplicate_Post\Utils;

/**
 * Test the Utils class.
 */
final class Utils_Test extends TestCase {

	/**
	 * Tests the addslashes_to_strings_only function.
	 *
	 * @covers       \Yoast\WP\Duplicate_Post\Utils::addslashes_to_strings_only
	 * @dataProvider addslashes_to_strings_only_provider
	 *
	 * @param mixed $original Input value.
	 * @param mixed $expected Expected output.
	 *
	 * @return void
	 */
	public function test_addslashes_to_strings_only( $original, $expected ) {
		$this->assertSame( $expected, Utils::addslashes_to_strings_only( $original ) );
	}

	/**
	 * Data provider for test_addslashes_to_strings_only.
	 *
	 * @return array<array<mixed>>
	 */
	public static function addslashes_to_strings_only_provider() {
		return [
			[ "O'Reilly", "O\'Reilly" ],
			[ 'A string with "quotes"', 'A string with \"quotes\"' ],
			[ 'C:\\Windows', 'C:\\\\Windows' ],
			[ 'A string with NUL \0 in the middle', 'A string with NUL \\\0 in the middle' ],
			[ 1000, 1000 ],
			[ 999.99, 999.99 ],
			[ true, true ],
			[ [ 'must', 'remain', 'array' ], [ 'must', 'remain', 'array' ] ],
		];
	}

	/**
	 * Tests that an option, or one entry of it, is read as the Plugin_Options class reads it.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Utils::get_option
	 *
	 * @return void
	 */
	public function test_get_option() {
		$stored_options = [
			'duplicate_post_show_link' => [
				'new_draft' => '1',
				'clone'     => '0',
			],
		];

		Monkey\Functions\when( 'get_option' )->alias(
			static function ( $name, $default_value = false ) use ( $stored_options ) {
				return ( $stored_options[ $name ] ?? $default_value );
			},
		);

		$this->assertSame( '0', Utils::get_option( 'duplicate_post_show_link', 'clone' ) );
		$this->assertSame( '', Utils::get_option( 'duplicate_post_show_link', 'rewrite_republish' ) );
		$this->assertSame( $stored_options['duplicate_post_show_link'], Utils::get_option( 'duplicate_post_show_link' ) );
		$this->assertSame( '1', Utils::get_option( 'duplicate_post_show_link_in', 'row' ) );
		$this->assertSame( '1', Utils::get_option( 'duplicate_post_copytitle' ) );
	}
}
