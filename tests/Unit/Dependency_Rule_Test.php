<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit;

/**
 * Tests that the central classes of the plugin do not depend on the classes around them.
 *
 * The central classes are the files in the root of src/. The classes around them are in the folders
 * for the admin screens, the user interface, the request handlers, the watchers, the other plugins,
 * the tasks, the REST routes, the abilities and the WP-CLI commands.
 *
 * @coversNothing
 */
final class Dependency_Rule_Test extends TestCase {

	/**
	 * The files in the root of src/ that create the objects of the plugin, and so name every class.
	 *
	 * @var array<string>
	 */
	private const FILES_THAT_CREATE_THE_OBJECTS = [
		'duplicate-post.php',
		'service-provider.php',
	];

	/**
	 * The namespaces under Yoast\WP\Duplicate_Post that a central class must not name.
	 *
	 * @var array<string>
	 */
	private const OUTER_NAMESPACES = [
		'Abilities',
		'Admin',
		'Commands',
		'Compat',
		'Handlers',
		'Routes',
		'Tasks',
		'UI',
		'Watchers',
	];

	/**
	 * Tests that a central class names no class of the folders around it.
	 *
	 * @dataProvider provide_central_files
	 *
	 * @param string $file The path of a file in the root of src/.
	 *
	 * @return void
	 */
	public function test_central_class_names_no_outer_class( $file ) {
		$pattern = '/(?<![A-Za-z0-9_])(' . \implode( '|', self::OUTER_NAMESPACES ) . ')\\\\[A-Za-z_]/';

		$found = [];
		foreach ( \file( $file ) as $index => $line ) {
			if ( \preg_match( $pattern, $line ) === 1 ) {
				$found[] = ( $index + 1 ) . ': ' . \trim( $line );
			}
		}

		$this->assertSame(
			[],
			$found,
			\basename( $file ) . ' is a central class and must not name a class of ' . \implode( ', ', self::OUTER_NAMESPACES ) . '.',
		);
	}

	/**
	 * Provides the files in the root of src/, without the files that create the objects of the plugin.
	 *
	 * @return array<string, array<string>> The files.
	 */
	public static function provide_central_files() {
		$files = [];
		foreach ( \glob( \dirname( __DIR__, 2 ) . '/src/*.php' ) as $file ) {
			if ( \in_array( \basename( $file ), self::FILES_THAT_CREATE_THE_OBJECTS, true ) ) {
				continue;
			}

			$files[ \basename( $file ) ] = [ $file ];
		}

		return $files;
	}

	/**
	 * Tests that the list of central files is not empty and has the class that makes the copies.
	 *
	 * @return void
	 */
	public function test_the_central_files_are_found() {
		$files = self::provide_central_files();

		$this->assertArrayHasKey( 'post-duplicator.php', $files );
		$this->assertArrayNotHasKey( 'duplicate-post.php', $files );
		$this->assertArrayNotHasKey( 'service-provider.php', $files );
	}
}
