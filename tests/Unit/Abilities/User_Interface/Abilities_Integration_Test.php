<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit\Abilities\User_Interface;

use Brain\Monkey\Functions;
use Mockery;
use Yoast\WP\Duplicate_Post\Abilities\User_Interface\Abilities_Integration;
use Yoast\WP\Duplicate_Post\Abilities\User_Interface\Clone_Ability;
use Yoast\WP\Duplicate_Post\Abilities\User_Interface\Get_Info_Ability;
use Yoast\WP\Duplicate_Post\Abilities\User_Interface\Rewrite_Ability;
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
	 * The ability that makes a copy of a post.
	 *
	 * @var Clone_Ability|Mockery\MockInterface
	 */
	private $clone_ability;

	/**
	 * The ability that starts a rewrite of a post.
	 *
	 * @var Rewrite_Ability|Mockery\MockInterface
	 */
	private $rewrite_ability;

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
		$this->clone_ability    = Mockery::mock( Clone_Ability::class );
		$this->rewrite_ability  = Mockery::mock( Rewrite_Ability::class );
		$this->instance         = new Abilities_Integration( $this->get_info_ability, $this->clone_ability, $this->rewrite_ability );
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
	 * Tests that the three abilities are registered, each with its own name and arguments.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Abilities\User_Interface\Abilities_Integration::register_abilities
	 *
	 * @return void
	 */
	public function test_register_abilities() {
		$this->get_info_ability->expects( 'get_name' )
			->once()
			->andReturn( 'the-info-name' );
		$this->get_info_ability->expects( 'get_args' )
			->once()
			->andReturn( [ 'label' => 'The info label' ] );
		$this->clone_ability->expects( 'get_name' )
			->once()
			->andReturn( 'the-clone-name' );
		$this->clone_ability->expects( 'get_args' )
			->once()
			->andReturn( [ 'label' => 'The clone label' ] );
		$this->rewrite_ability->expects( 'get_name' )
			->once()
			->andReturn( 'the-rewrite-name' );
		$this->rewrite_ability->expects( 'get_args' )
			->once()
			->andReturn( [ 'label' => 'The rewrite label' ] );

		Functions\expect( 'wp_register_ability' )
			->once()
			->with( 'the-info-name', [ 'label' => 'The info label' ] );
		Functions\expect( 'wp_register_ability' )
			->once()
			->with( 'the-clone-name', [ 'label' => 'The clone label' ] );
		Functions\expect( 'wp_register_ability' )
			->once()
			->with( 'the-rewrite-name', [ 'label' => 'The rewrite label' ] );

		$this->instance->register_abilities();
	}
}
