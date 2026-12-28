<?php

namespace Yoast\WP\Duplicate_Post\Routes;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use Yoast\WP\Duplicate_Post\Admin\Plugin_Upgrade;
use Yoast\WP\Duplicate_Post\Copy_Permissions;
use Yoast\WP\Duplicate_Post\Handlers\Rest_API_Handler;
use Yoast\WP\Duplicate_Post\Tasks\Rewrite_Task;

/**
 * The REST route that starts a Rewrite & Republish of a post.
 *
 * @internal This class is not part of the public surface of the plugin. It can change or go away in any release.
 */
class Rewrite_Route {

	/**
	 * The task that starts a rewrite of a post.
	 *
	 * @var Rewrite_Task
	 */
	private $rewrite_task;

	/**
	 * The install step of the plugin.
	 *
	 * @var Plugin_Upgrade
	 */
	private $plugin_upgrade;

	/**
	 * What the user may copy.
	 *
	 * @var Copy_Permissions
	 */
	private $copy_permissions;

	/**
	 * Initializes the class.
	 *
	 * @param Rewrite_Task     $rewrite_task     The task that starts a rewrite of a post.
	 * @param Plugin_Upgrade   $plugin_upgrade   The install step of the plugin.
	 * @param Copy_Permissions $copy_permissions What the user may copy.
	 */
	public function __construct( Rewrite_Task $rewrite_task, Plugin_Upgrade $plugin_upgrade, Copy_Permissions $copy_permissions ) {
		$this->rewrite_task     = $rewrite_task;
		$this->plugin_upgrade   = $plugin_upgrade;
		$this->copy_permissions = $copy_permissions;
	}

	/**
	 * Registers the route.
	 *
	 * @return void
	 */
	public function register_routes() {
		\register_rest_route(
			Rest_API_Handler::REST_NAMESPACE,
			'/rewrite/(?P<post_id>\d+)',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'rewrite_post' ],
				'permission_callback' => [ $this, 'can_rewrite' ],
				'args'                => [
					'post_id' => [
						'description'       => \__( 'The ID of the post to rewrite.', 'duplicate-post' ),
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
	 * Checks that a user is logged in and may copy posts, and brings the plugin up to date on a site where its install step did not run yet.
	 *
	 * The task checks what the user can do with the post.
	 *
	 * @return bool Whether a user is logged in and may copy posts.
	 */
	public function can_rewrite() {
		if ( ! \is_user_logged_in() ) {
			return false;
		}

		$this->plugin_upgrade->upgrade();

		return $this->copy_permissions->can_user_copy();
	}

	/**
	 * Starts a rewrite of the post of the request, and answers with the rewrite copy.
	 *
	 * @param WP_REST_Request $request The request.
	 *
	 * @return WP_REST_Response|WP_Error The rewrite copy that was made, or the reason for a refusal.
	 */
	public function rewrite_post( $request ) {
		$copy = $this->rewrite_task->run( (int) $request->get_param( 'post_id' ) );
		if ( \is_wp_error( $copy ) ) {
			return $copy;
		}

		return new WP_REST_Response( $copy, 201 );
	}
}
