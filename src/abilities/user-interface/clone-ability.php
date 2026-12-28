<?php

namespace Yoast\WP\Duplicate_Post\Abilities\User_Interface;

use WP_Error;
use Yoast\WP\Duplicate_Post\Admin\Plugin_Upgrade;
use Yoast\WP\Duplicate_Post\Copy_Permissions;
use Yoast\WP\Duplicate_Post\Tasks\Clone_Task;

/**
 * The ability that makes a copy of a post.
 *
 * @internal This class is not part of the public surface of the plugin. It can change or go away in any release.
 */
class Clone_Ability {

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
	 * Returns the name of the ability.
	 *
	 * @return string The name.
	 */
	public function get_name() {
		return 'duplicate-post/clone';
	}

	/**
	 * Returns the arguments to register the ability with.
	 *
	 * @return array<string, string|array<string|int, string|bool|object|array>> The arguments.
	 */
	public function get_args() {
		return [
			'label'               => \__( 'Clone a post', 'duplicate-post' ),
			'description'         => \__( 'Makes a copy of a post. The copy follows the settings of the site, so it can be published right away: set "draft" to true to always get a draft. Each call makes another copy. A copy of a post with many files or child pages can take long: the WP-CLI command "wp duplicate-post clone" is the better way for such a post.', 'duplicate-post' ),
			'category'            => Abilities_Integration::CATEGORY,
			'input_schema'        => [
				'type'                 => 'object',
				'properties'           => \array_merge(
					[
						'post_id' => [
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => \__( 'The ID of the post to copy.', 'duplicate-post' ),
						],
						'draft'   => [
							'type'        => 'boolean',
							'description' => \__( 'Whether the copy is a draft, whatever the settings of the site say about the status.', 'duplicate-post' ),
						],
					],
					$this->get_yes_or_no_choices(),
				),
				'required'             => [ 'post_id' ],
				'additionalProperties' => false,
			],
			'output_schema'       => [
				'type'                 => 'object',
				'properties'           => [
					'id'          => [
						'type'        => 'integer',
						'description' => \__( 'The ID of the copy.', 'duplicate-post' ),
					],
					'original_id' => [
						'type'        => 'integer',
						'description' => \__( 'The ID of the post that was copied.', 'duplicate-post' ),
					],
					'status'      => [
						'type'        => 'string',
						'description' => \__( 'The status of the copy.', 'duplicate-post' ),
					],
					'edit_link'   => [
						'type'        => [ 'string', 'null' ],
						'description' => \__( 'The link to edit the copy. Null when WordPress has no edit link for the user.', 'duplicate-post' ),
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
	 * Makes a copy of the post that the input names.
	 *
	 * @param array<string, bool|int|string>|object $input The input of the ability: the ID of the post, the wish for a draft and the choices for this copy.
	 *
	 * @return array<string, int|string|false|null>|WP_Error The copy that was made, or the reason for a refusal.
	 */
	public function run( $input ) {
		$input = \rest_sanitize_object( $input );

		// WordPress 7.1 accepts the text "false" for a yes or no value and hands it on as a text.
		$choices = \array_map( 'rest_sanitize_boolean', \array_intersect_key( $input, $this->get_yes_or_no_choices() ) );
		$draft   = \rest_sanitize_boolean( ( $input['draft'] ?? false ) );

		return $this->clone_task->run( (int) $input['post_id'], $draft, $choices );
	}

	/**
	 * Returns the choices for a single copy that are a yes or a no, by the name of the option, each with its type and its description.
	 *
	 * @return array<string, array<string, string>> The choices.
	 */
	private function get_yes_or_no_choices() {
		return \array_filter(
			$this->clone_task->get_choices(),
			static function ( $choice ) {
				return $choice['type'] === 'boolean';
			},
		);
	}
}
