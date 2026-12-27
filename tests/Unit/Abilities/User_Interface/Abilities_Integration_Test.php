<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit\Abilities\User_Interface;

use Brain\Monkey\Functions;
use Mockery;
use Yoast\WP\Duplicate_Post\Abilities\User_Interface\Abilities_Integration;
use Yoast\WP\Duplicate_Post\Abilities\User_Interface\Get_Info_Ability;
use Yoast\WP\Duplicate_Post\Tests\Unit\TestCase;

/**
 * Test the Abilities_Integration class.
 */
final class Abilities_Integration_Test extends TestCase {

	/**
	 * The ability that tells whether a post is a copy.
	 *
	 * @var Get_Info_Ability|Mockery\MockInterface
	 */
	private $get_info_ability;

	/**
	 * The instance.
	 *
	 * @var Abilities_Integration
	 */
	private $instance;

	/**
	 * Sets the instance.
	 *
	 * @return void
	 */
	protected function set_up() {
		parent::set_up();

		$this->get_info_ability = Mockery::mock( Get_Info_Ability::class );
		$this->instance         = new Abilities_Integration( $this->get_info_ability );
	}

	/**
	 * Tests that the category of the abilities is registered under the name of the plugin.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Abilities\User_Interface\Abilities_Integration::__construct
	 * @covers \Yoast\WP\Duplicate_Post\Abilities\User_Interface\Abilities_Integration::register_category
	 *
	 * @return void
	 */
	public function test_register_category() {
		$this->stub_translations_of_the_plugin();

		Functions\expect( 'wp_register_ability_category' )
			->once()
			->with(
				'duplicate-post',
				[
					'label'       => 'Yoast Duplicate Post',
					'description' => 'translated: Copy posts and pages, and rewrite and republish them.',
				],
			);

		$this->instance->register_category();
	}

	/**
	 * Tests that the ability is registered with its own name and arguments.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Abilities\User_Interface\Abilities_Integration::register_abilities
	 *
	 * @return void
	 */
	public function test_register_abilities() {
		$this->get_info_ability->expects( 'get_name' )
			->once()
			->andReturn( 'the-name' );
		$this->get_info_ability->expects( 'get_args' )
			->once()
			->andReturn( [ 'label' => 'The label' ] );

		Functions\expect( 'wp_register_ability' )
			->once()
			->with( 'the-name', [ 'label' => 'The label' ] );

		$this->instance->register_abilities();
	}
}
