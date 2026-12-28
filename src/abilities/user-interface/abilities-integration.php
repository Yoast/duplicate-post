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
	 * The ability that makes a copy of a post.
	 *
	 * @var Clone_Ability
	 */
	private $clone_ability;

	/**
	 * The ability that starts a rewrite of a post.
	 *
	 * @var Rewrite_Ability
	 */
	private $rewrite_ability;

	/**
	 * Initializes the class.
	 *
	 * @param Get_Info_Ability $get_info_ability The ability that tells whether a post is a copy.
	 * @param Clone_Ability    $clone_ability    The ability that makes a copy of a post.
	 * @param Rewrite_Ability  $rewrite_ability  The ability that starts a rewrite of a post.
	 */
	public function __construct( Get_Info_Ability $get_info_ability, Clone_Ability $clone_ability, Rewrite_Ability $rewrite_ability ) {
		$this->get_info_ability = $get_info_ability;
		$this->clone_ability    = $clone_ability;
		$this->rewrite_ability  = $rewrite_ability;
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
		\wp_register_ability( $this->clone_ability->get_name(), $this->clone_ability->get_args() );
		\wp_register_ability( $this->rewrite_ability->get_name(), $this->rewrite_ability->get_args() );
	}
}
