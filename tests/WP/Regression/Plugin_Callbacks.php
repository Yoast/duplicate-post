<?php

namespace Yoast\WP\Duplicate_Post\Tests\WP\Regression;

use Closure;
use ReflectionClass;
use ReflectionFunction;

/**
 * Tells the functions the plugin attached to WordPress apart from those of other code.
 *
 * A function belongs to the plugin when it is defined in a file of the plugin, outside
 * the `vendor` and `tests` folders. The tests never name a class or a function of the
 * plugin for this, so they keep working when code moves from one file or class to another.
 */
trait Plugin_Callbacks {

	/**
	 * Gets the name of a function attached to a hook, when it is a function of the plugin with a name of its own.
	 *
	 * Other code can detach such a function by its name.
	 *
	 * @param callable $callback The attached function.
	 *
	 * @return string|null The name, or null for anything else.
	 */
	protected function get_name_of_plugin_function( $callback ) {
		if ( ! \is_string( $callback ) || \strpos( $callback, '::' ) !== false || ! \function_exists( $callback ) ) {
			return null;
		}

		return ( $this->is_plugin_file( ( new ReflectionFunction( $callback ) )->getFileName() ) ) ? $callback : null;
	}

	/**
	 * Checks whether a function attached to a hook is code of the plugin without a function name of its own.
	 *
	 * That is a method of an object, a method of a class, or a function without a name.
	 * Other code cannot reach these.
	 *
	 * @param callable $callback The attached function.
	 *
	 * @return bool
	 */
	protected function is_plugin_code_without_a_name( $callback ) {
		if ( \is_string( $callback ) && \strpos( $callback, '::' ) === false ) {
			return false;
		}

		return $this->is_plugin_file( $this->get_file_of_callback( $callback ) );
	}

	/**
	 * Finds the file in which a function without a name of its own is defined.
	 *
	 * @param callable $callback A function without a name, a method of an object or a method of a class.
	 *
	 * @return string|false The path of the file, or false when it cannot be found.
	 */
	private function get_file_of_callback( $callback ) {
		if ( $callback instanceof Closure ) {
			return ( new ReflectionFunction( $callback ) )->getFileName();
		}

		if ( \is_string( $callback ) ) {
			$callback = \explode( '::', $callback, 2 );
		}

		$class = ( \is_array( $callback ) ) ? $callback[0] : $callback;
		$class = ( \is_object( $class ) ) ? \get_class( $class ) : $class;

		return ( \is_string( $class ) && \class_exists( $class ) ) ? ( new ReflectionClass( $class ) )->getFileName() : false;
	}

	/**
	 * Checks whether a file belongs to the code of the plugin.
	 *
	 * @param string|false $file The path of the file.
	 *
	 * @return bool
	 */
	protected function is_plugin_file( $file ) {
		if ( ! \is_string( $file ) ) {
			return false;
		}

		$path = $this->get_relative_path( $file );

		return $path !== null && \strpos( $path, 'vendor/' ) !== 0 && \strpos( $path, 'tests/' ) !== 0;
	}

	/**
	 * Gets the path of a file inside the folder of the plugin.
	 *
	 * @param string $file The path of the file.
	 *
	 * @return string|null The path, or null for a file outside the folder of the plugin.
	 */
	protected function get_relative_path( $file ) {
		$root = \wp_normalize_path( \DUPLICATE_POST_PATH );
		$file = \wp_normalize_path( $file );

		return ( \strpos( $file, $root ) === 0 ) ? \substr( $file, \strlen( $root ) ) : null;
	}
}
