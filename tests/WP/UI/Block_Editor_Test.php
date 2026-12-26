<?php

namespace Yoast\WP\Duplicate_Post\Tests\WP\UI;

use WP_REST_Request;
use WP_REST_Response;
use Yoast\WP\Duplicate_Post\Service_Provider;
use Yoast\WP\Duplicate_Post\UI\Block_Editor;
use Yoast\WPTestUtils\WPIntegration\TestCase;

/**
 * Integration tests for the Block_Editor class.
 *
 * @coversDefaultClass \Yoast\WP\Duplicate_Post\UI\Block_Editor
 */
final class Block_Editor_Test extends TestCase {

	/**
	 * The instance under test.
	 *
	 * @var Block_Editor
	 */
	private $instance;

	/**
	 * The ID of the original.
	 *
	 * @var int
	 */
	private $original_id;

	/**
	 * The ID of the copy.
	 *
	 * @var int
	 */
	private $copy_id;

	/**
	 * Sets up the instance under test, an original and its copy.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		$this->instance = Service_Provider::get_container()->get( Block_Editor::class );

		$this->original_id = $this->factory->post->create();
		$this->copy_id     = $this->factory->post->create();
		\update_post_meta( $this->copy_id, '_dp_original', $this->original_id );
	}

	/**
	 * Tests that the original leaves the suggestions for its Rewrite & Republish copy, and that the others keep their place.
	 *
	 * @covers ::remove_original_from_wpseo_link_suggestions
	 * @covers \Yoast\WP\Duplicate_Post\Copy_Links::get_original_id
	 * @covers \Yoast\WP\Duplicate_Post\Copy_Links::is_rewrite_copy
	 *
	 * @return void
	 */
	public function test_original_is_removed_from_the_suggestions_for_its_rewrite_copy() {
		\update_post_meta( $this->copy_id, '_dp_is_rewrite_republish_copy', 1 );

		$suggestions = $this->get_suggestions();

		$this->assertSame(
			[
				0 => $suggestions[0],
				2 => $suggestions[2],
			],
			$this->instance->remove_original_from_wpseo_link_suggestions( $suggestions, $this->copy_id, 'post' ),
		);
	}

	/**
	 * Tests that the suggestions stay as they are in every other case.
	 *
	 * @covers ::remove_original_from_wpseo_link_suggestions
	 * @covers \Yoast\WP\Duplicate_Post\Copy_Links::is_rewrite_copy
	 *
	 * @dataProvider provide_other_requests
	 *
	 * @param string $subject     What the suggestions are for.
	 * @param string $object_type The type of object that Yoast SEO names.
	 *
	 * @return void
	 */
	public function test_suggestions_stay_as_they_are( $subject, $object_type ) {
		$object_ids = [
			'a copy that is no Rewrite & Republish copy' => $this->copy_id,
			'the original'                               => $this->original_id,
			'a post that does not exist'                 => ( $this->copy_id + 1000 ),
			'a Rewrite & Republish copy'                 => $this->copy_id,
		];

		if ( $subject === 'a Rewrite & Republish copy' ) {
			\update_post_meta( $this->copy_id, '_dp_is_rewrite_republish_copy', 1 );
		}

		$suggestions = $this->get_suggestions();

		$this->assertSame(
			$suggestions,
			$this->instance->remove_original_from_wpseo_link_suggestions( $suggestions, $object_ids[ $subject ], $object_type ),
		);
	}

	/**
	 * Provides the requests that leave the suggestions as they are.
	 *
	 * @return array<string, array<int, string>>
	 */
	public static function provide_other_requests() {
		return [
			'a copy that is no Rewrite & Republish copy' => [ 'a copy that is no Rewrite & Republish copy', 'post' ],
			'the original'                               => [ 'the original', 'post' ],
			'a post that does not exist'                 => [ 'a post that does not exist', 'post' ],
			'a term with the ID of a Rewrite & Republish copy' => [ 'a Rewrite & Republish copy', 'term' ],
		];
	}

	/**
	 * Tests removing the permalink fields from a Rewrite & Republish response.
	 *
	 * @covers ::remove_rewrite_republish_permalink
	 * @covers \Yoast\WP\Duplicate_Post\Copy_Links::is_rewrite_copy
	 *
	 * @return void
	 */
	public function test_remove_rewrite_republish_permalink() {
		$copy = self::factory()->post->create_and_get();
		\update_post_meta( $copy->ID, '_dp_is_rewrite_republish_copy', 1 );

		$request = new WP_REST_Request( 'GET', '/wp/v2/posts/' . $copy->ID );
		$request->set_param( 'context', 'edit' );
		$response = new WP_REST_Response(
			[
				'permalink_template' => 'https://example.com/%postname%/',
				'generated_slug'     => $copy->post_name,
				'title'              => [ 'raw' => $copy->post_title ],
			],
		);

		$filtered_response = $this->instance->remove_rewrite_republish_permalink( $response, $copy, $request );
		$data              = $filtered_response->get_data();

		$this->assertArrayNotHasKey( 'permalink_template', $data );
		$this->assertArrayNotHasKey( 'generated_slug', $data );
		$this->assertSame( [ 'raw' => $copy->post_title ], $data['title'] );
	}

	/**
	 * Tests that normal REST responses retain their permalink fields.
	 *
	 * @covers ::remove_rewrite_republish_permalink
	 * @covers \Yoast\WP\Duplicate_Post\Copy_Links::is_rewrite_copy
	 *
	 * @return void
	 */
	public function test_remove_rewrite_republish_permalink_does_not_change_normal_post() {
		$post    = self::factory()->post->create_and_get();
		$request = new WP_REST_Request( 'GET', '/wp/v2/posts/' . $post->ID );
		$request->set_param( 'context', 'edit' );
		$response = new WP_REST_Response(
			[
				'permalink_template' => 'https://example.com/%postname%/',
				'generated_slug'     => $post->post_name,
			],
		);

		$data = $this->instance->remove_rewrite_republish_permalink( $response, $post, $request )->get_data();

		$this->assertArrayHasKey( 'permalink_template', $data );
		$this->assertArrayHasKey( 'generated_slug', $data );
	}

	/**
	 * Returns three suggestions, with the original in the middle.
	 *
	 * @return array<int, object> The suggestions.
	 */
	private function get_suggestions() {
		return [
			(object) [ 'object_id' => ( $this->original_id + 2000 ) ],
			(object) [ 'object_id' => $this->original_id ],
			(object) [ 'object_id' => ( $this->original_id + 3000 ) ],
		];
	}
}
