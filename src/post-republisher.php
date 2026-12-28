<?php

namespace Yoast\WP\Duplicate_Post;

use WP_CLI;
use WP_Error;
use WP_Post;
use WP_REST_Request;

/**
 * Duplicate Post class to republish a rewritten post.
 *
 * @since 4.0
 *
 * @internal This class is not part of the public surface of the plugin. It can change or go away in any release.
 */
class Post_Republisher {

	/**
	 * The code of the error for a user who may not republish a copy onto its original.
	 *
	 * @var string
	 */
	private const CANNOT_REPUBLISH_ERROR_CODE = 'duplicate_post_cannot_republish';

	/**
	 * The code of the error for a republish of which WordPress did not store the original.
	 *
	 * @var string
	 */
	private const REPUBLISH_FAILED_ERROR_CODE = 'duplicate_post_republish_failed';

	/**
	 * The parameter with which a REST request asks to delete the copy after the republish.
	 *
	 * @var string
	 */
	private const DELETE_COPY_PARAMETER = 'duplicate_post_delete_copy';

	/**
	 * Post_Duplicator object.
	 *
	 * @var Post_Duplicator
	 */
	protected $post_duplicator;

	/**
	 * The post types that the plugin works on.
	 *
	 * @var Post_Types
	 */
	protected $post_types;

	/**
	 * The links between a post and its copies.
	 *
	 * @var Copy_Links
	 */
	protected $copy_links;

	/**
	 * What the user may copy.
	 *
	 * @var Copy_Permissions
	 */
	protected $copy_permissions;

	/**
	 * The copies that were republished in this request and that are deleted when it ends: the ID of the original by the ID of the copy.
	 *
	 * @var array<int, int>
	 */
	private $copies_to_delete = [];

	/**
	 * The errors of the copies that were not republished in this request, by the ID of the copy.
	 *
	 * @var array<int, WP_Error>
	 */
	private $errors = [];

	/**
	 * The requests to the REST routes for posts that are saving a copy at this moment, by the ID of the copy.
	 *
	 * @var array<int, WP_REST_Request>
	 */
	private $rest_saves = [];

	/**
	 * The abilities that are running at this moment, the last one started at the end, each with the copies that were republished in it.
	 *
	 * @var array<int, array{name: string, copies: array<int, int>}>
	 */
	private $running_abilities = [];

	/**
	 * Initializes the class.
	 *
	 * @param Post_Duplicator  $post_duplicator  The Post_Duplicator object.
	 * @param Post_Types       $post_types       The post types that the plugin works on.
	 * @param Copy_Links       $copy_links       The links between a post and its copies.
	 * @param Copy_Permissions $copy_permissions What the user may copy.
	 */
	public function __construct( Post_Duplicator $post_duplicator, Post_Types $post_types, Copy_Links $copy_links, Copy_Permissions $copy_permissions ) {
		$this->post_duplicator  = $post_duplicator;
		$this->post_types       = $post_types;
		$this->copy_links       = $copy_links;
		$this->copy_permissions = $copy_permissions;
	}

	/**
	 * Adds hooks to integrate with WordPress.
	 *
	 * @return void
	 */
	public function register_hooks() {
		\add_action( 'init', [ $this, 'register_post_statuses' ] );
		\add_filter( 'wp_insert_post_data', [ $this, 'change_post_copy_status' ], 1, 2 );

		// A copy that is saved again after its republish is a rewrite in progress again.
		\add_action( 'pre_post_update', [ $this, 'remove_mark_of_republish' ] );

		// Republish the copy at the end of every save, when its terms and custom fields are stored as well.
		\add_action( 'wp_after_insert_post', [ $this, 'republish_after_save' ], \PHP_INT_MAX, 2 );

		foreach ( $this->post_types->get_enabled() as $enabled_post_type ) {
			\add_filter( "rest_pre_insert_{$enabled_post_type}", [ $this, 'check_rest_save' ], 10, 2 );
		}
		\add_action( 'rest_api_init', [ $this, 'register_rest_fields' ] );
		\add_filter( 'rest_request_after_callbacks', [ $this, 'finish_rest_save' ], 10, 3 );

		// Send the Classic Editor to the original.
		\add_filter( 'redirect_post_location', [ $this, 'change_redirect_after_save' ], \PHP_INT_MAX, 2 );

		// Delete the republished copies to which no editor comes back.
		\add_action( 'wp_before_execute_ability', [ $this, 'start_ability' ] );
		\add_action( 'wp_after_execute_ability', [ $this, 'delete_copies_after_ability' ] );
		\add_action( 'shutdown', [ $this, 'delete_copies_after_request' ], 0 );

		// Clean up after the redirect to the original post.
		\add_action( 'load-post.php', [ $this, 'clean_up_after_redirect' ] );
		// Clean up orphaned R&R copies when opening a post for editing.
		\add_action( 'load-post.php', [ $this, 'clean_up_orphaned_copy' ], 11 );
		// Clean up the original when the copy is manually deleted from the trash.
		\add_action( 'before_delete_post', [ $this, 'clean_up_when_copy_manually_deleted' ] );
		// Ensure scheduled Rewrite and Republish posts are properly handled.
		\add_action( 'future_to_publish', [ $this, 'republish_scheduled_post' ] );
	}

