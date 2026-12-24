<?php

namespace Yoast\WP\Duplicate_Post\Tests\WP\Regression;

/**
 * Describes which of the ticked posts the bulk action "Clone" copies, and for which post types the bulk actions are offered.
 *
 * Every test is one wp-admin request: the list of posts sends the action with the ticked posts.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 *
 * @coversNothing
 */
final class Bulk_Clone_Test extends Separate_Request_TestCase {

	use Stored_Rewrites;

	/**
	 * The role of the user who makes the request.
	 *
	 * @return string
	 */
	protected function get_user_role() {
		return ( $this->getProvidedData()[0]['role of the user'] ?? 'administrator' );
	}

	/**
	 * The rights that differ from those of an installed site.
	 *
	 * @return array<string, array<string, bool>>
	 */
	protected function get_changed_rights() {
		return ( $this->getProvidedData()[0]['rights'] ?? [] );
	}

	/**
	 * The settings that were changed before the request.
	 *
	 * @return array<string, mixed>
	 */
	protected function get_stored_settings() {
		return ( $this->getProvidedData()[0]['settings'] ?? [] );
	}

	/**
	 * The settings of the network.
	 *
	 * @return array<string, mixed>
	 */
	protected function get_network_settings() {
		return ( $this->getProvidedData()[0]['network settings'] ?? [] );
	}

	/**
	 * Tests that the bulk actions are offered for products when products are ticked on the
	 * Permissions tab, and not on a site where WooCommerce is active.
	 *
	 * @dataProvider provide_sites_with_products
	 *
	 * @param array<string, mixed> $request     The request: what is stored.
	 * @param bool                 $are_offered Whether the list of products offers the bulk actions.
	 *
	 * @return void
	 */
	public function test_products_get_no_bulk_actions_when_woocommerce_is_active( array $request, $are_offered ) {
		$this->assertContains( 'duplicate_post_bulk_clone', $this->get_bulk_actions( 'post' ) );
		$this->assertSame( $are_offered, \in_array( 'duplicate_post_bulk_clone', $this->get_bulk_actions( 'product' ), true ) );
	}

	/**
	 * Provides sites on which products are ticked on the Permissions tab.
	 *
	 * On a single site, the case of a plugin that is active for a whole network is not provided.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: bool}>
	 */
	public static function provide_sites_with_products() {
		$with_products = [ 'duplicate_post_types_enabled' => [ 'post', 'product' ] ];

		$cases = [
			'without WooCommerce'               => [ [ 'settings' => $with_products ], true ],
			'WooCommerce is active on the site' => [
				[ 'settings' => \array_merge( $with_products, [ 'active_plugins' => [ 'woocommerce/woocommerce.php' ] ] ) ],
				false,
			],
		];

		if ( \is_multisite() ) {
			$cases['WooCommerce is active on the whole network'] = [
				[
					'settings'         => $with_products,
					'network settings' => [ 'active_sitewide_plugins' => [ 'woocommerce/woocommerce.php' => 1 ] ],
				],
				false,
			];
		}

		return $cases;
	}

	/**
	 * Tests that a rewrite copy and a post that does not exist are passed over without a word.
	 *
	 * @return void
	 */
	public function test_rewrite_copies_and_missing_posts_are_passed_over() {
		$original = $this->create_original();
		$rewrite  = $this->store_rewrite_copy_of( $original );
		$ordinary = self::factory()->post->create_and_get( [ 'post_title' => 'An ordinary post' ] );

		$posts_before = $this->get_post_ids( 'post' );
		$address      = $this->do_bulk_action( 'duplicate_post_bulk_clone', 'post', [ $ordinary->ID, $rewrite->ID, ( $rewrite->ID + 1000 ) ] );
		$new_posts    = \array_values( \array_diff( $this->get_post_ids( 'post' ), $posts_before ) );

		$this->assertSame( \admin_url( 'edit.php?bulk_cloned=1' ), $address );
		$this->assertCount( 1, $new_posts );
		$this->assertSame( $ordinary->ID, $this->get_original_of( $new_posts[0] )->ID );
	}

