<?php

namespace Yoast\WP\Duplicate_Post\Tests\WP\Regression;

use WP_Post;

/**
 * Describes what happens to the custom fields of Elementor in a copy, in a rewrite copy and in a republish.
 *
 * Elementor itself is not loaded. The site only says that it is active, and the tests store its fields by hand.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 *
 * @coversNothing
 */
final class Elementor_Fields_Test extends Separate_Request_TestCase {

	use Stored_Rewrites;

	/**
	 * The fields that hold what Elementor generated from the content of a page.
	 *
	 * @var array<int, string>
	 */
	private const GENERATED_FIELDS = [
		'_elementor_css',
		'_elementor_element_cache',
		'_elementor_global_class_usage_indexed',
		'_elementor_global_class_usage_indexed_preview',
		'_elementor_page_assets',
		'_elementor_used_global_class',
		'_elementor_used_global_class_preview',
		'elementor-interactions-cache',
	];

	/**
	 * What Elementor was asked to clear: the path of the styles.
	 *
	 * @var array<int, array<int, int|string>>
	 */
	private $cleared_styles = [];

	/**
	 * The kind of request: the first value of a case, or a wp-admin page.
	 *
	 * @return string
	 */
	protected function get_request_kind() {
		return ( $this->getProvidedData()[0] ?? Test_Request::WP_ADMIN );
	}

	/**
	 * The role of the user who makes the request. Nobody is logged in when the scheduler runs.
	 *
	 * @return string
	 */
	protected function get_user_role() {
		return ( $this->get_request_kind() === Test_Request::SCHEDULER ) ? '' : 'administrator';
	}

	/**
	 * The other plugins that are active during the request.
	 *
	 * @return array<int, string>
	 */
	protected function get_other_plugins() {
		return ( \strpos( $this->getName( false ), 'without_elementor' ) !== false ) ? [] : [ 'elementor' ];
	}

	/**
	 * The way in which the tests of the class make a copy.
	 *
	 * @return string
	 */
	protected function get_way_to_copy() {
		return ( $this->get_request_kind() === Test_Request::REST_API ) ? 'the REST route' : 'the documented function';
	}

	/**
	 * Listens to what Elementor is asked to clear.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		\add_action(
			'elementor/atomic-widgets/styles/clear',
			function ( $path ) {
				$this->cleared_styles[] = $path;
			},
		);
	}

	/**
	 * Tests that a copy gets the content and the settings of an Elementor page, and not what Elementor generated from them.
	 *
	 * @dataProvider provide_requests_of_a_user
	 *
	 * @param string $request_kind The kind of request.
	 *
	 * @return void
	 */
	public function test_generated_fields_are_left_out_of_a_copy( $request_kind ) {
		$this->assert_elementor_is_active( true );

		$original = $this->create_elementor_page();
		$copy     = $this->copy( $original );

		$this->assertSame( $this->get_fields_of_the_page( 'original' ), $this->get_elementor_fields( $copy->ID ), 'The copy differs for the request ' . $request_kind );
		$this->assertSame( $this->get_all_fields( 'original' ), $this->get_elementor_fields( $original->ID ) );
		$this->assertSame( [], $this->cleared_styles );
	}

	/**
	 * Tests that a rewrite copy gets the content and the settings of an Elementor page, and not what Elementor generated from them.
	 *
	 * @dataProvider provide_requests_of_a_user
	 *
	 * @param string $request_kind The kind of request.
	 *
	 * @return void
	 */
	public function test_generated_fields_are_left_out_of_a_rewrite_copy( $request_kind ) {
		$this->assert_elementor_is_active( true );

		$original = $this->create_elementor_page();
		$copy     = $this->start_rewrite( $original, $request_kind );

		$this->assertSame( $this->get_fields_of_the_page( 'original' ), $this->get_elementor_fields( $copy->ID ) );
		$this->assertSame( $this->get_all_fields( 'original' ), $this->get_elementor_fields( $original->ID ) );
		$this->assertSame( [], $this->cleared_styles );
	}