	/**
	 * Adds custom post statuses.
	 *
	 * These post statuses are meant for internal use. However, we can't use the
	 * `internal` status because the REST API posts controller allows all registered
	 * statuses but the `internal` one.
	 *
	 * @return void
	 */
	public function register_post_statuses() {
		$options = [
			'label'                     => \__( 'Republish', 'duplicate-post' ),
			'exclude_from_search'       => false,
			'show_in_admin_all_list'    => false,
			'show_in_admin_status_list' => false,
		];

		\register_post_status( 'dp-rewrite-republish', $options );
	}

	/**
	 * Changes the post copy status.
	 *
	 * Runs on the `wp_insert_post_data` hook in `wp_insert_post()` when
	 * submitting the post copy.
	 *
	 * @param array $data    An array of slashed, sanitized, and processed post data.
	 * @param array $postarr An array of sanitized (and slashed) but otherwise unmodified post data.
	 *
	 * @return array An array of slashed, sanitized, and processed attachment post data.
	 */
	public function change_post_copy_status( $data, $postarr ) {
		if ( ! \array_key_exists( 'ID', $postarr ) || empty( $postarr['ID'] ) ) {
			return $data;
		}

		$post = \get_post( $postarr['ID'] );

		if ( ! $post || ! $this->copy_links->is_rewrite_copy( $post ) ) {
			return $data;
		}

		if ( $data['post_status'] === 'publish' ) {
			$data['post_status'] = 'dp-rewrite-republish';
		}

		return $data;
	}

	/**
	 * Registers the parameter with which a REST request asks to delete the copy after the republish.
	 *
	 * @return void
	 */
	public function register_rest_fields() {
		\register_rest_field(
			$this->post_types->get_enabled(),
			self::DELETE_COPY_PARAMETER,
			[
				'schema' => [
					'description' => \__( 'Whether to delete the Rewrite & Republish copy when the request that republishes it ends.', 'duplicate-post' ),
					'type'        => 'boolean',
					'context'     => [],
				],
			],
		);
	}

	/**
	 * Refuses a save of a copy over the REST routes for posts when it would republish or schedule the copy and the user may not do that.
	 *
	 * Runs before anything is saved. The autosave of the Block Editor runs the same filter, does not republish and
	 * does not expect an error here, so it goes on.
	 *
	 * @param object|WP_Error $prepared_post The post that WordPress is about to save, or the error of an earlier check.
	 * @param WP_REST_Request $request       The request.
	 *
	 * @return object|WP_Error The post, or an error when the save is refused.
	 */
	public function check_rest_save( $prepared_post, $request ) {
		if (
			\is_wp_error( $prepared_post )
			|| empty( $prepared_post->ID )
			|| \substr( $request->get_route(), -10 ) === '/autosaves'
		) {
			return $prepared_post;
		}

		$copy = \get_post( $prepared_post->ID );

		if ( ! $copy instanceof WP_Post || ! $this->copy_links->is_rewrite_copy( $copy ) ) {
			return $prepared_post;
		}

		$status        = ( $prepared_post->post_status ?? $copy->post_status );
		$original_post = $this->copy_links->get_original( $copy->ID );

		if (
			$original_post
			&& \in_array( $status, [ 'publish', 'dp-rewrite-republish', 'private', 'future' ], true )
			&& ! $this->copy_permissions->can_user_republish( $original_post )
		) {
			return $this->create_refusal();
		}

		unset( $this->errors[ $copy->ID ] );
		$this->rest_saves[ $copy->ID ] = $request;

		return $prepared_post;
	}

