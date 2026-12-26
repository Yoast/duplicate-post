<?php

namespace Yoast\WP\Duplicate_Post\Admin;

use WP_Taxonomy;
use Yoast\WP\Duplicate_Post\Plugin_Options;
use Yoast\WP\Duplicate_Post\Post_Types;

/**
 * Class Options_Form_Generator.
 *
 * @internal This class is not part of the public surface of the plugin. It can change or go away in any release.
 */
class Options_Form_Generator {

	/**
	 * The Options_Inputs instance.
	 *
	 * @var Options_Inputs
	 */
	protected $options_inputs;

	/**
	 * The options of the plugin.
	 *
	 * @var Plugin_Options
	 */
	protected $plugin_options;

	/**
	 * The post types that the plugin works on.
	 *
	 * @var Post_Types
	 */
	protected $post_types;

	/**
	 * Options_Form_Generator constructor.
	 *
	 * @param Options_Inputs $inputs         The Options_Inputs instance.
	 * @param Plugin_Options $plugin_options The options of the plugin.
	 * @param Post_Types     $post_types     The post types that the plugin works on.
	 */
	public function __construct( Options_Inputs $inputs, Plugin_Options $plugin_options, Post_Types $post_types ) {
		$this->options_inputs = $inputs;
		$this->plugin_options = $plugin_options;
		$this->post_types     = $post_types;
	}

	/**
	 * Generates the HTML output of an input control, based on the passed options.
	 *
	 * @param array  $options       The options to base the input on.
	 * @param string $parent_option The parent option, used for grouped inputs. Optional.
	 *
	 * @return string The HTML output.
	 */
	public function generate_options_input( array $options, $parent_option = '' ) {
		$output = '';

		foreach ( $options as $option => $option_values ) {
			// Skip empty options.
			if ( empty( $option_values ) ) {
				continue;
			}

			// Check for support of the current WordPress version.
			if ( \array_key_exists( 'version', $option_values ) && \version_compare( \get_bloginfo( 'version' ), $option_values['version'] ) < 0 ) {
				continue;
			}

			if ( \array_key_exists( 'sub_options', $option_values ) ) {
				$output .= $this->generate_options_input( $option_values['sub_options'], $option );

				continue;
			}

			// If callback, call it.
			if ( \array_key_exists( 'callback', $option_values ) ) {
				$output .= $this->{$option_values['callback']}();

				continue;
			}

			if ( ! \array_key_exists( 'type', $option_values ) ) {
				continue;
			}

			$id = ( \array_key_exists( 'id', $option_values ) ? $option_values['id'] : $this->format_input_id( $option ) );

			if ( $parent_option !== '' ) {
				$id     = \sprintf( '%s-%s', $this->format_input_id( $parent_option ), $id );
				$option = \sprintf( '%s[%s]', $parent_option, $option );
			}

			switch ( $option_values['type'] ) {
				case 'checkbox':
					$output .= $this->options_inputs->checkbox(
						$option,
						$option_values['value'],
						$id,
						$this->is_option_checked( $option, $option_values, $parent_option ),
					);

					$output .= \sprintf( '<label for="%s">%s</label>', $id, \esc_html( $option_values['label'] ) );
					break;
				case 'text':
					$output .= $this->options_inputs->text( $option, $option_values['value'], $id );
					break;
				case 'number':
					$output .= $this->options_inputs->number( $option, $option_values['value'], $id );

					break;
			}

			if ( \array_key_exists( 'description', $option_values ) ) {
				$output .= ' ' . $this->format_description( $option_values['description'], $id );
			}

			$output .= '<br />';
		}

		return $output;
	}

	/**
	 * Sorts taxonomy objects based on being public, followed by being private
	 * and when the visibility is equal, on the taxonomy public name (case-sensitive).
	 *
	 * @param WP_Taxonomy $taxonomy1 First taxonomy object.
	 * @param WP_Taxonomy $taxonomy2 Second taxonomy object.
	 *
	 * @return int An integer less than, equal to, or greater than zero indicating respectively
	 *             the first taxonomy should be sorted before, at the same level or after the second taxonomy.
	 */
	private function compare_taxonomies( $taxonomy1, $taxonomy2 ) {
		if ( $taxonomy1->public === true && $taxonomy2->public === false ) {
			return -1;
		}
		elseif ( $taxonomy1->public === false && $taxonomy2->public === true ) {
			return 1;
		}

		// Same visibility, sort by name.
		return \strnatcmp( $taxonomy1->labels->name, $taxonomy2->labels->name );
	}

	/**
	 * Extracts and formats the description associated with the input field.
	 *
	 * @param string|array<string> $description The description string. Can be an array of strings.
	 * @param string               $id          The ID of the input field.
	 *
	 * @return string The description HTML for the input.
	 */
	private function format_description( $description, $id ) {
		if ( ! \is_array( $description ) ) {
			return \sprintf( '<span id="%s-description">(%s)</span>', $id, \esc_html( $description ) );
		}

		return \sprintf( '<p id="%s-description">%s</p>', $id, \implode( '<br />', \array_map( '\esc_html', $description ) ) );
	}

