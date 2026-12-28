<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit\Compat;

use Brain\Monkey;
use Mockery;
use WP_Post;
use Yoast\WP\Duplicate_Post\Compat\WPML_Translations;
use Yoast\WP\Duplicate_Post\Post_Duplicator;
use Yoast\WP\Duplicate_Post\Tests\Unit\TestCase;

/**
 * Test the WPML_Translations class.
 */
final class WPML_Translations_Test extends TestCase {

	/**
	 * Holds the Post_Duplicator.
	 *
	 * @var Post_Duplicator|Mockery\MockInterface
	 */
	protected $post_duplicator;

	/**
	 * Holds the main WPML object.
	 *
	 * @var Mockery\MockInterface
	 */
	protected $sitepress;

	/**
	 * The original post, which is in English.
	 *
	 * @var WP_Post|Mockery\MockInterface
	 */
	protected $original;

	/**
	 * The IDs of the posts that the code asked WordPress for, in the order of the calls.
	 *
	 * @var array<int|null>
	 */
	protected $asked_posts;

	/**
	 * The instance.
	 *
	 * @var WPML_Translations
	 */
	protected $instance;

	/**
	 * Sets the instance, and a post with ID 1 whose copy has ID 2.
	 *
	 * @return void
	 */
	protected function set_up() {
		parent::set_up();

		$this->post_duplicator = Mockery::mock( Post_Duplicator::class );
		$this->sitepress       = Mockery::mock();
		$this->original        = Mockery::mock( WP_Post::class );
		$this->original->ID    = 1;
		$this->asked_posts     = [];

		$this->set_the_global_variables( [] );

		$this->instance = new WPML_Translations( $this->post_duplicator );
	}

	/**
	 * Removes the global variables.
	 *
	 * @return void
	 */
	protected function tear_down() {
		unset( $GLOBALS['sitepress'], $GLOBALS['duplicated_posts'] );

		parent::tear_down();
	}

	/**
	 * Tests the constructor.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Compat\WPML_Translations::__construct
	 *
	 * @return void
	 */
	public function test_constructor() {
		$this->assertSame( $this->post_duplicator, $this->getPropertyValue( $this->instance, 'post_duplicator' ) );
	}

	/**
	 * Tests the registration of the hooks.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Compat\WPML_Translations::register_hooks
	 *
	 * @return void
	 */
	public function test_register_hooks() {
		$this->instance->register_hooks();

		$this->assertSame( 10, \has_action( 'duplicate_post_pre_copy', [ $this->instance, 'remember_selected_post' ] ) );
		$this->assertSame( 10, \has_action( 'duplicate_post_after_duplicated', [ $this->instance, 'copy_translations_once' ] ) );
		$this->assertSame( 11, \has_action( 'shutdown', [ $this->instance, 'copy_string_packages' ] ) );
	}

	/**
	 * Tests that the translations are copied for the first post only that is copied during a request.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Compat\WPML_Translations::copy_translations_once
	 *
	 * @return void
	 */
	public function test_copy_translations_once() {
		$this->sitepress
			->expects( 'get_current_language' )
			->once()
			->andReturn( 'en' );

		$this->sitepress
			->expects( 'get_element_trid' )
			->once()
			->with( 1 )
			->andReturn( null );

		$this->instance->remember_selected_post( $this->original, 'draft', '' );
		$this->instance->copy_translations_once( 2, $this->original, 'draft' );
		$this->instance->copy_translations_once( 4, $this->original, 'draft' );
	}

	/**
	 * Tests that the translations are copied for the selected post, and not for a child that is copied along and is finished first.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Compat\WPML_Translations::remember_selected_post
	 * @covers \Yoast\WP\Duplicate_Post\Compat\WPML_Translations::copy_translations_once
	 *
	 * @return void
	 */
	public function test_copy_translations_once_for_a_post_with_a_child() {
		$child     = Mockery::mock( WP_Post::class );
		$child->ID = 5;

		$this->sitepress
			->expects( 'get_current_language' )
			->once()
			->andReturn( 'en' );

		$this->sitepress
			->expects( 'get_element_trid' )
			->once()
			->with( 1 )
			->andReturn( null );

		$this->instance->remember_selected_post( $this->original, 'draft', '' );
		$this->instance->remember_selected_post( $child, 'draft', 2 );
		$this->instance->copy_translations_once( 6, $child, 'draft' );
		$this->instance->copy_translations_once( 2, $this->original, 'draft' );
	}