	/**
	 * Ends a save of a copy over the REST routes for posts, and answers with an error when the republish failed.
	 *
	 * @param object|WP_Error|null                                              $response The answer to the request.
	 * @param array<string, array<string, array<string, string>>|callable|bool> $handler  The handler of the route.
	 * @param WP_REST_Request                                                   $request  The request.
	 *
	 * @return object|WP_Error|null The answer to the request.
	 */
	public function finish_rest_save( $response, $handler, $request ) {
		$copy_id = \array_search( $request, $this->rest_saves, true );

		if ( $copy_id === false ) {
			return $response;
		}

		unset( $this->rest_saves[ $copy_id ] );

		if ( isset( $this->errors[ $copy_id ] ) && ! \is_wp_error( $response ) ) {
			return $this->errors[ $copy_id ];
		}

		return $response;
	}

	/**
	 * Removes the mark of a republish from a copy that WordPress is about to store again.
	 *
	 * A republish at the end of the save sets the mark again.
	 *
	 * @param int $post_id The ID of the post that WordPress is about to store.
	 *
	 * @return void
	 */
	public function remove_mark_of_republish( $post_id ) {
		if ( $this->copy_links->was_republished( $post_id ) && $this->copy_links->is_rewrite_copy( \get_post( $post_id ) ) ) {
			\delete_post_meta( $post_id, '_dp_has_been_republished' );
		}
	}

	/**
	 * Republishes a copy after it was saved with the status that asks for it.
	 *
	 * The post is read again by its ID, because other code can have saved it after WordPress read the given object.
	 *
	 * @param int     $post_id The ID of the saved post.
	 * @param WP_Post $post    The saved post, as WordPress read it.
	 *
	 * @return void
	 */
	public function republish_after_save( $post_id, $post ) {
		if ( $post instanceof WP_Post ) {
			$this->handle_republish_request( \get_post( $post_id ) );
		}
	}

	/**
	 * Executes the republish request.
	 *
	 * @param WP_Post $post The copy's post object.
	 *
	 * @return void
	 */
	private function handle_republish_request( $post ) {
		if ( ! $post instanceof WP_Post || ! $this->copy_links->is_rewrite_copy( $post ) ) {
			return;
		}

		$is_republishing = $this->is_copy_allowed_to_be_republished( $post );
		$is_scheduling   = ( $post->post_status === 'future' );

		// Only act on a republish submission or the scheduling of a republish.
		if ( ! $is_republishing && ! $is_scheduling ) {
			return;
		}

		$original_post = $this->copy_links->get_original( $post->ID );

		if ( ! $original_post ) {
			return;
		}

		unset( $this->copies_to_delete[ $post->ID ], $this->errors[ $post->ID ] );

		if ( ! $this->copy_permissions->can_user_republish( $original_post ) ) {
			// Undo the republish or scheduling but keep the copy's content, so the original is never overwritten.
			$this->set_copy_to_draft( $post );
			$this->errors[ $post->ID ] = $this->create_refusal();
			$this->tell_wp_cli_not_republished( $post->ID, $this->errors[ $post->ID ] );

			return;
		}

		// A scheduled copy is republished by cron at the scheduled time, not now.
		if ( ! $is_republishing ) {
			$this->tell_wp_cli_scheduled( $post, $original_post->ID );

			return;
		}

		if ( ! $this->republish( $post, $original_post ) ) {
			$this->errors[ $post->ID ] = new WP_Error(
				self::REPUBLISH_FAILED_ERROR_CODE,
				\__( 'An error occurred while republishing the post.', 'duplicate-post' ),
				[ 'status' => 500 ],
			);
			$this->tell_wp_cli_not_republished( $post->ID, $this->errors[ $post->ID ] );

			return;
		}

		$this->tell_wp_cli_republished( $post->ID, $original_post->ID );
		$this->remember_republished_copy( $post->ID, $original_post->ID );
	}

	/**
	 * Prints which post was replaced with its copy, when the request runs under WP-CLI.
	 *
	 * @param int $copy_id     The ID of the copy.
	 * @param int $original_id The ID of the original.
	 *
	 * @return void
	 */
	private function tell_wp_cli_republished( $copy_id, $original_id ) {
		if ( ! $this->is_wp_cli() ) {
			return;
		}

		WP_CLI::log(
			\sprintf(
				/* translators: %1$d: the ID of the original post, %2$d: the ID of the Rewrite & Republish copy. */
				\__( 'The post %1$d was replaced with its rewrite copy %2$d.', 'duplicate-post' ),
				$original_id,
				$copy_id,
			),
		);
	}

