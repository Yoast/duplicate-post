<?php

namespace Yoast\WP\Duplicate_Post\Tests\WP\Regression;

use WP_Post;
use WP_REST_Request;
use WPDieException;

/**
 * The one place where the tests make the plugin do something.
 *
 * Every other file in this folder prepares a site, asks this trait to do what WordPress,
 * a user or other code does, and checks what is stored or handed back. The plugin is
 * reached in two ways only: through a hook that WordPress fires at a moment of a request,
 * and through a function that the plugin documents for other code. When the way to reach
 * the plugin changes, this file changes and the checks stay as they are.
 */
trait Plugin_Entry_Points {

	/**
	 * The way in which the tests of the class make a copy: "the documented function", "the bulk action" or "the REST route".
	 *
	 * @return string
	 */
	abstract protected function get_way_to_copy();

	/**
	 * Does what WordPress does for a wp-admin page after it loaded the plugins and before it shows the page:
	 * it builds the admin menu and announces that wp-admin starts.
	 *
	 * @return void
	 */
	protected function finish_wp_admin_start() {
		// The menu file of WordPress expects to run outside a function, where these are global.
		global $menu, $submenu, $compat, $_wp_menu_nopriv, $_wp_submenu_nopriv, $_wp_real_parent_file, $_registered_pages, $_parent_pages, $admin_page_hooks, $_wp_last_object_menu, $_wp_last_utility_menu, $pagenow, $typenow, $plugin_page, $parent_file, $submenu_file, $self;

		require_once \ABSPATH . 'wp-admin/includes/admin.php';
		require \ABSPATH . 'wp-admin/menu.php';

		$this->let_wordpress_announce( 'admin_init' );
	}

	/**
	 * Does what WordPress does when the plugin is activated, after it loaded the main file of the plugin.
	 *
	 * @return void
	 */
	protected function activate_plugin() {
		$this->let_wordpress_announce( 'activate_' . \plugin_basename( \DUPLICATE_POST_FILE ), false );
	}

	/**
	 * Does what WordPress does when a request ends.
	 *
	 * @return void
	 */
	protected function end_request() {
		// WordPress would close the buffers that PHPUnit keeps the output of the test in.
		\remove_action( 'shutdown', 'wp_ob_end_flush_all', 1 );

		$this->let_wordpress_announce( 'shutdown' );
	}

	/**
	 * Collects the notices that WordPress shows at the top of a wp-admin screen.
	 *
	 * @param string $screen_id The screen, by the name WordPress gives it: `dashboard`, `plugins`, `edit-post`.
	 *                          A name that ends in `-network` is a screen of the admin of a whole network.
	 *
	 * @return string The HTML of the notices.
	 */
	protected function get_admin_notices( $screen_id ) {
		\set_current_screen( $screen_id );

		\ob_start();
		$this->let_wordpress_announce( ( \substr( $screen_id, -8 ) === '-network' ) ? 'network_admin_notices' : 'admin_notices' );

		return \ob_get_clean();
	}

	/**
	 * Sends what the browser sends when the user closes the welcome notice.
	 *
	 * @param string $nonce The check that the page of the notice carries.
	 *
	 * @return void
	 */
	protected function close_welcome_notice( $nonce ) {
		$_REQUEST['nonce'] = $nonce;

		$this->let_wordpress_announce( 'wp_ajax_duplicate_post_dismiss_notice' );
	}

	/**
	 * Shows the settings page of the plugin, found by its address "options-general.php?page=duplicatepost".
	 *
	 * @param bool $is_after_a_save Whether WordPress shows the page right after it stored the form.
	 *
	 * @return string|null The HTML of the page, or null when the plugin has no settings page at that address.
	 */
	protected function show_settings_page( $is_after_a_save ) {
		$page = \get_plugin_page_hook( 'duplicatepost', 'options-general.php' );
		if ( $page === null ) {
			return null;
		}

		$_GET['page'] = 'duplicatepost';
		if ( $is_after_a_save ) {
			$_GET['settings-updated'] = 'true';
		}

		\set_current_screen( $page );

		\ob_start();
		$this->let_wordpress_announce( 'load-' . $page );
		$this->let_wordpress_announce( $page );

		return \ob_get_clean();
	}