	/**
	 * Tests that the translations are copied for the second selected post when the copy of the first one was refused.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Compat\WPML_Translations::remember_selected_post
	 * @covers \Yoast\WP\Duplicate_Post\Compat\WPML_Translations::copy_translations_once
	 *
	 * @return void
	 */
	public function test_copy_translations_once_after_a_refused_copy() {
		$refused     = Mockery::mock( WP_Post::class );
		$refused->ID = 5;

		$this->sitepress
			->expects( 'get_current_language' )
			->once()
			->andReturn( 'en' );

		$this->sitepress
			->expects( 'get_element_trid' )
			->once()
			->with( 1 )
			->andReturn( null );

		$this->instance->remember_selected_post( $refused, 'draft', '' );
		$this->instance->remember_selected_post( $this->original, 'draft', '' );
		$this->instance->copy_translations_once( 2, $this->original, 'draft' );
	}

	/**
	 * Tests that the translations are copied for a post that other code copies under a parent of its choice.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Compat\WPML_Translations::remember_selected_post
	 * @covers \Yoast\WP\Duplicate_Post\Compat\WPML_Translations::copy_translations_once
	 *
	 * @return void
	 */
	public function test_copy_translations_once_for_a_post_copied_under_a_given_parent() {
		$this->sitepress
			->expects( 'get_current_language' )
			->once()
			->andReturn( 'en' );

		$this->sitepress
			->expects( 'get_element_trid' )
			->once()
			->with( 1 )
			->andReturn( null );

		$this->instance->remember_selected_post( $this->original, 'draft', 9 );
		$this->instance->copy_translations_once( 2, $this->original, 'draft' );
	}

	/**
	 * Tests that the translations are not copied again after other code asked for them during the same request.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Compat\WPML_Translations::copy_translations
	 * @covers \Yoast\WP\Duplicate_Post\Compat\WPML_Translations::copy_translations_once
	 *
	 * @return void
	 */
	public function test_copy_translations_once_after_other_code_copied_them() {
		$this->sitepress
			->expects( 'get_current_language' )
			->once()
			->andReturn( 'en' );

		$this->sitepress
			->expects( 'get_element_trid' )
			->once()
			->with( 1 )
			->andReturn( null );

		$this->instance->remember_selected_post( $this->original, 'draft', '' );
		$this->instance->copy_translations( 2, $this->original, 'draft' );
		$this->instance->copy_translations_once( 4, $this->original, 'draft' );
	}

	/**
	 * Tests that the translation in each other language is copied and linked to the copy,
	 * that the status is the empty default when none is given,
	 * and that the copy is added to the copies that were made earlier in the request.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Compat\WPML_Translations::copy_translations
	 *
	 * @return void
	 */
	public function test_copy_translations() {
		$translation            = Mockery::mock( WP_Post::class );
		$translation->post_type = 'page';

		$later_translation            = Mockery::mock( WP_Post::class );
		$later_translation->post_type = 'book';

		$this->expect_a_post_with_translations( $translation, $later_translation );

		$this->expect_a_copy_of( $translation, '', 21 );
		$this->expect_a_copy_of( $later_translation, '', 23 );

		$this->sitepress
			->expects( 'set_element_language_details' )
			->with( 21, 'post_page', 200, 'it', 'en' );

		$this->sitepress
			->expects( 'set_element_language_details' )
			->with( 23, 'post_book', 200, 'es', 'en' );

		$this->set_the_global_variables( [ 5 => 6 ] );

		$this->instance->copy_translations( 2, $this->original );
		$this->assertSame( [ 11, 12, 13 ], $this->asked_posts );
		$this->assertSame(
			[
				5 => 6,
				1 => 2,
			],
			$GLOBALS['duplicated_posts'],
		);
	}

