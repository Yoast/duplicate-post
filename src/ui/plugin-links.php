<?php

namespace Yoast\WP\Duplicate_Post\UI;

/**
 * Adds the links of the plugin to its entry in the Plugins list.
 *
 * @internal This class is not part of the public surface of the plugin. It can change or go away in any release.
 */
class Plugin_Links {

	/**
	 * Adds hooks to integrate with WordPress.
	 *
	 * @return void
	 */
	public function register_hooks() {
		\add_filter( 'plugin_action_links_' . \plugin_basename( \DUPLICATE_POST_FILE ), [ $this, 'add_settings_link' ] );
		\add_filter( 'plugin_row_meta', [ $this, 'add_documentation_link' ], 10, 2 );
	}

	/**
	 * Adds the 'Settings' link to the action links of the plugin.
	 *
	 * @param array<string, string> $actions An array of plugin action links.
	 *
	 * @return array<string, string> The action links, with the 'Settings' link first.
	 */
	public function add_settings_link( $actions ) {
		$settings_action = [
			'settings' => \sprintf(
				'<a href="%1$s" %2$s>%3$s</a>',
				\menu_page_url( 'duplicatepost', false ),
				/* translators: Hidden accessibility text. */
				'aria-label="' . \__( 'Settings for Duplicate Post', 'duplicate-post' ) . '"',
				\esc_html__( 'Settings', 'duplicate-post' ),
			),
		];

		$actions = ( $settings_action + $actions );
		return $actions;
	}

	/**
	 * Adds the 'Documentation' link to the row of the plugin.
	 *
	 * @param array<string> $links The links array.
	 * @param string        $file  The file name.
	 *
	 * @return array<string> The links array.
	 */
	public function add_documentation_link( $links, $file ) {
		if ( \plugin_basename( \DUPLICATE_POST_FILE ) === $file ) {
			$links[] = '<a href="https://yoa.st/4jr">' . \esc_html__( 'Documentation', 'duplicate-post' ) . '</a>';
		}
		return $links;
	}
}
