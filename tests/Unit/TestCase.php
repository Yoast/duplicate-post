<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit;

use Brain\Monkey\Functions;
use Mockery;
use WP_Role;
use Yoast\WPTestUtils\BrainMonkey\YoastTestCase;

/**
 * TestCase base class.
 */
abstract class TestCase extends YoastTestCase {

	/**
	 * Makes the site look like one with Elementor. Only for a test that runs in a separate process.
	 *
	 * @return void
	 */
	protected function activate_elementor() {
		\define( 'ELEMENTOR_VERSION', '4.4.4' );
	}

	/**
	 * Stubs the translation functions so that a text of the plugin comes back with a mark before it.
	 * Each function has its own mark. A text that is asked for with another text domain comes back unchanged.
	 *
	 * @return void
	 */
	protected function stub_translations_of_the_plugin() {
		$marks = [
			'__'         => 'translated: ',
			'esc_html__' => 'translated and escaped: ',
			'esc_attr__' => 'translated and escaped for an attribute: ',
		];

		foreach ( $marks as $function_name => $mark ) {
			Functions\when( $function_name )->alias(
				static function ( $text, $domain = 'default' ) use ( $mark ) {
					return ( $domain === 'duplicate-post' ) ? $mark . $text : $text;
				},
			);
		}
	}

	/**
	 * Mock various roles as WP_Role objects and stub the get_roles() function.
	 *
	 * @return void
	 */
	protected function stub_wp_roles() {

		// Mock roles to use across several tests.
		$role1               = Mockery::mock( WP_Role::class );
		$role1->name         = 'Editor';
		$role1->capabilities = [
			'read'       => 'read',
			'edit_books' => 'edit_books',
			'edit_posts' => 'edit_posts',
		];
		$role1->allows(
			[
				'has_cap'    => true,
				'add_cap'    => null,
				'remove_cap' => null,
			],
		);

		$role2               = Mockery::mock( WP_Role::class );
		$role2->name         = 'Administrator';
		$role2->capabilities = [
			'read'       => 'read',
			'edit_books' => 'edit_books',
			'edit_posts' => 'edit_posts',
		];
		$role2->allows(
			[
				'has_cap'    => false,
				'add_cap'    => null,
				'remove_cap' => null,
			],
		);

		$role3               = Mockery::mock( WP_Role::class );
		$role3->name         = 'Subscriber';
		$role3->capabilities = [];
		$role3->allows(
			[
				'has_cap'    => false,
				'add_cap'    => null,
				'remove_cap' => null,
			],
		);

		$role_objects = [
			'editor'        => $role1,
			'administrator' => $role2,
			'subscriber'    => $role3,
		];

		Functions\stubs(
			[
				'get_role' => static function ( $name ) use ( $role_objects ) {
					return $role_objects[ $name ];
				},
			],
		);
	}
}
