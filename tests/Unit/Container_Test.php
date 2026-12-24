<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit;

use InvalidArgumentException;
use stdClass;
use Yoast\WP\Duplicate_Post\Container;

/**
 * Test the Container class.
 */
final class Container_Test extends TestCase {

	/**
	 * The instance.
	 *
	 * @var Container
	 */
	protected $instance;

	/**
	 * Sets the instance.
	 *
	 * @return void
	 */
	protected function set_up() {
		parent::set_up();

		$this->instance = new Container();
	}

	/**
	 * Tests that the container knows only the identifiers that have a recipe.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Container::set
	 * @covers \Yoast\WP\Duplicate_Post\Container::has
	 *
	 * @return void
	 */
	public function test_has() {
		$this->assertFalse( $this->instance->has( 'the object' ) );

		$this->instance->set(
			'the object',
			static function () {
				return new stdClass();
			},
		);

		$this->assertTrue( $this->instance->has( 'the object' ) );
		$this->assertFalse( $this->instance->has( 'another object' ) );
	}

	/**
	 * Tests that an object is created once, and only when it is asked for.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Container::get
	 *
	 * @return void
	 */
	public function test_get_creates_the_object_once() {
		$times_created = 0;

		$this->instance->set(
			'the object',
			static function () use ( &$times_created ) {
				++$times_created;

				return new stdClass();
			},
		);

		$this->assertSame( 0, $times_created );

		$first  = $this->instance->get( 'the object' );
		$second = $this->instance->get( 'the object' );

		$this->assertInstanceOf( stdClass::class, $first );
		$this->assertSame( $first, $second );
		$this->assertSame( 1, $times_created );
	}

	/**
	 * Tests that a recipe receives the container, so that it can ask for other objects.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Container::get
	 *
	 * @return void
	 */
	public function test_get_hands_the_container_to_the_recipe() {
		$this->instance->set(
			'the part',
			static function () {
				return new stdClass();
			},
		);
		$this->instance->set(
			'the whole',
			static function ( Container $container ) {
				$whole       = new stdClass();
				$whole->part = $container->get( 'the part' );

				return $whole;
			},
		);

		$this->assertSame( $this->instance->get( 'the part' ), $this->instance->get( 'the whole' )->part );
	}

	/**
	 * Tests that asking for an object without a recipe fails.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Container::get
	 *
	 * @return void
	 */
	public function test_get_fails_without_a_recipe() {
		$this->stubEscapeFunctions();

		$this->expectException( InvalidArgumentException::class );
		$this->expectExceptionMessage( 'The container has no recipe for "the object".' );

		$this->instance->get( 'the object' );
	}

	/**
	 * Tests that a recipe that is set again replaces the object that was created before.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Container::set
	 *
	 * @return void
	 */
	public function test_set_replaces_an_earlier_recipe() {
		$this->instance->set(
			'the object',
			static function () {
				return new stdClass();
			},
		);
		$first = $this->instance->get( 'the object' );

		$replacement = new stdClass();
		$this->instance->set(
			'the object',
			static function () use ( $replacement ) {
				return $replacement;
			},
		);

		$this->assertNotSame( $first, $this->instance->get( 'the object' ) );
		$this->assertSame( $replacement, $this->instance->get( 'the object' ) );
	}
}
