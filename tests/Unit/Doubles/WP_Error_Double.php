<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit\Doubles;

/**
 * Stands in for the error class of WordPress in the unit tests, where WordPress is not loaded.
 *
 * It keeps the code, the message and the data of an error, so that a test can check them.
 */
class WP_Error_Double {

	/**
	 * The code of the error.
	 *
	 * @var string
	 */
	private $code;

	/**
	 * The message of the error.
	 *
	 * @var string
	 */
	private $message;

	/**
	 * The data of the error.
	 *
	 * @var mixed
	 */
	private $data;

	/**
	 * Creates the error.
	 *
	 * @param string $code    The code of the error.
	 * @param string $message The message of the error.
	 * @param mixed  $data    The data of the error.
	 */
	public function __construct( $code = '', $message = '', $data = '' ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}

	/**
	 * Returns the code of the error.
	 *
	 * @return string
	 */
	public function get_error_code() {
		return $this->code;
	}

	/**
	 * Returns the message of the error.
	 *
	 * @return string
	 */
	public function get_error_message() {
		return $this->message;
	}

	/**
	 * Gives the error other data.
	 *
	 * @param mixed $data The data of the error.
	 *
	 * @return void
	 */
	public function add_data( $data ) {
		$this->data = $data;
	}

	/**
	 * Returns the data of the error.
	 *
	 * @return mixed
	 */
	public function get_error_data() {
		return $this->data;
	}
}
