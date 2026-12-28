<?php

namespace Yoast\WP\Duplicate_Post\Commands;

use WP_CLI;
use Yoast\WP\Duplicate_Post\Admin\Plugin_Upgrade;
use Yoast\WP\Duplicate_Post\Tasks\Rewrite_Task;

/**
 * The WP-CLI command that starts a Rewrite & Republish of a post.
 *
 * @internal This class is not part of the public surface of the plugin. It can change or go away in any release.
 */
class Rewrite_Command {

	/**
	 * What can be typed as the value of a yes or no option, with its meaning.
	 *
	 * @var array<string|int, bool>
	 */
	private const YES_OR_NO = [
		'true'  => true,
		'1'     => true,
		'yes'   => true,
		'false' => false,
		'0'     => false,
		'no'    => false,
	];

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
	 * Initializes the class.
	 *
	 * @param Rewrite_Task   $rewrite_task   The task that starts a rewrite of a post.
	 * @param Plugin_Upgrade $plugin_upgrade The install step of the plugin.
	 */
	public function __construct( Rewrite_Task $rewrite_task, Plugin_Upgrade $plugin_upgrade ) {
		$this->rewrite_task   = $rewrite_task;
		$this->plugin_upgrade = $plugin_upgrade;
	}

	/**
	 * Starts a Rewrite & Republish of a published post.
	 *
	 * Makes a rewrite copy: a draft with the content of the post, that can be changed while the post stays as it is.
	 * When the rewrite copy is saved with the status "publish", its content replaces the post.
	 * A post can have one rewrite copy at a time.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : The ID of the post to rewrite.
	 *
	 * [--porcelain]
	 * : Print only the ID of the rewrite copy.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp duplicate-post rewrite 123 --user=admin
	 *     Success: Started the rewrite 456 of the post 123.
	 *
	 *     $ wp duplicate-post rewrite 123 --user=admin --porcelain
	 *     456
	 *
	 * @param array<int, string>         $args       The positional arguments: the ID of the post.
	 * @param array<string, bool|string> $assoc_args The named arguments.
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

		$only_the_id = $this->get_yes_or_no( 'porcelain', ( $assoc_args['porcelain'] ?? false ) );

		$copy = $this->rewrite_task->run( (int) $args[0] );
		if ( \is_wp_error( $copy ) ) {
			WP_CLI::error( $copy->get_error_message() );
		}

		if ( $only_the_id ) {
			WP_CLI::line( (string) $copy['id'] );

			return;
		}

		WP_CLI::success(
			\sprintf(
				/* translators: %1$d: the ID of the rewrite copy, %2$d: the ID of the original. */
				\__( 'Started the rewrite %1$d of the post %2$d.', 'duplicate-post' ),
				$copy['id'],
				$copy['original_id'],
			),
		);
	}

	/**
	 * Returns the value of a yes or no option as true or false. Stops the command for another value.
	 *
	 * @param string      $name  The name of the option.
	 * @param bool|string $value The value: true or false for an option without a value, otherwise what was typed.
	 *
	 * @return bool The value.
	 */
	private function get_yes_or_no( $name, $value ) {
		if ( \is_bool( $value ) ) {
			return $value;
		}

		if ( ! isset( self::YES_OR_NO[ $value ] ) ) {
			WP_CLI::error(
				/* translators: %s: the name of the option. */
				\sprintf( \__( 'The value of --%s must be true, false, 1, 0, yes or no.', 'duplicate-post' ), $name ),
			);
		}

		return self::YES_OR_NO[ $value ];
	}
}
