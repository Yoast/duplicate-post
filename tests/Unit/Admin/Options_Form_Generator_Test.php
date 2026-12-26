<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit\Admin;

use Brain\Monkey;
use Mockery;
use stdClass;
use WP_Post_Type;
use WP_Roles;
use WP_Taxonomy;
use Yoast\WP\Duplicate_Post\Admin\Options;
use Yoast\WP\Duplicate_Post\Admin\Options_Form_Generator;
use Yoast\WP\Duplicate_Post\Admin\Options_Inputs;
use Yoast\WP\Duplicate_Post\Plugin_Options;
use Yoast\WP\Duplicate_Post\Post_Types;
use Yoast\WP\Duplicate_Post\Tests\Unit\TestCase;

/**
 * Test the Options_Form_Generator class.
 */
final class Options_Form_Generator_Test extends TestCase {

	/**
	 * The instance.
	 *
	 * @var Options_Form_Generator
	 */
	protected $instance;

	/**
	 * The Options_Inputs instance.
	 *
	 * @var Mockery\LegacyMockInterface|Mockery\MockInterface|Options_Inputs
	 */
	protected $options_inputs;

	/**
	 * The options of the plugin.
	 *
	 * @var Plugin_Options|Mockery\MockInterface
	 */
	protected $plugin_options;

	/**
	 * The post types that the plugin works on.
	 *
	 * @var Post_Types|Mockery\MockInterface
	 */
	protected $post_types;

	/**
	 * Sets the instance.
	 *
	 * @return void
	 */
	protected function set_up() {
		parent::set_up();

		$this->stubEscapeFunctions();
		$this->stubTranslationFunctions();

		$this->options_inputs = new Options_Inputs();
		$this->plugin_options = Mockery::mock( Plugin_Options::class );
		$this->post_types     = Mockery::mock( Post_Types::class );
		$this->instance       = new Options_Form_Generator( $this->options_inputs, $this->plugin_options, $this->post_types );

		Monkey\Functions\stubs(
			[
				'get_post_types'      => [
					self::get_post_type( 'Books', 'Custom Type' ),
					self::get_post_type( 'Movies', 'Custom Type' ),
				],
				'translate_user_role' => static function ( $role ) {
					return $role;
				},
				'checked'             => static function ( $checked, $current = true ) {
					return ( (string) $checked === (string) $current ) ? " checked='checked'" : '';
				},
			],
		);
	}

	/**
	 * Returns a post type object.
	 *
	 * @param string $name  The name of the post type.
	 * @param string $label The label of the post type.
	 *
	 * @return WP_Post_Type|Mockery\MockInterface The post type object.
	 */
	private static function get_post_type( $name, $label ) {
		$labels       = new stdClass();
		$labels->name = $label;

		$post_type          = Mockery::mock( WP_Post_Type::class );
		$post_type->name    = $name;
		$post_type->show_ui = true;
		$post_type->labels  = $labels;
		$post_type->cap     = (object) [
			'read'       => 'read',
			'edit_books' => 'edit_books',
			'edit_posts' => 'edit_posts',
		];

		return $post_type;
	}

	/**
	 * Returns a field of the settings page, as the settings page hands it to the class.
	 *
	 * @param string $name The name of the option.
	 *
	 * @return array<string, array<string, mixed>> The field.
	 */
	private function get_field( $name ) {
		$plugin_options = Mockery::mock( Plugin_Options::class );
		$plugin_options->allows( 'get' )->andReturn( '' );

		return ( new Options( $plugin_options ) )->get_option( $name );
	}

	/**
	 * Tests the constructor of the class.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Options_Form_Generator::__construct
	 *
	 * @return void
	 */
	public function test_constructor() {
		$this->assertSame( $this->options_inputs, $this->getPropertyValue( $this->instance, 'options_inputs' ) );
		$this->assertSame( $this->plugin_options, $this->getPropertyValue( $this->instance, 'plugin_options' ) );
		$this->assertSame( $this->post_types, $this->getPropertyValue( $this->instance, 'post_types' ) );
	}