	/**
	 * Generates a list of checkboxes for registered taxonomies.
	 *
	 * @return string The generated taxonomies list.
	 */
	private function list_taxonomies_to_exclude() {
		$taxonomies = \get_taxonomies( [], 'objects' );

		\usort( $taxonomies, [ $this, 'compare_taxonomies' ] );

		$taxonomies_blacklist = $this->plugin_options->get( 'duplicate_post_taxonomies_blacklist' );

		if ( ! \is_array( $taxonomies_blacklist ) ) {
			$taxonomies_blacklist = [];
		}

		$output = '';

		foreach ( $taxonomies as $taxonomy ) {
			if ( $taxonomy->name === 'post_format' ) {
				continue;
			}

			$is_public = ( $taxonomy->public ) ? 'public' : 'private';
			$name      = \esc_attr( $taxonomy->name );

			$output .= \sprintf( '<div class="taxonomy_%s">', $is_public );
			$output .= $this->generate_options_input(
				[
					'duplicate_post_taxonomies_blacklist[]' => [
						'type'    => 'checkbox',
						'id'      => 'duplicate-post-' . $this->format_input_id( $name ),
						'value'   => $name,
						'checked' => \in_array( $taxonomy->name, $taxonomies_blacklist, true ),
						'label'   => $taxonomy->labels->name . ' [' . $taxonomy->name . ']',
					],
				],
			);
			$output .= '</div>';
		}

		return $output;
	}

	/**
	 * Generates a list of checkboxes for registered roles.
	 *
	 * @return string The generated roles list.
	 */
	private function list_roles() {
		$post_types        = \get_post_types( [ 'show_ui' => true ], 'objects' );
		$edit_capabilities = [ 'edit_posts' => true ];

		foreach ( $post_types as $post_type ) {
			$edit_capabilities[ $post_type->cap->edit_posts ] = true;
		}

		$output = '';

		foreach ( \wp_roles()->get_names() as $name => $display_name ) {
			$role = \get_role( $name );

			if ( \count( \array_intersect_key( $role->capabilities, $edit_capabilities ) ) > 0 ) {
				$output .= $this->generate_options_input(
					[
						'duplicate_post_roles[]' => [
							'type'    => 'checkbox',
							'id'      => 'duplicate-post-' . $this->format_input_id( $name ),
							'value'   => $name,
							'checked' => $role->has_cap( 'copy_posts' ),
							'label'   => \translate_user_role( $display_name ),
						],
					],
				);
			}
		}

		return $output;
	}

	/**
	 * Generates a list of checkboxes for registered post types.
	 *
	 * @return string The generated post types list.
	 */
	private function list_post_types() {
		$post_types        = \get_post_types( [ 'show_ui' => true ], 'objects' );
		$hidden_post_types = $this->get_post_types_to_hide();
		$output            = '';

		foreach ( $post_types as $post_type_object ) {
			if ( \in_array( $post_type_object->name, $hidden_post_types, true ) ) {
				continue;
			}

			$name = \esc_attr( $post_type_object->name );

			$output .= $this->generate_options_input(
				[
					'duplicate_post_types_enabled[]' => [
						'type'    => 'checkbox',
						'id'      => 'duplicate-post-' . $this->format_input_id( $name ),
						'value'   => $name,
						'checked' => $this->is_post_type_ticked( $post_type_object->name ),
						'label'   => $post_type_object->labels->name,
					],
				],
			);
		}

		return $output;
	}

	/**
	 * Determines whether the passed option should result in a checked checkbox or not.
	 *
	 * @param string                                       $option        The option to search for.
	 * @param array<string, string|int|bool|array<string>> $option_values The option's values.
	 * @param string                                       $parent_option The parent option. Optional.
	 *
	 * @return bool Whether or not the checkbox should be checked.
	 */
	private function is_option_checked( $option, $option_values, $parent_option = '' ) {
		if ( \array_key_exists( 'checked', $option_values ) ) {
			return $option_values['checked'];
		}

		// Check for serialized options.
		$saved_option = ! empty( $parent_option ) ? $this->plugin_options->get( $parent_option ) : $this->plugin_options->get( $option );

		if ( ! \is_array( $saved_option ) ) {
			return (int) $saved_option === 1;
		}

		// Clean up the sub-option's name.
		$cleaned_option = \trim( \str_replace( $parent_option, '', $option ), '[]' );

		return \array_key_exists( $cleaned_option, $saved_option ) && (int) $saved_option[ $cleaned_option ] === 1;
	}

	/**
	 * Prepares the passed ID so it's properly formatted.
	 *
	 * @param string $id The ID to prepare.
	 *
	 * @return string The prepared input ID.
	 */
	private function format_input_id( $id ) {
		return \str_replace( '_', '-', $id );
	}

	/**
	 * Checks whether or not a post type is enabled.
	 *
	 * @param string $post_type The post type.
	 *
	 * @return bool Whether or not the post type is enabled.
	 */
	private function is_post_type_ticked( $post_type ) {
		$duplicate_post_types_enabled = $this->plugin_options->get( 'duplicate_post_types_enabled' );
		if ( ! \is_array( $duplicate_post_types_enabled ) ) {
			$duplicate_post_types_enabled = [ $duplicate_post_types_enabled ];
		}
		return \in_array( $post_type, $duplicate_post_types_enabled, true );
	}

