<?php

namespace Yoast\WP\Duplicate_Post\Tests\WP\Regression;

use WP_Post;

/**
 * Describes what a copy contains for each setting of the "What to copy" tab.
 *
 * Every case is one request to a site on which one setting was changed earlier. The test
 * copies a post that has every part a setting can leave out, and describes the copy. The
 * description must differ from the one for an installed site in exactly the parts the
 * case names, so that a setting that also changes something else is noticed.
 *
 * The classes `Copy_Settings_Function_Test`, `Copy_Settings_Bulk_Test` and `Copy_Settings_Route_Test` run these tests:
 * the first with the copies made by the documented function, the second with the copies made by the bulk action "Clone",
 * both on a wp-admin page, and the third with the copies made by a request to the REST route of the plugin.
 *
 * @coversNothing
 */
abstract class Copy_Settings_TestCase extends Separate_Request_TestCase {

	/**
	 * The path of the file that a test attached to its post.
	 *
	 * @var string
	 */
	private $attached_file = '';

	/**
	 * The settings that were changed before the request: the first value of the case.
	 *
	 * @return array<string, mixed>
	 */
	protected function get_stored_settings() {
		return $this->getProvidedData()[0];
	}

	/**
	 * Tests that a changed setting changes the parts of the copy it is about, and nothing else.
	 *
	 * @dataProvider provide_changed_settings
	 *
	 * @param array<string, mixed>      $settings        The settings that were changed before the request.
	 * @param array<string, mixed>      $difference      The parts of the copy that differ from a copy made with the installed settings.
	 * @param array<string, mixed>|null $bulk_difference The same for a copy made by the bulk action, when it differs in other parts.
	 *
	 * @return void
	 */
	public function test_setting_changes_its_own_part_of_the_copy( array $settings, array $difference, $bulk_difference = null ) {
		if ( $bulk_difference !== null && $this->get_way_with_the_same_results() === 'the bulk action' ) {
			$difference = $bulk_difference;
		}

		foreach ( $settings as $name => $value ) {
			$this->assertSame( $value, \get_option( $name ), 'The setting ' . $name . ' was not stored before the request.' );
		}

		$original = $this->create_original();
		$copy     = $this->copy( $original );

		$this->assertSame(
			\array_merge( $this->describe_copy_with_installed_settings(), $difference ),
			$this->describe_copy( $copy, $original ),
		);
	}