	/**
	 * Does what WordPress does when a user opens the screen that edits a post, before it shows the screen.
	 *
	 * @param WP_Post               $post  The post.
	 * @param array<string, string> $query What the address of the screen carries besides the post and the action "edit".
	 *
	 * @return void
	 */
	protected function open_edit_screen( WP_Post $post, array $query = [] ) {
		$query = \array_merge(
			[
				'post'   => (string) $post->ID,
				'action' => 'edit',
			],
			$query,
		);

		foreach ( $query as $name => $value ) {
			$_GET[ $name ]     = $value;
			$_REQUEST[ $name ] = $value;
		}

		$this->let_wordpress_announce( 'load-post.php' );
	}

	/**
	 * Asks which boxes the screen that edits a post shows beside and below the editor.
	 *
	 * @param WP_Post $post The post.
	 *
	 * @return array<int, string> The names of the boxes.
	 */
	protected function get_edit_screen_boxes( WP_Post $post ) {
		global $wp_meta_boxes;

		\set_current_screen( $post->post_type );

		$this->let_wordpress_announce( 'add_meta_boxes', $post->post_type, $post );

		$boxes = [];
		foreach ( ( $wp_meta_boxes[ $post->post_type ] ?? [] ) as $priorities ) {
			foreach ( $priorities as $boxes_with_a_priority ) {
				$boxes = \array_merge( $boxes, \array_keys( \array_filter( $boxes_with_a_priority ) ) );
			}
		}

		return $boxes;
	}

	/**
	 * Stores a post the way WordPress does when the form of the classic editor is sent.
	 *
	 * @param WP_Post               $post   The post.
	 * @param array<string, string> $fields The fields of the form besides those of the post itself.
	 *
	 * @return void
	 */
	protected function save_from_classic_editor( WP_Post $post, array $fields ) {
		foreach ( $fields as $name => $value ) {
			$_POST[ $name ] = $value;
		}

		\wp_update_post( [ 'ID' => $post->ID ] );
	}

	/**
	 * Stores a post the way other code does, such as WP-CLI.
	 *
	 * @param WP_Post              $post   The post.
	 * @param array<string, mixed> $fields The fields that change.
	 *
	 * @return int The ID of the post, or 0 when WordPress did not store it.
	 */
	protected function save_from_other_code( WP_Post $post, array $fields ) {
		return \wp_update_post( \wp_slash( \array_merge( [ 'ID' => $post->ID ], $fields ) ) );
	}

	/**
	 * Does what WordPress does when the form of the edit screen of a post is sent, and asks to which address the browser goes afterwards.
	 *
	 * The second request with which the block editor saves the boxes below the editor arrives at the same place.
	 *
	 * @param WP_Post               $post                  The post.
	 * @param array<string, string> $fields                The fields of the form besides those that name the post.
	 * @param bool                  $is_for_the_meta_boxes Whether this is the second request of the block editor.
	 *
	 * @return array{0: string, 1: string} The address that WordPress would use, and the address after the plugins changed it.
	 */
	protected function send_edit_form( WP_Post $post, array $fields, $is_for_the_meta_boxes = false ) {
		if ( $is_for_the_meta_boxes ) {
			$_GET['meta-box-loader'] = '1';
		}

		$_REQUEST['_wpnonce'] = \wp_create_nonce( 'update-post_' . $post->ID );

		$_POST = \wp_slash(
			\array_merge(
				[
					'post_ID'   => (string) $post->ID,
					'post_type' => $post->post_type,
				],
				$fields,
			),
		);

		$post_id = \edit_post();
		$address = \admin_url( 'post.php?post=' . $post_id . '&action=edit&message=6' );

		return [ $address, $this->let_wordpress_ask( 'redirect_post_location', $address, $post_id ) ];
	}