	/**
	 * Generates a list of post types that should be hidden from the options page.
	 *
	 * @return array<string> The array of names of the post types to hide.
	 */
	private function get_post_types_to_hide() {
		$hidden_post_types = [
			'attachment',
			'wp_block',
		];

		if ( $this->post_types->is_woocommerce_active() ) {
			$hidden_post_types[] = 'product';
		}

		return $hidden_post_types;
	}

	/* ********************* DEPRECATED METHODS ********************* */

	/**
	 * Sorts taxonomy objects based on being public, followed by being private
	 * and when the visibility is equal, on the taxonomy public name (case-sensitive).
	 *
	 * @deprecated 4.8
	 * @codeCoverageIgnore
	 *
	 * @param WP_Taxonomy $taxonomy1 First taxonomy object.
	 * @param WP_Taxonomy $taxonomy2 Second taxonomy object.
	 *
	 * @return int An integer less than, equal to, or greater than zero indicating respectively
	 *             the first taxonomy should be sorted before, at the same level or after the second taxonomy.
	 */
	public function sort_taxonomy_objects( $taxonomy1, $taxonomy2 ) {
		\_deprecated_function( __METHOD__, 'Yoast Duplicate Post 4.8' );

		return $this->compare_taxonomies( $taxonomy1, $taxonomy2 );
	}

	/**
	 * Extracts and formats the description associated with the input field.
	 *
	 * @deprecated 4.8
	 * @codeCoverageIgnore
	 *
	 * @param string|array<string> $description The description string. Can be an array of strings.
	 * @param string               $id          The ID of the input field.
	 *
	 * @return string The description HTML for the input.
	 */
	public function extract_description( $description, $id ) {
		\_deprecated_function( __METHOD__, 'Yoast Duplicate Post 4.8' );

		return $this->format_description( $description, $id );
	}

	/**
	 * Generates a list of checkboxes for registered taxonomies.
	 *
	 * @deprecated 4.8
	 * @codeCoverageIgnore
	 *
	 * @return string The generated taxonomies list.
	 */
	public function generate_taxonomy_exclusion_list() {
		\_deprecated_function( __METHOD__, 'Yoast Duplicate Post 4.8' );

		return $this->list_taxonomies_to_exclude();
	}

	/**
	 * Generates a list of checkboxes for registered roles.
	 *
	 * @deprecated 4.8
	 * @codeCoverageIgnore
	 *
	 * @return string The generated roles list.
	 */
	public function generate_roles_permission_list() {
		\_deprecated_function( __METHOD__, 'Yoast Duplicate Post 4.8' );

		return $this->list_roles();
	}

	/**
	 * Generates a list of checkboxes for registered post types.
	 *
	 * @deprecated 4.8
	 * @codeCoverageIgnore
	 *
	 * @return string The generated post types list.
	 */
	public function generate_post_types_list() {
		\_deprecated_function( __METHOD__, 'Yoast Duplicate Post 4.8' );

		return $this->list_post_types();
	}

	/**
	 * Determines whether the passed option should result in a checked checkbox or not.
	 *
	 * @deprecated 4.8
	 * @codeCoverageIgnore
	 *
	 * @param string                                       $option        The option to search for.
	 * @param array<string, string|int|bool|array<string>> $option_values The option's values.
	 * @param string                                       $parent_option The parent option. Optional.
	 *
	 * @return bool Whether or not the checkbox should be checked.
	 */
	public function is_checked( $option, $option_values, $parent_option = '' ) {
		\_deprecated_function( __METHOD__, 'Yoast Duplicate Post 4.8' );

		return $this->is_option_checked( $option, $option_values, $parent_option );
	}

	/**
	 * Prepares the passed ID so it's properly formatted.
	 *
	 * @deprecated 4.8
	 * @codeCoverageIgnore
	 *
	 * @param string $id The ID to prepare.
	 *
	 * @return string The prepared input ID.
	 */
	public function prepare_input_id( $id ) {
		\_deprecated_function( __METHOD__, 'Yoast Duplicate Post 4.8' );

		return $this->format_input_id( $id );
	}

	/**
	 * Checks whether or not a post type is enabled.
	 *
	 * @deprecated 4.8
	 * @codeCoverageIgnore
	 *
	 * @param string $post_type The post type.
	 *
	 * @return bool Whether or not the post type is enabled.
	 */
	public function is_post_type_enabled( $post_type ) {
		\_deprecated_function( __METHOD__, 'Yoast Duplicate Post 4.8' );

		return $this->is_post_type_ticked( $post_type );
	}

	/**
	 * Generates a list of post types that should be hidden from the options page.
	 *
	 * @deprecated 4.8
	 * @codeCoverageIgnore
	 *
	 * @return array<string> The array of names of the post types to hide.
	 */
	public function get_hidden_post_types() {
		\_deprecated_function( __METHOD__, 'Yoast Duplicate Post 4.8' );

		return $this->get_post_types_to_hide();
	}
}
