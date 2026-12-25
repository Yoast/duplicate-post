<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit;

use Yoast\WP\Duplicate_Post\Container;
use Yoast\WP\Duplicate_Post\Duplicate_Post;
use Yoast\WP\Duplicate_Post\Handlers\Bulk_Handler;
use Yoast\WP\Duplicate_Post\Post_Republisher;
use Yoast\WP\Duplicate_Post\Rewrite_Copies;
use Yoast\WP\Duplicate_Post\Service_Provider;
use Yoast\WP\Duplicate_Post\UI\Newsletter;
use Yoast\WP\Duplicate_Post\Utils;

/**
 * Test the Service_Provider class.
 */
final class Service_Provider_Test extends TestCase {

	/**
	 * The classes in src/ that the container does not create.
	 *
	 * @var array<class-string>
	 */
	private const CLASSES_WITHOUT_A_RECIPE = [
		Container::class,
		Service_Provider::class,
		// These two have only static methods.
		Newsletter::class,
		Utils::class,
	];

	/**
	 * Tests that the container can create an object of every class in src/.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Service_Provider::get_container
	 * @covers \Yoast\WP\Duplicate_Post\Service_Provider::register
	 *
	 * @dataProvider provide_classes_of_the_plugin
	 *
	 * @param class-string $class_name A class in src/.
	 *
	 * @return void
	 */
	public function test_register_sets_a_working_recipe_for_the_class( $class_name ) {
		$this->assertInstanceOf( $class_name, Service_Provider::get_container()->get( $class_name ) );
	}

	/**
	 * Provides every class in src/ that the container has to create.
	 *
	 * The classes come from the class map of Composer, so a class that is added later is tested as well.
	 *
	 * @return array<string, array<class-string>> The classes.
	 */
	public static function provide_classes_of_the_plugin() {
		$source_folder = \realpath( \dirname( __DIR__, 2 ) . '/src' ) . \DIRECTORY_SEPARATOR;
		$class_map     = require \dirname( __DIR__, 2 ) . '/vendor/composer/autoload_classmap.php';

		$classes = [];
		foreach ( $class_map as $class_name => $file ) {
			if ( \strpos( \realpath( $file ), $source_folder ) !== 0 ) {
				continue;
			}
			if ( \in_array( $class_name, self::CLASSES_WITHOUT_A_RECIPE, true ) ) {
				continue;
			}

			$classes[ $class_name ] = [ $class_name ];
		}

		return $classes;
	}

	/**
	 * Tests that the classes of the plugin share one object of a class they all need.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Service_Provider::get_container
	 * @covers \Yoast\WP\Duplicate_Post\Service_Provider::register
	 *
	 * @return void
	 */
	public function test_register_makes_the_classes_share_their_objects() {
		$container = Service_Provider::get_container();

		$rewrite_copies = $container->get( Rewrite_Copies::class );

		$this->assertSame(
			$rewrite_copies,
			$this->getPropertyValue( $container->get( Post_Republisher::class ), 'rewrite_copies' ),
		);
		$this->assertSame(
			$rewrite_copies,
			$this->getPropertyValue( $container->get( Bulk_Handler::class ), 'rewrite_copies' ),
		);
	}

	/**
	 * Tests that the plugin has one container, which knows the classes of the plugin.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Service_Provider::get_container
	 * @covers \Yoast\WP\Duplicate_Post\Service_Provider::register
	 *
	 * @return void
	 */
	public function test_get_container() {
		$container = Service_Provider::get_container();

		$this->assertInstanceOf( Container::class, $container );
		$this->assertSame( $container, Service_Provider::get_container() );
		$this->assertInstanceOf( Duplicate_Post::class, $container->get( Duplicate_Post::class ) );
	}
}