	/**
	 * Tests the output for each type of field.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Options_Form_Generator::generate_options_input
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Options_Form_Generator::is_option_checked
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Options_Form_Generator::format_input_id
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Options_Form_Generator::format_description
	 *
	 * @return void
	 */
	public function test_generate_options_input() {
		$this->plugin_options->expects( 'get' )->once()->with( 'option_1' )->andReturn( '1' );
		$this->plugin_options->expects( 'get' )->once()->with( 'option_2' )->andReturn( '0' );

		$options = [
			'option_1'           => [
				'tab'         => 'tab1',
				'fieldset'    => 'fieldset1',
				'type'        => 'checkbox',
				'label'       => 'Show field',
				'value'       => 1,
				'description' => 'test description',
			],
			'option_2'           => [
				'tab'   => 'tab1',
				'type'  => 'checkbox',
				'label' => 'Disable editing',
				'value' => 1,
			],
			'option_3'           => [
				'tab'         => 'tab2',
				'type'        => 'text',
				'label'       => 'Title',
				'value'       => 'abc',
				'description' => [
					'this is a description',
					'this is another description',
				],
			],
			'option_4'           => [
				'tab'   => 'tab2',
				'type'  => 'number',
				'label' => 'Amount',
				'value' => 5,
			],
			'option_5'           => [
				'tab'   => 'tab2',
				'type'  => 'text',
				'id'    => 'my_own-id',
				'label' => 'Title',
				'value' => '',
			],
			'my_form-element_id' => [
				'tab'   => 'tab2',
				'type'  => 'text',
				'label' => 'Title',
				'value' => '',
			],
			'myFormElementId'    => [
				'tab'   => 'tab2',
				'type'  => 'text',
				'label' => 'Title',
				'value' => '',
			],
			'no_type'            => [
				'tab'   => 'tab2',
				'label' => 'A field without a type',
			],
			'empty_option'       => [],
		];

		$expected = '<input type="checkbox" name="option_1" id="option-1" value="1"  checked=\'checked\' /><label for="option-1">Show field</label> <span id="option-1-description">(test description)</span><br />'
			. '<input type="checkbox" name="option_2" id="option-2" value="1"  /><label for="option-2">Disable editing</label><br />'
			. '<input type="text" name="option_3" id="option-3" value="abc"  /> <p id="option-3-description">this is a description<br />this is another description</p><br />'
			. '<input type="number" name="option_4" id="option-4" value="5" min="0" step="1" /><br />'
			. '<input type="text" name="option_5" id="my_own-id" value=""  /><br />'
			. '<input type="text" name="my_form-element_id" id="my-form-element-id" value=""  /><br />'
			. '<input type="text" name="myFormElementId" id="myFormElementId" value=""  /><br />';

		$this->assertSame( $expected, $this->instance->generate_options_input( $options ) );
	}

	/**
	 * Tests that a field for a later WordPress version is left out.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Options_Form_Generator::generate_options_input
	 *
	 * @dataProvider provide_wordpress_versions
	 *
	 * @param string $wordpress_version The WordPress version of the site.
	 * @param string $expected          The expected output.
	 *
	 * @return void
	 */
	public function test_generate_options_input_for_a_wordpress_version( $wordpress_version, $expected ) {
		$options = [
			'option_1' => [
				'type'    => 'text',
				'label'   => 'Title',
				'value'   => 1,
				'version' => '5.5',
			],
			'option_2' => [
				'type'  => 'text',
				'label' => 'Subtitle',
				'value' => 2,
			],
		];

		Monkey\Functions\when( '\get_bloginfo' )->alias(
			static function ( $show ) use ( $wordpress_version ) {
				return ( $show === 'version' ) ? $wordpress_version : '';
			},
		);

		$this->assertSame( $expected, $this->instance->generate_options_input( $options ) );
	}

	/**
	 * Provides WordPress versions for a field that needs WordPress 5.5, followed by a field for every version.
	 *
	 * @return array<string, array<string>>
	 */
	public static function provide_wordpress_versions() {
		$field      = '<input type="text" name="option_1" id="option-1" value="1"  /><br />';
		$next_field = '<input type="text" name="option_2" id="option-2" value="2"  /><br />';

		return [
			'an older version' => [ '5.4.9', $next_field ],
			'the same version' => [ '5.5', $field . $next_field ],
			'a later version'  => [ '6.0', $field . $next_field ],
		];
	}

