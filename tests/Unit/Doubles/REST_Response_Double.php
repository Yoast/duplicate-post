<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit\Doubles;

/**
 * Stands in for the REST response class of WordPress in the unit tests, where WordPress is not loaded.
 *
 * It keeps the data and the status of an answer, so that a test can check them.
 */
class REST_Response_Double {

	/**
	 * The data of the answer.
	 *
	 * @var mixed
	 */
	private $data;

	/**
	 * The status of the answer.
	 *
	 * @var int
	 */
	private $status;

	/**
	 * Creates the answer.
	 *
	 * @param mixed $data   The data of the answer.
	 * @param int   $status The status of the answer.
	 */
	public function __construct( $data = null, $status = 200 ) {
		$this->data   = $data;
		$this->status = $status;
	}

	/**
	 * Returns the data of the answer.
	 *
	 * @return mixed
	 */
	public function get_data() {
		return $this->data;
	}

	/**
	 * Returns the status of the answer.
	 *
	 * @return int
	 */
	public function get_status() {
		return $this->status;
	}
}
