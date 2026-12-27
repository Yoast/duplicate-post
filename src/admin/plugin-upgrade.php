<?php

namespace Yoast\WP\Duplicate_Post\Admin;

use Yoast\WP\Duplicate_Post\Plugin_Options;

/**
 * Sets up the plugin when it is installed or updated.
 *
 * @internal This class is not part of the public surface of the plugin. It can change or go away in any release.
 */
class Plugin_Upgrade {

	/**
	 * The options of the plugin.
	 *
	 * @var Plugin_Options
	 */
	private $plugin_options;

	/**
	 * Initializes the class.
	 *
	 * @param Plugin_Options $plugin_options The options of the plugin.
	 */
	public function __construct( Plugin_Options $plugin_options ) {
		$this->plugin_options = $plugin_options;
	}

	/**
	 * Returns the version of the plugin that is stored in the database.
	 *
	 * @return string|false The value of the option 'duplicate_post_version', false when the option does not exist.
	 */
	private function get_installed_version() {
		return \get_option( 'duplicate_post_version' );
	}

	/**
	 * Returns the version of the plugin that is running.
	 *
	 * @return string The value of the constant DUPLICATE_POST_CURRENT_VERSION.
	 */
	private function get_current_version() {
		return \DUPLICATE_POST_CURRENT_VERSION;
	}

	/**
	 * Runs the upgrade routine when the stored version is not the running version.
	 *
	 * @return void
	 */
	public function upgrade() {
		$installed_version = $this->get_installed_version();

		if ( $this->get_current_version() === $installed_version ) {
			return;
		}

		if ( empty( $installed_version ) ) {
			// Get default roles.
			$default_roles = [
				'editor',
				'administrator',
				'wpseo_manager',
				'wpseo_editor',
			];

			foreach ( $default_roles as $name ) {
				$role = \get_role( $name );
				if ( ! empty( $role ) ) {
					$role->add_cap( 'copy_posts' );
				}
			}
			// WordPress built the rights of the current user before the roles got the right to copy.
			\wp_get_current_user()->get_role_caps();

			\add_option( 'duplicate_post_show_notice', 1 );
		}
		else {
			\update_option( 'duplicate_post_show_notice', 0 );

			if ( \version_compare( $installed_version, '4.8' ) < 0 && $this->has_role_that_copies_without_editing() ) {
				\update_option( 'duplicate_post_show_permissions_notice', 1 );
			}
		}

		$defaults = $this->plugin_options->get_defaults();
		foreach ( $defaults as $name => $value ) {
			\add_option( $name, $value );
		}

		$taxonomies_blacklist = \get_option( 'duplicate_post_taxonomies_blacklist', [] );
		if ( empty( $taxonomies_blacklist ) ) {
			$taxonomies_blacklist = [];
		}
		elseif ( ! \is_array( $taxonomies_blacklist ) ) {
			$taxonomies_blacklist = [ $taxonomies_blacklist ];
		}
		if ( \in_array( 'post_format', $taxonomies_blacklist, true ) ) {
			\update_option( 'duplicate_post_copyformat', 0 );
			$taxonomies_blacklist = \array_diff( $taxonomies_blacklist, [ 'post_format' ] );
			\update_option( 'duplicate_post_taxonomies_blacklist', $taxonomies_blacklist );
		}

		$meta_blacklist = \explode( ',', \get_option( 'duplicate_post_blacklist' ) );
		$meta_blacklist = \array_map( 'trim', $meta_blacklist );
		if ( \in_array( '_wp_page_template', $meta_blacklist, true ) ) {
			\update_option( 'duplicate_post_copytemplate', 0 );
			$meta_blacklist = \array_diff( $meta_blacklist, [ '_wp_page_template' ] );
		}
		if ( \in_array( '_thumbnail_id', $meta_blacklist, true ) ) {
			\update_option( 'duplicate_post_copythumbnail', 0 );
			$meta_blacklist = \array_diff( $meta_blacklist, [ '_thumbnail_id' ] );
		}
		\update_option( 'duplicate_post_blacklist', \implode( ',', $meta_blacklist ) );

		if ( \version_compare( $installed_version, '4.0.0' ) < 0 ) {
			// Migrate the 'Show links in' options to the new array-based structure.
			$this->migrate_show_links_in_options( $defaults['duplicate_post_show_link_in'] );
		}

		\delete_site_option( 'duplicate_post_version' );
		\update_option( 'duplicate_post_version', $this->get_current_version() );
	}

	/**
	 * Determines if a role is allowed to copy posts and not allowed to edit the posts of other users,
	 * for at least one of the post types that the plugin works on.
	 *
	 * @return bool Whether the site has such a role.
	 */
	private function has_role_that_copies_without_editing() {
		$capabilities = [];
		foreach ( (array) $this->plugin_options->get( 'duplicate_post_types_enabled' ) as $post_type ) {
			$post_type_object = \get_post_type_object( $post_type );
			if ( $post_type_object !== null ) {
				$capabilities[] = $post_type_object->cap->edit_others_posts;
			}
		}

		foreach ( \wp_roles()->roles as $role ) {
			if ( empty( $role['capabilities']['copy_posts'] ) ) {
				continue;
			}
			foreach ( $capabilities as $capability ) {
				if ( empty( $role['capabilities'][ $capability ] ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Runs the upgrade routine for version 4.0 to update the options in the database.
	 *
	 * @param array<string, string> $defaults The default options to fall back on.
	 *
	 * @return void
	 */
	public function migrate_show_links_in_options( $defaults ) {
		$options_to_migrate = [
			'duplicate_post_show_row'         => 'row',
			'duplicate_post_show_adminbar'    => 'adminbar',
			'duplicate_post_show_submitbox'   => 'submitbox',
			'duplicate_post_show_bulkactions' => 'bulkactions',
		];

		$new_options = [];
		foreach ( $options_to_migrate as $old => $new ) {
			$new_options[ $new ] = \get_option( $old, $defaults[ $new ] );

			\delete_option( $old );
		}

		\update_option( 'duplicate_post_show_link_in', $new_options );
	}
}
