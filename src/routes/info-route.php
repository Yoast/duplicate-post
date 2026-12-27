<?php

namespace Yoast\WP\Duplicate_Post\Routes;

use WP_Error;
use WP_REST_Request;
use WP_REST_Server;
use Yoast\WP\Duplicate_Post\Admin\Plugin_Upgrade;
use Yoast\WP\Duplicate_Post\Handlers\Rest_API_Handler;
use Yoast\WP\Duplicate_Post\Tasks\Info_Task;

/**
 * The REST route that tells whether a post is a copy.
 *
 * @internal This class is not part of the public surface of the plugin. It can change or go away in any release.
 */
class Info_Route {

	/**
	 * The task that tells whether a post is a copy.
	 *
	 * @var Info_Task
	 */
	private $info_task;

	/**
	 * The install step of the plugin.
	 *
	 * @var Plugin_Upgrade
	 */
	private $plugin_upgrade;

	/**
	 * Initializes the class.
	 *
	 * @param Info_Task      $info_task      The task that tells whether a post is a copy.
	 * @param Plugin_Upgrade $plugin_upgrade The install step of the plugin.
	 */
	public function __construct( Info_Task $info_task, Plugin_Upgrade $plugin_upgrade ) {
		$this->info_task      = $info_task;
		$this->plugin_upgrade = $plugin_upgrade;
	}

	/**
	 * Registers the route.
	 *
	 * @return void
	 */
	public function register_routes() {
		\register_rest_route(
			Rest_API_Handler::REST_NAMESPACE,
			'/info/(?P<post_id>\d+)',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_info' ],
				'permission_callback' => [ $this, 'can_get_info' ],
				'args'                => [
					'post_id' => [
						'description'       => \__( 'The ID of the post.', 'duplicate-post' ),
						'type'              => 'integer',
						'required'          => true,
						'validate_callback' => static function ( $param ) {
							return \rest_is_integer( $param ) && (int) $param > 0;
						},
						'sanitize_callback' => 'absint',
					],
				],
			],
		);
	}

	/**
	 * Checks that a user is logged in, and brings the plugin up to date on a site where its install step did not run yet.
	 *
	 * The task checks what the user can do with the post.
	 *
	 * @return bool Whether a user is logged in.
	 */
	public function can_get_info() {
		if ( ! \is_user_logged_in() ) {
			return false;
		}

		$this->plugin_upgrade->upgrade();

		return true;
	}

	/**
	 * Answers with the copy information of the post of the request.
	 *
	 * @param WP_REST_Request $request The request.
	 *
	 * @return array<string, int|string|bool|array<string, int|string|bool|null>|null>|WP_Error The information, or the reason for a refusal.
	 */
	public function get_info( $request ) {
		return $this->info_task->run( (int) $request->get_param( 'post_id' ) );
	}
}
