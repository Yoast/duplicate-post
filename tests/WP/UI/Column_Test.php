<?php

namespace Yoast\WP\Duplicate_Post\Tests\WP\UI;

use Yoast\WP\Duplicate_Post\Service_Provider;
use Yoast\WP\Duplicate_Post\UI\Column;
use Yoast\WPTestUtils\WPIntegration\TestCase;

/**
 * Tests what the column "Original item" prints in the list of posts.
 *
 * @coversDefaultClass \Yoast\WP\Duplicate_Post\UI\Column
 */
final class Column_Test extends TestCase {

	/**
	 * The instance under test.
	 *
	 * @var Column
	 */
	private $instance;

	/**
	 * Sets up the instance under test.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		$this->instance = Service_Provider::get_container()->get( Column::class );
	}

	/**
	 * Tests the content of the column for a copy, for each state of the original and each kind of user.
	 *
	 * @covers ::show_original_item
	 * @covers \Yoast\WP\Duplicate_Post\Copy_Links::get_original
	 * @covers \Yoast\WP\Duplicate_Post\Copy_Links::get_original_id
	 * @covers \Yoast\WP\Duplicate_Post\UI\Link_Builder::get_edit_or_view_link
	 * @covers \Yoast\WP\Duplicate_Post\Copy_Links::is_rewrite_copy
	 *
	 * @dataProvider provide_copies
	 *
	 * @param string $original_status The status of the original.
	 * @param string $role            The role of the user who looks at the list.
	 * @param bool   $is_rewrite_copy Whether the copy is a Rewrite & Republish copy.
	 * @param string $expected        The expected output. {edit} and {view} stand for the two addresses of the original.
	 *
	 * @return void
	 */
	public function test_show_original_item_for_a_copy( $original_status, $role, $is_rewrite_copy, $expected ) {
		$original_id = $this->factory->post->create(
			[
				'post_title'  => 'The original',
				'post_status' => 'publish',
			],
		);
		$copy_id     = $this->factory->post->create( [ 'post_status' => 'draft' ] );
		\update_post_meta( $copy_id, '_dp_original', $original_id );
		if ( $is_rewrite_copy ) {
			\update_post_meta( $copy_id, '_dp_is_rewrite_republish_copy', 1 );
		}

		if ( $original_status === 'trash' ) {
			\wp_trash_post( $original_id );
		}
		elseif ( $original_status !== 'publish' ) {
			\wp_update_post(
				[
					'ID'          => $original_id,
					'post_status' => $original_status,
				],
			);
		}

		\wp_set_current_user( $this->factory->user->create( [ 'role' => $role ] ) );

		$expected = \str_replace(
			[ '{edit}', '{view}' ],
			[ \esc_url( (string) \get_edit_post_link( $original_id ) ), \esc_url( \get_permalink( $original_id ) ) ],
			$expected,
		);

		$this->assertSame( $expected, $this->get_column_output( 'duplicate_post_original_item', $copy_id ) );
	}

	/**
	 * Provides the states of the original, the roles of the user and the expected output.
	 *
	 * @return array<string, array<int, string|bool>>
	 */
	public static function provide_copies() {
		return [
			'a copy, for a user who can edit the original' => [
				'publish',
				'administrator',
				false,
				'<span class="duplicate_post_original_link"><a href="{edit}" aria-label="Edit &#8220;The original&#8221;">The original</a></span>',
			],
			'a Rewrite & Republish copy, for a user who can edit the original' => [
				'publish',
				'administrator',
				true,
				'<span class="duplicate_post_original_link" data-copy-is-for-rewrite-and-republish="1"><a href="{edit}" aria-label="Edit &#8220;The original&#8221;">The original</a></span>',
			],
			'a copy of a published original, for a user who cannot edit it' => [
				'publish',
				'subscriber',
				false,
				'<span class="duplicate_post_original_link"><a href="{view}" rel="bookmark" aria-label="View &#8220;The original&#8221;">The original</a></span>',
			],
			'a copy of a draft, for a user who cannot edit it' => [
				'draft',
				'subscriber',
				false,
				'<span class="duplicate_post_original_link">The original</span>',
			],
			'a copy of an original in the trash' => [
				'trash',
				'administrator',
				false,
				'<span class="duplicate_post_original_link">The original</span>',
			],
		];
	}

	/**
	 * Tests the content of the column for a post that has no original, and for a copy whose original is gone.
	 *
	 * @covers ::show_original_item
	 * @covers \Yoast\WP\Duplicate_Post\Copy_Links::get_original
	 * @covers \Yoast\WP\Duplicate_Post\Copy_Links::get_original_id
	 *
	 * @return void
	 */
	public function test_show_original_item_without_an_original() {
		\wp_set_current_user( $this->factory->user->create( [ 'role' => 'administrator' ] ) );

		$post_id = $this->factory->post->create();

		$deleted_id = $this->factory->post->create();
		$copy_id    = $this->factory->post->create();
		\update_post_meta( $copy_id, '_dp_original', $deleted_id );
		\wp_delete_post( $deleted_id, true );

		$expected = '<span class="duplicate_post_original_link" data-no-original="1">-</span>';

		// The list of posts makes the post of the row the current post.
		$GLOBALS['post'] = \get_post( $post_id );
		$this->assertSame( $expected, $this->get_column_output( 'duplicate_post_original_item', $post_id ) );

		$GLOBALS['post'] = \get_post( $copy_id );
		$this->assertSame( $expected, $this->get_column_output( 'duplicate_post_original_item', $copy_id ) );
	}

	/**
	 * Tests that nothing is printed for another column.
	 *
	 * @covers ::show_original_item
	 *
	 * @return void
	 */
	public function test_show_original_item_for_another_column() {
		$post_id = $this->factory->post->create();

		$this->assertSame( '', $this->get_column_output( 'title', $post_id ) );
	}

	/**
	 * Returns what the class prints for a column of a post.
	 *
	 * @param string $column_name The name of the column.
	 * @param int    $post_id     The ID of the post of the row.
	 *
	 * @return string The output.
	 */
	private function get_column_output( $column_name, $post_id ) {
		\ob_start();
		$this->instance->show_original_item( $column_name, $post_id );

		return \ob_get_clean();
	}
}
