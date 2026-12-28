<?php
/**
 * Duplicate Post plugin.
 *
 * @package Yoast\WP\Duplicate_Post
 * @since   0.1
 *
 * @wordpress-plugin
 * Plugin Name: Yoast Duplicate Post
 * Plugin URI:  https://yoast.com/wordpress/plugins/duplicate-post/
 * Description: The go-to tool for cloning posts and pages, including the powerful Rewrite & Republish feature.
 * Version:     4.7
 * Author:      Enrico Battocchi & Team Yoast
 * Author URI:  https://yoa.st/team-yoast-duplicate
 * Text Domain: duplicate-post
 * Requires at least: 7.0
 * Requires PHP: 7.4
 *
 * Copyright 2020-2024 Yoast BV (email : info@yoast.com)
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program; if not, write to the Free Software
 * Foundation, Inc., 51 Franklin St, Fifth Floor, Boston, MA 02110-1301 USA
 */

use Yoast\WP\Duplicate_Post\Abilities\User_Interface\Abilities_Integration;
use Yoast\WP\Duplicate_Post\Admin\Plugin_Upgrade;
use Yoast\WP\Duplicate_Post\Commands\Clone_Command;
use Yoast\WP\Duplicate_Post\Commands\Info_Command;
use Yoast\WP\Duplicate_Post\Commands\Rewrite_Command;
use Yoast\WP\Duplicate_Post\Duplicate_Post;
use Yoast\WP\Duplicate_Post\Routes\Clone_Route;
use Yoast\WP\Duplicate_Post\Routes\Info_Route;
use Yoast\WP\Duplicate_Post\Routes\Rewrite_Route;
use Yoast\WP\Duplicate_Post\Service_Provider;
use Yoast\WP\Duplicate_Post\UI\Plugin_Links;

if ( ! defined( 'ABSPATH' ) ) {
	exit();
}

if ( ! defined( 'DUPLICATE_POST_FILE' ) ) {
	define( 'DUPLICATE_POST_FILE', __FILE__ );
}

if ( ! defined( 'DUPLICATE_POST_PATH' ) ) {
	define( 'DUPLICATE_POST_PATH', plugin_dir_path( __FILE__ ) );
}

define( 'DUPLICATE_POST_CURRENT_VERSION', '4.7' );

$duplicate_post_autoload_file = DUPLICATE_POST_PATH . 'vendor/autoload.php';

if ( is_readable( $duplicate_post_autoload_file ) ) {
	require $duplicate_post_autoload_file;
}

if ( class_exists( Duplicate_Post::class ) ) {
	// Initialize the main autoloaded class.
	add_action( 'plugins_loaded', '__duplicate_post_main' );

	register_activation_hook(
		__FILE__,
		static function () {
			Service_Provider::get_container()->get( Plugin_Upgrade::class )->upgrade();
		},
	);

	add_action(
		'rest_api_init',
		static function () {
			Service_Provider::get_container()->get( Info_Route::class )->register_routes();
			Service_Provider::get_container()->get( Clone_Route::class )->register_routes();
			Service_Provider::get_container()->get( Rewrite_Route::class )->register_routes();
		},
	);

	add_action(
		'wp_abilities_api_categories_init',
		static function () {
			Service_Provider::get_container()->get( Abilities_Integration::class )->register_category();
		},
	);

	add_action(
		'wp_abilities_api_init',
		static function () {
			Service_Provider::get_container()->get( Abilities_Integration::class )->register_abilities();
		},
	);

	if ( defined( 'WP_CLI' ) && WP_CLI ) {
		WP_CLI::add_command( 'duplicate-post info', Service_Provider::get_container()->get( Info_Command::class ) );
		WP_CLI::add_command( 'duplicate-post clone', Service_Provider::get_container()->get( Clone_Command::class ) );
		WP_CLI::add_command( 'duplicate-post rewrite', Service_Provider::get_container()->get( Rewrite_Command::class ) );
	}
}

/**
 * Loads the Duplicate Post main class.
 *
 * {@internal Function name change would be BC-break.}
 *
 * @phpcs:disable PHPCompatibility.FunctionNameRestrictions.ReservedFunctionNames.FunctionDoubleUnderscore
 * @phpcs:disable WordPress.NamingConventions.ValidFunctionName.FunctionDoubleUnderscore
 * @phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
 *
 * @return void
 */
function __duplicate_post_main() {
	Service_Provider::get_container()->get( Duplicate_Post::class )->register_hooks();
}
// phpcs:enable

/**
 * Adds 'Settings' link to plugin entry in the Plugins list.
 *
 * @deprecated 4.8 The plugin attaches a method of the Plugin_Links class to the filter instead.
 * @codeCoverageIgnore
 *
 * @see 'plugin_action_links_$plugin_file'
 *
 * @param array<string, string> $actions An array of plugin action links.
 * @return array<string, string>
 */
function duplicate_post_plugin_actions( $actions ) {
	_deprecated_function( __FUNCTION__, 'Yoast Duplicate Post 4.8' );

	return Service_Provider::get_container()->get( Plugin_Links::class )->add_settings_link( $actions );
}

require_once DUPLICATE_POST_PATH . 'common-functions.php';

if ( is_admin() ) {
	include_once DUPLICATE_POST_PATH . 'admin-functions.php';
}