	/**
	 * Does what WordPress does when a user saves the "Quick Edit" form in the list of posts.
	 *
	 * @param WP_Post $post   The post.
	 * @param string  $status The status that the user chooses.
	 *
	 * @return string The row of the list that WordPress sends back.
	 */
	protected function save_from_quick_edit( WP_Post $post, $status ) {
		require_once \ABSPATH . 'wp-admin/includes/ajax-actions.php';

		$_POST                    = [
			'post_ID'    => (string) $post->ID,
			'post_type'  => $post->post_type,
			'post_title' => \wp_slash( $post->post_title ),
			'_status'    => $status,
			'post_view'  => 'list',
			'screen'     => 'edit-' . $post->post_type,
		];
		$_REQUEST['_inline_edit'] = \wp_create_nonce( 'inlineeditnonce' );

		\ob_start();
		try {
			\wp_ajax_inline_save();
		} catch ( WPDieException $end_of_the_request ) {
			return \ob_get_clean();
		}

		return \ob_get_clean();
	}

	/**
	 * Does what WordPress does when a user saves the "Bulk edit" form in the list of posts.
	 *
	 * @param array<int, WP_Post> $posts  The posts that are ticked.
	 * @param string              $status The status that the user chooses.
	 *
	 * @return array<string, array<int, int>> The posts that WordPress changed, passed over and found locked.
	 */
	protected function save_from_bulk_edit( array $posts, $status ) {
		return \bulk_edit_posts(
			[
				'post_type' => 'post',
				'post'      => \wp_list_pluck( $posts, 'ID' ),
				'_status'   => $status,
			],
		);
	}

	/**
	 * Tells WordPress that the user of the request logged in with an application password.
	 *
	 * @return void
	 */
	protected function log_in_with_application_password() {
		$this->let_wordpress_announce( 'application_password_did_authenticate', \wp_get_current_user(), [ 'uuid' => 'the-application-password' ] );
	}

	/**
	 * Lets another plugin offer an ability. Runs before WordPress asks for the abilities.
	 *
	 * @param string   $name     The name of the ability.
	 * @param callable $callback What the ability does.
	 *
	 * @return void
	 */
	protected function offer_ability( $name, callable $callback ) {
		\add_action(
			'wp_abilities_api_init',
			static function () use ( $name, $callback ) {
				\wp_register_ability(
					$name,
					[
						'label'               => $name,
						'description'         => $name,
						'category'            => 'duplicate-post',
						'execute_callback'    => $callback,
						'permission_callback' => '__return_true',
					],
				);
			},
		);
	}

	/**
	 * Runs an ability of another plugin.
	 *
	 * @param string $name The name of the ability.
	 *
	 * @return mixed What the ability answers.
	 */
	protected function run_ability_of_another_plugin( $name ) {
		return \wp_get_ability( $name )->execute();
	}

	/**
	 * Stores what the user typed the way WordPress does when the classic editor saves on its own, without the user.
	 *
	 * @param WP_Post               $post   The post.
	 * @param array<string, string> $fields The fields of the form besides those of the post itself.
	 *
	 * @return void
	 */
	protected function autosave_from_classic_editor( WP_Post $post, array $fields ) {
		foreach ( $fields as $name => $value ) {
			$_POST[ $name ] = $value;
		}

		\wp_autosave(
			[
				'post_id'    => $post->ID,
				'post_type'  => $post->post_type,
				'post_title' => $post->post_title,
				'content'    => $post->post_content . ' More text.',
				'_wpnonce'   => \wp_create_nonce( 'update-post_' . $post->ID ),
			],
		);
	}