	/**
	 * Provides one changed setting per case, and what it changes in the copy.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: array<string, mixed>, 2?: array<string, mixed>}>
	 */
	public static function provide_changed_settings() {
		return [
			'the settings of an installed site' => [
				[],
				[],
			],
			'"Title" unticked' => [
				[ 'duplicate_post_copytitle' => '0' ],
				[ 'title' => '' ],
			],
			'"Date" ticked' => [
				[ 'duplicate_post_copydate' => '1' ],
				[
					'date'     => 'of the original',
					'date GMT' => 'of the original',
				],
			],
			'"Status" ticked: the copy loses the password, and the bulk action does not publish it' => [
				[ 'duplicate_post_copystatus' => '1' ],
				[
					'status'   => 'publish',
					'slug'     => 'the-original-title-with-a-sign',
					'date GMT' => 'the moment of the copy',
				],
				[],
			],
			'"Status" and "Password" ticked: WordPress gives a published copy an address and a GMT date' => [
				[
					'duplicate_post_copystatus'   => '1',
					'duplicate_post_copypassword' => '1',
				],
				[
					'status'   => 'publish',
					'slug'     => 'the-original-title-with-a-sign',
					'date GMT' => 'the moment of the copy',
					'password' => 'secret',
				],
			],
			'"Slug" ticked' => [
				[ 'duplicate_post_copyslug' => '1' ],
				[ 'slug' => 'the-original-address' ],
			],
			'"Excerpt" unticked' => [
				[ 'duplicate_post_copyexcerpt' => '0' ],
				[ 'excerpt' => '' ],
			],
			'"Content" unticked' => [
				[ 'duplicate_post_copycontent' => '0' ],
				[
					'content'          => '',
					'content filtered' => '',
				],
			],
			'"Featured image" unticked' => [
				[ 'duplicate_post_copythumbnail' => '0' ],
				[ 'featured image' => 'none' ],
			],
			'"Template" unticked' => [
				[ 'duplicate_post_copytemplate' => '0' ],
				[ 'template' => 'none' ],
			],
			'"Post format" unticked' => [
				[ 'duplicate_post_copyformat' => '0' ],
				[ 'format' => 'none' ],
			],
			'"Author" ticked' => [
				[ 'duplicate_post_copyauthor' => '1' ],
				[ 'author' => 'of the original' ],
			],
			'"Password" ticked' => [
				[ 'duplicate_post_copypassword' => '1' ],
				[ 'password' => 'secret' ],
			],
			'"Attachments" ticked' => [
				[ 'duplicate_post_copyattachments' => '1' ],
				[ 'attachments' => [ 'The attached text file' ] ],
			],
			'"Children" ticked' => [
				[ 'duplicate_post_copychildren' => '1' ],
				[ 'children' => [ 'The child (draft)' ] ],
			],
			'"Comments" ticked: pingbacks and trackbacks stay behind' => [
				[ 'duplicate_post_copycomments' => '1' ],
				[ 'comments' => [ 'The first comment', 'The answer' ] ],
			],
			'"Menu order" unticked' => [
				[ 'duplicate_post_copymenuorder' => '0' ],
				[ 'menu order' => 0 ],
			],
			'"Increase menu order by" set to 3' => [
				[ 'duplicate_post_increase_menu_order_by' => '3' ],
				[ 'menu order' => 10 ],
			],
			'"Title prefix" set' => [
				[ 'duplicate_post_title_prefix' => 'Copy of' ],
				[ 'title' => 'Copy of The original title, with a \\ sign' ],
			],
			'"Title suffix" set' => [
				[ 'duplicate_post_title_suffix' => '(copy)' ],
				[ 'title' => 'The original title, with a \\ sign (copy)' ],
			],
			'"Do not copy these fields" with a full name and a name that ends in a star' => [
				[ 'duplicate_post_blacklist' => 'colour, shop_*' ],
				[ 'custom fields' => [ 'sizes' => [ [ 'small', 'large' ] ] ] ],
			],
			'"Do not copy these taxonomies" with the tags' => [
				[ 'duplicate_post_taxonomies_blacklist' => [ 'post_tag' ] ],
				[ 'tags' => [] ],
			],
			'"Do not copy these taxonomies" with the categories: the copy does not get the default category either' => [
				[ 'duplicate_post_taxonomies_blacklist' => [ 'category' ] ],
				[ 'categories' => [] ],
			],
			'"Do not copy these taxonomies" stored as one name and not as a list' => [
				[ 'duplicate_post_taxonomies_blacklist' => 'post_tag' ],
				[ 'tags' => [] ],
			],
			'"Enable for these post types" stored as one name and not as a list' => [
				[ 'duplicate_post_types_enabled' => 'post' ],
				[],
			],
		];
	}

	/**
	 * Describes the copy that a site with the installed settings makes of the post from `create_original()`.
	 *
	 * @return array<string, mixed>
	 */
	private function describe_copy_with_installed_settings() {
		return [
			'title'            => 'The original title, with a \\ sign',
			'content'          => 'The original text, with a \\ sign.',
			'content filtered' => 'The original text, as another plugin stores it, with a \\ sign.',
			'excerpt'          => 'The original summary, with a \\ sign.',
			'status'           => 'draft',
			'slug'             => '',
			'date'             => 'the moment of the copy',
			'date GMT'         => 'not set',
			'author'           => 'the user who copies',
			'password'         => '',
			'menu order'       => 7,
			'comments open'    => 'closed',
			'pings open'       => 'closed',
			'featured image'   => 'of the original',
			'template'         => 'templates/wide.php',
			'format'           => 'aside',
			'categories'       => [ 'Recipes' ],
			'tags'             => [ 'quick', 'vegan' ],
			'custom fields'    => [
				'colour'     => [ 'green' ],
				'shop_price' => [ '12' ],
				'shop_stock' => [ '3' ],
				'sizes'      => [ [ 'small', 'large' ] ],
			],
			'attachments'      => [],
			'children'         => [],
			'comments'         => [],
			'original'         => 'remembered',
		];
	}

