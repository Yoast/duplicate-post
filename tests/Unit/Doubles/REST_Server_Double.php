<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit\Doubles;

/**
 * Stands in for the REST server class of WordPress in the unit tests, where WordPress is not loaded.
 *
 * It keeps the names of the request methods that a route can answer to.
 */
class REST_Server_Double {

	/**
	 * The method of a request that only reads.
	 *
	 * @var string
	 */
	public const READABLE = 'GET';

	/**
	 * The method of a request that creates something.
	 *
	 * @var string
	 */
	public const CREATABLE = 'POST';

	/**
	 * The method of a request that deletes something.
	 *
	 * @var string
	 */
	public const DELETABLE = 'DELETE';
}
