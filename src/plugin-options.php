<?php

namespace Yoast\WP\Duplicate_Post;

/**
 * Represents the options of the plugin.
 *
 * @internal This class is not part of the public surface of the plugin. It can change or go away in any release.
 */
class Plugin_Options {

	/**
	 * The values that the options get when the plugin is installed.
	 *
	 * @var array<string, string|array<int|string, string>>
	 */
	private const DEFAULTS = [
		'duplicate_post_copytitle'                    => '1',
		'duplicate_post_copydate'                     => '0',
		'duplicate_post_copystatus'                   => '0',
		'duplicate_post_copyslug'                     => '0',
		'duplicate_post_copyexcerpt'                  => '1',
		'duplicate_post_copycontent'                  => '1',
		'duplicate_post_copythumbnail'                => '1',
		'duplicate_post_copytemplate'                 => '1',
		'duplicate_post_copyformat'                   => '1',
		'duplicate_post_copyauthor'                   => '0',
		'duplicate_post_copypassword'                 => '0',
		'duplicate_post_copyattachments'              => '0',
		'duplicate_post_copychildren'                 => '0',
		'duplicate_post_copycomments'                 => '0',
		'duplicate_post_copymenuorder'                => '1',
		'duplicate_post_title_prefix'                 => '',
		'duplicate_post_title_suffix'                 => '',
		'duplicate_post_increase_menu_order_by'       => '',
		'duplicate_post_taxonomies_blacklist'         => [],
		'duplicate_post_blacklist'                    => '',
		'duplicate_post_types_enabled'                => [ 'post', 'page' ],
		'duplicate_post_show_original_column'         => '0',
		'duplicate_post_show_original_in_post_states' => '0',
		'duplicate_post_show_original_meta_box'       => '0',
		'duplicate_post_preserve_date_on_scheduled_republish' => '0',
		'duplicate_post_show_link'                    => [
			'new_draft'         => '1',
			'clone'             => '1',
			'rewrite_republish' => '1',
		],
		'duplicate_post_show_link_in'                 => [
			'row'         => '1',
			'adminbar'    => '1',
			'submitbox'   => '1',
			'bulkactions' => '1',
		],
	];

	/**
	 * Returns the values that the options get when the plugin is installed.
	 *
	 * @return array<string, string|array<int|string, string>> The values, by the name of the option.
	 */
	public function get_defaults() {
		return self::DEFAULTS;
	}

	/**
	 * Returns the value of an option.
	 *
	 * An option that does not exist has the value that it gets when the plugin is installed.
	 *
	 * @param string $name The name of the option.
	 *
	 * @return string|int|bool|array<int|string, string> The value of the option, false when it does not exist and has no value at install.
	 */
	public function get( $name ) {
		return \get_option( $name, ( self::DEFAULTS[ $name ] ?? false ) );
	}

	/**
	 * Returns one entry of an option that is stored as a list.
	 *
	 * @param string $name The name of the option.
	 * @param string $key  The key of the entry.
	 *
	 * @return string|int|bool|array<int|string, string> The entry, an empty string when the list has no such entry, the whole value when it is not a list.
	 */
	public function get_key( $name, $key ) {
		$value = $this->get( $name );

		if ( ! \is_array( $value ) || empty( $key ) ) {
			return $value;
		}

		if ( ! \array_key_exists( $key, $value ) ) {
			return '';
		}

		return $value[ $key ];
	}
}
