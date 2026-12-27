<?php

namespace Yoast\WP\Duplicate_Post;

/**
 * The post types that the plugin works on.
 *
 * @internal This class is not part of the public surface of the plugin. It can change or go away in any release.
 */
class Post_Types {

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
	 * Returns the array of the enabled post types.
	 *
	 * @return array<string> The array of post types.
	 */
	public function get_enabled() {
		$enabled_post_types = $this->plugin_options->get( 'duplicate_post_types_enabled' );
		if ( ! \is_array( $enabled_post_types ) ) {
			$enabled_post_types = [ $enabled_post_types ];
		}

		if ( $this->is_woocommerce_active() ) {
			$enabled_post_types = \array_diff( $enabled_post_types, [ 'product' ] );
		}

		/**
		 * Filters the list of post types for which the plugin is enabled.
		 *
		 * @param array<string> $enabled_post_types The array of post type names for which the plugin is enabled.
		 *
		 * @return array<string> The filtered array of post types names.
		 */
		return \apply_filters( 'duplicate_post_enabled_post_types', $enabled_post_types );
	}

	/**
	 * Determines whether WooCommerce is active, on this site or for the whole network.
	 *
	 * This must work on the front end too, where is_plugin_active() of WordPress is not loaded.
	 *
	 * @return bool Whether WooCommerce is active.
	 */
	public function is_woocommerce_active() {
		$plugin = 'woocommerce/woocommerce.php';

		if ( \in_array( $plugin, (array) \get_option( 'active_plugins', [] ), true ) ) {
			return true;
		}

		if ( ! \is_multisite() ) {
			return false;
		}

		$plugins = \get_site_option( 'active_sitewide_plugins' );
		return isset( $plugins[ $plugin ] );
	}

	/**
	 * Determines if post type is enabled to be copied.
	 *
	 * @param string $post_type The post type to check.
	 *
	 * @return bool Whether the post type is enabled to be copied.
	 */
	public function is_enabled( $post_type ) {
		return \in_array( $post_type, $this->get_enabled(), true );
	}
}