	/**
	 * Provides the kinds of request in which a user copies a post.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function provide_requests_of_a_user() {
		return [
			'a wp-admin page'           => [ Test_Request::WP_ADMIN ],
			'a request to the REST API' => [ Test_Request::REST_API ],
		];
	}

	/**
	 * Tests that a republish gives the original the content of the copy, that the original keeps nothing that Elementor generated
	 * for either of the two, that it loses the two fields that the copy does not have, and that Elementor clears its styles.
	 *
	 * @dataProvider provide_republishes
	 *
	 * @param string             $request_kind   The kind of request.
	 * @param array<int, string> $removed_fields The fields that the user removed from the copy.
	 *
	 * @return void
	 */
	public function test_original_is_refreshed_after_a_republish( $request_kind, array $removed_fields ) {
		$this->assert_elementor_is_active( true );

		$original = $this->create_elementor_page();
		$copy     = $this->store_rewrite_of_elementor_page( $original, $request_kind, $removed_fields );

		$this->republish( $copy, $request_kind );

		$this->assertSame( 'The rewritten text.', \get_post( $original->ID )->post_content );
		$this->assertSame(
			\array_diff_key( $this->get_fields_of_the_page( 'copy' ), \array_flip( $removed_fields ) ),
			$this->get_elementor_fields( $original->ID ),
		);
		$this->assertSame( 'green', \get_post_meta( $original->ID, 'colour', true ), 'The original lost a field that is not one of Elementor.' );
		$this->assertSame(
			[
				[ 'local', $original->ID ],
				[ 'global', $original->ID ],
				[ 'component-styles-related-posts', $original->ID ],
			],
			$this->cleared_styles,
		);
	}

	/**
	 * Provides the kinds of request in which a rewrite copy is republished, and the fields that the user removed from the copy.
	 *
	 * @return array<string, array{0: string, 1: array<int, string>}>
	 */
	public static function provide_republishes() {
		$both = [ '_elementor_edit_mode', '_elementor_page_settings' ];

		return [
			'a wp-admin page, no field removed'            => [ Test_Request::WP_ADMIN, [] ],
			'a wp-admin page, the page settings removed'   => [ Test_Request::WP_ADMIN, [ '_elementor_page_settings' ] ],
			'a wp-admin page, the edit mode removed'       => [ Test_Request::WP_ADMIN, [ '_elementor_edit_mode' ] ],
			'a request to the REST API, no field removed'  => [ Test_Request::REST_API, [] ],
			'a request to the REST API, both fields removed' => [ Test_Request::REST_API, $both ],
			'a request of the scheduler, no field removed' => [ Test_Request::SCHEDULER, [] ],
			'a request of the scheduler, both fields removed' => [ Test_Request::SCHEDULER, $both ],
		];
	}

	/**
	 * Tests that all fields are copied to a copy and to a rewrite copy on a site without Elementor.
	 *
	 * @return void
	 */
	public function test_all_fields_are_copied_without_elementor() {
		$this->assert_elementor_is_active( false );

		$original = $this->create_elementor_page();

		$this->assertSame( $this->get_all_fields( 'original' ), $this->get_elementor_fields( $this->copy( $original )->ID ) );
		$this->assertSame( $this->get_all_fields( 'original' ), $this->get_elementor_fields( $this->start_rewrite( $original, Test_Request::WP_ADMIN )->ID ) );
	}

	/**
	 * Tests that a republish on a site without Elementor writes all fields of the copy onto the original, and that the original
	 * keeps the fields that the copy does not have.
	 *
	 * @return void
	 */
	public function test_original_is_not_refreshed_without_elementor() {
		$this->assert_elementor_is_active( false );

		$original = $this->create_elementor_page();
		$copy     = $this->store_rewrite_of_elementor_page( $original, Test_Request::WP_ADMIN, [ '_elementor_edit_mode', '_elementor_page_settings' ] );

		$this->republish( $copy, Test_Request::WP_ADMIN );

		$expected                             = $this->get_all_fields( 'copy' );
		$expected['_elementor_edit_mode']     = $this->get_all_fields( 'original' )['_elementor_edit_mode'];
		$expected['_elementor_page_settings'] = $this->get_all_fields( 'original' )['_elementor_page_settings'];

		$this->assertSame( 'The rewritten text.', \get_post( $original->ID )->post_content );
		$this->assertSame( $expected, $this->get_elementor_fields( $original->ID ) );
		$this->assertSame( [], $this->cleared_styles );
	}

	/**
	 * Checks that the site says what the test expects about Elementor.
	 *
	 * @param bool $is_active Whether Elementor is expected to be active.
	 *
	 * @return void
	 */
	private function assert_elementor_is_active( $is_active ) {
		$this->assertSame( $is_active, \defined( 'ELEMENTOR_VERSION' ) );
	}

	/**
	 * Lists the fields of an Elementor page that do not depend on other fields.
	 *
	 * @param string $owner Whose fields they are: "original" or "copy".
	 *
	 * @return array<string, array<int, mixed>> The values of each field, sorted by name.
	 */
	private function get_fields_of_the_page( $owner ) {
		return [
			'_elementor_data'          => [ '[{"id":"' . $owner . '"}]' ],
			'_elementor_edit_mode'     => [ 'builder' ],
			'_elementor_page_settings' => [ [ 'hide_title' => $owner ] ],
		];
	}

