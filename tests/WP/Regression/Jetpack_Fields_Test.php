<?php

namespace Yoast\WP\Duplicate_Post\Tests\WP\Regression;

/**
 * Describes which custom fields of Jetpack are left out of a copy.
 *
 * The fields are left out whether Jetpack is active or not: a site can still have them
 * after Jetpack was switched off.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 *
 * @coversNothing
 */
final class Jetpack_Fields_Test extends Separate_Request_TestCase {

	/**
	 * Tests that the fields of Jetpack are left out of a copy, and that fields with a similar name are copied.
	 *
	 * @return void
	 */
	public function test_fields_of_jetpack_are_left_out_of_a_copy() {
		$this->assertFalse( \class_exists( 'Jetpack' ), 'This test describes a site without Jetpack.' );

		$original = self::factory()->post->create_and_get();
		\update_post_meta( $original->ID, '_wpas_done_all', '1' );
		\update_post_meta( $original->ID, '_wpas_mess', 'Shared before' );
		\update_post_meta( $original->ID, '_publicize_twitter_user', '@someone' );
		\update_post_meta( $original->ID, '_jetpack_dont_email_post_to_subs', '1' );
		\update_post_meta( $original->ID, 'jetpack_note', 'Not a field of Jetpack' );
		\update_post_meta( $original->ID, 'my_wpas_note', 'Not a field of Jetpack' );
		\update_post_meta( $original->ID, 'colour', 'green' );

		$copy = $this->copy( $original );

		$copied = \array_intersect( \array_keys( \get_post_meta( $original->ID ) ), \array_keys( \get_post_meta( $copy->ID ) ) );
		\sort( $copied, \SORT_STRING );

		$this->assertSame( [ 'colour', 'jetpack_note', 'my_wpas_note' ], \array_values( \array_diff( $copied, [ '_encloseme', '_pingme' ] ) ) );
	}
}
