<?php

namespace Yoast\WP\Duplicate_Post\Tests\WP\Doubles;

/**
 * Stands in for the cache of WPML, and writes down which groups were emptied.
 */
final class WPML_Cache_Double {

	/**
	 * The groups that were emptied, in order.
	 *
	 * @var array<int, string>
	 */
	public static $emptied_groups = [];

	/**
	 * The group of this cache.
	 *
	 * @var string
	 */
	private $group;

	/**
	 * Makes the cache of a group.
	 *
	 * @param string $group The group.
	 */
	public function __construct( $group = '' ) {
		$this->group = $group;
	}

	/**
	 * Empties the cache of the group.
	 *
	 * @return void
	 */
	public function flush_group_cache() {
		self::$emptied_groups[] = $this->group;
	}
}