	/**
	 * Describes a copy in the words of `describe_copy_with_installed_settings()`.
	 *
	 * @param WP_Post $copy     The copy.
	 * @param WP_Post $original The post it was copied from.
	 *
	 * @return array<string, mixed>
	 */
	private function describe_copy( WP_Post $copy, WP_Post $original ) {
		$custom_fields = [];
		foreach ( \array_keys( \get_post_meta( $copy->ID ) ) as $name ) {
			if ( \strpos( $name, '_' ) !== 0 ) {
				$custom_fields[ $name ] = \get_post_meta( $copy->ID, $name, false );
			}
		}
		\ksort( $custom_fields, \SORT_STRING );

		$children = [];
		foreach ( $this->get_children_of( $copy->ID, 'post' ) as $child ) {
			$children[] = \sprintf( '%s (%s)', $child->post_title, $child->post_status );
		}

		$original_of_copy = $this->get_original_of( $copy->ID );

		return [
			'title'            => $copy->post_title,
			'content'          => $copy->post_content,
			'content filtered' => $copy->post_content_filtered,
			'excerpt'          => $copy->post_excerpt,
			'status'           => $copy->post_status,
			'slug'             => $copy->post_name,
			'date'             => $this->describe_date( $copy->post_date, $original->post_date, \get_gmt_from_date( $copy->post_date ) ),
			'date GMT'         => $this->describe_date( $copy->post_date_gmt, $original->post_date_gmt, $copy->post_date_gmt ),
			'author'           => $this->describe_author( $copy->post_author, $original->post_author ),
			'password'         => $copy->post_password,
			'menu order'       => $copy->menu_order,
			'comments open'    => $copy->comment_status,
			'pings open'       => $copy->ping_status,
			'featured image'   => $this->describe_same_or_none( \get_post_meta( $copy->ID, '_thumbnail_id', true ), \get_post_meta( $original->ID, '_thumbnail_id', true ) ),
			'template'         => $this->describe_same_or_none( \get_post_meta( $copy->ID, '_wp_page_template', true ), '' ),
			'format'           => ( \get_post_format( $copy->ID ) === false ) ? 'none' : \get_post_format( $copy->ID ),
			'categories'       => \wp_get_object_terms( $copy->ID, 'category', [ 'fields' => 'names' ] ),
			'tags'             => \wp_get_object_terms( $copy->ID, 'post_tag', [ 'fields' => 'names' ] ),
			'custom fields'    => $custom_fields,
			'attachments'      => \wp_list_pluck( $this->get_children_of( $copy->ID, 'attachment' ), 'post_title' ),
			'children'         => $children,
			'comments'         => \wp_list_pluck(
				\get_comments(
					[
						'post_id' => $copy->ID,
						'orderby' => 'comment_ID',
						'order'   => 'ASC',
					],
				),
				'comment_content',
			),
			'original'         => ( $original_of_copy instanceof WP_Post && $original_of_copy->ID === $original->ID ) ? 'remembered' : 'not remembered',
		];
	}

	/**
	 * Describes a date of the copy.
	 *
	 * @param string $date          The date of the copy.
	 * @param string $original_date The same date of the original.
	 * @param string $date_gmt      The date of the copy, in GMT.
	 *
	 * @return string
	 */
	private function describe_date( $date, $original_date, $date_gmt ) {
		if ( $date === $original_date ) {
			return 'of the original';
		}

		if ( $date === '0000-00-00 00:00:00' ) {
			return 'not set';
		}

		return ( \abs( \time() - \strtotime( $date_gmt . ' GMT' ) ) < ( 5 * \MINUTE_IN_SECONDS ) ) ? 'the moment of the copy' : $date;
	}

	/**
	 * Describes the author of the copy.
	 *
	 * @param string $author          The author of the copy.
	 * @param string $original_author The author of the original.
	 *
	 * @return string
	 */
	private function describe_author( $author, $original_author ) {
		if ( $author === $original_author ) {
			return 'of the original';
		}

		return ( (int) $author === \get_current_user_id() ) ? 'the user who copies' : $author;
	}

	/**
	 * Describes a custom field of the copy that points to something.
	 *
	 * @param string $value          The value of the copy.
	 * @param string $original_value The value of the original, or an empty text to describe the value by itself.
	 *
	 * @return string
	 */
	private function describe_same_or_none( $value, $original_value ) {
		if ( $value === '' ) {
			return 'none';
		}

		return ( $value === $original_value ) ? 'of the original' : $value;
	}