	/**
	 * Sends a request to the REST API of WordPress, the way the block editor does.
	 *
	 * WordPress finds out that a request is for the REST API when it handles the request,
	 * after the plugins are loaded. The start file of the tests marks the request at that
	 * moment, and not at the start.
	 *
	 * A `POST` request carries its fields as JSON, the way other software sends them. The other
	 * methods carry them as the fields of a form.
	 *
	 * @param string               $method The method: `GET`, `POST`, `PUT`, `DELETE`.
	 * @param string               $route  The route, without the address of the site.
	 * @param array<string, mixed> $fields The fields that the request carries.
	 * @param array<string, mixed> $query  The values that the request carries in its address.
	 *
	 * @return array{status: int, data: mixed} The status of the answer and what it holds.
	 */
	protected function send_to_rest_api( $method, $route, array $fields = [], array $query = [] ) {
		$request = new WP_REST_Request( $method, $route );
		if ( $method === 'POST' ) {
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( \wp_json_encode( (object) $fields ) );
		}
		else {
			$request->set_body_params( $fields );
		}
		$request->set_query_params( $query );

		$response = \rest_do_request( $request );

		return [
			'status' => $response->get_status(),
			'data'   => $response->get_data(),
		];
	}

	/**
	 * Asks for the copy information of a post, the way other software does.
	 *
	 * @param string $way     The way to ask: "the REST route", "the ability over REST", "the ability from PHP"
	 *                        or "the ability from PHP, with an object as input".
	 * @param int    $post_id The post.
	 *
	 * @return array{status: int, data: mixed} The status of the answer and what it holds.
	 */
	protected function get_copy_info( $way, $post_id ) {
		if ( $way === 'the REST route' ) {
			return $this->send_to_rest_api( 'GET', '/duplicate-post/v1/info/' . $post_id );
		}

		if ( $way === 'the ability over REST' ) {
			return $this->send_to_rest_api(
				'GET',
				'/wp-abilities/v1/abilities/duplicate-post/get-info/run',
				[],
				[ 'input' => [ 'post_id' => (string) $post_id ] ],
			);
		}

		$input = [ 'post_id' => $post_id ];

		return $this->run_ability_from_php( 'duplicate-post/get-info', ( $way === 'the ability from PHP' ) ? $input : (object) $input );
	}

	/**
	 * Asks for a copy of a post, the way other software does.
	 *
	 * @param string               $way     The way to ask: "the REST route", "the ability over REST", "the ability from PHP"
	 *                                      or "the ability from PHP, with an object as input".
	 * @param int                  $post_id The post to copy.
	 * @param array<string, mixed> $input   What the request gives besides the post: `draft` and the choices for this copy.
	 *
	 * @return array{status: int, data: mixed} The status of the answer and what it holds.
	 */
	protected function ask_for_copy( $way, $post_id, array $input = [] ) {
		if ( $way === 'the REST route' ) {
			return $this->send_to_rest_api( 'POST', '/duplicate-post/v1/clone/' . $post_id, $input );
		}

		$input = \array_merge( [ 'post_id' => $post_id ], $input );

		if ( $way === 'the ability over REST' ) {
			return $this->send_to_rest_api( 'POST', '/wp-abilities/v1/abilities/duplicate-post/clone/run', [ 'input' => $input ] );
		}

		return $this->run_ability_from_php( 'duplicate-post/clone', ( $way === 'the ability from PHP' ) ? $input : (object) $input );
	}

	/**
	 * Asks for a rewrite of a post, the way other software does.
	 *
	 * @param string               $way     The way to ask: "the REST route", "the ability over REST", "the ability from PHP"
	 *                                      or "the ability from PHP, with an object as input".
	 * @param int                  $post_id The post to rewrite.
	 * @param array<string, mixed> $input   What the request gives besides the post.
	 *
	 * @return array{status: int, data: mixed} The status of the answer and what it holds.
	 */
	protected function ask_for_rewrite( $way, $post_id, array $input = [] ) {
		if ( $way === 'the REST route' ) {
			return $this->send_to_rest_api( 'POST', '/duplicate-post/v1/rewrite/' . $post_id, $input );
		}

		$input = \array_merge( [ 'post_id' => $post_id ], $input );

		if ( $way === 'the ability over REST' ) {
			return $this->send_to_rest_api( 'POST', '/wp-abilities/v1/abilities/duplicate-post/rewrite/run', [ 'input' => $input ] );
		}

		return $this->run_ability_from_php( 'duplicate-post/rewrite', ( $way === 'the ability from PHP' ) ? $input : (object) $input );
	}