	/**
	 * Tests that a translation that could not be created, or whose copy is refused, is not linked to the copy,
	 * and that the next translation is still copied.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Compat\WPML_Translations::copy_translations
	 *
	 * @return void
	 */
	public function test_copy_translations_when_the_copy_fails() {
		$translation            = Mockery::mock( WP_Post::class );
		$translation->post_type = 'page';
		$wp_error               = Mockery::mock( 'WP_Error' );

		$later_translation            = Mockery::mock( WP_Post::class );
		$later_translation->post_type = 'page';

		$this->expect_a_post_with_translations( $translation, $later_translation );

		$this->expect_a_copy_of( $translation, 'draft', $wp_error, true );
		$this->expect_a_copy_of( $later_translation, 'draft', 23 );

		$this->sitepress
			->expects( 'set_element_language_details' )
			->with( 23, 'post_page', 200, 'es', 'en' );

		$this->instance->copy_translations( 2, $this->original, 'draft' );
		$this->assertSame( [ 11, 12, 13 ], $this->asked_posts );
		$this->assertSame( [ 1 => 2 ], $GLOBALS['duplicated_posts'] );
	}

	/**
	 * Tests that nothing is copied for a post that WPML does not know.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Compat\WPML_Translations::copy_translations
	 *
	 * @return void
	 */
	public function test_copy_translations_for_a_post_without_translations() {
		$this->sitepress
			->expects( 'get_current_language' )
			->andReturn( 'en' );

		$this->sitepress
			->expects( 'get_element_trid' )
			->with( 1 )
			->andReturn( null );

		$this->post_duplicator
			->expects( 'create_duplicate_from_settings' )
			->never();

		$this->instance->copy_translations( 2, $this->original, 'draft' );
		$this->assertSame( [], $GLOBALS['duplicated_posts'] );
	}

	/**
	 * Tests that the translated strings of the original are added to the strings of the copy with the same name,
	 * and that the cache of WPML for string packages is emptied before the strings of the copy are read.
	 * A copy whose original has no string packages and a string without a translation are left out.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Compat\WPML_Translations::copy_string_packages
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	public function test_copy_string_packages() {
		$this->set_the_global_variables(
			[
				7 => 8,
				1 => 2,
			],
		);

		$calls = [];

		$cache = Mockery::mock( 'overload:WPML_WP_Cache' );
		$cache
			->expects( '__construct' )
			->once()
			->with( 'WPML_Package' );
		$cache
			->expects( 'flush_group_cache' )
			->once()
			->andReturnUsing(
				static function () use ( &$calls ) {
					$calls[] = 'cache emptied';
				},
			);

		$original_package = Mockery::mock();
		$original_package
			->expects( 'get_translated_strings' )
			->with( [] )
			->andReturn(
				[
					'a string' => [
						'it' => [
							'value'  => 'una stringa',
							'status' => 10,
						],
						'de' => [
							'value'  => 'eine Zeichenkette',
							'status' => 2,
						],
					],
				],
			);

		$new_strings = [
			(object) [
				'id'   => 56,
				'name' => 'a string without translation',
			],
			(object) [
				'id'   => 55,
				'name' => 'a string',
			],
		];

		$new_package = Mockery::mock();
		$new_package
			->expects( 'get_package_strings' )
			->andReturnUsing(
				static function () use ( &$calls, $new_strings ) {
					$calls[] = 'strings read';

					return $new_strings;
				},
			);

		Monkey\Filters\expectApplied( 'wpml_st_get_post_string_packages' )
			->once()
			->with( false, 7 )
			->andReturn( false );

		Monkey\Filters\expectApplied( 'wpml_st_get_post_string_packages' )
			->once()
			->with( false, 8 )
			->andReturn( false );

		Monkey\Filters\expectApplied( 'wpml_st_get_post_string_packages' )
			->once()
			->with( false, 1 )
			->andReturn( [ $original_package ] );

		Monkey\Filters\expectApplied( 'wpml_st_get_post_string_packages' )
			->once()
			->with( false, 2 )
			->andReturn( [ $new_package ] );

		Monkey\Actions\expectDone( 'wpml_add_string_translation' )
			->once()
			->with( 55, 'it', 'una stringa', 10 );

		Monkey\Actions\expectDone( 'wpml_add_string_translation' )
			->once()
			->with( 55, 'de', 'eine Zeichenkette', 2 );

		$this->instance->copy_string_packages();

		$this->assertSame( [ 'cache emptied', 'strings read' ], $calls );
	}

	/**
	 * Sets the global variable of WPML, and the global variable in which the plugin keeps the copies it made.
	 *
	 * @param array<int, int> $duplicated_posts The IDs of the copies, with the ID of the original as key.
	 *
	 * @return void
	 */
	private function set_the_global_variables( $duplicated_posts ) {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- This is the global variable that WPML sets.
		$GLOBALS['sitepress'] = $this->sitepress;

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- This is the global variable of compat/wpml-functions.php.
		$GLOBALS['duplicated_posts'] = $duplicated_posts;
	}

