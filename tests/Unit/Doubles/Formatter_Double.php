<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit\Doubles;

/**
 * Stands in for the class of WP-CLI that prints an item, in the unit tests, where WP-CLI is not loaded.
 *
 * It keeps what it is asked to print, so that a test can check it.
 */
class Formatter_Double {

	/**
	 * What was printed since the last reset: for each item, the arguments, the fields and the item itself.
	 *
	 * @var array<int, array<string, array<string|int, mixed>>>
	 */
	public static $printed = [];

	/**
	 * The named arguments of the command.
	 *
	 * @var array<string, string>
	 */
	private $assoc_args;

	/**
	 * The names of the fields to print.
	 *
	 * @var array<int, string>
	 */
	private $fields;

	/**
	 * Creates the object.
	 *
	 * @param array<string, string> $assoc_args The named arguments of the command.
	 * @param array<int, string>    $fields     The names of the fields to print.
	 */
	public function __construct( &$assoc_args, $fields = null ) {
		$this->assoc_args = $assoc_args;
		$this->fields     = $fields;
	}

	/**
	 * Keeps an item in place of printing it.
	 *
	 * @param array<string, mixed> $item The item.
	 *
	 * @return void
	 */
	public function display_item( $item ) {
		self::$printed[] = [
			'arguments' => $this->assoc_args,
			'fields'    => $this->fields,
			'item'      => $item,
		];
	}
}