	/**
	 * Creates a post that has every part a setting can leave out, written by someone else.
	 *
	 * Its texts hold a backslash: WordPress removes one from a text that is stored without care.
	 *
	 * @return WP_Post
	 */
	private function create_original() {
		$original = self::factory()->post->create_and_get(
			\wp_slash(
				[
					'post_title'            => 'The original title, with a \\ sign',
					'post_content'          => 'The original text, with a \\ sign.',
					'post_content_filtered' => 'The original text, as another plugin stores it, with a \\ sign.',
					'post_excerpt'          => 'The original summary, with a \\ sign.',
					'post_status'           => 'publish',
					'post_name'             => 'the-original-address',
					'post_date'             => '2020-01-02 03:04:05',
					'post_author'           => self::factory()->user->create( [ 'role' => 'editor' ] ),
					'post_password'         => 'secret',
					'menu_order'            => 7,
					'comment_status'        => 'closed',
					'ping_status'           => 'closed',
				],
			),
		);

		\update_post_meta( $original->ID, '_thumbnail_id', (string) self::factory()->attachment->create() );
		\update_post_meta( $original->ID, '_wp_page_template', 'templates/wide.php' );
		\update_post_meta( $original->ID, 'colour', 'green' );
		\update_post_meta( $original->ID, 'shop_price', '12' );
		\update_post_meta( $original->ID, 'shop_stock', '3' );
		\update_post_meta( $original->ID, 'sizes', [ 'small', 'large' ] );

		\set_post_format( $original->ID, 'aside' );
		\wp_set_object_terms( $original->ID, [ self::factory()->category->create( [ 'name' => 'Recipes' ] ) ], 'category' );
		\wp_set_object_terms( $original->ID, [ 'quick', 'vegan' ], 'post_tag' );

		self::factory()->post->create(
			[
				'post_title'  => 'The child',
				'post_status' => 'publish',
				'post_parent' => $original->ID,
			],
		);

		$this->attach_text_file_to( $original->ID );
		$this->add_comments_to( $original->ID );

		return \get_post( $original->ID );
	}

	/**
	 * Attaches a text file to a post, and makes WordPress find its contents when it downloads the file.
	 *
	 * @param int $post_id The post.
	 *
	 * @return void
	 */
	private function attach_text_file_to( $post_id ) {
		$upload = \wp_upload_bits( 'attached-text.txt', null, 'The contents of the attached file.' );
		$this->assertEmpty( $upload['error'] );

		$this->attached_file = $upload['file'];

		\wp_insert_attachment(
			[
				'post_title'     => 'The attached text file',
				'post_mime_type' => 'text/plain',
				'post_status'    => 'inherit',
			],
			$upload['file'],
			$post_id,
		);

		\add_filter( 'pre_http_request', [ $this, 'answer_with_the_attached_file' ], 10, 2 );
	}

	/**
	 * Answers the download of the attached file without the internet.
	 *
	 * @param mixed                $response    The answer so far.
	 * @param array<string, mixed> $parsed_args The request.
	 *
	 * @return array<string, mixed> The answer.
	 */
	public function answer_with_the_attached_file( $response, $parsed_args ) {
		if ( empty( $parsed_args['filename'] ) ) {
			return $response;
		}

		\copy( $this->attached_file, $parsed_args['filename'] );

		return [
			'headers'  => [],
			'body'     => '',
			'response' => [
				'code'    => 200,
				'message' => 'OK',
			],
			'cookies'  => [],
			'filename' => $parsed_args['filename'],
		];
	}

	/**
	 * Adds a comment, an answer to it, a pingback and a trackback to a post.
	 *
	 * @param int $post_id The post.
	 *
	 * @return void
	 */
	private function add_comments_to( $post_id ) {
		$first_id = self::factory()->comment->create(
			[
				'comment_post_ID' => $post_id,
				'comment_content' => 'The first comment',
				'comment_date'    => '2020-02-01 10:00:00',
			],
		);

		$others = [
			'The answer'  => [
				'comment_parent' => $first_id,
				'comment_date'   => '2020-02-02 10:00:00',
			],
			'A pingback'  => [
				'comment_type' => 'pingback',
				'comment_date' => '2020-02-03 10:00:00',
			],
			'A trackback' => [
				'comment_type' => 'trackback',
				'comment_date' => '2020-02-04 10:00:00',
			],
		];

		foreach ( $others as $content => $fields ) {
			$fields['comment_post_ID'] = $post_id;
			$fields['comment_content'] = $content;

			self::factory()->comment->create( $fields );
		}
	}

	/**
	 * Gets the posts of one type directly under a post, whatever their status.
	 *
	 * @param int    $post_id   The post.
	 * @param string $post_type The type.
	 *
	 * @return array<int, WP_Post>
	 */
	private function get_children_of( $post_id, $post_type ) {
		return \get_posts(
			[
				'post_parent' => $post_id,
				'post_type'   => $post_type,
				'post_status' => 'any',
				'numberposts' => -1,
				'orderby'     => 'ID',
				'order'       => 'ASC',
			],
		);
	}
}
