<?php

namespace Yoast\WP\Duplicate_Post\Commands;

use WP_CLI;
use Yoast\WP\Duplicate_Post\Admin\Plugin_Upgrade;
use Yoast\WP\Duplicate_Post\Tasks\Clone_Task;

/**
 * The WP-CLI command that makes a copy of a post.
 *
 * @internal This class is not part of the public surface of the plugin. It can change or go away in any release.
 */
class Clone_Command {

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
	 * Initializes the class.
	 *
	 * @param Clone_Task     $clone_task     The task that makes a copy of a post.
	 * @param Plugin_Upgrade $plugin_upgrade The install step of the plugin.
	 */
	public function __construct( Clone_Task $clone_task, Plugin_Upgrade $plugin_upgrade ) {
		$this->clone_task     = $clone_task;
		$this->plugin_upgrade = $plugin_upgrade;
	}

	/**
	 * Makes a copy of a post.
	 *
	 * The copy follows the settings of the site, as the link "Clone" of wp-admin does for the user that is given with --user.
	 * Each call makes another copy.
	 *
	 * Every option apart from --draft and --porcelain changes a setting for this one copy.
	 * An option that is left out follows the setting of the site.
	 * The user needs the right to change the copy settings for a single copy. By default only administrators have it.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : The ID of the post to copy.
	 *
	 * [--draft]
	 * : Make the copy a draft, whatever the settings of the site and --copy_status say about the status.
	 *
	 * [--[no-]copy_title]
	 * : Whether the copy gets the title of the original.
	 *
	 * [--[no-]copy_date]
	 * : Whether the copy gets the date of the original.
	 *
	 * [--[no-]copy_status]
	 * : Whether the copy gets the status of the original. With false the copy is a draft.
	 *
	 * [--[no-]copy_name]
	 * : Whether the copy gets the slug of the original.
	 *
	 * [--[no-]copy_excerpt]
	 * : Whether the copy gets the excerpt of the original.
	 *
	 * [--[no-]copy_content]
	 * : Whether the copy gets the content of the original.
	 *
	 * [--[no-]copy_thumbnail]
	 * : Whether the copy gets the featured image of the original.
	 *
	 * [--[no-]copy_template]
	 * : Whether the copy gets the page template of the original.
	 *
	 * [--[no-]copy_format]
	 * : Whether the copy gets the post format of the original.
	 *
	 * [--[no-]copy_author]
	 * : Whether the copy gets the author of the original. With false the author is the current user.
	 *
	 * [--[no-]copy_password]
	 * : Whether the copy gets the password of the original.
	 *
	 * [--[no-]copy_menu_order]
	 * : Whether the copy gets the menu order of the original.
	 *
	 * [--[no-]copy_meta]
	 * : Whether the custom fields of the original are copied.
	 *
	 * [--[no-]copy_taxonomies]
	 * : Whether the categories, the tags and the other taxonomy terms of the original are copied.
	 *
	 * [--[no-]copy_children]
	 * : Whether the child posts of the original are copied too.
	 *
	 * [--[no-]copy_attachments]
	 * : Whether the files that are attached to the original are copied too.
	 *
	 * [--[no-]copy_comments]
	 * : Whether the comments of the original are copied.
	 *
	 * [--title_prefix=<text>]
	 * : A text to put before the title of the copy.
	 *
	 * [--title_suffix=<text>]
	 * : A text to put after the title of the copy.
	 *
	 * [--increase_menu_order_by=<number>]
	 * : A whole number to add to the menu order of the copy. It can be negative.
	 *
	 * [--meta_excludelist=<names>]
	 * : The names of the custom fields that are not copied, separated by commas. An asterisk in a name stands for zero or more letters, digits or underscores.
	 *
	 * [--taxonomies_excludelist=<names>]
	 * : The names of the taxonomies whose terms are not copied, separated by commas.
	 *
	 * [--porcelain]
	 * : Print only the ID of the copy.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp duplicate-post clone 123 --user=admin
	 *     Success: Created the copy 456 of the post 123, with the status "draft".
	 *
	 *     $ wp duplicate-post clone 123 --user=admin --draft --porcelain
	 *     456
	 *
	 *     $ wp duplicate-post clone 123 --user=admin --no-copy_comments --title_prefix="Copy of"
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

		$draft        = $this->get_yes_or_no( 'draft', ( $assoc_args['draft'] ?? false ) );
		$only_the_id  = $this->get_yes_or_no( 'porcelain', ( $assoc_args['porcelain'] ?? false ) );
		$copy_choices = $this->get_choices( $assoc_args );

		$copy = $this->clone_task->run( (int) $args[0], $draft, $copy_choices );
		if ( \is_wp_error( $copy ) ) {
			WP_CLI::error( $copy->get_error_message() );
		}

		if ( $only_the_id ) {
			WP_CLI::line( (string) $copy['id'] );

			return;
		}

		WP_CLI::success(
			\sprintf(
				/* translators: %1$d: the ID of the copy, %2$d: the ID of the original, %3$s: the status of the copy. */
				\__( 'Created the copy %1$d of the post %2$d, with the status "%3$s".', 'duplicate-post' ),
				$copy['id'],
				$copy['original_id'],
				$copy['status'],
			),
		);
	}

	/**
	 * Returns the choices for this copy that were given, each as a value of its type.
	 *
	 * @param array<string, bool|string> $assoc_args The named arguments.
	 *
	 * @return array<string, bool|int|string|array<int, string>> The choices, by the name of the option.
	 */
	private function get_choices( $assoc_args ) {
		$choices = [];
		foreach ( $this->clone_task->get_choices() as $name => $choice ) {
			if ( ! isset( $assoc_args[ $name ] ) ) {
				continue;
			}

			switch ( $choice['type'] ) {
				case 'boolean':
					$choices[ $name ] = $this->get_yes_or_no( $name, $assoc_args[ $name ] );
					break;
				case 'integer':
					$choices[ $name ] = $this->get_whole_number( $name, $assoc_args[ $name ] );
					break;
				case 'array':
					$choices[ $name ] = $this->get_names( $assoc_args[ $name ] );
					break;
				default:
					$choices[ $name ] = (string) $assoc_args[ $name ];
			}
		}

		return $choices;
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

	/**
	 * Returns the value of an option as a whole number. Stops the command for another value.
	 *
	 * @param string      $name  The name of the option.
	 * @param bool|string $value The value: false for an option that is switched off, otherwise what was typed.
	 *
	 * @return int The number.
	 */
	private function get_whole_number( $name, $value ) {
		$number = \filter_var( $value, \FILTER_VALIDATE_INT );
		if ( $number === false ) {
			WP_CLI::error(
				/* translators: %s: the name of the option. */
				\sprintf( \__( 'The value of --%s must be a whole number.', 'duplicate-post' ), $name ),
			);
		}

		return $number;
	}

	/**
	 * Returns the names in a text that separates them by commas.
	 *
	 * @param bool|string $value The value: false for an option that is switched off, otherwise what was typed.
	 *
	 * @return array<int, string> The names, without the spaces around them.
	 */
	private function get_names( $value ) {
		return \array_values( \array_filter( \array_map( 'trim', \explode( ',', (string) $value ) ), 'strlen' ) );
	}
}
