<?php

namespace Yoast\WP\Duplicate_Post\Tests\WP\Regression;

use WP_Post;
use Yoast\WP\Duplicate_Post\Tests\WP\Doubles\WPML_Cache_Double;
use Yoast\WP\Duplicate_Post\Tests\WP\Doubles\WPML_Double;
use Yoast\WP\Duplicate_Post\Tests\WP\Doubles\WPML_Package_Double;

/**
 * Describes how the plugin works together with WPML, the plugin for sites in more languages.
 *
 * The stand-in for WPML is loaded before the plugins of the site finish loading, the way
 * WPML itself is. It keeps the language and the translation group of every post, and
 * gives every new post the current language and a group of its own.
 *
 * The classes `WPML_Function_Test` and `WPML_Bulk_Test` run these tests: the first with the copies made
 * by the documented function, the second with the copies made by the bulk action "Clone".
 *
 * @coversNothing
 */
abstract class WPML_TestCase extends Separate_Request_TestCase {

	/**
	 * The role of the user who makes the request.
	 *
	 * @return string
	 */
	protected function get_user_role() {
		return ( $this->getName( false ) === 'test_translation_that_the_user_may_not_edit_is_not_copied_along' ) ? 'author' : 'administrator';
	}

	/**
	 * The other plugins that are active during the request.
	 *
	 * @return array<int, string>
	 */
	protected function get_other_plugins() {
		return [ 'wpml' ];
	}

	/**
	 * The settings that were changed before the request: the first value of a case.
	 *
	 * @return array<string, mixed>
	 */
	protected function get_stored_settings() {
		return ( $this->getProvidedData()[0] ?? [] );
	}

	/**
	 * Tests that the translation of a post is copied along, and that the two copies are translations of each other.
	 *
	 * @dataProvider provide_copies_with_a_translation
	 *
	 * @param array<string, mixed> $settings        The settings that were changed before the request.
	 * @param string               $post_type       The post type.
	 * @param string               $status          The status that the other code asks for.
	 * @param string               $expected_status The status of both copies.
	 *
	 * @return void
	 */
	public function test_translation_of_a_post_is_copied_along( array $settings, $post_type, $status, $expected_status ) {
		$wpml    = $this->get_wpml();
		$english = $this->create_post( 'The English text', $post_type );
		$italian = $this->create_post( 'The Italian text', $post_type );
		$wpml->make_translation_of( $italian->ID, $english->ID, 'it' );

		$posts_before    = \array_keys( $wpml->posts );
		$english_copy_id = $this->copy_post( $english, $status );

		$this->assertIsInt( $english_copy_id );

		$new_posts = \array_values( \array_diff( \array_keys( $wpml->posts ), $posts_before ) );
		$this->assertCount( 2, $new_posts, 'Not exactly two copies were made.' );

		$italian_copy_id = \current( \array_diff( $new_posts, [ $english_copy_id ] ) );

		$this->assertSame( 'The Italian text', \get_post( $italian_copy_id )->post_title );
		$this->assertSame( $italian->ID, $this->get_original_of( $italian_copy_id )->ID );
		$this->assertSame( $english->ID, $this->get_original_of( $english_copy_id )->ID );
		$this->assertSame( 'verde', \get_post_meta( $italian_copy_id, 'colour', true ) );
		$this->assertSame( $expected_status, \get_post( $english_copy_id )->post_status );
		$this->assertSame( $expected_status, \get_post( $italian_copy_id )->post_status );

		$group = $wpml->get_element_trid( $english_copy_id );

		$this->assertNotSame( $wpml->get_element_trid( $english->ID ), $group, 'The copies are in the translation group of the originals.' );
		$this->assertSame( 'en', $wpml->posts[ $english_copy_id ]['language'] );
		$this->assertSame(
			[
				'group'           => $group,
				'language'        => 'it',
				'type'            => 'post_' . $post_type,
				'source_language' => 'en',
			],
			$wpml->posts[ $italian_copy_id ],
		);
	}

	/**
	 * Provides settings, post types and statuses for a copy with a translation.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string, 2: string, 3: string}>
	 */
	public static function provide_copies_with_a_translation() {
		return [
			'a post'                                       => [ [], 'post', '', 'draft' ],
			'a page'                                       => [ [], 'page', '', 'draft' ],
			'a status is asked for and "Status" is ticked' => [ [ 'duplicate_post_copystatus' => '1' ], 'post', 'pending', 'pending' ],
		];
	}

