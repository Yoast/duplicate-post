<?php

namespace Yoast\WP\Duplicate_Post;

use Yoast\WP\Duplicate_Post\Admin\Options_Page;
use Yoast\WP\Duplicate_Post\Admin\Plugin_Upgrade;
use Yoast\WP\Duplicate_Post\Compat\Legacy_Copy_Hooks;
use Yoast\WP\Duplicate_Post\Handlers\Handler;
use Yoast\WP\Duplicate_Post\UI\Plugin_Links;
use Yoast\WP\Duplicate_Post\UI\User_Interface;
use Yoast\WP\Duplicate_Post\UI\Welcome_Notice;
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
	 * Plugin_Upgrade object.
	 *
	 * @var Plugin_Upgrade
	 */
	protected $plugin_upgrade;

	/**
	 * Welcome_Notice object.
	 *
	 * @var Welcome_Notice
	 */
	protected $welcome_notice;

	/**
	 * Legacy_Copy_Hooks object.
	 *
	 * @var Legacy_Copy_Hooks
	 */
	protected $legacy_copy_hooks;

	/**
	 * Plugin_Links object.
	 *
	 * @var Plugin_Links
	 */
	protected $plugin_links;

	/**
	 * Initializes the main class.
	 *
	 * @param User_Interface     $user_interface     The User_Interface object.
	 * @param Handler            $handler            The Handler object.
	 * @param Watchers           $watchers           The Watchers object.
	 * @param Post_Republisher   $post_republisher   The Post_Republisher object.
	 * @param Revisions_Migrator $revisions_migrator The Revisions_Migrator object.
	 * @param Options_Page       $options_page       The Options_Page object.
	 * @param Plugin_Upgrade     $plugin_upgrade     The Plugin_Upgrade object.
	 * @param Welcome_Notice     $welcome_notice     The Welcome_Notice object.
	 * @param Legacy_Copy_Hooks  $legacy_copy_hooks  The Legacy_Copy_Hooks object.
	 * @param Plugin_Links       $plugin_links       The Plugin_Links object.
	 */
	public function __construct(
		User_Interface $user_interface,
		Handler $handler,
		Watchers $watchers,
		Post_Republisher $post_republisher,
		Revisions_Migrator $revisions_migrator,
		Options_Page $options_page,
		Plugin_Upgrade $plugin_upgrade,
		Welcome_Notice $welcome_notice,
		Legacy_Copy_Hooks $legacy_copy_hooks,
		Plugin_Links $plugin_links
	) {
		$this->user_interface     = $user_interface;
		$this->handler            = $handler;
		$this->watchers           = $watchers;
		$this->post_republisher   = $post_republisher;
		$this->revisions_migrator = $revisions_migrator;
		$this->options_page       = $options_page;
		$this->plugin_upgrade     = $plugin_upgrade;
		$this->welcome_notice     = $welcome_notice;
		$this->legacy_copy_hooks  = $legacy_copy_hooks;
		$this->plugin_links       = $plugin_links;
	}

	/**
	 * Adds hooks to integrate with WordPress.
	 *
	 * @return void
	 */
	public function register_hooks() {
		$this->options_page->register_hooks();

		if ( \is_admin() ) {
			\add_action( 'admin_init', [ $this, 'register_admin_hooks' ] );
		}

		$this->user_interface->register_hooks();
		$this->handler->register_hooks();
		$this->watchers->register_hooks();
		$this->post_republisher->register_hooks();
		$this->revisions_migrator->register_hooks();
	}

	/**
	 * Runs the update routine and adds the hooks that are only needed in wp-admin.
	 *
	 * @return void
	 */
	public function register_admin_hooks() {
		$this->plugin_upgrade->upgrade();
		$this->welcome_notice->register_hooks();
		$this->legacy_copy_hooks->register_hooks();
		$this->plugin_links->register_hooks();
	}
}