	/**
	 * Prints when a scheduled copy replaces its original, when the request runs under WP-CLI.
	 *
	 * @param WP_Post $copy        The copy.
	 * @param int     $original_id The ID of the original.
	 *
	 * @return void
	 */
	private function tell_wp_cli_scheduled( WP_Post $copy, $original_id ) {
		if ( ! $this->is_wp_cli() ) {
			return;
		}

		WP_CLI::log(
			\sprintf(
				/* translators: %1$d: the ID of the Rewrite & Republish copy, %2$d: the ID of the original post, %3$s: the date and time of the republish. */
				\__( 'The rewrite copy %1$d is scheduled to replace the post %2$d on %3$s.', 'duplicate-post' ),
				$copy->ID,
				$original_id,
				$copy->post_date,
			),
		);
	}

	/**
	 * Prints a warning with the reason why a copy was not republished, when the request runs under WP-CLI.
	 *
	 * @param int      $copy_id The ID of the copy, which was set back to a draft.
	 * @param WP_Error $error   The reason.
	 *
	 * @return void
	 */
	private function tell_wp_cli_not_republished( $copy_id, WP_Error $error ) {
		if ( ! $this->is_wp_cli() ) {
			return;
		}

		$draft_message = \sprintf(
			/* translators: %d: the ID of the Rewrite & Republish copy. */
			\__( 'The rewrite copy %d is a draft again.', 'duplicate-post' ),
			$copy_id,
		);

		WP_CLI::warning( $error->get_error_message() . ' ' . $draft_message );
	}

	/**
	 * Determines whether the request runs under WP-CLI.
	 *
	 * @return bool Whether the request runs under WP-CLI.
	 */
	private function is_wp_cli() {
		return \defined( 'WP_CLI' ) && \WP_CLI;
	}

	/**
	 * Remembers a republished copy, so that it is deleted when the ability or the request that republished it ends.
	 *
	 * A copy that is saved over the REST routes for posts is kept, unless the request shows that a program sends it:
	 * the Block Editor comes back for the copy.
	 *
	 * @param int $copy_id     The ID of the copy.
	 * @param int $original_id The ID of the original.
	 *
	 * @return void
	 */
	private function remember_republished_copy( $copy_id, $original_id ) {
		if ( $this->running_abilities !== [] ) {
			$this->running_abilities[ \array_key_last( $this->running_abilities ) ]['copies'][ $copy_id ] = $original_id;
		}

		if ( ! isset( $this->rest_saves[ $copy_id ] ) || $this->is_request_of_a_program( $this->rest_saves[ $copy_id ] ) ) {
			$this->copies_to_delete[ $copy_id ] = $original_id;
		}
	}

	/**
	 * Determines whether a save over the REST routes for posts shows that a program sends it, and not the Block Editor.
	 *
	 * @param WP_REST_Request $request The request.
	 *
	 * @return bool Whether the request shows that a program sends it.
	 */
	private function is_request_of_a_program( $request ) {
		return $request->get_param( self::DELETE_COPY_PARAMETER ) === true || ! empty( \rest_get_authenticated_app_password() );
	}

	/**
	 * Changes the address to which WordPress redirects after a save in wp-admin: from a republished copy the user goes to the original.
	 *
	 * The republished copy is kept until the browser arrives there. The address stays as it is for the second request of the
	 * Block Editor, which saves the meta boxes. When the copy was not republished, the user sees an error page instead.
	 *
	 * @param string $location The address.
	 * @param int    $post_id  The ID of the saved post.
	 *
	 * @return string The address.
	 */
	public function change_redirect_after_save( $location, $post_id ) {
		if ( isset( $this->errors[ $post_id ] ) ) {
			$this->show_error_page( $this->errors[ $post_id ] );
		}

		if ( ! isset( $this->copies_to_delete[ $post_id ] ) ) {
			return $location;
		}

		$original_id = $this->copies_to_delete[ $post_id ];
		unset( $this->copies_to_delete[ $post_id ] );

		if ( isset( $_GET['meta-box-loader'] ) ) {
			return $location;
		}

		return \add_query_arg(
			[
				'dprepublished' => 1,
				'dpcopy'        => $post_id,
				'dpnonce'       => \wp_create_nonce( 'dp-republish' ),
			],
			\admin_url( 'post.php?action=edit&post=' . $original_id ),
		);
	}

	/**
	 * Remembers that an ability starts.
	 *
	 * @param string $ability_name The name of the ability.
	 *
	 * @return void
	 */
	public function start_ability( $ability_name ) {
		$this->running_abilities[] = [
			'name'   => $ability_name,
			'copies' => [],
		];
	}