	/**
	 * Tests that every translation is copied along for a post that is not in English, with the language of that post as their source.
	 *
	 * @return void
	 */
	public function test_every_translation_of_a_post_in_another_language_is_copied_along() {
		$wpml                   = $this->get_wpml();
		$wpml->current_language = 'it';

		$italian = $this->create_post( 'The Italian text', 'post' );
		$english = $this->create_post( 'The English text', 'post' );
		$french  = $this->create_post( 'The French text', 'post' );
		$wpml->make_translation_of( $english->ID, $italian->ID, 'en' );
		$wpml->make_translation_of( $french->ID, $italian->ID, 'fr' );

		$posts_before    = \array_keys( $wpml->posts );
		$italian_copy_id = $this->copy_post( $italian );

		$this->assertIsInt( $italian_copy_id );

		$group  = $wpml->get_element_trid( $italian_copy_id );
		$copies = [];
		foreach ( \array_diff( \array_keys( $wpml->posts ), $posts_before ) as $copy_id ) {
			$copies[ \get_post( $copy_id )->post_title ] = $wpml->posts[ $copy_id ];
		}

		\ksort( $copies, \SORT_STRING );

		$this->assertNotSame( $wpml->get_element_trid( $italian->ID ), $group, 'The copies are in the translation group of the originals.' );
		$this->assertSame(
			[
				'The English text' => [
					'group'           => $group,
					'language'        => 'en',
					'type'            => 'post_post',
					'source_language' => 'it',
				],
				'The French text'  => [
					'group'           => $group,
					'language'        => 'fr',
					'type'            => 'post_post',
					'source_language' => 'it',
				],
				'The Italian text' => [
					'group'    => $group,
					'language' => 'it',
					'type'     => 'post_post',
				],
			],
			$copies,
		);
	}

	/**
	 * Tests that a translation that the user may not edit is not copied along, and that the other translations are.
	 *
	 * @return void
	 */
	public function test_translation_that_the_user_may_not_edit_is_not_copied_along() {
		$wpml    = $this->get_wpml();
		$english = $this->create_post( 'The English text', 'post' );
		$italian = self::factory()->post->create_and_get(
			[
				'post_title'  => 'The Italian text',
				'post_author' => self::factory()->user->create( [ 'role' => 'editor' ] ),
			],
		);
		$french  = $this->create_post( 'The French text', 'post' );
		$wpml->make_translation_of( $italian->ID, $english->ID, 'it' );
		$wpml->make_translation_of( $french->ID, $english->ID, 'fr' );

		$this->assertSame( [ 'en', 'it', 'fr' ], \array_keys( $wpml->get_element_translations( $wpml->get_element_trid( $english->ID ) ) ) );

		$this->assertTrue( \current_user_can( 'edit_post', $english->ID ) );
		$this->assertTrue( \current_user_can( 'edit_post', $french->ID ) );
		$this->assertFalse( \current_user_can( 'edit_post', $italian->ID ) );

		$posts_before    = \array_keys( $wpml->posts );
		$english_copy_id = $this->copy_post_with_documented_function( $english );

		$this->assertIsInt( $english_copy_id );

		$titles = [];
		foreach ( \array_diff( \array_keys( $wpml->posts ), $posts_before ) as $copy_id ) {
			$titles[] = \get_post( $copy_id )->post_title;
		}
		\sort( $titles, \SORT_STRING );

		$this->assertSame( [ 'The English text', 'The French text' ], $titles );
	}

