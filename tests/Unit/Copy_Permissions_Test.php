<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit;

use Brain\Monkey\Functions;
use Yoast\WP\Duplicate_Post\Copy_Permissions;

/**
 * Test the Copy_Permissions class.
 */
final class Copy_Permissions_Test extends TestCase {

	/**
	 * Tests the can_user_copy function.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Copy_Permissions::can_user_copy
	 *
	 * @return void
	 */
	public function test_can_user_copy() {
		Functions\expect( 'current_user_can' )
			->twice()
			->with( 'copy_posts' )
			->andReturn( true, false );

		$instance = new Copy_Permissions();

		$this->assertTrue( $instance->can_user_copy() );
		$this->assertFalse( $instance->can_user_copy() );
	}
}
