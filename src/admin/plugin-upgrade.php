<?php

namespace Yoast\WP\Duplicate_Post\Admin;

/**
 * Sets up the plugin when it is installed or updated.
 */
class Plugin_Upgrade {

	/**
	 * Returns the version of the plugin that is stored in the database.
	 *
	 * @return string|false The value of the option 'duplicate_post_version', false when the option does not exist.
	 */
	public function get_installed_version() {
		return \get_option( 'duplicate_post_version' );
	}

	/**
	 * Returns the version of the plugin that is running.
	 *
	 * @return string The value of the constant DUPLICATE_POST_CURRENT_VERSION.
	 */
	public function get_current_version() {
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
			\add_option( 'duplicate_post_show_notice', 1 );
		}
		else {
			\update_option( 'duplicate_post_show_notice', 0 );
		}

		$show_links_in_defaults = [
			'row'         => '1',
			'adminbar'    => '1',
			'submitbox'   => '1',
			'bulkactions' => '1',
		];

		\add_option( 'duplicate_post_copytitle', '1' );
		\add_option( 'duplicate_post_copydate', '0' );
		\add_option( 'duplicate_post_copystatus', '0' );
		\add_option( 'duplicate_post_copyslug', '0' );
		\add_option( 'duplicate_post_copyexcerpt', '1' );
		\add_option( 'duplicate_post_copycontent', '1' );
		\add_option( 'duplicate_post_copythumbnail', '1' );
		\add_option( 'duplicate_post_copytemplate', '1' );
		\add_option( 'duplicate_post_copyformat', '1' );
		\add_option( 'duplicate_post_copyauthor', '0' );
		\add_option( 'duplicate_post_copypassword', '0' );
		\add_option( 'duplicate_post_copyattachments', '0' );
		\add_option( 'duplicate_post_copychildren', '0' );
		\add_option( 'duplicate_post_copycomments', '0' );
		\add_option( 'duplicate_post_copymenuorder', '1' );
		\add_option( 'duplicate_post_taxonomies_blacklist', [] );
		\add_option( 'duplicate_post_blacklist', '' );
		\add_option( 'duplicate_post_types_enabled', [ 'post', 'page' ] );
		\add_option( 'duplicate_post_show_original_column', '0' );
		\add_option( 'duplicate_post_show_original_in_post_states', '0' );
		\add_option( 'duplicate_post_show_original_meta_box', '0' );
		\add_option(
			'duplicate_post_show_link',
			[
				'new_draft'         => '1',
				'clone'             => '1',
				'rewrite_republish' => '1',
			],
		);
		\add_option( 'duplicate_post_show_link_in', $show_links_in_defaults );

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
			$this->migrate_show_links_in_options( $show_links_in_defaults );
		}

		\delete_site_option( 'duplicate_post_version' );
		\update_option( 'duplicate_post_version', $this->get_current_version() );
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
