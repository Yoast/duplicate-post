<?php

namespace Yoast\WP\Duplicate_Post;

use Yoast\WP\Duplicate_Post\Admin\Options_Page;
use Yoast\WP\Duplicate_Post\Handlers\Handler;
use Yoast\WP\Duplicate_Post\UI\User_Interface;
use Yoast\WP\Duplicate_Post\Watchers\Watchers;

/**
 * Duplicate Post main class.
 *
 * @since 4.0
 *
 * @internal This class is not part of the public surface of the plugin. It can change or go away in any release.
 */
class Duplicate_Post {

	/**
	 * User_Interface object.
	 *
	 * @var User_Interface
	 */
	protected $user_interface;

	/**
	 * Handler object.
	 *
	 * @var Handler
	 */
	protected $handler;

	/**
	 * Watchers object.
	 *
	 * @var Watchers
	 */
	protected $watchers;

	/**
	 * Post_Republisher object.
	 *
	 * @var Post_Republisher
	 */
	protected $post_republisher;

	/**
	 * Revisions_Migrator object.
	 *
	 * @var Revisions_Migrator
	 */
	protected $revisions_migrator;

	/**
	 * Options_Page object.
	 *
	 * @var Options_Page
	 */
	protected $options_page;

	/**
	 * Initializes the main class.
	 *
	 * @param User_Interface     $user_interface     The User_Interface object.
	 * @param Handler            $handler            The Handler object.
	 * @param Watchers           $watchers           The Watchers object.
	 * @param Post_Republisher   $post_republisher   The Post_Republisher object.
	 * @param Revisions_Migrator $revisions_migrator The Revisions_Migrator object.
	 * @param Options_Page       $options_page       The Options_Page object.
	 */
	public function __construct(
		User_Interface $user_interface,
		Handler $handler,
		Watchers $watchers,
		Post_Republisher $post_republisher,
		Revisions_Migrator $revisions_migrator,
		Options_Page $options_page
	) {
		$this->user_interface     = $user_interface;
		$this->handler            = $handler;
		$this->watchers           = $watchers;
		$this->post_republisher   = $post_republisher;
		$this->revisions_migrator = $revisions_migrator;
		$this->options_page       = $options_page;
	}

	/**
	 * Adds hooks to integrate with WordPress.
	 *
	 * @return void
	 */
	public function register_hooks() {
		$this->options_page->register_hooks();

		$this->user_interface->register_hooks();
		$this->handler->register_hooks();
		$this->watchers->register_hooks();
		$this->post_republisher->register_hooks();
		$this->revisions_migrator->register_hooks();
	}
}
