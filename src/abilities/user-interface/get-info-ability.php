<?php

namespace Yoast\WP\Duplicate_Post\Abilities\User_Interface;

use WP_Error;
use Yoast\WP\Duplicate_Post\Admin\Plugin_Upgrade;
use Yoast\WP\Duplicate_Post\Tasks\Info_Task;

/**
 * The ability that tells whether a post is a copy.
 *
 * @internal This class is not part of the public surface of the plugin. It can change or go away in any release.
 */
class Get_Info_Ability {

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
	 * Returns the name of the ability.
	 *
	 * @return string The name.
	 */
	public function get_name() {
		return 'duplicate-post/get-info';
	}

	/**
	 * Returns the arguments to register the ability with.
	 *
	 * @return array<string, string|array<string|int, string|bool|object|array>> The arguments.
	 */
	public function get_args() {
		return [
			'label'               => \__( 'Get copy information', 'duplicate-post' ),
			'description'         => \__( 'Tells whether a post is a copy, of which post, and whether it has a Rewrite & Republish copy.', 'duplicate-post' ),
			'category'            => Abilities_Integration::CATEGORY,
			'input_schema'        => [
				'type'                 => 'object',
				'properties'           => [
					'post_id' => [
						'type'        => 'integer',
						'minimum'     => 1,
						'description' => \__( 'The ID of the post.', 'duplicate-post' ),
					],
				],
				'required'             => [ 'post_id' ],
				'additionalProperties' => false,
			],
			'output_schema'       => $this->get_output_schema(),
			'execute_callback'    => [ $this, 'run' ],
			'permission_callback' => [ $this, 'can_run' ],
			'meta'                => [
				'annotations'  => [
					'readonly'    => true,
					'destructive' => false,
					'idempotent'  => true,
				],
				'public'       => true,
				'show_in_rest' => true,
				'mcp'          => [ 'public' => true ],
			],
		];
	}

	/**
	 * Checks that a user is logged in, and brings the plugin up to date on a site where its install step did not run yet.
	 *
	 * The task checks what the user can do with the post.
	 *
	 * @return bool Whether a user is logged in.
	 */
	public function can_run() {
		if ( ! \is_user_logged_in() ) {
			return false;
		}

		$this->plugin_upgrade->upgrade();

		return true;
	}

	/**
	 * Returns the copy information of the post that the input names.
	 *
	 * @param array<string, int|string>|object $input The input of the ability: the ID of the post.
	 *
	 * @return array<string, int|string|bool|array<string, int|string|bool|null>|null>|WP_Error The information, or the reason for a refusal.
	 */
	public function run( $input ) {
		$input = \rest_sanitize_object( $input );

		return $this->info_task->run( (int) $input['post_id'] );
	}

	/**
	 * Returns the description of what the ability answers with.
	 *
	 * @return array<string, string|bool|array<string|int, string|array>> The description.
	 */
	private function get_output_schema() {
		return [
			'type'                 => 'object',
			'properties'           => [
				'id'               => [
					'type'        => 'integer',
					'description' => \__( 'The ID of the post.', 'duplicate-post' ),
				],
				'type'             => [
					'type'        => 'string',
					'description' => \__( 'The post type of the post.', 'duplicate-post' ),
				],
				'status'           => [
					'type'        => 'string',
					'description' => \__( 'The status of the post.', 'duplicate-post' ),
				],
				'is_copy'          => [
					'type'        => 'boolean',
					'description' => \__( 'Whether the post is a copy of a post that still exists.', 'duplicate-post' ),
				],
				'is_rewrite_copy'  => [
					'type'        => 'boolean',
					'description' => \__( 'Whether the post is a Rewrite & Republish copy.', 'duplicate-post' ),
				],
				'original'         => [
					'type'                 => [ 'object', 'null' ],
					'description'          => \__( 'The post that the post is a copy of. Null when the post is not a copy.', 'duplicate-post' ),
					'properties'           => [
						'id'       => [
							'type'        => [ 'integer', 'null' ],
							'description' => \__( 'The ID of the original. Null when the user can neither edit nor view the original.', 'duplicate-post' ),
						],
						'title'    => [
							'type'        => 'string',
							'description' => \__( 'The title of the original.', 'duplicate-post' ),
						],
						'can_edit' => [
							'type'        => 'boolean',
							'description' => \__( 'Whether the user can edit the original.', 'duplicate-post' ),
						],
					],
					'required'             => [ 'id', 'title', 'can_edit' ],
					'additionalProperties' => false,
				],
				'has_rewrite_copy' => [
					'type'        => 'boolean',
					'description' => \__( 'Whether the post has a Rewrite & Republish copy.', 'duplicate-post' ),
				],
				'rewrite_copy'     => [
					'type'                 => [ 'object', 'null' ],
					'description'          => \__( 'The Rewrite & Republish copy of the post. Null when the post has none.', 'duplicate-post' ),
					'properties'           => [
						'id'                 => [
							'type'        => [ 'integer', 'null' ],
							'description' => \__( 'The ID of the Rewrite & Republish copy. Null when the user cannot edit it.', 'duplicate-post' ),
						],
						'title'              => [
							'type'        => [ 'string', 'null' ],
							'description' => \__( 'The title of the Rewrite & Republish copy. Null when the user cannot edit it.', 'duplicate-post' ),
						],
						'status'             => [
							'type'        => 'string',
							'description' => \__( 'The status of the Rewrite & Republish copy. It is "future" when the copy is scheduled and "trash" when it is in the trash.', 'duplicate-post' ),
						],
						'scheduled_date'     => [
							'type'        => [ 'string', 'null' ],
							'format'      => 'date-time',
							'description' => \__( 'The date on which the Rewrite & Republish copy replaces the post, in the timezone of the site. Null when the copy is not scheduled.', 'duplicate-post' ),
						],
						'scheduled_date_gmt' => [
							'type'        => [ 'string', 'null' ],
							'format'      => 'date-time',
							'description' => \__( 'The date on which the Rewrite & Republish copy replaces the post, as GMT. Null when the copy is not scheduled.', 'duplicate-post' ),
						],
						'can_edit'           => [
							'type'        => 'boolean',
							'description' => \__( 'Whether the user can edit the Rewrite & Republish copy.', 'duplicate-post' ),
						],
					],
					'required'             => [ 'id', 'title', 'status', 'scheduled_date', 'scheduled_date_gmt', 'can_edit' ],
					'additionalProperties' => false,
				],
				'can_be_rewritten' => [
					'type'        => 'boolean',
					'description' => \__( 'Whether the user can start a Rewrite & Republish of the post.', 'duplicate-post' ),
				],
			],
			'required'             => [
				'id',
				'type',
				'status',
				'is_copy',
				'is_rewrite_copy',
				'original',
				'has_rewrite_copy',
				'rewrite_copy',
				'can_be_rewritten',
			],
			'additionalProperties' => false,
		];
	}
}