	/**
	 * Lists all fields of an Elementor page, with those that Elementor generated.
	 *
	 * @param string $owner Whose fields they are: "original" or "copy".
	 *
	 * @return array<string, array<int, mixed>> The values of each field, sorted by name.
	 */
	private function get_all_fields( $owner ) {
		$fields = $this->get_fields_of_the_page( $owner );
		foreach ( self::GENERATED_FIELDS as $name ) {
			$fields[ $name ] = [ 'generated for the ' . $owner ];
		}

		\ksort( $fields, \SORT_STRING );

		return $fields;
	}

	/**
	 * Reads the fields of Elementor of a post.
	 *
	 * @param int $post_id The post.
	 *
	 * @return array<string, array<int, mixed>> The values of each field, sorted by name.
	 */
	private function get_elementor_fields( $post_id ) {
		$fields = [];
		foreach ( \array_keys( \get_post_meta( $post_id ) ) as $name ) {
			if ( \strpos( $name, 'elementor' ) !== false ) {
				$fields[ $name ] = \get_post_meta( $post_id, $name, false );
			}
		}

		\ksort( $fields, \SORT_STRING );

		return $fields;
	}

	/**
	 * Stores all fields of an Elementor page on a post.
	 *
	 * @param WP_Post $post  The post.
	 * @param string  $owner Whose fields they are: "original" or "copy".
	 *
	 * @return void
	 */
	private function store_elementor_fields( WP_Post $post, $owner ) {
		foreach ( $this->get_all_fields( $owner ) as $name => $values ) {
			\update_post_meta( $post->ID, $name, \wp_slash( $values[0] ) );
		}
	}

	/**
	 * Creates a published Elementor page that was visited, so that it has the fields that Elementor generates.
	 *
	 * @return WP_Post
	 */
	private function create_elementor_page() {
		$original = $this->create_original( 'publish', 'page' );
		$this->store_elementor_fields( $original, 'original' );

		return $original;
	}

	/**
	 * Stores a rewrite copy of an Elementor page that was saved and previewed, so that it has generated fields of its own.
	 *
	 * @param WP_Post            $original       The page that is being rewritten.
	 * @param string             $request_kind   The kind of request that is going to republish the copy.
	 * @param array<int, string> $removed_fields The fields that the user removed from the copy.
	 *
	 * @return WP_Post The rewrite copy: scheduled for the scheduler, a draft for the other kinds of request.
	 */
	private function store_rewrite_of_elementor_page( WP_Post $original, $request_kind, array $removed_fields ) {
		$fields = [ 'post_content' => 'The rewritten text.' ];
		if ( $request_kind === Test_Request::SCHEDULER ) {
			$moment = \gmdate( 'Y-m-d H:i:s', ( \time() + \DAY_IN_SECONDS ) );

			$fields['post_status']   = 'future';
			$fields['post_date']     = \get_date_from_gmt( $moment );
			$fields['post_date_gmt'] = $moment;
		}

		$copy = $this->store_rewrite_copy_of( $original, $fields );
		$this->store_elementor_fields( $copy, 'copy' );
		foreach ( $removed_fields as $name ) {
			\delete_post_meta( $copy->ID, $name );
		}

		return $copy;
	}

	/**
	 * Starts a rewrite of a post: with the bulk action on a wp-admin page, with the REST route of the plugin in a request to the REST API.
	 *
	 * @param WP_Post $original     The post.
	 * @param string  $request_kind The kind of request.
	 *
	 * @return WP_Post The rewrite copy.
	 */
	private function start_rewrite( WP_Post $original, $request_kind ) {
		if ( $request_kind === Test_Request::REST_API ) {
			$this->ask_for_rewrite( 'the REST route', $original->ID );
		}
		else {
			$this->do_bulk_action( 'duplicate_post_bulk_rewrite_republish', $original->post_type, [ $original->ID ] );
		}

		$copy = \get_post( (int) \get_post_meta( $original->ID, '_dp_has_rewrite_republish_copy', true ) );

		$this->assertInstanceOf( WP_Post::class, $copy );
		$this->assertNotSame( $original->ID, $copy->ID, 'No rewrite was started.' );

		return $copy;
	}

	/**
	 * Republishes a rewrite copy in the way of the kind of request.
	 *
	 * @param WP_Post $copy         The rewrite copy.
	 * @param string  $request_kind The kind of request.
	 *
	 * @return void
	 */
	private function republish( WP_Post $copy, $request_kind ) {
		if ( $request_kind === Test_Request::SCHEDULER ) {
			$this->let_scheduled_moment_arrive( $copy->ID );
		}
		elseif ( $request_kind === Test_Request::REST_API ) {
			$this->send_to_rest_api( 'PUT', '/wp/v2/pages/' . $copy->ID, [ 'status' => 'publish' ] );
		}
		else {
			$this->save_from_other_code( $copy, [ 'post_status' => 'publish' ] );
		}
	}
}
