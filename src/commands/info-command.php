<?php

namespace Yoast\WP\Duplicate_Post\Commands;

use WP_CLI;
use WP_CLI\Formatter;
use Yoast\WP\Duplicate_Post\Admin\Plugin_Upgrade;
use Yoast\WP\Duplicate_Post\Tasks\Info_Task;

/**
 * The WP-CLI command that tells whether a post is a copy.
 *
 * @internal This class is not part of the public surface of the plugin. It can change or go away in any release.
 */
class Info_Command {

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
	 * Tells whether a post is a copy, of which post, and whether it has a Rewrite & Republish copy.
	 *
	 * The answer says what wp-admin shows to the user that is given with --user.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : The ID of the post.
	 *
	 * [--field=<field>]
	 * : Print the value of a single field.
	 *
	 * [--format=<format>]
	 * : Render the output in a particular format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - csv
	 *   - json
	 *   - yaml
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp duplicate-post info 123 --user=admin
	 *
	 *     $ wp duplicate-post info 123 --user=admin --format=json
	 *
	 *     $ wp duplicate-post info 123 --user=admin --field=original
	 *
	 * @param array<int, string>    $args       The positional arguments: the ID of the post.
	 * @param array<string, string> $assoc_args The named arguments.
	 *
	 * @return void
	 */
	public function __invoke( $args, $assoc_args ) {
		if ( ! \is_user_logged_in() ) {
			WP_CLI::error( \__( 'Pass the user to act as with --user=<login>.', 'duplicate-post' ) );
		}

		if ( ! \ctype_digit( $args[0] ) || (int) $args[0] < 1 ) {
			WP_CLI::error( \__( 'The post ID must be a whole number above 0.', 'duplicate-post' ) );
		}

		$this->plugin_upgrade->upgrade();

		$info = $this->info_task->run( (int) $args[0] );
		if ( \is_wp_error( $info ) ) {
			WP_CLI::error( $info->get_error_message() );
		}

		$formatter = new Formatter( $assoc_args, \array_keys( $info ) );
		$formatter->display_item( $info );
	}
}
