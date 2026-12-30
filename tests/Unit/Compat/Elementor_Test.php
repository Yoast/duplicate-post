<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit\Compat;

use Brain\Monkey;
use Mockery;
use WP_Post;
use Yoast\WP\Duplicate_Post\Compat\Elementor;
use Yoast\WP\Duplicate_Post\Tests\Unit\TestCase;

/**
 * Test the Elementor class.
 */
final class Elementor_Test extends TestCase {

	/**
	 * The custom fields that hold what Elementor generated from the content of a page.
	 *
	 * @var array<string>
	 */
	private const GENERATED_FIELDS = [
		'_elementor_css',
		'_elementor_element_cache',
		'_elementor_page_assets',
		'elementor-interactions-cache',
		'_elementor_used_global_class',
		'_elementor_used_global_class_preview',
		'_elementor_global_class_usage_indexed',
		'_elementor_global_class_usage_indexed_preview',
	];

	/**
	 * The instance.
	 *
	 * @var Elementor
	 */
	protected $instance;

	/**
	 * Sets the instance.
	 *
	 * @return void
	 */
	protected function set_up() {
		parent::set_up();

		$this->instance = new Elementor();
	}

	/**
	 * Tests that the class takes part in a normal copy, in a rewrite copy and in a republish.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Compat\Elementor::register_hooks
	 *
	 * @return void
	 */
	public function test_register_hooks() {
		Monkey\Filters\expectAdded( 'duplicate_post_excludelist_filter' )
			->once()
			->with( [ $this->instance, 'leave_out_generated_fields' ], 10, 1 );
		Monkey\Filters\expectAdded( 'duplicate_post_rewrite_excludelist_filter' )
			->once()
			->with( [ $this->instance, 'leave_out_generated_fields' ], 10, 1 );
		Monkey\Actions\expectAdded( 'duplicate_post_after_republish' )
			->once()
			->with( [ $this->instance, 'refresh_original' ], 10, 2 );

		$this->instance->register_hooks();
	}

	/**
	 * Tests that the generated fields are added to the fields that are left out already.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Compat\Elementor::leave_out_generated_fields
	 *
	 * @dataProvider provide_excludelists
	 *
	 * @param array<string> $excludelist The fields that are left out already.
	 *
	 * @return void
	 */
	public function test_leave_out_generated_fields( array $excludelist ) {
		$this->assertSame(
			\array_merge( $excludelist, self::GENERATED_FIELDS ),
			$this->instance->leave_out_generated_fields( $excludelist ),
		);
	}

	/**
	 * Provides the fields that are left out already.
	 *
	 * @return array<string, array<array<string>>>
	 */
	public static function provide_excludelists() {
		return [
			'a normal copy'  => [ [ 'a_custom_field', '_wpas*' ] ],
			'a rewrite copy' => [ [] ],
		];
	}

	/**
	 * Tests that a republish takes the generated fields from the original, and the two fields that Elementor deletes
	 * when they are empty only when the copy does not have them, and that Elementor clears its styles of the original.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Compat\Elementor::refresh_original
	 *
	 * @dataProvider provide_fields_of_the_copy
	 *
	 * @param array<string> $fields_of_the_copy The fields that the copy has.
	 * @param array<string> $expected           The fields that are deleted besides the generated fields.
	 *
	 * @return void
	 */
	public function test_refresh_original( array $fields_of_the_copy, array $expected ) {
		$copy         = Mockery::mock( WP_Post::class );
		$copy->ID     = 456;
		$original     = Mockery::mock( WP_Post::class );
		$original->ID = 123;

		Monkey\Functions\when( '\metadata_exists' )->alias(
			static function ( $meta_type, $object_id, $meta_key ) use ( $fields_of_the_copy ) {
				return ( $meta_type === 'post' && $object_id === 456 && \in_array( $meta_key, $fields_of_the_copy, true ) );
			},
		);

		$deleted = [];
		Monkey\Functions\when( '\delete_post_meta' )->alias(
			static function ( ...$arguments ) use ( &$deleted ) {
				$deleted[] = $arguments;

				return true;
			},
		);

		$cleared = [];
		Monkey\Actions\expectDone( 'elementor/atomic-widgets/styles/clear' )
			->times( 3 )
			->whenHappen(
				static function ( $path ) use ( &$cleared ) {
					$cleared[] = $path;
				},
			);

		$this->instance->refresh_original( $copy, $original );

		$expected_deletes = [];
		foreach ( \array_merge( $expected, self::GENERATED_FIELDS ) as $name ) {
			$expected_deletes[] = [ 123, $name ];
		}

		$this->assertSame( $expected_deletes, $deleted );
		$this->assertSame(
			[
				[ 'local', 123 ],
				[ 'global', 123 ],
				[ 'component-styles-related-posts', 123 ],
			],
			$cleared,
		);
	}

	/**
	 * Provides the fields that the copy has, and which fields the original loses besides the generated fields.
	 *
	 * @return array<string, array<string, array<string>>>
	 */
	public static function provide_fields_of_the_copy() {
		return [
			'the copy has both fields' => [
				'fields_of_the_copy' => [ '_elementor_page_settings', '_elementor_edit_mode' ],
				'expected'           => [],
			],
			'the copy has no page settings' => [
				'fields_of_the_copy' => [ '_elementor_edit_mode' ],
				'expected'           => [ '_elementor_page_settings' ],
			],
			'the copy is not edited with Elementor' => [
				'fields_of_the_copy' => [ '_elementor_page_settings' ],
				'expected'           => [ '_elementor_edit_mode' ],
			],
			'the copy has neither of the two' => [
				'fields_of_the_copy' => [],
				'expected'           => [ '_elementor_page_settings', '_elementor_edit_mode' ],
			],
		];
	}
}
