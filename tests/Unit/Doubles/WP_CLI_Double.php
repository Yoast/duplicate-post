<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit\Doubles;

use RuntimeException;

/**
 * Stands in for the main class of WP-CLI in the unit tests, where WP-CLI is not loaded.
 *
 * WP-CLI prints an error and ends the process. The stand-in keeps the message, so that a test can check it,
 * and stops the command with an exception. It also keeps what a command prints when it did its work.
 */
class WP_CLI_Double {

	/**
	 * The messages of the errors since the last reset.
	 *
	 * @var array<int, string>
	 */
	public static $errors = [];

	/**
	 * What was printed since the last reset, apart from errors: the name of the method of WP-CLI and the text.
	 *
	 * @var array<int, array<string>>
	 */
	public static $printed = [];

	/**
	 * Stops the command with an error.
	 *
	 * @param string $message The message of the error.
	 *
	 * @return void
	 *
	 * @throws RuntimeException Always.
	 */
	public static function error( $message ) {
		self::$errors[] = $message;

		throw new RuntimeException( 'WP-CLI stopped the command with an error.' );
	}

	/**
	 * Prints a message with the word "Success" before it.
	 *
	 * @param string $message The message.
	 *
	 * @return void
	 */
	public static function success( $message ) {
		self::$printed[] = [ 'success', $message ];
	}

	/**
	 * Prints a text as it is.
	 *
	 * @param string $message The text.
	 *
	 * @return void
	 */
	public static function line( $message = '' ) {
		self::$printed[] = [ 'line', (string) $message ];
	}

	/**
	 * Prints a text, unless WP-CLI runs with the option "--quiet".
	 *
	 * @param string $message The text.
	 *
	 * @return void
	 */
	public static function log( $message ) {
		self::$printed[] = [ 'log', $message ];
	}

	/**
	 * Prints a message with the word "Warning" before it. The command goes on.
	 *
	 * @param string $message The message.
	 *
	 * @return void
	 */
	public static function warning( $message ) {
		self::$printed[] = [ 'warning', $message ];
	}
}
