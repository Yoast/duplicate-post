<?php

namespace Yoast\WP\Duplicate_Post\Tests\WP\Regression;

use WP_UnitTestCase_Base;
use WP_User;

/**
 * Puts the test site in the state a test asks for, and puts it back afterwards.
 *
 * Both steps run in the main process, around the process of one test. What they store is
 * committed, so that the test process starts WordPress on a site that is already in that
 * state. No function of the plugin is called for this: an installed site is described by
 * the settings and the roles in this class, and `First_Request_Test` checks that the first
 * wp-admin page of a real installation stores exactly those.
 *
 * What is put back: every setting that was changed here, with the rule by which WordPress
 * loads it, every setting of the network that was changed here, the roles of the site with
 * their rights, and the roles of the user who makes the requests. Posts are not part of
 * this: the test tools of WordPress delete all posts whenever a process starts.
 *
 * The settings of the plugin are found in the table of WordPress by the start of their
 * name, so that a setting is also seen when this class does not know its name, and when
 * WordPress does not load it at every start.
 */
final class Site_State {

	/**
	 * The roles that can copy posts after the plugin is installed.
	 *
	 * @var array<int, string>
	 */
	public const INSTALLED_ROLES = [ 'administrator', 'editor' ];

	/**
	 * The settings that were changed here, as they were before the test, by name.
	 *
	 * Null for a setting that was not stored. For the others the value, and the rule by
	 * which WordPress loads the setting, as the table of WordPress holds it.
	 *
	 * @var array<string, array{value: mixed, loading_rule: string}|null>
	 */
	private $settings = [];

	/**
	 * The settings of the network that were changed here, as they were before the test, by name.
	 * Null for a setting that was not stored.
	 *
	 * @var array<string, mixed>
	 */
	private $network_settings = [];

	/**
	 * The roles of the site and their rights before the test, as WordPress stores them.
	 *
	 * @var array<string, mixed>
	 */
	private $roles;

	/**
	 * The roles of the user who makes the requests, before the test.
	 *
	 * @var array<int, string>
	 */
	private $user_roles;

	/**
	 * Remembers the state of the site.
	 */
	public function __construct() {
		self::forget_cached_values();

		$this->roles      = \get_option( \wp_roles()->role_key );
		$this->user_roles = \array_values( ( new WP_User( Test_Request::USER_ID ) )->roles );
	}

	/**
	 * The settings that are stored after the plugin is installed, by name.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_installed_settings() {
		return [
			'duplicate_post_blacklist'                    => '',
			'duplicate_post_copyattachments'              => '0',
			'duplicate_post_copyauthor'                   => '0',
			'duplicate_post_copychildren'                 => '0',
			'duplicate_post_copycomments'                 => '0',
			'duplicate_post_copycontent'                  => '1',
			'duplicate_post_copydate'                     => '0',
			'duplicate_post_copyexcerpt'                  => '1',
			'duplicate_post_copyformat'                   => '1',
			'duplicate_post_copymenuorder'                => '1',
			'duplicate_post_copypassword'                 => '0',
			'duplicate_post_copyslug'                     => '0',
			'duplicate_post_copystatus'                   => '0',
			'duplicate_post_copytemplate'                 => '1',
			'duplicate_post_copythumbnail'                => '1',
			'duplicate_post_copytitle'                    => '1',
			'duplicate_post_increase_menu_order_by'       => '',
			'duplicate_post_preserve_date_on_scheduled_republish' => '0',
			'duplicate_post_show_link'                    => [
				'new_draft'         => '1',
				'clone'             => '1',
				'rewrite_republish' => '1',
			],
			'duplicate_post_show_link_in'                 => [
				'row'         => '1',
				'adminbar'    => '1',
				'submitbox'   => '1',
				'bulkactions' => '1',
			],
			'duplicate_post_show_notice'                  => '1',
			'duplicate_post_show_original_column'         => '0',
			'duplicate_post_show_original_in_post_states' => '0',
			'duplicate_post_show_original_meta_box'       => '0',
			'duplicate_post_taxonomies_blacklist'         => [],
			'duplicate_post_title_prefix'                 => '',
			'duplicate_post_title_suffix'                 => '',
			'duplicate_post_types_enabled'                => [ 'post', 'page' ],
			'duplicate_post_version'                      => \DUPLICATE_POST_CURRENT_VERSION,
		];
	}

	/**
	 * Reads every stored setting of the plugin, by name.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_plugin_settings() {
		global $wpdb;

		$settings = [];
		foreach ( \array_keys( self::get_loading_rules( $wpdb->esc_like( 'duplicate_post_' ) . '%' ) ) as $name ) {
			$settings[ $name ] = \get_option( $name );
		}

		\ksort( $settings, \SORT_STRING );

		return $settings;
	}

	/**
	 * Reads the rule by which WordPress loads each stored setting, as the table of WordPress holds it.
	 *
	 * @param string $name_pattern The names of the settings, as a pattern of the SQL operator `LIKE`.
	 *
	 * @return array<string, string> The rules, by the name of the setting.
	 */
	private static function get_loading_rules( $name_pattern ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- WordPress has no function that lists the settings it does not load at every start, or that tells the rule of a setting.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, autoload FROM {$wpdb->options} WHERE option_name LIKE %s", $name_pattern ) );

		return \wp_list_pluck( $rows, 'autoload', 'option_name' );
	}

	/**
	 * Lists the roles that can copy posts.
	 *
	 * @return array<int, string>
	 */
	public static function get_roles_that_can_copy() {
		$roles = [];
		foreach ( \wp_roles()->role_objects as $name => $role ) {
			if ( $role->has_cap( 'copy_posts' ) ) {
				$roles[] = $name;
			}
		}

		\sort( $roles, \SORT_STRING );

		return $roles;
	}

