<?php

namespace Yoast\WP\Duplicate_Post\Tests\WP\Regression;

/**
 * Describes which roles can copy posts after the Permissions tab of the settings is saved.
 *
 * WordPress stores the ticked roles when the form is sent, and then shows the settings page
 * again. Every case is that second request: the ticked roles are already stored, and the
 * test shows the settings page the way WordPress does.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 *
 * @coversNothing
 */
final class Saved_Roles_Test extends Separate_Request_TestCase {

	/**
	 * The role of the user who makes the request.
	 *
	 * @return string
	 */
	protected function get_user_role() {
		return $this->getProvidedData()[0]['role of the user'];
	}

	/**
	 * The rights that differ from those of an installed site.
	 *
	 * @return array<string, array<string, bool>>
	 */
	protected function get_changed_rights() {
		return ( $this->getProvidedData()[0]['rights'] ?? [] );
	}

	/**
	 * The ticked roles, as WordPress stored them when the form was sent.
	 *
	 * @return array<string, mixed>
	 */
	protected function get_stored_settings() {
		return [ 'duplicate_post_roles' => $this->getProvidedData()[0]['ticked roles'] ];
	}

	/**
	 * Tests which roles can copy posts after the settings page was shown.
	 *
	 * @dataProvider provide_saves
	 *
	 * @param array<string, mixed> $request       The request: who makes it, what was stored, and whether it follows a save.
	 * @param bool                 $is_page_shown Whether the user gets the settings page.
	 * @param array<int, string>   $roles_after   The roles that can copy posts afterwards.
	 *
	 * @return void
	 */
	public function test_ticked_roles_can_copy_after_a_save( array $request, $is_page_shown, array $roles_after ) {
		$page = $this->show_settings_page( $request['is after a save'] );

		$this->assertSame( $is_page_shown, ( $page !== null ) );
		$this->assertNotSame( '', $page );

		Site_State::forget_cached_values();

		$this->assertSame( $roles_after, Site_State::get_roles_that_can_copy() );

		foreach ( [ 'administrator', 'editor', 'author' ] as $role ) {
			$this->assertSame(
				\in_array( $role, $roles_after, true ),
				\user_can( self::factory()->user->create( [ 'role' => $role ] ), 'copy_posts' ),
				'A user with the role ' . $role . ' has the wrong right.',
			);
		}
	}

	/**
	 * Provides requests for the settings page, and the roles that can copy posts afterwards.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: bool, 2: array<int, string>}>
	 */
	public static function provide_saves() {
		return [
			'the ticked roles can copy and the unticked roles cannot' => [
				[
					'role of the user' => 'administrator',
					'ticked roles'     => [ 'administrator', 'author' ],
					'is after a save'  => true,
				],
				true,
				[ 'administrator', 'author' ],
			],
			'a role that another plugin added can be ticked' => [
				[
					'role of the user' => 'administrator',
					'rights'           => [
						'shop_manager' => [ 'read' => true ],
					],
					'ticked roles'     => [ 'administrator', 'editor', 'shop_manager' ],
					'is after a save'  => true,
				],
				true,
				[ 'administrator', 'editor', 'shop_manager' ],
			],
			'no role can copy when none is ticked: WordPress stores an empty text' => [
				[
					'role of the user' => 'administrator',
					'ticked roles'     => '',
					'is after a save'  => true,
				],
				true,
				[],
			],
			'the roles stay as they are when the page is opened without a save' => [
				[
					'role of the user' => 'administrator',
					'ticked roles'     => [ 'author' ],
					'is after a save'  => false,
				],
				true,
				[ 'administrator', 'editor' ],
			],
			'the roles stay as they are for a user who may change settings but may not change the roles of users' => [
				[
					'role of the user' => 'editor',
					'rights'           => [
						'editor' => [ 'manage_options' => true ],
					],
					'ticked roles'     => [ 'author' ],
					'is after a save'  => true,
				],
				true,
				[ 'administrator', 'editor' ],
			],
			'a user who may not change settings does not get the page' => [
				[
					'role of the user' => 'editor',
					'ticked roles'     => [ 'author' ],
					'is after a save'  => true,
				],
				false,
				[ 'administrator', 'editor' ],
			],
		];
	}
}