	/**
	 * Runs an ability of the plugin the way PHP code of other software does.
	 *
	 * The answer gets the status 200. A refusal gets the status that the error carries for a REST answer,
	 * or 0 when it carries none, and holds the code, the message and the data of the error, as a REST answer does.
	 *
	 * @param string                      $name  The name of the ability.
	 * @param array<string, mixed>|object $input The input of the ability.
	 *
	 * @return array{status: int, data: mixed} The status of the answer and what it holds.
	 */
	private function run_ability_from_php( $name, $input ) {
		$result = \wp_get_ability( $name )->execute( $input );
		if ( ! \is_wp_error( $result ) ) {
			return [
				'status' => 200,
				'data'   => $result,
			];
		}

		return [
			'status' => ( $result->get_error_data()['status'] ?? 0 ),
			'data'   => [
				'code'    => $result->get_error_code(),
				'message' => $result->get_error_message(),
				'data'    => $result->get_error_data(),
			],
		];
	}

	/**
	 * Asks which data the plugins add for a page that the Elementor editor opens, the way Elementor does.
	 *
	 * @param int                  $post_id The page.
	 * @param array<string, mixed> $config  The data that is there already.
	 *
	 * @return array<string, mixed> The data with what the plugins add.
	 */
	protected function get_elementor_config( $post_id, array $config ) {
		return $this->let_wordpress_ask( 'elementor/document/config', $config, $post_id );
	}

	/**
	 * Asks which bulk actions the plugin adds to the list of posts of a type.
	 *
	 * @param string $post_type The post type.
	 *
	 * @return array<int, string> The names of the actions, the way the form of the list sends them.
	 */
	protected function get_bulk_actions( $post_type ) {
		return \array_keys( $this->let_wordpress_ask( 'bulk_actions-edit-' . $post_type, [] ) );
	}

	/**
	 * Asks which links the list of posts shows under a post.
	 *
	 * @param WP_Post $post The post.
	 *
	 * @return array<int, string> The names of the links that the plugins add.
	 */
	protected function get_row_links( WP_Post $post ) {
		$hook_name = ( \is_post_type_hierarchical( $post->post_type ) ) ? 'page_row_actions' : 'post_row_actions';

		return \array_keys( $this->let_wordpress_ask( $hook_name, [], $post ) );
	}

	/**
	 * Does a bulk action on the list of posts of a type.
	 *
	 * @param string          $action    The name of the action, the way the form of the list sends it.
	 * @param string          $post_type The post type of the list.
	 * @param array<int, int> $post_ids  The posts that are ticked.
	 *
	 * @return string The address that WordPress goes to afterwards.
	 */
	protected function do_bulk_action( $action, $post_type, array $post_ids ) {
		return $this->let_wordpress_ask( 'handle_bulk_actions-edit-' . $post_type, \admin_url( 'edit.php' ), $action, $post_ids );
	}

	/**
	 * Does what WordPress does when a user follows the link "Rewrite & Republish" of a post, with the check that the link carries.
	 *
	 * A rewrite that starts ends the process with a redirect. So this is only for a post that the plugin refuses.
	 *
	 * @param WP_Post $post The post.
	 *
	 * @return void
	 */
	protected function follow_rewrite_link( WP_Post $post ) {
		$query = [
			'action'   => 'duplicate_post_rewrite',
			'post'     => (string) $post->ID,
			'_wpnonce' => \wp_create_nonce( 'duplicate_post_rewrite_' . $post->ID ),
		];

		foreach ( $query as $name => $value ) {
			$_GET[ $name ]     = $value;
			$_REQUEST[ $name ] = $value;
		}

		$this->let_wordpress_announce( 'admin_action_duplicate_post_rewrite' );
	}