	/**
	 * Deletes the copies that were republished while an ability ran, except a copy that a REST request is still saving.
	 *
	 * WordPress does not announce the end of an ability that answers with an error. So the abilities that started
	 * after this one have ended as well.
	 *
	 * @param string $ability_name The name of the ability that has run.
	 *
	 * @return void
	 */
	public function delete_copies_after_ability( $ability_name ) {
		if ( ! \in_array( $ability_name, \array_column( $this->running_abilities, 'name' ), true ) ) {
			return;
		}

		$copies = [];
		do {
			$ability = \array_pop( $this->running_abilities );
			$copies += $ability['copies'];
		} while ( $ability['name'] !== $ability_name );

		$this->delete_republished_copies( \array_diff_key( $copies, $this->rest_saves ) );
	}

	/**
	 * Deletes the republished copies that are still there when the request ends, except those to which an editor comes back.
	 *
	 * @return void
	 */
	public function delete_copies_after_request() {
		$this->delete_republished_copies( $this->copies_to_delete );
	}

	/**
	 * Deletes copies that still exist and carry the mark of a republish.
	 *
	 * @param array<int, int> $copies The ID of the original by the ID of the copy.
	 *
	 * @return void
	 */
	private function delete_republished_copies( array $copies ) {
		foreach ( $copies as $copy_id => $original_id ) {
			unset( $this->copies_to_delete[ $copy_id ] );

			if ( $this->copy_links->was_republished( $copy_id ) ) {
				$this->delete_copy( $copy_id, $original_id );
			}
		}
	}

	/**
	 * Republishes the scheduled Rewrited and Republish post.
	 *
	 * @param WP_Post $copy The scheduled copy.
	 *
	 * @return void
	 */
	public function republish_scheduled_post( $copy ) {
		if ( ! $copy instanceof WP_Post || ! $this->copy_links->is_rewrite_copy( $copy ) ) {
			return;
		}

		$original_post = $this->copy_links->get_original( $copy->ID );

		// If the original post was permanently deleted, we don't want to republish, so trash instead.
		if ( ! $original_post ) {
			$this->delete_copy( $copy->ID, null, false );

			return;
		}

		\kses_remove_filters();
		$is_republished = $this->republish( $copy, $original_post );
		\kses_init_filters();

		if ( $is_republished ) {
			$this->delete_copy( $copy->ID, $original_post->ID );
		}
	}

