<?php

namespace Yoast\WP\Duplicate_Post\Tests\WP\Doubles;

/**
 * Stands in for a package of texts of a post that WPML translates one by one.
 */
final class WPML_Package_Double {

	/**
	 * The texts of the package: objects with an `id` and a `name`.
	 *
	 * @var array<int, object>
	 */
	private $strings;

	/**
	 * The translations of the texts, by the name of the text and by language.
	 *
	 * @var array<string, array<string, array{value: string, status: int}>>
	 */
	private $translations;

	/**
	 * Makes a package.
	 *
	 * @param array<string, int>                                              $strings      The ID of each text, by its name.
	 * @param array<string, array<string, array{value: string, status: int}>> $translations The translations of the texts, by the name of the text and by language.
	 */
	public function __construct( array $strings, array $translations = [] ) {
		$this->strings = [];
		foreach ( $strings as $name => $id ) {
			$this->strings[] = (object) [
				'id'   => $id,
				'name' => $name,
			];
		}

		$this->translations = $translations;
	}

	/**
	 * Hands back the texts of the package.
	 *
	 * @return array<int, object>
	 */
	public function get_package_strings() {
		return $this->strings;
	}

	/**
	 * Hands back the translations of the texts of the package.
	 *
	 * @return array<string, array<string, array{value: string, status: int}>>
	 */
	public function get_translated_strings() {
		return $this->translations;
	}
}