	/**
	 * Asks which links the Plugins screen shows in the row of a plugin.
	 *
	 * @param array{actions: array<int|string, string>, details: array<int|string, string>} $links       The links that WordPress and other plugins already put in the row.
	 * @param string|null                                                                   $plugin_file The main file of the plugin, as WordPress names it. Null for Duplicate Post itself.
	 *
	 * @return array{actions: array<int|string, string>, details: array<int|string, string>} The links under the name, and the links after the description.
	 */
	protected function get_plugins_screen_links( array $links, $plugin_file = null ) {
		$plugin_file ??= \plugin_basename( \DUPLICATE_POST_FILE );

		return [
			'actions' => $this->let_wordpress_ask( 'plugin_action_links_' . $plugin_file, $links['actions'], $plugin_file, [], 'all' ),
			'details' => $this->let_wordpress_ask( 'plugin_row_meta', $links['details'], $plugin_file, [], 'all' ),
		];
	}

	/**
	 * Lets the moment arrive for which a post was scheduled: the scheduler of WordPress publishes it.
	 *
	 * @param int $post_id The scheduled post.
	 *
	 * @return string The moment, in the time of the site.
	 */
	protected function let_scheduled_moment_arrive( $post_id ) {
		$moment = $this->move_scheduled_moment_to_the_past( $post_id );

		$this->run_timer_of_scheduled_post( $post_id );

		return $moment;
	}

	/**
	 * Does what the scheduler of WordPress does when the timer of a scheduled post runs.
	 *
	 * @param int $post_id The post.
	 *
	 * @return void
	 */
	protected function run_timer_of_scheduled_post( $post_id ) {
		$this->let_wordpress_announce( 'publish_future_post', $post_id );
	}

	/**
	 * Changes the moment for which a post was scheduled to a minute ago. The post stays scheduled.
	 *
	 * @param int $post_id The scheduled post.
	 *
	 * @return string The moment, in the time of the site.
	 */
	protected function move_scheduled_moment_to_the_past( $post_id ) {
		global $wpdb;

		$moment_gmt = \gmdate( 'Y-m-d H:i:s', ( \time() - \MINUTE_IN_SECONDS ) );
		$moment     = \get_date_from_gmt( $moment_gmt );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- WordPress does not accept a past date for a scheduled post.
		$wpdb->update(
			$wpdb->posts,
			[
				'post_date'     => $moment,
				'post_date_gmt' => $moment_gmt,
			],
			[ 'ID' => $post_id ],
		);
		\clean_post_cache( $post_id );

		return $moment;
	}

	/**
	 * Copies a post in the way that the test class asks for.
	 *
	 * The bulk action "Clone" and the REST route take no status and no parent. So a copy that
	 * passes one is always made with the documented function.
	 *
	 * @param WP_Post $post         The post to copy.
	 * @param mixed   ...$arguments The status and the parent of the copy, as far as the other code gives them.
	 *
	 * @return mixed What the plugin hands back: the ID of the copy when it made one.
	 */
	protected function copy_post( WP_Post $post, ...$arguments ) {
		if ( $arguments === [] && $this->get_way_to_copy() === 'the bulk action' ) {
			return $this->copy_post_with_bulk_action( $post );
		}

		if ( $arguments === [] && $this->get_way_to_copy() === 'the REST route' ) {
			return $this->copy_post_with_rest_route( $post );
		}

		return $this->copy_post_with_documented_function( $post, ...$arguments );
	}

	/**
	 * Copies a post the way other code does, with the documented function.
	 *
	 * @param WP_Post $post         The post to copy.
	 * @param mixed   ...$arguments The status and the parent of the copy, as far as the other code gives them.
	 *
	 * @return mixed What the plugin hands back: the ID of the copy when it made one.
	 */
	protected function copy_post_with_documented_function( WP_Post $post, ...$arguments ) {
		return \duplicate_post_create_duplicate( $post, ...$arguments );
	}

