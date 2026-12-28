<?php

namespace Yoast\WP\Duplicate_Post\Abilities\User_Interface;

use WP_Error;
use Yoast\WP\Duplicate_Post\Admin\Plugin_Upgrade;
use Yoast\WP\Duplicate_Post\Copy_Permissions;
use Yoast\WP\Duplicate_Post\Tasks\Rewrite_Task;

/**
 * The ability that starts a Rewrite & Republish of a post.
 *
 * @internal This class is not part of the public surface of the plugin. It can change or go away in any release.
 */
class Rewrite_Ability {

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
	 * Returns the name of the ability.
	 *
	 * @return string The name.
	 */
	public function get_name() {
		return 'duplicate-post/rewrite';
	}

	/**
	 * Returns the arguments to register the ability with.
	 *
	 * @return array<string, string|array<string|int, string|bool|object|array>> The arguments.
	 */
	public function get_args() {
		return [
			'label'               => \__( 'Start a Rewrite & Republish', 'duplicate-post' ),
			'description'         => \__( 'Starts a Rewrite & Republish of a published post: makes a rewrite copy, a draft with the content of the post, that can be changed while the post stays as it is. When the rewrite copy is saved with the status "publish", its content replaces the post, and the post can be rewritten again. A post can have one rewrite copy at a time. This plugin has no ability that changes or publishes the rewrite copy: that is done in the editor of WordPress, or with another tool that saves posts.', 'duplicate-post' ),
			'category'            => Abilities_Integration::CATEGORY,
			'input_schema'        => [
				'type'                 => 'object',
				'properties'           => [
					'post_id' => [
						'type'        => 'integer',
						'minimum'     => 1,
						'description' => \__( 'The ID of the post to rewrite.', 'duplicate-post' ),
					],
				],
				'required'             => [ 'post_id' ],
				'additionalProperties' => false,
			],
			'output_schema'       => [
				'type'                 => 'object',
				'properties'           => [
					'id'          => [
						'type'        => 'integer',
						'description' => \__( 'The ID of the rewrite copy.', 'duplicate-post' ),
					],
					'original_id' => [
						'type'        => 'integer',
						'description' => \__( 'The ID of the post that is being rewritten.', 'duplicate-post' ),
					],
					'status'      => [
						'type'        => 'string',
						'description' => \__( 'The status of the rewrite copy.', 'duplicate-post' ),
					],
					'edit_link'   => [
						'type'        => [ 'string', 'null' ],
						'description' => \__( 'The link to edit the rewrite copy. Null when WordPress has no edit link for the user.', 'duplicate-post' ),
					],
				],
				'required'             => [ 'id', 'original_id', 'status', 'edit_link' ],
				'additionalProperties' => false,
			],
			'execute_callback'    => [ $this, 'run' ],
			'permission_callback' => [ $this, 'can_run' ],
			'meta'                => [
				'annotations'  => [
					'readonly'    => false,
					'destructive' => false,
					'idempotent'  => false,
				],
				'public'       => true,
				'show_in_rest' => true,
				'mcp'          => [ 'public' => true ],
			],
		];
	}

	/**
	 * Checks that a user is logged in and may copy posts, and brings the plugin up to date on a site where its install step did not run yet.
	 *
	 * The task checks what the user can do with the post.
	 *
	 * @return bool Whether a user is logged in and may copy posts.
	 */
	public function can_run() {
		if ( ! \is_user_logged_in() ) {
			return false;
		}

		$this->plugin_upgrade->upgrade();

		return $this->copy_permissions->can_user_copy();
	}

	/**
	 * Starts a rewrite of the post that the input names.
	 *
	 * @param array<string, int|string>|object $input The input of the ability: the ID of the post.
	 *
	 * @return array<string, int|string|false|null>|WP_Error The rewrite copy that was made, or the reason for a refusal.
	 */
	public function run( $input ) {
		$input = \rest_sanitize_object( $input );

		return $this->rewrite_task->run( (int) $input['post_id'] );
	}
}
