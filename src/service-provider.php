<?php

namespace Yoast\WP\Duplicate_Post;

use Yoast\WP\Duplicate_Post\Abilities\User_Interface\Abilities_Integration;
use Yoast\WP\Duplicate_Post\Abilities\User_Interface\Clone_Ability;
use Yoast\WP\Duplicate_Post\Abilities\User_Interface\Get_Info_Ability;
use Yoast\WP\Duplicate_Post\Abilities\User_Interface\Rewrite_Ability;
use Yoast\WP\Duplicate_Post\Admin\Options;
use Yoast\WP\Duplicate_Post\Admin\Options_Form_Generator;
use Yoast\WP\Duplicate_Post\Admin\Options_Inputs;
use Yoast\WP\Duplicate_Post\Admin\Options_Page;
use Yoast\WP\Duplicate_Post\Admin\Plugin_Upgrade;
use Yoast\WP\Duplicate_Post\Commands\Clone_Command;
use Yoast\WP\Duplicate_Post\Commands\Info_Command;
use Yoast\WP\Duplicate_Post\Commands\Rewrite_Command;
use Yoast\WP\Duplicate_Post\Compat\Elementor;
use Yoast\WP\Duplicate_Post\Compat\Jetpack;
use Yoast\WP\Duplicate_Post\Compat\Legacy_Copy_Hooks;
use Yoast\WP\Duplicate_Post\Compat\WPML_Translations;
use Yoast\WP\Duplicate_Post\Handlers\Bulk_Handler;
use Yoast\WP\Duplicate_Post\Handlers\Check_Changes_Handler;
use Yoast\WP\Duplicate_Post\Handlers\Handler;
use Yoast\WP\Duplicate_Post\Handlers\Link_Handler;
use Yoast\WP\Duplicate_Post\Handlers\Rest_API_Handler;
use Yoast\WP\Duplicate_Post\Handlers\Save_Post_Handler;
use Yoast\WP\Duplicate_Post\Routes\Clone_Route;
use Yoast\WP\Duplicate_Post\Routes\Info_Route;
use Yoast\WP\Duplicate_Post\Routes\Rewrite_Route;
use Yoast\WP\Duplicate_Post\Tasks\Clone_Task;
use Yoast\WP\Duplicate_Post\Tasks\Info_Task;
use Yoast\WP\Duplicate_Post\Tasks\Rewrite_Task;
use Yoast\WP\Duplicate_Post\UI\Admin_Bar;
use Yoast\WP\Duplicate_Post\UI\Asset_Manager;
use Yoast\WP\Duplicate_Post\UI\Block_Editor;
use Yoast\WP\Duplicate_Post\UI\Bulk_Actions;
use Yoast\WP\Duplicate_Post\UI\Classic_Editor;
use Yoast\WP\Duplicate_Post\UI\Column;
use Yoast\WP\Duplicate_Post\UI\Edit_Screen;
use Yoast\WP\Duplicate_Post\UI\Link_Builder;
use Yoast\WP\Duplicate_Post\UI\Metabox;
use Yoast\WP\Duplicate_Post\UI\Permissions_Notice;
use Yoast\WP\Duplicate_Post\UI\Plugin_Links;
use Yoast\WP\Duplicate_Post\UI\Post_States;
use Yoast\WP\Duplicate_Post\UI\Row_Actions;
use Yoast\WP\Duplicate_Post\UI\Template_Tags;
use Yoast\WP\Duplicate_Post\UI\User_Interface;
use Yoast\WP\Duplicate_Post\UI\Welcome_Notice;
use Yoast\WP\Duplicate_Post\Watchers\Bulk_Actions_Watcher;
use Yoast\WP\Duplicate_Post\Watchers\Copied_Post_Watcher;
use Yoast\WP\Duplicate_Post\Watchers\Link_Actions_Watcher;
use Yoast\WP\Duplicate_Post\Watchers\Original_Post_Watcher;
use Yoast\WP\Duplicate_Post\Watchers\Republished_Post_Watcher;
use Yoast\WP\Duplicate_Post\Watchers\Watchers;

