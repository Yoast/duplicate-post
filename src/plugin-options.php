<?php

namespace Yoast\WP\Duplicate_Post;

/**
 * Represents the options of the plugin.
 */
class Plugin_Options {

	/**
	 * Returns the value of an option.
	 *
	 * @param string                                    $name          The name of the option.
	 * @param string|int|bool|array<int|string, string> $default_value The value to return when the option does not exist.
	 *
	 * @return string|int|bool|array<int|string, string> The value of the option.
	 */
	public function get( $name, $default_value = false ) {
		return \get_option( $name, $default_value );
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
