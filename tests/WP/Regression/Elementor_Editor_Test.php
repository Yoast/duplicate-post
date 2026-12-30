<?php

namespace Yoast\WP\Duplicate_Post\Tests\WP\Regression;

/**
 * Describes what the plugin tells the Elementor editor about each page that the editor opens.
 *
 * Elementor itself is not loaded. The site only says that it is active, and the tests ask for the data the way Elementor does.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 *
 * @coversNothing
 */
final class Elementor_Editor_Test extends Separate_Request_TestCase {

	use Stored_Rewrites;

	/**
	 * The other plugins that are active during the request.
	 *
	 * @return array<int, string>
	 */
	protected function get_other_plugins() {
		return ( \strpos( $this->getName( false ), 'without_elementor' ) !== false ) ? [] : [ 'elementor' ];
	}

	/**
	 * Tests that a page and its rewrite copy each get their own data, whichever post WordPress works with, and that
	 * the page has nothing to tell before its rewrite starts.
	 *
	 * @return void
	 */
	public function test_each_page_gets_its_own_data() {
		$original = $this->create_original( 'publish', 'page' );

		$nothing_to_tell = [
			'rewriting'          => false,
			'originalEditURL'    => '',
			'rewriteCopyWarning' => null,
			'republishText'      => null,
		];

		$this->assertSame( [ 'duplicatePost' => $nothing_to_tell ], $this->get_elementor_config( $original->ID, [] ) );

		$copy            = $this->store_rewrite_copy_of( $original );
		$GLOBALS['post'] = self::factory()->post->create_and_get();

		$this->assertSame(
			[
				'container'     => 'body',
				'duplicatePost' => [
					'rewriting'          => false,
					'originalEditURL'    => '',
					'rewriteCopyWarning' => [
						'text'     => 'Changes you make here will be replaced when the duplicate is republished.',
						'linkText' => 'Edit the duplicate',
						'url'      => \admin_url( 'post.php?post=' . $copy->ID . '&action=edit' ),
					],
					'republishText'      => null,
				],
			],
			$this->get_elementor_config( $original->ID, [ 'container' => 'body' ] ),
		);

		$this->assertSame(
			[
				'duplicatePost' => [
					'rewriting'          => true,
					'originalEditURL'    => \admin_url( 'post.php?action=edit&post=' . $original->ID . '&dprepublished=1&dpcopy=' . $copy->ID . '&dpnonce=' . \wp_create_nonce( 'dp-republish' ) ),
					'rewriteCopyWarning' => null,
					'republishText'      => 'Republish',
				],
			],
			$this->get_elementor_config( $copy->ID, [] ),
		);
	}

	/**
	 * Tests that the warning names the date and the time of a scheduled rewrite copy, in the formats of the site.
	 *
	 * @return void
	 */
	public function test_warning_names_the_moment_of_a_scheduled_rewrite_copy() {
		\update_option( 'date_format', 'Y/m/d' );
		\update_option( 'time_format', 'H:i' );

		$original = $this->create_original( 'publish', 'page' );
		$this->store_rewrite_copy_of(
			$original,
			[
				'post_status' => 'future',
				'post_date'   => '2099-12-30 10:05:00',
			],
		);

		$this->assertSame(
			'A duplicate is scheduled to replace this post on 2099/12/30 at 10:05.',
			$this->get_elementor_config( $original->ID, [] )['duplicatePost']['rewriteCopyWarning']['text'],
		);
	}

	/**
	 * Tests that a scheduled rewrite copy gets no other text for the button that publishes, because a click does not republish it.
	 *
	 * @return void
	 */
	public function test_scheduled_rewrite_copy_keeps_the_text_of_elementor() {
		$copy = $this->store_rewrite_copy_of(
			$this->create_original( 'publish', 'page' ),
			[
				'post_status' => 'future',
				'post_date'   => '2099-12-30 10:05:00',
			],
		);

		$page_data = $this->get_elementor_config( $copy->ID, [] )['duplicatePost'];

		$this->assertTrue( $page_data['rewriting'] );
		$this->assertNull( $page_data['republishText'] );
	}

	/**
	 * Tests that a rewrite copy warns about an original that was changed after the copy was made, and that the original does not.
	 *
	 * @return void
	 */
	public function test_rewrite_copy_warns_about_a_changed_original() {
		$original = $this->create_original( 'publish', 'page' );
		$copy     = $this->store_rewrite_copy_of( $original );

		$this->assertArrayNotHasKey( 'originalChangedWarning', $this->get_elementor_config( $copy->ID, [] )['duplicatePost'] );

		\update_post_meta( $copy->ID, '_dp_creation_date_gmt', '2020-02-03 04:05:06' );
		\wp_update_post(
			[
				'ID'           => $original->ID,
				'post_content' => 'The original text, edited in the meantime.',
			],
		);

		$this->assertSame(
			[ 'text' => 'The original post has been edited in the meantime. If you click "Republish", this rewritten post will replace the original post.' ],
			$this->get_elementor_config( $copy->ID, [] )['duplicatePost']['originalChangedWarning'],
		);
		$this->assertArrayNotHasKey( 'originalChangedWarning', $this->get_elementor_config( $original->ID, [] )['duplicatePost'] );
	}

	/**
	 * Tests that nothing is added for an ID that no post has, also when WordPress works with a post.
	 *
	 * @return void
	 */
	public function test_nothing_is_added_for_a_page_that_does_not_exist() {
		$GLOBALS['post'] = $this->create_original( 'publish', 'page' );

		$this->assertSame( [ 'container' => 'body' ], $this->get_elementor_config( 999_999, [ 'container' => 'body' ] ) );
		$this->assertSame( [ 'container' => 'body' ], $this->get_elementor_config( 0, [ 'container' => 'body' ] ) );
	}

	/**
	 * Tests that nothing is added on a site without Elementor.
	 *
	 * @return void
	 */
	public function test_nothing_is_added_without_elementor() {
		$original = $this->create_original( 'publish', 'page' );
		$copy     = $this->store_rewrite_copy_of( $original );

		$this->assertSame( [ 'container' => 'body' ], $this->get_elementor_config( $copy->ID, [ 'container' => 'body' ] ) );
	}
}
