<?php

namespace Yoast\WP\Duplicate_Post\Tests\WP\Doubles;

/**
 * Stands in for the main object of WPML, with the methods and hooks the plugin uses.
 *
 * It keeps the languages of posts in memory: posts that are translations of each other
 * share a group number. Like WPML, it gives every post that is saved for the first time
 * the language of the site and a group of its own.
 */
final class WPML_Double {

	/**
	 * The group number and the language of each post that has a language, by post ID.
	 *
	 * @var array<int, array{group: int|null, language: string, type: string, source_language?: string}>
	 */
	public $posts = [];

	/**
	 * The language in which the site is shown during the request.
	 *
	 * @var string
	 */
	public $current_language = 'en';

	/**
	 * The texts of each post that are translated one by one, as packages, by post ID.
	 *
	 * @var array<int, array<int, WPML_Package_Double>>
	 */
	public $string_packages = [];

	/**
	 * The posts for which the texts of a page builder were asked for, in that order.
	 *
	 * @var array<int, int>
	 */
	public $posts_asked_for_texts = [];

	/**
	 * The translations of single texts that were stored, in order.
	 *
	 * @var array<int, array{string_id: int, language: string, value: string, status: int}>
	 */
	public $stored_string_translations = [];

	/**
	 * The last group number that was given out.
	 *
	 * @var int
	 */
	private $last_group = 100;

	/**
	 * Makes the site look like one with WPML, with a new object of this class as its main object.
	 *
	 * @return self
	 */
	public static function take_the_place_of_wpml() {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- This is the constant that WPML defines.
		\define( 'ICL_SITEPRESS_VERSION', '4.6.0' );

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- This is the global variable that WPML sets.
		$GLOBALS['sitepress'] = new self();

		\class_alias( WPML_Cache_Double::class, 'WPML_WP_Cache' );

		\add_action( 'wp_insert_post', [ $GLOBALS['sitepress'], 'give_new_post_a_language' ], 10, 3 );
		\add_filter( 'wpml_st_get_post_string_packages', [ $GLOBALS['sitepress'], 'get_string_packages' ], 10, 2 );
		\add_action( 'wpml_add_string_translation', [ $GLOBALS['sitepress'], 'store_string_translation' ], 10, 4 );

		return $GLOBALS['sitepress'];
	}

	/**
	 * Gives a post that is saved for the first time the language of the site and a group of its own.
	 *
	 * @param int    $post_id   The post.
	 * @param object $post      The post object.
	 * @param bool   $is_update Whether the post existed before.
	 *
	 * @return void
	 */
	public function give_new_post_a_language( $post_id, $post, $is_update ) {
		if ( $is_update || isset( $this->posts[ $post_id ] ) ) {
			return;
		}

		++$this->last_group;

		$this->posts[ $post_id ] = [
			'group'    => $this->last_group,
			'language' => $this->get_current_language(),
			'type'     => 'post_' . $post->post_type,
		];
	}

	/**
	 * Makes a post the translation of another post.
	 *
	 * @param int    $post_id     The translation.
	 * @param int    $original_id The post it is a translation of.
	 * @param string $language    The language of the translation.
	 *
	 * @return void
	 */
	public function make_translation_of( $post_id, $original_id, $language ) {
		$this->posts[ $post_id ]['group']    = $this->posts[ $original_id ]['group'];
		$this->posts[ $post_id ]['language'] = $language;
	}

	/**
	 * Hands back the language the site is shown in.
	 *
	 * @return string
	 */
	public function get_current_language() {
		return $this->current_language;
	}

	/**
	 * Hands back the group number of a post.
	 *
	 * @param int $post_id The post.
	 *
	 * @return int|null The group number, or null for a post that has no language.
	 */
	public function get_element_trid( $post_id ) {
		return ( $this->posts[ $post_id ]['group'] ?? null );
	}

	/**
	 * Hands back the posts of a group, by language.
	 *
	 * @param int $group The group number.
	 *
	 * @return array<string, object>
	 */
	public function get_element_translations( $group ) {
		$translations = [];
		foreach ( $this->posts as $post_id => $details ) {
			if ( $details['group'] === $group ) {
				$translations[ $details['language'] ] = (object) [ 'element_id' => $post_id ];
			}
		}

		return $translations;
	}

	/**
	 * Stores the language details of a post.
	 *
	 * @param int      $post_id         The post.
	 * @param string   $element_type    The kind of content.
	 * @param int|null $group           The group number.
	 * @param string   $language        The language of the post.
	 * @param string   $source_language The language it was translated from.
	 *
	 * @return void
	 */
	public function set_element_language_details( $post_id, $element_type, $group, $language, $source_language ) {
		$this->posts[ $post_id ] = [
			'group'           => $group,
			'language'        => $language,
			'type'            => $element_type,
			'source_language' => $source_language,
		];
	}

	/**
	 * Hands back the packages of texts of a post, the way the String Translation part of WPML does.
	 *
	 * @param mixed $packages The packages so far.
	 * @param int   $post_id  The post.
	 *
	 * @return array<int, WPML_Package_Double>|mixed
	 */
	public function get_string_packages( $packages, $post_id ) {
		$this->posts_asked_for_texts[] = $post_id;

		return ( $this->string_packages[ $post_id ] ?? $packages );
	}

	/**
	 * Stores the translation of a single text, the way the String Translation part of WPML does.
	 *
	 * @param int    $string_id The text.
	 * @param string $language  The language of the translation.
	 * @param string $value     The translation.
	 * @param int    $status    The state of the translation.
	 *
	 * @return void
	 */
	public function store_string_translation( $string_id, $language, $value, $status ) {
		$this->stored_string_translations[] = [
			'string_id' => $string_id,
			'language'  => $language,
			'value'     => $value,
			'status'    => $status,
		];
	}
}
