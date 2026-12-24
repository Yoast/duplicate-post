<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit\UI;

use Brain\Monkey;
use Mockery;
use WP_Post;
use Yoast\WP\Duplicate_Post\Permissions_Helper;
use Yoast\WP\Duplicate_Post\Tests\Unit\TestCase;
use Yoast\WP\Duplicate_Post\UI\Link_Builder;
use Yoast\WP\Duplicate_Post\UI\Template_Tags;

/**
 * Test the Template_Tags class.
 */
final class Template_Tags_Test extends TestCase {

	/**
	 * Holds the object to create the action link to duplicate.
	 *
	 * @var Link_Builder|Mockery\MockInterface
	 */
	protected $link_builder;

	/**
	 * Holds the permissions helper.
	 *
	 * @var Permissions_Helper|Mockery\MockInterface
	 */
	protected $permissions_helper;

	/**
	 * A post with ID 7.
	 *
	 * @var WP_Post|Mockery\MockInterface
	 */
	protected $post;

	/**
	 * The instance.
	 *
	 * @var Template_Tags
	 */
	protected $instance;

	/**
	 * Sets the instance.
	 *
	 * @return void
	 */
	protected function set_up() {
		parent::set_up();

		$this->link_builder       = Mockery::mock( Link_Builder::class );
		$this->permissions_helper = Mockery::mock( Permissions_Helper::class );
		$this->post               = Mockery::mock( WP_Post::class );
		$this->post->ID           = 7;

		$this->instance = new Template_Tags( $this->link_builder, $this->permissions_helper );
	}

	/**
	 * Tests the constructor.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Template_Tags::__construct
	 *
	 * @return void
	 */
	public function test_constructor() {
		$this->assertSame( $this->link_builder, $this->getPropertyValue( $this->instance, 'link_builder' ) );
		$this->assertSame( $this->permissions_helper, $this->getPropertyValue( $this->instance, 'permissions_helper' ) );
	}

	/**
	 * Tests that the link to a new draft of the current post is returned by default, for the display context.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Template_Tags::get_clone_post_link
	 *
	 * @return void
	 */
	public function test_get_clone_post_link_for_a_new_draft() {
		Monkey\Functions\expect( 'get_post' )
			->once()
			->with( 0 )
			->andReturn( $this->post );

		$this->permissions_helper
			->expects( 'should_links_be_displayed' )
			->with( $this->post )
			->andReturn( true );

		$this->link_builder
			->expects( 'build_new_draft_link' )
			->with( $this->post, 'display' )
			->andReturn( 'https://example.org/new-draft' );

		$this->link_builder
			->expects( 'build_clone_link' )
			->never();

		$this->assertSame( 'https://example.org/new-draft', $this->instance->get_clone_post_link() );
	}

	/**
	 * Tests that the link to a new draft is built for the context that is asked for.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Template_Tags::get_clone_post_link
	 *
	 * @return void
	 */
	public function test_get_clone_post_link_for_a_new_draft_with_a_context() {
		Monkey\Functions\expect( 'get_post' )
			->once()
			->with( 7 )
			->andReturn( $this->post );

		$this->permissions_helper
			->expects( 'should_links_be_displayed' )
			->with( $this->post )
			->andReturn( true );

		$this->link_builder
			->expects( 'build_new_draft_link' )
			->with( $this->post, 'raw' )
			->andReturn( 'https://example.org/new-draft-raw' );

		$this->assertSame( 'https://example.org/new-draft-raw', $this->instance->get_clone_post_link( 7, 'raw' ) );
	}

	/**
	 * Tests that the link to a clone is returned when no draft is asked for.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Template_Tags::get_clone_post_link
	 *
	 * @return void
	 */
	public function test_get_clone_post_link_for_a_clone() {
		Monkey\Functions\expect( 'get_post' )
			->once()
			->with( 7 )
			->andReturn( $this->post );

		$this->permissions_helper
			->expects( 'should_links_be_displayed' )
			->with( $this->post )
			->andReturn( true );

		$this->link_builder
			->expects( 'build_clone_link' )
			->with( $this->post, 'raw' )
			->andReturn( 'https://example.org/clone' );

		$this->link_builder
			->expects( 'build_new_draft_link' )
			->never();

		$this->assertSame( 'https://example.org/clone', $this->instance->get_clone_post_link( 7, 'raw', false ) );
	}

	/**
	 * Tests that no link is returned for a post that does not exist.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Template_Tags::get_clone_post_link
	 *
	 * @return void
	 */
	public function test_get_clone_post_link_without_a_post() {
		Monkey\Functions\expect( 'get_post' )
			->once()
			->with( 7 )
			->andReturn( null );

		$this->permissions_helper
			->expects( 'should_links_be_displayed' )
			->never();

		$this->assertSame( '', $this->instance->get_clone_post_link( 7 ) );
	}

