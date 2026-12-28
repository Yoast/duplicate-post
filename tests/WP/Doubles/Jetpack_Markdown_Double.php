<?php

namespace Yoast\WP\Duplicate_Post\Tests\WP\Doubles;

/**
 * Stands in for the Markdown module of Jetpack, and remembers whether it is switched on.
 */
final class Jetpack_Markdown_Double {

	/**
	 * Whether Markdown is switched on for posts.
	 *
	 * @var bool
	 */
	public static $is_on = true;

	/**
	 * The one object of this class.
	 *
	 * @var self|null
	 */
	private static $instance;

	/**
	 * Makes this class answer to the name of the class in Jetpack.
	 *
	 * @return void
	 */
	public static function take_the_place_of_jetpack() {
		\class_alias( self::class, 'WPCom_Markdown' );
	}

	/**
	 * Hands back the one object of this class.
	 *
	 * @return self
	 */
	public static function get_instance() {
		self::$instance ??= new self();

		return self::$instance;
	}

	/**
	 * Switches Markdown off for posts.
	 *
	 * @return void
	 */
	public function unload_markdown_for_posts() {
		self::$is_on = false;
	}

	/**
	 * Switches Markdown on for posts.
	 *
	 * @return void
	 */
	public function load_markdown_for_posts() {
		self::$is_on = true;
	}
}