	/**
	 * Tests that nothing is added when WPML has no string packages for the posts.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Compat\WPML_Translations::copy_string_packages
	 *
	 * @return void
	 */
	public function test_copy_string_packages_without_string_packages() {
		$this->set_the_global_variables( [ 1 => 2 ] );

		Monkey\Filters\expectApplied( 'wpml_st_get_post_string_packages' )
			->once()
			->with( false, 1 )
			->andReturn( false );

		Monkey\Filters\expectApplied( 'wpml_st_get_post_string_packages' )
			->once()
			->with( false, 2 )
			->andReturn( false );

		Monkey\Actions\expectDone( 'wpml_add_string_translation' )
			->never();

		$this->instance->copy_string_packages();
	}

	/**
	 * Sets the expectations for the original post in English, which has ID 1 and a copy with ID 2.
	 * WPML lists, in this order: a translation in Italian that has ID 11, the original itself,
	 * a language without a translation, a translation whose post does not exist,
	 * and a translation in Spanish that has ID 13.
	 *
	 * @param WP_Post|Mockery\MockInterface $translation       The translation in Italian.
	 * @param WP_Post|Mockery\MockInterface $later_translation The translation in Spanish.
	 *
	 * @return void
	 */
	private function expect_a_post_with_translations( $translation, $later_translation ) {
		$translations = [
			'it' => (object) [ 'element_id' => 11 ],
			'en' => (object) [ 'element_id' => 1 ],
			'fr' => (object) [ 'element_id' => null ],
			'de' => (object) [ 'element_id' => 12 ],
			'es' => (object) [ 'element_id' => 13 ],
		];

		$this->sitepress
			->expects( 'get_current_language' )
			->andReturn( 'en' );

		$this->sitepress
			->expects( 'get_element_trid' )
			->with( 1 )
			->andReturn( 100 );

		$this->sitepress
			->expects( 'get_element_translations' )
			->with( 100 )
			->andReturn( $translations );

		$this->sitepress
			->expects( 'get_element_trid' )
			->with( 2 )
			->andReturn( 200 );

		$posts = [
			11 => $translation,
			13 => $later_translation,
		];

		Monkey\Functions\when( 'get_post' )->alias(
			function ( $post_id ) use ( $posts ) {
				$this->asked_posts[] = $post_id;

				return ( $posts[ $post_id ] ?? null );
			},
		);
	}

	/**
	 * Sets the expectations for one copy of a translation.
	 *
	 * @param WP_Post|Mockery\MockInterface $translation The translation.
	 * @param string                        $status      The status that the copy is asked with.
	 * @param int|Mockery\MockInterface     $result      The ID of the copy, or the error.
	 * @param bool                          $is_error    Whether the result is an error.
	 *
	 * @return void
	 */
	private function expect_a_copy_of( $translation, $status, $result, $is_error = false ) {
		$this->post_duplicator
			->expects( 'create_duplicate_from_settings' )
			->with( $translation, $status )
			->andReturn( $result );

		Monkey\Functions\expect( 'is_wp_error' )
			->once()
			->with( $result )
			->andReturn( $is_error );
	}
}