	/**
	 * Tests that the translation of a page is copied along when its child pages are copied along too, and that each
	 * copied child is under the copy of its own parent.
	 *
	 * @dataProvider provide_the_setting_for_child_pages
	 *
	 * @param array<string, mixed> $settings The settings that were changed before the request.
	 *
	 * @return void
	 */
	public function test_translation_of_a_page_with_a_child_is_copied_along( array $settings ) {
		$this->assertSame( $settings['duplicate_post_copychildren'], \get_option( 'duplicate_post_copychildren' ) );

		$wpml          = $this->get_wpml();
		$english       = $this->create_post( 'The English text', 'page' );
		$italian       = $this->create_post( 'The Italian text', 'page' );
		$english_child = $this->create_post( 'The English child', 'page', $english->ID );
		$italian_child = $this->create_post( 'The Italian child', 'page', $italian->ID );
		$wpml->make_translation_of( $italian->ID, $english->ID, 'it' );
		$wpml->make_translation_of( $italian_child->ID, $english_child->ID, 'it' );

		$posts_before    = \array_keys( $wpml->posts );
		$english_copy_id = $this->copy_post( $english );

		$parents  = [];
		$copy_ids = [];
		foreach ( \array_diff( \array_keys( $wpml->posts ), $posts_before ) as $copy_id ) {
			$copy                          = \get_post( $copy_id );
			$parents[ $copy->post_title ]  = ( $copy->post_parent === 0 ) ? '' : \get_post( $copy->post_parent )->post_title;
			$copy_ids[ $copy->post_title ] = $copy_id;
		}

		\ksort( $parents, \SORT_STRING );

		$this->assertSame(
			[
				'The English child' => 'The English text',
				'The English text'  => '',
				'The Italian child' => 'The Italian text',
				'The Italian text'  => '',
			],
			$parents,
		);
		$this->assertSame( $english_copy_id, $copy_ids['The English text'] );
		$this->assertSame( $english_copy_id, \get_post( $copy_ids['The English child'] )->post_parent );
		$this->assertSame( $copy_ids['The Italian text'], \get_post( $copy_ids['The Italian child'] )->post_parent );
		$this->assertSame(
			[
				'group'           => $wpml->get_element_trid( $english_copy_id ),
				'language'        => 'it',
				'type'            => 'post_page',
				'source_language' => 'en',
			],
			$wpml->posts[ $copy_ids['The Italian text'] ],
		);
	}

	/**
	 * Provides the setting that copies the child pages along.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function provide_the_setting_for_child_pages() {
		return [
			'"Children" is ticked' => [ [ 'duplicate_post_copychildren' => '1' ] ],
		];
	}

	/**
	 * Tests that the translations are copied along for the first post that is copied during a request, and not for a later one.
	 *
	 * @return void
	 */
	public function test_translations_are_copied_along_for_the_first_copy_of_a_request_only() {
		$wpml          = $this->get_wpml();
		$english       = $this->create_post( 'The English text', 'post' );
		$italian       = $this->create_post( 'The Italian text', 'post' );
		$other_english = $this->create_post( 'The other English text', 'post' );
		$other_italian = $this->create_post( 'The other Italian text', 'post' );
		$wpml->make_translation_of( $italian->ID, $english->ID, 'it' );
		$wpml->make_translation_of( $other_italian->ID, $other_english->ID, 'it' );

		$posts_before = \array_keys( $wpml->posts );

		$this->copy_post( $english );
		$this->copy_post( $other_english );

		$titles = [];
		foreach ( \array_diff( \array_keys( $wpml->posts ), $posts_before ) as $copy_id ) {
			$titles[] = \get_post( $copy_id )->post_title;
		}

		\sort( $titles, \SORT_STRING );

		$this->assertSame( [ 'The English text', 'The Italian text', 'The other English text' ], $titles );
	}

	/**
	 * Tests that only the post itself is copied when there is no translation to copy along.
	 *
	 * For a post that WPML does not know, the texts of a page builder are not asked for at the end of the request.
	 *
	 * @dataProvider provide_posts_without_a_translation_to_copy
	 *
	 * @param array<string, mixed> $settings  The settings that were changed before the request.
	 * @param string               $situation What is special about the post.
	 *
	 * @return void
	 */
	public function test_post_is_copied_on_its_own_when_there_is_no_translation( array $settings, $situation ) {
		$wpml    = $this->get_wpml();
		$english = $this->create_post( 'The English text', 'post' );

		if ( $situation === 'WPML does not know the post' ) {
			unset( $wpml->posts[ $english->ID ] );
		}

		if ( $situation === 'the translation was deleted' ) {
			$italian = $this->create_post( 'The Italian text', 'post' );
			$wpml->make_translation_of( $italian->ID, $english->ID, 'it' );
			\wp_delete_post( $italian->ID, true );
		}

		$posts_before = \array_sum( (array) \wp_count_posts( 'post' ) );

		$copy_id = $this->copy_post( $english );

		$this->assertIsInt( $copy_id );
		$this->assertSame( ( $posts_before + 1 ), \array_sum( (array) \wp_count_posts( 'post' ) ) );

		$this->end_request();

		if ( $situation === 'WPML does not know the post' ) {
			$this->assertSame( [], $wpml->posts_asked_for_texts );
		}
		else {
			$this->assertContains( $english->ID, $wpml->posts_asked_for_texts );
		}

		$this->assertSame( [], $wpml->stored_string_translations );
	}