	/**
	 * Tests the name and the ID of a field that is a part of another option.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Options_Form_Generator::generate_options_input
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Options_Form_Generator::is_option_checked
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Options_Form_Generator::format_input_id
	 *
	 * @return void
	 */
	public function test_generate_options_input_for_suboptions() {
		$options = [
			'option_1' => [
				'sub_options' => [
					'sub_option_1' => [
						'type'  => 'checkbox',
						'label' => 'Suboption 1',
						'value' => 1,
					],
				],
			],
		];

		$this->plugin_options
			->expects( 'get' )
			->once()
			->with( 'option_1' )
			->andReturn( [ 'sub_option_1' => '0' ] );

		$this->assertSame(
			'<input type="checkbox" name="option_1[sub_option_1]" id="option-1-sub-option-1" value="1"  /><label for="option-1-sub-option-1">Suboption 1</label><br />',
			$this->instance->generate_options_input( $options ),
		);
	}

	/**
	 * Tests when a checkbox is ticked.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Options_Form_Generator::generate_options_input
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Options_Form_Generator::is_option_checked
	 *
	 * @dataProvider provide_checkboxes
	 *
	 * @param array<string, mixed>      $options  The fields.
	 * @param array<string, mixed>|null $saved    The saved option that is read, by name. Null when no option is read.
	 * @param bool                      $expected Whether the checkbox is ticked.
	 *
	 * @return void
	 */
	public function test_generate_options_input_ticks_the_checkbox( $options, $saved, $expected ) {
		if ( $saved === null ) {
			$this->plugin_options
				->expects( 'get' )
				->never();
		}
		else {
			$this->plugin_options
				->expects( 'get' )
				->once()
				->with( \key( $saved ) )
				->andReturn( \current( $saved ) );
		}

		$output = $this->instance->generate_options_input( $options );

		$this->assertStringContainsString( '<input type="checkbox"', $output );
		$this->assertSame( $expected, ( \strpos( $output, " checked='checked'" ) !== false ) );
	}

