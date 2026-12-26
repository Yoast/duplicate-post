<?php

namespace Yoast\WP\Duplicate_Post\Handlers;

/**
 * Duplicate Post handler class for duplication actions.
 *
 * @since 4.0
 *
 * @internal This class is not part of the public surface of the plugin. It can change or go away in any release.
 */
class Handler {

	/**
	 * The bulk actions handler.
	 *
	 * @var Bulk_Handler
	 */
	protected $bulk_handler;

	/**
	 * The link actions handler.
	 *
	 * @var Link_Handler
	 */
	protected $link_handler;

	/**
	 * The save_post action handler.
	 *
	 * @var Save_Post_Handler
	 */
	protected $save_post_handler;

	/**
	 * The link actions handler.
	 *
	 * @var Check_Changes_Handler
	 */
	protected $check_handler;

	/**
	 * The REST API handler.
	 *
	 * @var Rest_API_Handler
	 */
	protected $rest_api_handler;

	/**
	 * Initializes the class.
	 *
	 * @param Bulk_Handler          $bulk_handler      The Bulk_Handler object.
	 * @param Link_Handler          $link_handler      The Link_Handler object.
	 * @param Check_Changes_Handler $check_handler     The Check_Changes_Handler object.
	 * @param Save_Post_Handler     $save_post_handler The Save_Post_Handler object.
	 * @param Rest_API_Handler      $rest_api_handler  The Rest_API_Handler object.
	 */
	public function __construct(
		Bulk_Handler $bulk_handler,
		Link_Handler $link_handler,
		Check_Changes_Handler $check_handler,
		Save_Post_Handler $save_post_handler,
		Rest_API_Handler $rest_api_handler
	) {
		$this->bulk_handler      = $bulk_handler;
		$this->link_handler      = $link_handler;
		$this->check_handler     = $check_handler;
		$this->save_post_handler = $save_post_handler;
		$this->rest_api_handler  = $rest_api_handler;
	}

	/**
	 * Adds hooks to integrate with WordPress.
	 *
	 * @return void
	 */
	public function register_hooks() {
		$this->bulk_handler->register_hooks();
		$this->link_handler->register_hooks();
		$this->check_handler->register_hooks();
		$this->save_post_handler->register_hooks();
		$this->rest_api_handler->register_hooks();
	}
}
