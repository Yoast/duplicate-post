<?php

namespace Yoast\WP\Duplicate_Post\Tests\WP;

use Yoast\WP\Duplicate_Post\Plugin_Options;
use Yoast\WP\Duplicate_Post\Post_Duplicator;
use Yoast\WPTestUtils\WPIntegration\TestCase;

/**
 * Tests the Plugin_Options class against options that are missing from the database.
 *
 * @coversDefaultClass \Yoast\WP\Duplicate_Post\Plugin_Options
 */
final class Plugin_Options_Test extends TestCase {

	/**
	 * The instance.
	 *
	 * @var Plugin_Options
	 */
	private $instance;

	/**
	 * Sets the instance.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		$this->instance = new Plugin_Options();
	}

	/**
	 * Tests that an option that was deleted has the value that it gets when the plugin is installed.
	 *
	 * @covers ::get
	 *
	 * @return void
	 */
	public function test_a_deleted_option_has_its_value_at_install() {
		\delete_option( 'duplicate_post_copytitle' );
		\delete_option( 'duplicate_post_copydate' );
		\delete_option( 'duplicate_post_types_enabled' );

		$this->assertSame( '1', $this->instance->get( 'duplicate_post_copytitle' ) );
		$this->assertSame( '0', $this->instance->get( 'duplicate_post_copydate' ) );
		$this->assertSame( [ 'post', 'page' ], $this->instance->get( 'duplicate_post_types_enabled' ) );
	}

	/**
	 * Tests that the two texts for the title and the number for the menu order are empty texts when they were never stored,
	 * and that a copy then has the title and the menu order of the original.
	 *
	 * @covers ::get
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::create_duplicate_from_settings
	 *
	 * @return void
	 */
	public function test_the_title_texts_and_the_menu_order_number_that_were_never_stored() {
		\delete_option( 'duplicate_post_title_prefix' );
		\delete_option( 'duplicate_post_title_suffix' );
		\delete_option( 'duplicate_post_increase_menu_order_by' );

		$this->assertSame( '', $this->instance->get( 'duplicate_post_title_prefix' ) );
		$this->assertSame( '', $this->instance->get( 'duplicate_post_title_suffix' ) );
		$this->assertSame( '', $this->instance->get( 'duplicate_post_increase_menu_order_by' ) );

		$page = self::factory()->post->create_and_get(
			[
				'post_type'  => 'page',
				'post_title' => 'The title',
				'menu_order' => 7,
			],
		);

		$copy = \get_post( ( new Post_Duplicator( $this->instance ) )->create_duplicate_from_settings( $page, 'draft' ) );

		$this->assertSame( 'The title', $copy->post_title );
		$this->assertSame( 7, $copy->menu_order );
	}

	/**
	 * Tests that an option that is stored with an empty value, as for an unticked box, keeps that value.
	 *
	 * @covers ::get
	 *
	 * @return void
	 */
	public function test_an_empty_option_stays_empty() {
		\update_option( 'duplicate_post_copytitle', '' );

		$this->assertSame( '', $this->instance->get( 'duplicate_post_copytitle' ) );
	}

	/**
	 * Tests that the entries of a list are those at install only when the whole list is missing.
	 *
	 * @covers ::get_key
	 *
	 * @return void
	 */
	public function test_an_entry_of_a_list() {
		\delete_option( 'duplicate_post_show_link_in' );

		$this->assertSame( '1', $this->instance->get_key( 'duplicate_post_show_link_in', 'row' ) );

		\update_option( 'duplicate_post_show_link_in', [ 'adminbar' => '1' ] );

		$this->assertSame( '', $this->instance->get_key( 'duplicate_post_show_link_in', 'row' ) );
		$this->assertSame( '1', $this->instance->get_key( 'duplicate_post_show_link_in', 'adminbar' ) );
	}

	/**
	 * Tests that a copy has the title and the content of the original when the options for them are missing,
	 * and that it does not have them when their boxes are unticked.
	 *
	 * @covers ::get
	 * @covers \Yoast\WP\Duplicate_Post\Post_Duplicator::create_duplicate_from_settings
	 *
	 * @return void
	 */
	public function test_a_copy_with_missing_options() {
		$post = self::factory()->post->create_and_get(
			[
				'post_title'   => 'The title',
				'post_content' => 'The content',
			],
		);

		$post_duplicator = new Post_Duplicator( $this->instance );

		\delete_option( 'duplicate_post_copytitle' );
		\delete_option( 'duplicate_post_copycontent' );

		$copy = \get_post( $post_duplicator->create_duplicate_from_settings( $post, 'draft' ) );

		$this->assertSame( 'The title', $copy->post_title );
		$this->assertSame( 'The content', $copy->post_content );

		\update_option( 'duplicate_post_copytitle', '' );
		\update_option( 'duplicate_post_copycontent', '' );

		$copy = \get_post( $post_duplicator->create_duplicate_from_settings( $post, 'draft' ) );

		$this->assertSame( '', $copy->post_title );
		$this->assertSame( '', $copy->post_content );
	}
}
