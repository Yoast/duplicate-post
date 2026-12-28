<?php

namespace Yoast\WP\Duplicate_Post;

use Closure;
use InvalidArgumentException;

/**
 * Creates the objects of the plugin and hands them out.
 *
 * Every object is created once, by the recipe that was set for its identifier, the first time it is asked for.
 *
 * @internal This class is not part of the public surface of the plugin. It can change or go away in any release.
 */
class Container {

	/**
	 * The recipes that create the objects, by identifier.
	 *
	 * @var array<string, Closure>
	 */
	private $recipes = [];

	/**
	 * The objects that were created, by identifier.
	 *
	 * @var array<string, object>
	 */
	private $objects = [];

	/**
	 * Sets the recipe that creates an object.
	 *
	 * @param string  $id     The identifier of the object: the name of its class.
	 * @param Closure $recipe The function that creates the object. It receives the container.
	 *
	 * @return void
	 */
	public function set( $id, Closure $recipe ) {
		$this->recipes[ $id ] = $recipe;
		unset( $this->objects[ $id ] );
	}

	/**
	 * Tells whether a recipe was set for an identifier.
	 *
	 * @param string $id The identifier of the object.
	 *
	 * @return bool Whether the container can hand out the object.
	 */
	private function has( $id ) {
		return isset( $this->recipes[ $id ] );
	}

	/**
	 * Hands out an object, and creates it first when it does not exist.
	 *
	 * @param string $id The identifier of the object.
	 *
	 * @return object The object.
	 *
	 * @throws InvalidArgumentException When no recipe was set for the identifier.
	 */
	public function get( $id ) {
		if ( ! isset( $this->objects[ $id ] ) ) {
			if ( ! $this->has( $id ) ) {
				throw new InvalidArgumentException(
					\sprintf( 'The container has no recipe for "%s".', \esc_html( $id ) ),
				);
			}

			$this->objects[ $id ] = $this->recipes[ $id ]( $this );
		}

		return $this->objects[ $id ];
	}
}
