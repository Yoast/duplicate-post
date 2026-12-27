<?php

namespace Yoast\WP\Duplicate_Post\Watchers;

/**
 * Duplicate Post user interface.
 *
 * @internal This class is not part of the public surface of the plugin. It can change or go away in any release.
 */
class Watchers {

	/**
	 * Holds the original post watcher.
	 *
	 * @var Original_Post_Watcher
	 */
	protected $original_post_watcher;

	/**
	 * Holds the copied post watcher.
	 *
	 * @var Copied_Post_Watcher
	 */
	protected $copied_post_watcher;

	/**
	 * Holds the bulk actions watcher.
	 *
	 * @var Bulk_Actions_Watcher
	 */
	protected $bulk_actions_watcher;

	/**
	 * Holds the link actions watcher.
	 *
	 * @var Link_Actions_Watcher
	 */
	protected $link_actions_watcher;

	/**
	 * Holds the republished post watcher.
	 *
	 * @var Republished_Post_Watcher
	 */
	protected $republished_post_watcher;

	/**
	 * Initializes the class.
	 *
	 * @param Copied_Post_Watcher      $copied_post_watcher      The Copied_Post_Watcher object.
	 * @param Original_Post_Watcher    $original_post_watcher    The Original_Post_Watcher object.
	 * @param Bulk_Actions_Watcher     $bulk_actions_watcher     The Bulk_Actions_Watcher object.
	 * @param Link_Actions_Watcher     $link_actions_watcher     The Link_Actions_Watcher object.
	 * @param Republished_Post_Watcher $republished_post_watcher The Republished_Post_Watcher object.
	 */
	public function __construct(
		Copied_Post_Watcher $copied_post_watcher,
		Original_Post_Watcher $original_post_watcher,
		Bulk_Actions_Watcher $bulk_actions_watcher,
		Link_Actions_Watcher $link_actions_watcher,
		Republished_Post_Watcher $republished_post_watcher
	) {
		$this->copied_post_watcher      = $copied_post_watcher;
		$this->original_post_watcher    = $original_post_watcher;
		$this->bulk_actions_watcher     = $bulk_actions_watcher;
		$this->link_actions_watcher     = $link_actions_watcher;
		$this->republished_post_watcher = $republished_post_watcher;
	}

	/**
	 * Adds hooks to integrate with WordPress.
	 *
	 * @return void
	 */
	public function register_hooks() {
		$this->copied_post_watcher->register_hooks();
		$this->original_post_watcher->register_hooks();
		$this->bulk_actions_watcher->register_hooks();
		$this->link_actions_watcher->register_hooks();
		$this->republished_post_watcher->register_hooks();
	}
}