	/**
	 * Tests that a ticked page under a ticked page is copied once: along with its parent when "Children" is ticked, on its own otherwise.
	 *
	 * @dataProvider provide_settings_for_children
	 *
	 * @param array<string, mixed> $request          The request: what is stored.
	 * @param string               $expected_address The address that WordPress goes to afterwards.
	 * @param string               $expected_parent  The page that the copy of the child is under.
	 *
	 * @return void
	 */
	public function test_ticked_child_of_a_ticked_page_is_copied_once( array $request, $expected_address, $expected_parent ) {
		$parent = self::factory()->post->create_and_get(
			[
				'post_type'  => 'page',
				'post_title' => 'The parent',
			],
		);
		$child  = self::factory()->post->create_and_get(
			[
				'post_type'   => 'page',
				'post_title'  => 'The child',
				'post_parent' => $parent->ID,
			],
		);

		$pages_before = $this->get_post_ids( 'page' );
		$address      = $this->do_bulk_action( 'duplicate_post_bulk_clone', 'page', [ $parent->ID, $child->ID ] );
		$new_pages    = \array_values( \array_diff( $this->get_post_ids( 'page' ), $pages_before ) );

		$this->assertSame( \admin_url( $expected_address ), $address );
		$this->assertCount( 2, $new_pages );

		$copies = [];
		foreach ( $new_pages as $page_id ) {
			$copies[ \get_post( $page_id )->post_title ] = \get_post( $page_id );
		}

		$this->assertSame( [ 'The child', 'The parent' ], $this->sorted( \array_keys( $copies ) ) );
		$this->assertSame( 0, $copies['The parent']->post_parent );
		$this->assertSame(
			( $expected_parent === 'the copy of the parent' ) ? $copies['The parent']->ID : $parent->ID,
			$copies['The child']->post_parent,
		);
	}

	/**
	 * Provides the setting "Children", and what it means for a ticked child of a ticked page.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string, 2: string}>
	 */
	public static function provide_settings_for_children() {
		return [
			'"Children" ticked: the child is copied along with its parent' => [
				[
					'settings' => [ 'duplicate_post_copychildren' => '1' ],
				],
				'edit.php?bulk_cloned=1',
				'the copy of the parent',
			],
			'"Children" not ticked: both pages are copied on their own' => [
				[],
				'edit.php?bulk_cloned=2',
				'the original parent',
			],
		];
	}

	/**
	 * Tests that a post that the user may not edit is not copied, and is counted as passed over.
	 *
	 * @dataProvider provide_user_who_may_not_edit_every_post
	 *
	 * @param array<string, mixed> $request          The request: who makes it.
	 * @param string               $expected_address The address that WordPress goes to afterwards.
	 *
	 * @return void
	 */
	public function test_post_that_the_user_may_not_edit_is_counted_as_passed_over( array $request, $expected_address ) {
		$own    = self::factory()->post->create_and_get(
			[
				'post_status' => 'draft',
				'post_author' => \get_current_user_id(),
			],
		);
		$others = self::factory()->post->create_and_get(
			[
				'post_status' => 'draft',
				'post_author' => self::factory()->user->create( [ 'role' => 'editor' ] ),
			],
		);

		$posts_before = $this->get_post_ids( 'post' );
		$address      = $this->do_bulk_action( 'duplicate_post_bulk_clone', 'post', [ $own->ID, $others->ID ] );
		$new_posts    = \array_values( \array_diff( $this->get_post_ids( 'post' ), $posts_before ) );

		$this->assertSame( \admin_url( $expected_address ), $address );
		$this->assertCount( 1, $new_posts );
		$this->assertSame( $own->ID, $this->get_original_of( $new_posts[0] )->ID );
	}

	/**
	 * Provides a user who may copy posts and may edit only the own posts.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function provide_user_who_may_not_edit_every_post() {
		return [
			'a contributor who may copy posts' => [
				[
					'role of the user' => 'contributor',
					'rights'           => [
						'contributor' => [ 'copy_posts' => true ],
					],
				],
				'edit.php?bulk_cloned=1&bulk_cloned_skipped=1',
			],
		];
	}

	/**
	 * Lists the posts of a type, whatever their status.
	 *
	 * @param string $post_type The post type.
	 *
	 * @return array<int, int>
	 */
	private function get_post_ids( $post_type ) {
		return \get_posts(
			[
				'post_type'   => $post_type,
				'post_status' => 'any',
				'numberposts' => -1,
				'fields'      => 'ids',
			],
		);
	}

	/**
	 * Sorts a list of texts.
	 *
	 * @param array<int, string> $texts The texts.
	 *
	 * @return array<int, string>
	 */
	private function sorted( array $texts ) {
		\sort( $texts, \SORT_STRING );

		return $texts;
	}
}