	/**
	 * Copies a post the way a user does who ticks it in the list of posts and chooses the bulk action "Clone".
	 *
	 * The bulk action hands back an address. The copy is the post that was added and that names the post as its original.
	 *
	 * @param WP_Post $post The post to copy.
	 *
	 * @return int|null The ID of the copy, or nothing when no copy was made.
	 */
	private function copy_post_with_bulk_action( WP_Post $post ) {
		$posts_before = $this->get_all_post_ids();

		$this->do_bulk_action( 'duplicate_post_bulk_clone', $post->post_type, [ $post->ID ] );

		foreach ( \array_diff( $this->get_all_post_ids(), $posts_before ) as $added_id ) {
			$original = $this->get_original_of( $added_id );

			if ( $original instanceof WP_Post && $original->ID === $post->ID ) {
				return $added_id;
			}
		}

		return null;
	}

	/**
	 * Copies a post the way other software does, with a request to the REST route of the plugin.
	 *
	 * @param WP_Post $post The post to copy.
	 *
	 * @return int|null The ID of the copy, or nothing when no copy was made.
	 */
	private function copy_post_with_rest_route( WP_Post $post ) {
		$answer = $this->ask_for_copy( 'the REST route', $post->ID );

		return ( $answer['status'] === 201 ) ? $answer['data']['id'] : null;
	}

	/**
	 * Reads the IDs of all posts of the site, whatever their type and status.
	 *
	 * @return array<int, int>
	 */
	protected function get_all_post_ids() {
		return \get_posts(
			[
				'post_type'   => \array_values( \get_post_types() ),
				'post_status' => \array_values( \get_post_stati() ),
				'numberposts' => -1,
				'fields'      => 'ids',
			],
		);
	}

	/**
	 * Asks for the address that copies a post, the way a theme does.
	 *
	 * @param mixed ...$arguments The post, the context and the kind of copy, as far as the theme gives them.
	 *
	 * @return string The address, or nothing when there is no link for this post and this user.
	 */
	protected function get_copy_link( ...$arguments ) {
		return \duplicate_post_get_clone_post_link( ...$arguments );
	}

	/**
	 * Prints the link that copies a post, the way a theme does.
	 *
	 * @param mixed ...$arguments The text, the HTML before, the HTML after and the post, as far as the theme gives them.
	 *
	 * @return string What was printed.
	 */
	protected function print_copy_link( ...$arguments ) {
		return \get_echo( 'duplicate_post_clone_post_link', $arguments );
	}

	/**
	 * Asks which post a copy was made from, the way a theme does.
	 *
	 * @param mixed ...$arguments The copy and the form of the answer, as far as the theme gives them.
	 *
	 * @return mixed The original, or nothing.
	 */
	protected function get_original_of( ...$arguments ) {
		return \duplicate_post_get_original( ...$arguments );
	}

	/**
	 * Asks whether posts of a type can be copied, the way a theme does.
	 *
	 * @param string $post_type The post type.
	 *
	 * @return bool
	 */
	protected function is_post_type_enabled( $post_type ) {
		return \duplicate_post_is_post_type_enabled( $post_type );
	}

	/**
	 * Fires a hook of WordPress at the moment of the request at which WordPress fires it.
	 *
	 * Every function attached to the hook runs, in the order WordPress calls them: those of
	 * WordPress, those of the plugin and those a test attached.
	 *
	 * @param string $hook_name    The hook.
	 * @param mixed  ...$arguments What WordPress passes along.
	 *
	 * @return void
	 */
	private function let_wordpress_announce( $hook_name, ...$arguments ) {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- This is a hook of WordPress itself.
		\do_action( $hook_name, ...$arguments );
	}

	/**
	 * Passes a value through a hook of WordPress, the way WordPress does when it asks the plugins for something.
	 *
	 * @param string $hook_name    The hook.
	 * @param mixed  ...$arguments The value, and what WordPress passes along with it.
	 *
	 * @return mixed The value after every function attached to the hook has seen it.
	 */
	private function let_wordpress_ask( $hook_name, ...$arguments ) {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- This is a hook of WordPress itself.
		return \apply_filters( $hook_name, ...$arguments );
	}
}
