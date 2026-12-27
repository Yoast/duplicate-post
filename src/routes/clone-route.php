<?php

namespace Yoast\WP\Duplicate_Post\Routes;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use Yoast\WP\Duplicate_Post\Admin\Plugin_Upgrade;
use Yoast\WP\Duplicate_Post\Copy_Permissions;
use Yoast\WP\Duplicate_Post\Handlers\Rest_API_Handler;
use Yoast\WP\Duplicate_Post\Tasks\Clone_Task;

/**
 * The REST route that makes a copy of a post.
 *
 * @internal This class is not part of the public surface of the plugin. It can change or go away in any release.
 */
class Clone_Route {

	/**
	 * The task that makes a copy of a post.
	 *
	 * @var Clone_Task
	 */
	private $clone_task;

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
	 * @param Clone_Task       $clone_task       The task that makes a copy of a post.
	 * @param Plugin_Upgrade   $plugin_upgrade   The install step of the plugin.
	 * @param Copy_Permissions $copy_permissions What the user may copy.
	 */
	public function __construct( Clone_Task $clone_task, Plugin_Upgrade $plugin_upgrade, Copy_Permissions $copy_permissions ) {
		$this->clone_task       = $clone_task;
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
			'/clone/(?P<post_id>\d+)',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'clone_post' ],
				'permission_callback' => [ $this, 'can_clone' ],
				'args'                => \array_merge(
					[
						'post_id' => [
							'description'       => \__( 'The ID of the post to copy.', 'duplicate-post' ),
							'type'              => 'integer',
							'required'          => true,
							'validate_callback' => static function ( $param ) {
								return \rest_is_integer( $param ) && (int) $param > 0;
							},
							'sanitize_callback' => 'absint',
						],
						'draft'   => [
							'description' => \__( 'Whether the copy is a draft, whatever the settings of the site say about the status.', 'duplicate-post' ),
							'type'        => 'boolean',
						],
					],
					$this->clone_task->get_choices(),
				),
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
	public function can_clone() {
		if ( ! \is_user_logged_in() ) {
			return false;
		}

		$this->plugin_upgrade->upgrade();

		return $this->copy_permissions->can_user_copy();
	}

	/**
	 * Makes a copy of the post of the request, and answers with it.
	 *
	 * @param WP_REST_Request $request The request.
	 *
	 * @return WP_REST_Response|WP_Error The copy that was made, or the reason for a refusal.
	 */
	public function clone_post( $request ) {
		$choices = [];
		foreach ( \array_keys( $this->clone_task->get_choices() ) as $name ) {
			if ( $request->has_param( $name ) ) {
				$choices[ $name ] = $request->get_param( $name );
			}
		}

		$copy = $this->clone_task->run( (int) $request->get_param( 'post_id' ), (bool) $request->get_param( 'draft' ), $choices );
		if ( \is_wp_error( $copy ) ) {
			return $copy;
		}

		return new WP_REST_Response( $copy, 201 );
	}
}