/**
 * Tells the container how to create the objects of the plugin.
 *
 * To add a class, add a line for it to the list of this class.
 *
 * @internal This class is not part of the public surface of the plugin. It can change or go away in any release.
 */
class Service_Provider {

	/**
	 * The classes of the plugin, each with the classes its constructor receives, in the order of the arguments.
	 *
	 * @var array<class-string, array<class-string>>
	 */
	private const CONSTRUCTOR_ARGUMENTS = [
		Plugin_Options::class           => [],
		Permissions_Helper::class       => [ Plugin_Options::class ],
		Post_Types::class               => [ Plugin_Options::class ],
		Copy_Links::class               => [],
		Copy_Permissions::class         => [ Post_Types::class, Copy_Links::class ],
		Post_Duplicator::class          => [ Plugin_Options::class, Copy_Permissions::class, Copy_Links::class ],
		Revisions_Migrator::class       => [],
		Post_Republisher::class         => [ Post_Duplicator::class, Post_Types::class, Copy_Links::class, Copy_Permissions::class ],
		Duplicate_Post::class           => [
			User_Interface::class,
			Handler::class,
			Watchers::class,
			Post_Republisher::class,
			Revisions_Migrator::class,
			Options_Page::class,
			WPML_Translations::class,
			Jetpack::class,
			Plugin_Upgrade::class,
			Welcome_Notice::class,
			Legacy_Copy_Hooks::class,
			Plugin_Links::class,
			Copy_Permissions::class,
			Elementor::class,
		],

		Edit_Screen::class              => [],
		Link_Builder::class             => [ Post_Types::class, Copy_Links::class, Copy_Permissions::class ],
		Asset_Manager::class            => [],
		Admin_Bar::class                => [
			Link_Builder::class,
			Copy_Links::class,
			Edit_Screen::class,
			Asset_Manager::class,
			Plugin_Options::class,
		],
		Block_Editor::class             => [
			Link_Builder::class,
			Copy_Links::class,
			Edit_Screen::class,
			Asset_Manager::class,
			Plugin_Options::class,
		],
		Bulk_Actions::class             => [ Post_Types::class, Copy_Permissions::class, Plugin_Options::class ],
		Classic_Editor::class           => [
			Link_Builder::class,
			Copy_Links::class,
			Edit_Screen::class,
			Asset_Manager::class,
			Plugin_Options::class,
		],
		Column::class                   => [
			Post_Types::class,
			Copy_Links::class,
			Link_Builder::class,
			Asset_Manager::class,
			Plugin_Options::class,
		],
		Metabox::class                  => [ Post_Types::class, Copy_Links::class, Link_Builder::class, Plugin_Options::class ],
		Post_States::class              => [ Copy_Links::class, Link_Builder::class, Plugin_Options::class ],
		Row_Actions::class              => [ Link_Builder::class, Copy_Links::class, Plugin_Options::class ],
		User_Interface::class           => [
			Asset_Manager::class,
			Admin_Bar::class,
			Block_Editor::class,
			Bulk_Actions::class,
			Column::class,
			Metabox::class,
			Post_States::class,
			Classic_Editor::class,
			Row_Actions::class,
			Permissions_Notice::class,
		],
		Permissions_Notice::class       => [],
		Plugin_Links::class             => [],
		Template_Tags::class            => [ Link_Builder::class ],
		Welcome_Notice::class           => [],

		Bulk_Handler::class             => [ Post_Duplicator::class, Post_Types::class, Copy_Links::class, Copy_Permissions::class ],
		Link_Handler::class             => [ Post_Duplicator::class, Copy_Permissions::class ],
		Check_Changes_Handler::class    => [ Copy_Links::class, Link_Builder::class ],
		Save_Post_Handler::class        => [ Copy_Links::class, Plugin_Options::class ],
		Rest_API_Handler::class         => [ Copy_Links::class ],
		Handler::class                  => [
			Bulk_Handler::class,
			Link_Handler::class,
			Check_Changes_Handler::class,
			Save_Post_Handler::class,
			Rest_API_Handler::class,
		],

		Bulk_Actions_Watcher::class     => [],
		Copied_Post_Watcher::class      => [ Copy_Links::class, Edit_Screen::class ],
		Link_Actions_Watcher::class     => [ Edit_Screen::class ],
		Original_Post_Watcher::class    => [ Copy_Links::class, Edit_Screen::class ],
		Republished_Post_Watcher::class => [ Edit_Screen::class ],
		Watchers::class                 => [
			Copied_Post_Watcher::class,
			Original_Post_Watcher::class,
			Bulk_Actions_Watcher::class,
			Link_Actions_Watcher::class,
			Republished_Post_Watcher::class,
		],

		Options::class                  => [ Plugin_Options::class ],
		Options_Inputs::class           => [],
		Options_Form_Generator::class   => [ Options_Inputs::class, Plugin_Options::class, Post_Types::class ],
		Options_Page::class             => [
			Options::class,
			Options_Form_Generator::class,
			Asset_Manager::class,
			Plugin_Options::class,
		],
		Plugin_Upgrade::class           => [ Plugin_Options::class ],

		Elementor::class                => [],
		Jetpack::class                  => [],
		Legacy_Copy_Hooks::class        => [ Plugin_Options::class ],
		WPML_Translations::class        => [ Post_Duplicator::class ],

		Info_Task::class                => [ Copy_Links::class, Copy_Permissions::class ],
		Clone_Task::class               => [ Post_Duplicator::class, Copy_Permissions::class ],
		Rewrite_Task::class             => [ Post_Duplicator::class, Info_Task::class ],
		Info_Route::class               => [ Info_Task::class, Plugin_Upgrade::class ],
		Clone_Route::class              => [ Clone_Task::class, Plugin_Upgrade::class, Copy_Permissions::class ],
		Rewrite_Route::class            => [ Rewrite_Task::class, Plugin_Upgrade::class, Copy_Permissions::class ],
		Get_Info_Ability::class         => [ Info_Task::class, Plugin_Upgrade::class ],
		Clone_Ability::class            => [ Clone_Task::class, Plugin_Upgrade::class, Copy_Permissions::class ],
		Rewrite_Ability::class          => [ Rewrite_Task::class, Plugin_Upgrade::class, Copy_Permissions::class ],
		Abilities_Integration::class    => [ Get_Info_Ability::class, Clone_Ability::class, Rewrite_Ability::class ],
		Info_Command::class             => [ Info_Task::class, Plugin_Upgrade::class ],
		Clone_Command::class            => [ Clone_Task::class, Plugin_Upgrade::class ],
		Rewrite_Command::class          => [ Rewrite_Task::class, Plugin_Upgrade::class ],
	];

	/**
	 * The container of the plugin.
	 *
	 * @var Container|null
	 */
	private static $container;

	/**
	 * Returns the container of the plugin, with the recipes for all its classes.
	 *
	 * Only the start of the plugin and the procedural code in the root files may call this.
	 * A class receives the objects it needs through its constructor.
	 *
	 * @return Container The container of the plugin.
	 */
	public static function get_container() {
		if ( self::$container === null ) {
			self::$container = new Container();
			self::register( self::$container );
		}

		return self::$container;
	}

	/**
	 * Sets the recipes for all classes of the plugin.
	 *
	 * @param Container $container The container that receives the recipes.
	 *
	 * @return void
	 */
	private static function register( Container $container ) {
		foreach ( self::CONSTRUCTOR_ARGUMENTS as $class_name => $argument_classes ) {
			$container->set(
				$class_name,
				static function ( Container $container ) use ( $class_name, $argument_classes ) {
					return new $class_name( ...\array_map( [ $container, 'get' ], $argument_classes ) );
				},
			);
		}
	}
}
