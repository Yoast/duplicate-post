<?php

namespace Yoast\WP\Duplicate_Post\Tests\WP\Regression;

use Yoast\WP\Duplicate_Post\Tests\WP\Doubles\Jetpack_Markdown_Double;
use Yoast\WP\Duplicate_Post\Tests\WP\Doubles\WPML_Double;

/**
 * Describes the request that the process of one test is started for.
 *
 * The main process writes the description into the environment right before PHPUnit
 * starts the process for a test. The start file of the tests reads it in that process
 * before WordPress loads, so that WordPress and the plugin start the way they do for
 * such a request on a real site.
 */
final class Test_Request {

	/**
	 * A page in wp-admin.
	 *
	 * @var string
	 */
	public const WP_ADMIN = 'wp-admin';

	/**
	 * A page of the site, as a visitor or a logged-in user sees it.
	 *
	 * @var string
	 */
	public const FRONT_END = 'front-end';

	/**
	 * The request in which WordPress runs its scheduled tasks. Nobody is logged in.
	 *
	 * @var string
	 */
	public const SCHEDULER = 'scheduler';

	/**
	 * A request to the REST API of WordPress, such as the block editor sends when it saves a post.
	 *
	 * @var string
	 */
	public const REST_API = 'rest-api';

	/**
	 * The user who makes the request when somebody is logged in: the user that every WordPress site has.
	 *
	 * @var int
	 */
	public const USER_ID = 1;

	/**
	 * The name of the variable that carries the description.
	 *
	 * @var string
	 */
	private const VARIABLE = 'DUPLICATE_POST_TESTS_REQUEST';

	/**
	 * The name of the variable that keeps WordPress from installing the test site again.
	 *
	 * @var string
	 */
	private const SKIP_INSTALL = 'WP_TESTS_SKIP_INSTALL';

	/**
	 * The kind of request: one of the four constants above.
	 *
	 * @var string
	 */
	public $kind;

	/**
	 * Whether somebody is logged in.
	 *
	 * @var bool
	 */
	public $is_logged_in;

	/**
	 * The other plugins that are active on the site: `wpml`, `jetpack-markdown`, `elementor`.
	 *
	 * @var array<int, string>
	 */
	public $other_plugins;

	/**
	 * Describes a request.
	 *
	 * @param string             $kind          The kind of request.
	 * @param bool               $is_logged_in  Whether somebody is logged in.
	 * @param array<int, string> $other_plugins The other plugins that are active on the site.
	 */
	public function __construct( $kind, $is_logged_in, array $other_plugins = [] ) {
		$this->kind          = $kind;
		$this->is_logged_in  = $is_logged_in;
		$this->other_plugins = $other_plugins;
	}

	/**
	 * Reads the description that this process was started with.
	 *
	 * @return self|null The description, or null in the main process.
	 */
	public static function get_current() {
		$description = \json_decode( (string) \getenv( self::VARIABLE ), true );
		if ( ! \is_array( $description ) ) {
			return null;
		}

		return new self( $description['kind'], $description['is_logged_in'], $description['other_plugins'] );
	}

	/**
	 * Writes the description where the next test process finds it.
	 *
	 * @return array<string, string|false> What the environment held before, to hand to `withdraw()`.
	 */
	public function announce() {
		$before = [
			self::VARIABLE     => \getenv( self::VARIABLE ),
			self::SKIP_INSTALL => \getenv( self::SKIP_INSTALL ),
		];

		self::set_variable( self::VARIABLE, \wp_json_encode( \get_object_vars( $this ) ) );
		self::set_variable( self::SKIP_INSTALL, '1' );

		return $before;
	}

	/**
	 * Puts the environment back the way it was before `announce()`.
	 *
	 * @param array<string, string|false> $before What `announce()` handed back.
	 *
	 * @return void
	 */
	public static function withdraw( array $before ) {
		foreach ( $before as $name => $value ) {
			self::set_variable( $name, $value );
		}
	}

	/**
	 * Lets WordPress start with the user that was asked for. Runs before WordPress loads.
	 *
	 * @return void
	 */
	public static function prepare_wordpress() {
		$request = self::get_current();
		if ( $request === null ) {
			return;
		}

		if ( $request->is_logged_in ) {
			// WordPress reads the login cookies at priorities 10 and 20.
			\tests_add_filter( 'determine_current_user', [ self::class, 'get_logged_in_user' ], 30 );
		}
	}

	/**
	 * Loads the stand-ins for the other plugins that need one. For `elementor`, the start file of the tests sets the constant. Runs after the main file of the plugin is loaded,
	 * and before WordPress tells the plugins that all of them are loaded.
	 *
	 * @return void
	 */
	public static function load_other_plugins() {
		$request = self::get_current();
		if ( $request === null ) {
			return;
		}

		if ( \in_array( 'wpml', $request->other_plugins, true ) ) {
			WPML_Double::take_the_place_of_wpml();
		}

		if ( \in_array( 'jetpack-markdown', $request->other_plugins, true ) ) {
			Jetpack_Markdown_Double::take_the_place_of_jetpack();
		}
	}

	/**
	 * Tells WordPress who is logged in, the way a login cookie does.
	 *
	 * @return int
	 */
	public static function get_logged_in_user() {
		return self::USER_ID;
	}

	/**
	 * Sets or removes a variable that the test processes read when they start.
	 *
	 * @param string       $name  The name of the variable.
	 * @param string|false $value The value, or false to remove the variable.
	 *
	 * @return void
	 */
	private static function set_variable( $name, $value ) {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- The test processes read this variable when they start.
		\putenv( ( $value === false ) ? $name : $name . '=' . $value );
	}
}