	/**
	 * Provides checkboxes with the saved option, and whether the checkbox is ticked.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function provide_checkboxes() {
		$checkbox   = [
			'type'  => 'checkbox',
			'label' => 'A checkbox',
			'value' => 1,
		];
		$field      = [ 'test_option' => $checkbox ];
		$sub_option = [ 'parent_option' => [ 'sub_options' => $field ] ];

		return [
			'the field says that it is ticked' => [
				'options'  => [ 'test_option' => ( $checkbox + [ 'checked' => true ] ) ],
				'saved'    => null,
				'expected' => true,
			],
			'the field says that it is not ticked' => [
				'options'  => [ 'test_option' => ( $checkbox + [ 'checked' => false ] ) ],
				'saved'    => null,
				'expected' => false,
			],
			'the saved option is 1' => [
				'options'  => $field,
				'saved'    => [ 'test_option' => '1' ],
				'expected' => true,
			],
			'the saved option is 0' => [
				'options'  => $field,
				'saved'    => [ 'test_option' => '0' ],
				'expected' => false,
			],
			'the saved option is empty' => [
				'options'  => $field,
				'saved'    => [ 'test_option' => '' ],
				'expected' => false,
			],
			'the part of the saved option is 1' => [
				'options'  => $sub_option,
				'saved'    => [ 'parent_option' => [ 'test_option' => '1' ] ],
				'expected' => true,
			],
			'the part of the saved option is 0' => [
				'options'  => $sub_option,
				'saved'    => [ 'parent_option' => [ 'test_option' => '0' ] ],
				'expected' => false,
			],
			'the saved option has no such part' => [
				'options'  => $sub_option,
				'saved'    => [ 'parent_option' => [ 'another_option' => '1' ] ],
				'expected' => false,
			],
			'the saved option is 1 where a list is expected' => [
				'options'  => $sub_option,
				'saved'    => [ 'parent_option' => '1' ],
				'expected' => true,
			],
		];
	}

	/**
	 * Tests the list of the taxonomies.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Options_Form_Generator::generate_options_input
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Options_Form_Generator::list_taxonomies_to_exclude
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Options_Form_Generator::compare_taxonomies
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Options_Form_Generator::is_option_checked
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Options_Form_Generator::format_input_id
	 *
	 * @dataProvider provide_saved_taxonomies
	 *
	 * @param array<string>|string $saved          The saved list of taxonomies that are not copied.
	 * @param string               $checked_if_set The attribute of the two taxonomies that are in the list.
	 *
	 * @return void
	 */
	public function test_generate_options_input_for_the_taxonomies( $saved, $checked_if_set ) {
		$taxonomies = [];
		$definition = [
			'custom_taxonomy_public_1'  => [ true, 'A Foo' ],
			'custom_taxonomy_private_2' => [ false, 'Baz' ],
			'post_format'               => [ true, 'Formats' ],
			'custom_taxonomy_public_2'  => [ true, 'a foo' ],
			'custom_taxonomy_private_1' => [ false, 'Bar' ],
		];
		foreach ( $definition as $name => $values ) {
			$labels       = new stdClass();
			$labels->name = $values[1];

			$taxonomy         = Mockery::mock( WP_Taxonomy::class );
			$taxonomy->name   = $name;
			$taxonomy->public = $values[0];
			$taxonomy->labels = $labels;

			$taxonomies[] = $taxonomy;
		}

		Monkey\Functions\expect( '\get_taxonomies' )
			->once()
			->with( [], 'objects' )
			->andReturn( $taxonomies );

		$this->plugin_options->expects( 'get' )
			->once()
			->with( 'duplicate_post_taxonomies_blacklist' )
			->andReturn( $saved );

		$this->assertSame(
			'<div class="taxonomy_public"><input type="checkbox" name="duplicate_post_taxonomies_blacklist[]" id="duplicate-post-custom-taxonomy-public-1" value="custom_taxonomy_public_1"  /><label for="duplicate-post-custom-taxonomy-public-1">A Foo [custom_taxonomy_public_1]</label><br /></div>'
			. '<div class="taxonomy_public"><input type="checkbox" name="duplicate_post_taxonomies_blacklist[]" id="duplicate-post-custom-taxonomy-public-2" value="custom_taxonomy_public_2"  /><label for="duplicate-post-custom-taxonomy-public-2">a foo [custom_taxonomy_public_2]</label><br /></div>'
			. '<div class="taxonomy_private"><input type="checkbox" name="duplicate_post_taxonomies_blacklist[]" id="duplicate-post-custom-taxonomy-private-1" value="custom_taxonomy_private_1" ' . $checked_if_set . ' /><label for="duplicate-post-custom-taxonomy-private-1">Bar [custom_taxonomy_private_1]</label><br /></div>'
			. '<div class="taxonomy_private"><input type="checkbox" name="duplicate_post_taxonomies_blacklist[]" id="duplicate-post-custom-taxonomy-private-2" value="custom_taxonomy_private_2" ' . $checked_if_set . ' /><label for="duplicate-post-custom-taxonomy-private-2">Baz [custom_taxonomy_private_2]</label><br /></div>',
			$this->instance->generate_options_input( $this->get_field( 'duplicate_post_taxonomies_blacklist' ) ),
		);
	}

	/**
	 * Provides saved lists of taxonomies that are not copied.
	 *
	 * @return array<string, array<array<string>|string>>
	 */
	public static function provide_saved_taxonomies() {
		return [
			'two taxonomies'          => [ [ 'custom_taxonomy_private_1', 'custom_taxonomy_private_2' ], " checked='checked'" ],
			'a value that is no list' => [ '', '' ],
		];
	}

