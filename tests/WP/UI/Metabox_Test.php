<?php

namespace Yoast\WP\Duplicate_Post\Tests\WP\UI;

use Yoast\WP\Duplicate_Post\Service_Provider;
use Yoast\WP\Duplicate_Post\UI\Metabox;
use Yoast\WPTestUtils\WPIntegration\TestCase;

/**
 * Tests what the box "Duplicate Post" prints in the editor of a copy.
 *
 * @coversDefaultClass \Yoast\WP\Duplicate_Post\UI\Metabox
 */
final class Metabox_Test extends TestCase {

	/**
	 * Tests that the box names the original with a link, and offers to remove the reference only for a copy that is no
	 * Rewrite & Republish copy.
	 *
	 * @covers ::custom_metabox_html
	 * @covers \Yoast\WP\Duplicate_Post\UI\Link_Builder::get_edit_or_view_link
	 * @covers \Yoast\WP\Duplicate_Post\Copy_Links::is_rewrite_copy
	 *
	 * @dataProvider provide_kinds_of_copy
	 *
	 * @param bool $is_rewrite_copy Whether the copy is a Rewrite & Republish copy.
	 *
	 * @return void
	 */
	public function test_custom_metabox_html( $is_rewrite_copy ) {
		\wp_set_current_user( $this->factory->user->create( [ 'role' => 'administrator' ] ) );

		$original = $this->factory->post->create_and_get( [ 'post_title' => 'The original' ] );
		$copy     = $this->factory->post->create_and_get( [ 'post_title' => 'The copy' ] );
		\update_post_meta( $copy->ID, '_dp_original', $original->ID );
		if ( $is_rewrite_copy ) {
			\update_post_meta( $copy->ID, '_dp_is_rewrite_republish_copy', 1 );
		}

		\ob_start();
		Service_Provider::get_container()->get( Metabox::class )->custom_metabox_html( $copy, [ 'args' => [ 'original' => $original ] ] );
		$output = \ob_get_clean();

		$this->assertStringContainsString(
			\sprintf(
				'The original item this was copied from is: <span class="duplicate_post_original_item_title_span"><a href="%s" aria-label="Edit &#8220;The original&#8221;">The original</a></span>',
				\esc_url( \get_edit_post_link( $original->ID ) ),
			),
			$output,
		);
		$this->assertSame( ! $is_rewrite_copy, ( \strpos( $output, 'name="duplicate_post_remove_original"' ) !== false ) );
	}

	/**
	 * Provides the two kinds of copy.
	 *
	 * @return array<string, array<int, bool>>
	 */
	public static function provide_kinds_of_copy() {
		return [
			'a copy'                     => [ false ],
			'a Rewrite & Republish copy' => [ true ],
		];
	}
}
