<?php

namespace Yoast\WP\Duplicate_Post\Compat;

use Yoast\WP\Duplicate_Post\Plugin_Options;

/**
 * Keeps the deprecated way to leave a part out of a copy working.
 *
 * Until version 4.8, the plugin copied the parts of a post with functions attached to the
 * duplicate_post_after_duplicated action, and other code removed a function to leave its part out.
 * The functions are still attached, so that a removal can be noticed and turned into the matching option.
 * The duplicate_post_copy_options filter replaces this way of working.
 *
 * @internal This class is not part of the public surface of the plugin. It can change or go away in any release.
 */
class Legacy_Copy_Hooks {

	/**
	 * The action that the functions are attached to.
	 *
	 * @var string
	 */
	private const ACTION = 'duplicate_post_after_duplicated';

	/**
	 * For each function: its priority, the option of the copy that it stands for,
	 * and the setting of the plugin that must be on for the function to be attached, if any.
	 *
	 * @var array<string, array{priority: int, option: string, setting: string|null}>
	 */
	private const FUNCTIONS = [
		'duplicate_post_copy_post_meta_info'  => [
			'priority' => 10,
			'option'   => 'copy_meta',
			'setting'  => null,
		],
		'duplicate_post_copy_children'        => [
			'priority' => 20,
			'option'   => 'copy_children',
			'setting'  => 'duplicate_post_copychildren',
		],
		'duplicate_post_copy_attachments'     => [
			'priority' => 30,
			'option'   => 'copy_attachments',
			'setting'  => 'duplicate_post_copyattachments',
		],
		'duplicate_post_copy_comments'        => [
			'priority' => 40,
			'option'   => 'copy_comments',
			'setting'  => 'duplicate_post_copycomments',
		],
		'duplicate_post_copy_post_taxonomies' => [
			'priority' => 50,
			'option'   => 'copy_taxonomies',
			'setting'  => null,
		],
	];

	/**
	 * The options of the plugin.
	 *
	 * @var Plugin_Options
	 */
	private $plugin_options;

	/**
	 * The names of the functions that this class attached.
	 *
	 * @var array<int, string>
	 */
	private $attached_functions = [];

	/**
	 * The names of the functions whose removal was reported during this request.
	 *
	 * @var array<int, string>
	 */
	private $reported_functions = [];

	/**
	 * Initializes the class.
	 *
	 * @param Plugin_Options $plugin_options The options of the plugin.
	 */
	public function __construct( Plugin_Options $plugin_options ) {
		$this->plugin_options = $plugin_options;
	}

	/**
	 * Attaches the functions, and the check that notices their removal.
	 *
	 * @return void
	 */
	public function register_hooks() {
		$this->attached_functions = [];
		$this->reported_functions = [];

		foreach ( self::FUNCTIONS as $function => $details ) {
			if ( $details['setting'] !== null && (int) $this->plugin_options->get( $details['setting'] ) !== 1 ) {
				continue;
			}

			// A function that is called without arguments does nothing.
			\add_action( self::ACTION, $function, $details['priority'], 0 );
			$this->attached_functions[] = $function;
		}

		\add_filter( 'duplicate_post_copy_options', [ $this, 'apply_removed_functions' ], 1 );
	}

	/**
	 * Switches off the part of a copy whose function other code removed from the action.
	 *
	 * @param array<string, bool|int|string|array<int, string>> $options The options of the copy.
	 *
	 * @return array<string, bool|int|string|array<int, string>> The options of the copy.
	 */
	public function apply_removed_functions( $options ) {
		foreach ( $this->attached_functions as $function ) {
			if ( $this->is_still_attached( $function ) ) {
				continue;
			}

			$options[ self::FUNCTIONS[ $function ]['option'] ] = false;

			if ( ! \in_array( $function, $this->reported_functions, true ) ) {
				$this->reported_functions[] = $function;

				\_deprecated_function(
					\sprintf( "remove_action( '%s', '%s' )", \esc_html( self::ACTION ), \esc_html( $function ) ),
					'Yoast Duplicate Post 4.8',
					'the duplicate_post_copy_options filter',
				);
			}
		}

		return $options;
	}

	/**
	 * Tells whether a function is attached to the action the way this class attached it.
	 *
	 * A function that other code attached again receives arguments, and copies its part itself.
	 *
	 * @global array<string, \WP_Hook> $wp_filter The hooks of WordPress with the functions attached to them.
	 *
	 * @param string $function_name The name of the function.
	 *
	 * @return bool Whether the function is attached at its priority, without arguments.
	 */
	private function is_still_attached( $function_name ) {
		global $wp_filter;

		$priority = self::FUNCTIONS[ $function_name ]['priority'];

		return isset( $wp_filter[ self::ACTION ]->callbacks[ $priority ][ $function_name ] )
			&& $wp_filter[ self::ACTION ]->callbacks[ $priority ][ $function_name ]['accepted_args'] === 0;
	}
}