	/**
	 * Tests the list of the roles.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Options_Form_Generator::generate_options_input
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Options_Form_Generator::list_roles
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Options_Form_Generator::is_option_checked
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Options_Form_Generator::format_input_id
	 *
	 * @return void
	 */
	public function test_generate_options_input_for_the_roles() {
		$this->stub_wp_roles();

		$wp_roles = Mockery::mock( WP_Roles::class );
		$wp_roles
			->expects( 'get_names' )
			->once()
			->andReturn(
				[
					'editor'        => 'Editor',
					'administrator' => 'Administrator',
					'subscriber'    => 'Subscriber',
				],
			);
		Monkey\Functions\when( '\wp_roles' )->justReturn( $wp_roles );

		$this->assertSame(
			'<input type="checkbox" name="duplicate_post_roles[]" id="duplicate-post-editor" value="editor"  checked=\'checked\' /><label for="duplicate-post-editor">Editor</label><br /><input type="checkbox" name="duplicate_post_roles[]" id="duplicate-post-administrator" value="administrator"  /><label for="duplicate-post-administrator">Administrator</label><br />',
			$this->instance->generate_options_input( $this->get_field( 'duplicate_post_roles' ) ),
		);
	}

	/**
	 * Tests the list of the post types.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Options_Form_Generator::generate_options_input
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Options_Form_Generator::list_post_types
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Options_Form_Generator::get_post_types_to_hide
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Options_Form_Generator::is_post_type_ticked
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Options_Form_Generator::is_option_checked
	 * @covers \Yoast\WP\Duplicate_Post\Admin\Options_Form_Generator::format_input_id
	 *
	 * @dataProvider provide_sites_with_post_types
	 *
	 * @param bool                 $is_woocommerce_active Whether WooCommerce is active.
	 * @param array<string>|string $enabled               The saved list of enabled post types.
	 * @param string               $expected_product      The expected checkbox for the product post type.
	 *
	 * @return void
	 */
	public function test_generate_options_input_for_the_post_types( $is_woocommerce_active, $enabled, $expected_product ) {
		Monkey\Functions\when( '\get_post_types' )->justReturn(
			[
				self::get_post_type( 'Books', 'Custom Type' ),
				self::get_post_type( 'attachment', 'Media' ),
				self::get_post_type( 'Movies', 'Custom Type' ),
				self::get_post_type( 'wp_block', 'Patterns' ),
				self::get_post_type( 'product', 'Products' ),
			],
		);

		$this->post_types
			->expects( 'is_woocommerce_active' )
			->once()
			->andReturn( $is_woocommerce_active );

		$this->plugin_options
			->allows( 'get' )
			->with( 'duplicate_post_types_enabled' )
			->andReturn( $enabled );

		$this->assertSame(
			'<input type="checkbox" name="duplicate_post_types_enabled[]" id="duplicate-post-Books" value="Books"  checked=\'checked\' /><label for="duplicate-post-Books">Custom Type</label><br />'
			. '<input type="checkbox" name="duplicate_post_types_enabled[]" id="duplicate-post-Movies" value="Movies"  /><label for="duplicate-post-Movies">Custom Type</label><br />'
			. $expected_product,
			$this->instance->generate_options_input( $this->get_field( 'duplicate_post_types_enabled' ) ),
		);
	}

	/**
	 * Provides sites with their active plugins and their saved list of enabled post types.
	 *
	 * @return array<string, array<array<string>|string|bool>>
	 */
	public static function provide_sites_with_post_types() {
		return [
			'a site with WooCommerce' => [
				'is_woocommerce_active' => true,
				'enabled'               => [ 'Books', 'product' ],
				'expected_product'      => '',
			],
			'a site without WooCommerce' => [
				'is_woocommerce_active' => false,
				'enabled'               => [ 'Books', 'product' ],
				'expected_product'      => '<input type="checkbox" name="duplicate_post_types_enabled[]" id="duplicate-post-product" value="product"  checked=\'checked\' /><label for="duplicate-post-product">Products</label><br />',
			],
			'a saved value that is no list' => [
				'is_woocommerce_active' => false,
				'enabled'               => 'Books',
				'expected_product'      => '<input type="checkbox" name="duplicate_post_types_enabled[]" id="duplicate-post-product" value="product"  /><label for="duplicate-post-product">Products</label><br />',
			],
		];
	}
}