	/**
	 * Makes the next read of a setting or a role come from the database.
	 *
	 * @return void
	 */
	public static function forget_cached_values() {
		\wp_cache_flush();
		\wp_roles()->for_site();
	}

	/**
	 * Puts the site in the state a test asks for.
	 *
	 * @param bool                               $is_installed     Whether the plugin was installed in an earlier request.
	 * @param array<string, mixed>               $settings         The settings that differ from the installed ones, by name. Null for a setting that is not stored.
	 * @param array<string, array<string, bool>> $rights           The rights that differ from the installed ones, by role and by name. A role that does not exist is added.
	 * @param string                             $user_role        The role of the user who makes the request, or an empty text when nobody is logged in.
	 * @param array<string, mixed>               $network_settings The settings of the network, by name. Only used on a site that is part of a network.
	 *
	 * @return void
	 */
	public function prepare( $is_installed, array $settings, array $rights, $user_role, array $network_settings ) {
		$names = \array_merge(
			\array_keys( self::get_plugin_settings() ),
			\array_keys( self::get_installed_settings() ),
			\array_keys( $settings ),
		);
		foreach ( \array_unique( $names ) as $name ) {
			$this->remember_setting( $name );
			\delete_option( $name );
		}

		foreach ( \wp_roles()->role_objects as $role ) {
			$role->remove_cap( 'copy_posts' );
		}

		if ( $is_installed ) {
			$settings = \array_merge( self::get_installed_settings(), $settings );

			foreach ( self::INSTALLED_ROLES as $name ) {
				\get_role( $name )->add_cap( 'copy_posts' );
			}
		}

		foreach ( $settings as $name => $value ) {
			if ( $value !== null ) {
				\update_option( $name, $value );
			}
		}

		foreach ( $rights as $name => $capabilities ) {
			$role = ( \get_role( $name ) ?? \add_role( $name, $name ) );

			foreach ( $capabilities as $capability => $is_granted ) {
				if ( $is_granted ) {
					$role->add_cap( $capability );
				}
				else {
					$role->remove_cap( $capability );
				}
			}
		}

		if ( $user_role !== '' ) {
			( new WP_User( Test_Request::USER_ID ) )->set_role( $user_role );
		}

		if ( \is_multisite() ) {
			foreach ( [ 'duplicate_post_version', 'duplicate_post_show_notice' ] as $name ) {
				$this->remember_network_setting( $name );
				\delete_site_option( $name );
			}

			// On a network the first user has every right, whatever the role, unless this list is empty.
			if ( $user_role !== '' && $user_role !== 'administrator' ) {
				$network_settings = \array_merge( [ 'site_admins' => [] ], $network_settings );
			}

			foreach ( $network_settings as $name => $value ) {
				$this->remember_network_setting( $name );
				\update_site_option( $name, $value );
			}
		}

		WP_UnitTestCase_Base::commit_transaction();
	}

	/**
	 * Puts the site back in the state it had when this object was made.
	 *
	 * @return void
	 */
	public function restore() {
		self::forget_cached_values();

		foreach ( $this->settings as $name => $setting ) {
			\delete_option( $name );

			if ( $setting !== null ) {
				\add_option( $name, $setting['value'], '', $this->get_loading_choice( $setting['loading_rule'] ) );
			}
		}

		\update_option( \wp_roles()->role_key, $this->roles );

		$user = new WP_User( Test_Request::USER_ID );
		if ( \array_values( $user->roles ) !== $this->user_roles ) {
			$user->set_role( '' );
			foreach ( $this->user_roles as $role ) {
				$user->add_role( $role );
			}
		}

		foreach ( $this->network_settings as $name => $value ) {
			if ( $value === null ) {
				\delete_site_option( $name );
			}
			else {
				\update_site_option( $name, $value );
			}
		}

		self::forget_cached_values();

		WP_UnitTestCase_Base::commit_transaction();
	}

	/**
	 * Remembers a setting as it is stored, before it is changed for the first time.
	 *
	 * @param string $name The name of the setting.
	 *
	 * @return void
	 */
	private function remember_setting( $name ) {
		global $wpdb;

		if ( \array_key_exists( $name, $this->settings ) ) {
			return;
		}

		$loading_rules = self::get_loading_rules( $wpdb->esc_like( $name ) );

		$this->settings[ $name ] = null;
		if ( isset( $loading_rules[ $name ] ) ) {
			$this->settings[ $name ] = [
				'value'        => \get_option( $name ),
				'loading_rule' => $loading_rules[ $name ],
			];
		}
	}

	/**
	 * Translates a rule by which WordPress loads a setting into what WordPress takes when a setting is stored.
	 *
	 * @param string $loading_rule The rule, as the table of WordPress holds it.
	 *
	 * @return bool|null True: at every start. False: only when it is asked for. Null: WordPress decides.
	 */
	private function get_loading_choice( $loading_rule ) {
		if ( \in_array( $loading_rule, [ 'yes', 'on' ], true ) ) {
			return true;
		}

		return ( \in_array( $loading_rule, [ 'no', 'off' ], true ) ) ? false : null;
	}

	/**
	 * Remembers a setting of the network as it is stored, before it is changed for the first time.
	 *
	 * @param string $name The name of the setting.
	 *
	 * @return void
	 */
	private function remember_network_setting( $name ) {
		if ( ! \array_key_exists( $name, $this->network_settings ) ) {
			$this->network_settings[ $name ] = \get_site_option( $name, null );
		}
	}
}