	/**
	 * Cleans up Rewrite & Republish copies when opening a post for editing.
	 *
	 * A copy of the opened post that was republished and stayed behind is deleted. A copy that is stuck in the
	 * dp-rewrite-republish status and never reached the original is set back to a draft. An extra copy goes to the trash.
	 *
	 * WordPress checks later than this whether the user may edit the post.
	 *
	 * @return void
	 */
	public function clean_up_orphaned_copy() {
		if ( empty( $_GET['post'] ) || empty( $_GET['action'] ) || $_GET['action'] !== 'edit' ) {
			return;
		}

		$post_id = \intval( \wp_unslash( $_GET['post'] ) );
		$post    = \get_post( $post_id );

		if ( ! $post || ! \current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		if ( $this->copy_links->is_rewrite_copy( $post ) ) {
			$this->trash_extra_copy( $post );

			return;
		}

		$this->copy_links->delete_republished_copy( $post );

		$copy = $this->copy_links->get_rewrite_copy( $post );

		if ( $copy && $copy->post_status === 'dp-rewrite-republish' ) {
			$this->set_copy_to_draft( $copy );
		}
	}

	/**
	 * Moves a copy that is opened in the editor to the trash when its original names another copy that is not in the trash.
	 *
	 * A named copy that was republished and stayed behind counts as well. Without the trash of WordPress the opened copy
	 * stays, because it would be deleted for good. It also stays when the user may not delete it.
	 *
	 * @param WP_Post $copy The opened copy.
	 *
	 * @return void
	 */
	private function trash_extra_copy( WP_Post $copy ) {
		if ( isset( $_GET['meta-box-loader'] ) || ! \EMPTY_TRASH_DAYS ) {
			return;
		}

		$original_id   = $this->copy_links->get_original_id( $copy->ID );
		$named_copy_id = (int) \get_post_meta( $original_id, '_dp_has_rewrite_republish_copy', true );

		if ( $named_copy_id === 0 || $named_copy_id === $copy->ID ) {
			return;
		}

		$named_copy = \get_post( $named_copy_id );

		if ( $named_copy && $named_copy->post_status !== 'trash' && \current_user_can( 'delete_post', $copy->ID ) ) {
			\wp_trash_post( $copy->ID );
		}
	}

	/**
	 * Cleans up the copied post and temporary metadata after the user has been redirected.
	 *
	 * Does nothing when the address does not name a copy of the opened post, or when the user may not edit that post.
	 *
	 * @return void
	 */
	public function clean_up_after_redirect() {
		if ( ! empty( $_GET['dprepublished'] ) && ! empty( $_GET['dpcopy'] ) && ! empty( $_GET['post'] ) ) {
			$copy_id = \intval( \wp_unslash( $_GET['dpcopy'] ) );
			$post_id = \intval( \wp_unslash( $_GET['post'] ) );

			\check_admin_referer( 'dp-republish', 'dpnonce' );

			$copy = \get_post( $copy_id );

			if (
				! $copy
				|| ! $this->copy_links->is_rewrite_copy( $copy )
				|| $this->copy_links->get_original_id( $copy_id ) !== $post_id
				|| ! \current_user_can( 'edit_post', $post_id )
			) {
				return;
			}

			if ( $this->copy_links->was_republished( $copy_id ) ) {
				$this->delete_copy( $copy_id, $post_id );
			}
			else {
				\wp_die( \esc_html__( 'An error occurred while deleting the Rewrite & Republish copy.', 'duplicate-post' ) );
			}
		}
	}

	/**
	 * Republishes the post by overwriting the original post.
	 *
	 * When WordPress does not store the original, the copy is set back to a draft.
	 *
	 * @param WP_Post $post          The Rewrite & Republish copy.
	 * @param WP_Post $original_post The original post.
	 *
	 * @return bool Whether WordPress stored the original.
	 */
	public function republish( WP_Post $post, WP_Post $original_post ) {

		/**
		 * Fires before the Rewrite & Republish copy is republished to the original post.
		 *
		 * This action runs before any content, taxonomies, or meta are copied from the
		 * Rewrite & Republish copy to the original post. Use this hook to perform actions
		 * or modifications before the republishing process begins.
		 *
		 * @since 4.6
		 *
		 * @param WP_Post $post          The Rewrite & Republish copy.
		 * @param WP_Post $original_post The original post that will be overwritten.
		 */
		\do_action( 'duplicate_post_before_republish', $post, $original_post );

		// Remove WordPress default filter so a new revision is not created on republish.
		\remove_action( 'post_updated', 'wp_save_post_revision', 10 );

		// Republish taxonomies and meta.
		$this->republish_post_taxonomies( $post );
		$this->republish_post_meta( $post );

		// Republish the post.
		$is_republished = $this->republish_post_elements( $post, $original_post );

		if ( $is_republished ) {
			// Move the copy's attachments to the original, before the copy is deleted.
			$this->republish_attachments( $post, $original_post );

			// Mark the copy as already published.
			\update_post_meta( $post->ID, '_dp_has_been_republished', '1' );
		}

		// Re-enable the creation of a new revision.
		\add_action( 'post_updated', 'wp_save_post_revision', 10, 1 );

		if ( ! $is_republished ) {
			$this->set_copy_to_draft( $post );

			return false;
		}

		/**
		 * Fires after the Rewrite & Republish copy has been republished to the original post.
		 *
		 * This action runs after all content, taxonomies, and meta have been copied from
		 * the Rewrite & Republish copy to the original post. The copy is marked as republished
		 * but has not yet been deleted. Use this hook to perform cleanup or additional
		 * processing after the republishing is complete.
		 *
		 * @since 4.6
		 *
		 * @param WP_Post $post          The Rewrite & Republish copy.
		 * @param WP_Post $original_post The original post that has been updated.
		 */
		\do_action( 'duplicate_post_after_republish', $post, $original_post );

		return true;
	}

	/**
	 * Deletes the copy and associated post meta, if applicable.
	 *
	 * @param int      $copy_id            The copy's ID.
	 * @param int|null $post_id            The original post's ID. Optional.
	 * @param bool     $permanently_delete Whether to permanently delete the copy. Defaults to true.
	 *
	 * @return void
	 */
	public function delete_copy( $copy_id, $post_id = null, $permanently_delete = true ) {
		/**
		 * Fires before deleting a Rewrite & Republish copy.
		 *
		 * @param int $copy_id The copy's ID.
		 * @param int $post_id The original post's ID..
		 */
		\do_action( 'duplicate_post_after_rewriting', $copy_id, $post_id );

		// Delete the copy bypassing the trash so it also deletes the copy post meta.
		\wp_delete_post( $copy_id, $permanently_delete );

		if ( $post_id !== null ) {
			// Delete the meta that marks the original post as having this copy. A mark that names another copy stays.
			\delete_post_meta( $post_id, '_dp_has_rewrite_republish_copy', $copy_id );
		}
	}

	/**
	 * Republishes the post elements overwriting the original post.
	 *
	 * @param WP_Post $post          The post object.
	 * @param WP_Post $original_post The original post.
	 *
	 * @return bool Whether WordPress stored the original.
	 */
	protected function republish_post_elements( $post, $original_post ) {
		// Cast to array and not alter the copy's original object.
		$post_to_be_rewritten = clone $post;

		// Prepare post data for republishing.
		$post_to_be_rewritten->ID          = $original_post->ID;
		$post_to_be_rewritten->post_name   = $original_post->post_name;
		$post_to_be_rewritten->post_status = $this->determine_post_status( $post, $original_post );

		/**
		 * Yoast SEO and other plugins prevent from accidentally updating another post's
		 * data (e.g. the Yoast SEO metadata by checking the $_POST data ID with the post object ID.
		 * We need to overwrite the $_POST data ID to allow updating the original post.
		 */
		$sent_form   = $_POST;
		$_POST['ID'] = $original_post->ID;

		// Republish the original post.
		$rewritten_post_id = \wp_update_post( $post_to_be_rewritten );

		if ( isset( $sent_form['ID'] ) ) {
			$_POST['ID'] = $sent_form['ID'];
		}
		else {
			unset( $_POST['ID'] );
		}

		return $rewritten_post_id !== 0;
	}

	/**
	 * Attaches the media attached to the copy to the original post.
	 *
	 * Deleting the copy would otherwise move its attachments to the copy's parent post,
	 * or leave them unattached when the copy has no parent.
	 *
	 * @param WP_Post $post          The copy's post object.
	 * @param WP_Post $original_post The original post.
	 *
	 * @return void
	 */
	private function republish_attachments( $post, $original_post ) {
		$attachment_ids = \get_children(
			[
				'post_parent' => $post->ID,
				'post_type'   => 'attachment',
				'post_status' => 'any',
				'fields'      => 'ids',
			],
		);

		foreach ( $attachment_ids as $attachment_id ) {
			\wp_update_post(
				[
					'ID'          => $attachment_id,
					'post_parent' => $original_post->ID,
				],
			);
		}
	}

	/**
	 * Republishes the post taxonomies overwriting the ones of the original post.
	 *
	 * @param WP_Post $post The copy's post object.
	 *
	 * @return void
	 */
	protected function republish_post_taxonomies( $post ) {
		$original_post_id = $this->copy_links->get_original_id( $post->ID );

		$copy_taxonomies_options = [
			'taxonomies_excludelist' => [],
			'use_filters'            => false,
			'copy_format'            => true,
		];
		$this->post_duplicator->copy_post_taxonomies( $original_post_id, $post, $copy_taxonomies_options );
	}

	/**
	 * Republishes the post meta overwriting the ones of the original post.
	 *
	 * @param WP_Post $post The copy's post object.
	 *
	 * @return void
	 */
	protected function republish_post_meta( $post ) {
		$original_post_id = $this->copy_links->get_original_id( $post->ID );

		$copy_meta_options = [
			'meta_excludelist' => [],
			'use_filters'      => false,
			'copy_thumbnail'   => true,
			'copy_template'    => true,
		];
		$this->post_duplicator->copy_post_meta_info( $original_post_id, $post, $copy_meta_options );
	}

	/**
	 * Sets a copy that was not republished back to a draft.
	 *
	 * Preserves the copy's content, so that the user finds it in the list of posts and can republish it again.
	 *
	 * @param WP_Post $post The copy's post object.
	 *
	 * @return void
	 */
	private function set_copy_to_draft( WP_Post $post ) {
		\delete_post_meta( $post->ID, '_dp_has_been_republished' );

		\wp_update_post(
			[
				'ID'          => $post->ID,
				'post_status' => 'draft',
			],
		);
	}

	/**
	 * Creates the error for a user who may not republish a copy onto its original.
	 *
	 * @return WP_Error The error.
	 */
	private function create_refusal() {
		return new WP_Error(
			self::CANNOT_REPUBLISH_ERROR_CODE,
			\__( 'You are not allowed to republish this post.', 'duplicate-post' ),
			[ 'status' => 403 ],
		);
	}

	/**
	 * Ends the request with the page for a copy that was not republished.
	 *
	 * @param WP_Error $error The reason.
	 *
	 * @return void
	 */
	private function show_error_page( WP_Error $error ) {
		if ( $error->get_error_code() === self::CANNOT_REPUBLISH_ERROR_CODE ) {
			\wp_die(
				\esc_html( $error->get_error_message() ),
				\esc_html__( 'Permission denied', 'duplicate-post' ),
				[ 'response' => 403 ],
			);
		}

		\wp_die( \esc_html( $error->get_error_message() ) );
	}

	/**
	 * Determines the post status to use when publishing the Rewrite & Republish copy.
	 *
	 * @param WP_Post $post          The post object.
	 * @param WP_Post $original_post The original post object.
	 *
	 * @return string The post status to use.
	 */
	protected function determine_post_status( $post, $original_post ) {
		if ( $original_post->post_status === 'trash' ) {
			return 'trash';
		}

		if ( $post->post_status === 'private' ) {
			return 'private';
		}

		return 'publish';
	}

	/**
	 * Deletes the original post meta that flags it as having a copy when the copy is manually deleted.
	 *
	 * @param int $post_id Post ID of a post that is going to be deleted.
	 *
	 * @return void
	 */
	public function clean_up_when_copy_manually_deleted( $post_id ) {
		$post = \get_post( $post_id );

		if ( ! $this->copy_links->is_rewrite_copy( $post ) ) {
			return;
		}

		// A mark that names another copy stays.
		$original_post_id = $this->copy_links->get_original_id( $post_id );
		\delete_post_meta( $original_post_id, '_dp_has_rewrite_republish_copy', $post_id );
	}

	/**
	 * Determines whether a Rewrite & Republish copy can be republished.
	 *
	 * @param WP_Post $post The post object.
	 *
	 * @return bool Whether the Rewrite & Republish copy can be republished.
	 */
	private function is_copy_allowed_to_be_republished( WP_Post $post ) {
		return \in_array( $post->post_status, [ 'dp-rewrite-republish', 'private' ], true );
	}

	/* ********************* DEPRECATED METHODS ********************* */

	/**
	 * Executes the republish request.
	 *
	 * @deprecated 4.8
	 * @codeCoverageIgnore
	 *
	 * @param WP_Post $post The copy's post object.
	 *
	 * @return void
	 */
	public function republish_request( $post ) {
		\_deprecated_function( __METHOD__, 'Yoast Duplicate Post 4.8' );

		$this->handle_republish_request( $post );
	}

	/**
	 * Checks whether a request is the Classic Editor POST request.
	 *
	 * @deprecated 4.8
	 * @codeCoverageIgnore
	 *
	 * @return bool Whether the request is the Classic Editor POST request.
	 */
	public function is_classic_editor_post_request() {
		\_deprecated_function( __METHOD__, 'Yoast Duplicate Post 4.8' );

		if ( ( \defined( 'REST_REQUEST' ) && \REST_REQUEST ) || \wp_doing_ajax() ) {
			return false;
		}

		return isset( $_GET['meta-box-loader'] ) === false;
	}

	/**
	 * Determines whether the current request is a REST request.
	 *
	 * @deprecated 4.8
	 * @codeCoverageIgnore
	 *
	 * @return bool Whether or not the request is a REST request.
	 */
	public function is_rest_request() {
		\_deprecated_function( __METHOD__, 'Yoast Duplicate Post 4.8' );

		return \defined( 'REST_REQUEST' ) && \REST_REQUEST;
	}

	/**
	 * Republishes the original post with the passed post, when using the Block Editor.
	 *
	 * @deprecated 4.8
	 * @codeCoverageIgnore
	 *
	 * @param WP_Post $post The copy's post object.
	 *
	 * @return void
	 */
	public function republish_after_rest_api_request( $post ) {
		\_deprecated_function( __METHOD__, 'Yoast Duplicate Post 4.8' );

		$this->handle_republish_request( $post );
	}

	/**
	 * Republishes the original post with the passed post, when using the Classic Editor.
	 *
	 * @deprecated 4.8
	 * @codeCoverageIgnore
	 *
	 * @param int     $post_id The copy's post ID.
	 * @param WP_Post $post    The copy's post object.
	 *
	 * @return void
	 */
	public function republish_after_post_request( $post_id, $post ) {
		\_deprecated_function( __METHOD__, 'Yoast Duplicate Post 4.8' );

		$this->handle_republish_request( $post );
	}
}