	/**
	 * Provides the cases in which there is no translation to copy along.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function provide_posts_without_a_translation_to_copy() {
		return [
			'a post in one language'         => [ [], 'no translation' ],
			'a post that WPML does not know' => [ [], 'WPML does not know the post' ],
			'a post whose translation was deleted from WordPress' => [ [], 'the translation was deleted' ],
		];
	}

	/**
	 * Tests that the translated texts of a page builder are handed to the copy at the end of the request.
	 *
	 * @return void
	 */
	public function test_translated_texts_are_handed_to_the_copy_at_the_end_of_the_request() {
		$wpml    = $this->get_wpml();
		$english = $this->create_post( 'The English text', 'post' );

		$wpml->string_packages[ $english->ID ] = [
			new WPML_Package_Double(
				[
					'heading' => 11,
					'button'  => 12,
				],
				[
					'heading' => [
						'it' => [
							'value'  => 'Titolo',
							'status' => 10,
						],
						'fr' => [
							'value'  => 'Titre',
							'status' => 3,
						],
					],
					'removed' => [
						'it' => [
							'value'  => 'Tolto',
							'status' => 10,
						],
					],
				],
			),
		];

		$copy_id = $this->copy_post( $english );

		$wpml->string_packages[ $copy_id ] = [
			new WPML_Package_Double(
				[
					'heading' => 21,
					'button'  => 22,
				],
			),
		];

		$this->assertSame( [], $wpml->stored_string_translations, 'The texts were handed over before the end of the request.' );

		$this->end_request();

		$this->assertSame(
			[
				[
					'string_id' => 21,
					'language'  => 'it',
					'value'     => 'Titolo',
					'status'    => 10,
				],
				[
					'string_id' => 21,
					'language'  => 'fr',
					'value'     => 'Titre',
					'status'    => 3,
				],
			],
			$wpml->stored_string_translations,
		);
		$this->assertSame( [ 'WPML_Package' ], WPML_Cache_Double::$emptied_groups );
	}

	/**
	 * Tests that nothing is handed over at the end of a request in which no post was copied.
	 *
	 * @return void
	 */
	public function test_nothing_is_handed_over_when_no_post_was_copied() {
		$wpml    = $this->get_wpml();
		$english = $this->create_post( 'The English text', 'post' );

		$wpml->string_packages[ $english->ID ] = [ new WPML_Package_Double( [ 'heading' => 11 ] ) ];

		$this->end_request();

		$this->assertSame( [], $wpml->stored_string_translations );
		$this->assertSame( [], WPML_Cache_Double::$emptied_groups );
	}

	/**
	 * Gets the stand-in for WPML that was loaded when the request started.
	 *
	 * @return WPML_Double
	 */
	private function get_wpml() {
		$this->assertInstanceOf( WPML_Double::class, $GLOBALS['sitepress'], 'The stand-in for WPML was not loaded before the plugin.' );

		return $GLOBALS['sitepress'];
	}

	/**
	 * Creates a published post with a custom field.
	 *
	 * @param string $title     The title.
	 * @param string $post_type The post type.
	 * @param int    $parent_id The parent, for a child page.
	 *
	 * @return WP_Post
	 */
	private function create_post( $title, $post_type, $parent_id = 0 ) {
		$post = self::factory()->post->create_and_get(
			[
				'post_title'  => $title,
				'post_type'   => $post_type,
				'post_parent' => $parent_id,
			],
		);

		\update_post_meta( $post->ID, 'colour', ( $title === 'The Italian text' ) ? 'verde' : 'green' );

		return $post;
	}
}
