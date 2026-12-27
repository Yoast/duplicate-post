<?php

namespace Yoast\WP\Duplicate_Post\Abilities\User_Interface;

/**
 * Registers the abilities of the plugin, and their category, with the Abilities API of WordPress.
 *
 * @internal This class is not part of the public surface of the plugin. It can change or go away in any release.
 */
class Abilities_Integration {

	/**
	 * The category of the abilities of the plugin.
	 *
	 * @var string
	 */
	public const CATEGORY = 'duplicate-post';

	/**
	 * The ability that tells whether a post is a copy.
	 *
	 * @var Get_Info_Ability
	 */
	private $get_info_ability;

	/**
	 * Initializes the class.
	 *
	 * @param Get_Info_Ability $get_info_ability The ability that tells whether a post is a copy.
	 */
	public function __construct( Get_Info_Ability $get_info_ability ) {
		$this->get_info_ability = $get_info_ability;
	}

	/**
	 * Registers the category of the abilities of the plugin.
	 *
	 * @return void
	 */
	public function register_category() {
		\wp_register_ability_category(
			self::CATEGORY,
			[
				'label'       => 'Yoast Duplicate Post',
				'description' => \__( 'Copy posts and pages, and rewrite and republish them.', 'duplicate-post' ),
			],
		);
	}

	/**
	 * Registers the abilities of the plugin.
	 *
	 * @return void
	 */
	public function register_abilities() {
		\wp_register_ability( $this->get_info_ability->get_name(), $this->get_info_ability->get_args() );
	}
}
