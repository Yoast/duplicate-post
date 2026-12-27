<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit\Doubles;

use RuntimeException;

/**
 * Stands in for the main class of WP-CLI in the unit tests, where WP-CLI is not loaded.
 *
 * WP-CLI prints an error and ends the process. The stand-in keeps the message, so that a test can check it,
 * and stops the command with an exception.
 */
class WP_CLI_Double {

	/**
	 * The messages of the errors since the last reset.
	 *
	 * @var array<int, string>
	 */
	public static $errors = [];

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
}