	/**
	 * Tests that no link is returned when the links are not to be displayed for the post.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Template_Tags::get_clone_post_link
	 *
	 * @return void
	 */
	public function test_get_clone_post_link_when_links_are_not_displayed() {
		Monkey\Functions\expect( 'get_post' )
			->once()
			->with( 7 )
			->andReturn( $this->post );

		$this->permissions_helper
			->expects( 'should_links_be_displayed' )
			->with( $this->post )
			->andReturn( false );

		$this->link_builder
			->expects( 'build_new_draft_link' )
			->never();

		$this->assertSame( '', $this->instance->get_clone_post_link( 7 ) );
	}

	/**
	 * Tests that the link is printed for the current post, with the translated default text, between the texts for before and after.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Template_Tags::clone_post_link
	 *
	 * @return void
	 */
	public function test_clone_post_link() {
		$this->stub_translations_of_the_plugin();
		$this->expect_a_post_with_a_link();
		$this->expect_the_escaping_of( 'translated: Copy to a new draft' );

		Monkey\Filters\expectApplied( 'duplicate_post_clone_post_link' )
			->once()
			->with( '<a class="post-clone-link" href="the escaped address">the escaped text</a>', 7 );

		$this->expectOutputString( '<p><a class="post-clone-link" href="the escaped address">the escaped text</a></p>' );

		$this->instance->clone_post_link( null, '<p>', '</p>' );
	}

	/**
	 * Tests that the link is printed with the given text, and that a filter can replace the link.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Template_Tags::clone_post_link
	 *
	 * @return void
	 */
	public function test_clone_post_link_with_a_text_and_a_filter() {
		$this->expect_a_post_with_a_link();
		$this->expect_the_escaping_of( 'Copy <this>' );

		Monkey\Filters\expectApplied( 'duplicate_post_clone_post_link' )
			->once()
			->with( '<a class="post-clone-link" href="the escaped address">the escaped text</a>', 7 )
			->andReturn( 'the link of the filter' );

		$this->expectOutputString( 'the link of the filter' );

		$this->instance->clone_post_link( 'Copy <this>' );
	}

	/**
	 * Tests that an empty text is kept and not replaced by the default text.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Template_Tags::clone_post_link
	 *
	 * @return void
	 */
	public function test_clone_post_link_with_an_empty_text() {
		$this->expect_a_post_with_a_link();

		Monkey\Functions\expect( '__' )
			->never();

		Monkey\Functions\expect( 'esc_url' )
			->once()
			->with( 'https://example.org/new-draft' )
			->andReturn( 'the escaped address' );

		Monkey\Functions\expect( 'esc_html' )
			->once()
			->with( '' )
			->andReturn( '' );

		Monkey\Filters\expectApplied( 'duplicate_post_clone_post_link' )
			->once()
			->with( '<a class="post-clone-link" href="the escaped address"></a>', 7 );

		$this->expectOutputString( '<a class="post-clone-link" href="the escaped address"></a>' );

		$this->instance->clone_post_link( '' );
	}

	/**
	 * Tests that nothing is printed for a post that does not exist.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Template_Tags::clone_post_link
	 *
	 * @return void
	 */
	public function test_clone_post_link_without_a_post() {
		Monkey\Functions\expect( 'get_post' )
			->once()
			->with( 7 )
			->andReturn( null );

		$this->expectOutputString( '' );

		$this->instance->clone_post_link( null, '<p>', '</p>', 7 );
	}

	/**
	 * Tests that nothing is printed when there is no link for the post.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Template_Tags::clone_post_link
	 *
	 * @return void
	 */
	public function test_clone_post_link_without_a_link() {
		Monkey\Functions\expect( 'get_post' )
			->twice()
			->with( 7 )
			->andReturn( $this->post );

		$this->permissions_helper
			->expects( 'should_links_be_displayed' )
			->with( $this->post )
			->andReturn( false );

		$this->expectOutputString( '' );

		$this->instance->clone_post_link( null, '<p>', '</p>', 7 );
	}

	/**
	 * Sets the expectations for the escaping of the address and of the text of the link.
	 *
	 * @param string $text The text of the link before escaping.
	 *
	 * @return void
	 */
	private function expect_the_escaping_of( $text ) {
		Monkey\Functions\expect( 'esc_url' )
			->once()
			->with( 'https://example.org/new-draft' )
			->andReturn( 'the escaped address' );

		Monkey\Functions\expect( 'esc_html' )
			->once()
			->with( $text )
			->andReturn( 'the escaped text' );
	}

	/**
	 * Sets the expectations for a current post that has ID 7 and a link to a new draft.
	 *
	 * @return void
	 */
	private function expect_a_post_with_a_link() {
		Monkey\Functions\expect( 'get_post' )
			->once()
			->with( 0 )
			->andReturn( $this->post );

		Monkey\Functions\expect( 'get_post' )
			->once()
			->with( 7 )
			->andReturn( $this->post );

		$this->permissions_helper
			->expects( 'should_links_be_displayed' )
			->with( $this->post )
			->andReturn( true );

		$this->link_builder
			->expects( 'build_new_draft_link' )
			->with( $this->post, 'display' )
			->andReturn( 'https://example.org/new-draft' );
	}
}
