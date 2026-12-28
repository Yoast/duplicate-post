<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit\Handlers;

use Brain\Monkey;
use Mockery;
use WP_Post;
use Yoast\WP\Duplicate_Post\Copy_Links;
use Yoast\WP\Duplicate_Post\Handlers\Check_Changes_Handler;
use Yoast\WP\Duplicate_Post\Tests\Unit\TestCase;
use Yoast\WP\Duplicate_Post\UI\Link_Builder;

/**
 * Test the Check_Changes_Handler class.
 */
final class Check_Changes_Handler_Test extends TestCase {

	/**
	 * Builds the links of the plugin.
	 *
	 * @var Link_Builder|Mockery\MockInterface
	 */
	protected $link_builder;

	/**
	 * The instance.
	 *
	 * @var Check_Changes_Handler
	 */
	protected $instance;

	/**
	 * The links between a post and its copies.
	 *
	 * @var Copy_Links|Mockery\MockInterface
	 */
	protected $copy_links;

	/**
	 * Sets the instance.
	 *
	 * @return void
	 */
	protected function set_up() {
		parent::set_up();

		$this->stubEscapeFunctions();
		$this->stubTranslationFunctions();

		$this->copy_links = Mockery::mock( Copy_Links::class );

		$this->link_builder = Mockery::mock( Link_Builder::class );

		$this->instance = Mockery::mock( Check_Changes_Handler::class, [ $this->copy_links, $this->link_builder ] )->makePartial();
	}

	/**
	 * Tests the registration of the hooks.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Handlers\Check_Changes_Handler::register_hooks
	 *
	 * @return void
	 */
	public function test_register_hooks() {
		$this->instance->register_hooks();

		$this->assertNotFalse( \has_action( 'admin_action_duplicate_post_check_changes', [ $this->instance, 'check_changes_action_handler' ] ), 'Does not have expected admin_action_duplicate_post_check_changes action' );
	}

	/**
	 * Tests the successful check_changes_action_handler function.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Handlers\Check_Changes_Handler::check_changes_action_handler
	 *
	 * @return void
	 */
	public function test_check_changes_action_handler_successful() {
		$_GET['post']           = '123';
		$_REQUEST['action']     = 'duplicate_post_check_changes';
		$post                   = Mockery::mock( WP_Post::class );
		$post->ID               = 123;
		$post->post_title       = 'Unchanged Title';
		$post->post_content     = 'Updated content';
		$post->post_excerpt     = 'Updated excerpt';
		$original               = Mockery::mock( WP_Post::class );
		$original->ID           = 100;
		$original->post_title   = 'Unchanged Title';
		$original->post_content = 'Original content';
		$original->post_excerpt = 'Original excerpt';
		$post_link              = 'https://yoa.st/wp-admin/post.php?id=123';
		$original_link          = '<a href="https://yoa.st/wp-admin/post.php?id=100">Unchanged Title</a>';
		$GLOBALS['wp_version']  = '5.6';

		Monkey\Functions\expect( '\check_admin_referer' )
			->once()
			->with( 'duplicate_post_check_changes_123' );

		Monkey\Functions\expect( '\get_post' )
			->once()
			->with( 123 )
			->andReturn( $post );

		$this->copy_links->expects( 'get_original' )
			->with( $post )
			->andReturn( $original );

		Monkey\Functions\expect( 'get_edit_post_link' )
			->once()
			->with( $post->ID )
			->andReturn( $post_link );

		$this->link_builder->expects( 'get_edit_or_view_link' )
			->with( $original )
			->andReturn( $original_link );

		Monkey\Functions\expect( '\_draft_or_post_title' )
			->once()
			->with( $original )
			->andReturn( 'Unchanged Title' );

		$title_at_header = null;
		$this->instance->expects( 'require_wordpress_header' )
			->andReturnUsing(
				static function () use ( &$title_at_header ) {
					$title_at_header = ( $GLOBALS['title'] ?? null );
				},
			);

		Monkey\Functions\expect( '\get_post' )
			->once()
			->with( $post, \ARRAY_A );

		Monkey\Functions\expect( '\wp_text_diff' )
			->once()
			->with( $original->post_title, $post->post_title, [ 'show_split_view' => true ] )
			->andReturn( null );

		Monkey\Functions\expect( '\wp_text_diff' )
			->once()
			->with( $original->post_content, $post->post_content, [ 'show_split_view' => true ] )
			->andReturn( 'diff-content' );

		Monkey\Functions\expect( '\wp_text_diff' )
			->once()
			->with( $original->post_excerpt, $post->post_excerpt, [ 'show_split_view' => true ] )
			->andReturn( 'diff-excerpt' );

		$this->instance->expects( 'require_wordpress_footer' );

		$this->expectOutputString(
			'		<div class="wrap">
			<h1 class="long-header">
			Compare changes of duplicated post with the original (&#8220;<a href="https://yoa.st/wp-admin/post.php?id=100">Unchanged Title</a>&#8221;)				</h1>
			<a href="https://yoa.st/wp-admin/post.php?id=123">&larr; Return to editor</a>
			<div class="revisions">
				<div class="revisions-control-frame">
					<div class="revisions-controls"></div>
				</div>
				<div class="revisions-diff-frame">
					<div class="revisions-diff">
						<div class="diff">
														<h3>Title</h3>
								<table class="diff"><colgroup><col class="content diffsplit left"><col class="content diffsplit middle"><col class="content diffsplit right"></colgroup><tbody><tr><td>Unchanged Title</td><td></td><td>Unchanged Title</td></tr></tbody></table>								<h3>Content</h3>
								diff-content								<h3>Excerpt</h3>
								diff-excerpt
						</div>
					</div>
				</div>
			</div>
		</div>
		',
		);
		$this->instance->check_changes_action_handler();

		$this->assertSame(
			'Compare changes of duplicated post with the original (&#8220;Unchanged Title&#8221;)',
			$title_at_header,
			'The title of the screen is not set before the WordPress header is loaded.',
		);

		// Clean up after the test.
		unset( $_GET['post'], $_REQUEST['action'], $GLOBALS['wp_version'], $GLOBALS['title'] );
	}

	/**
	 * Tests the check_changes_action_handler function when no ID has been passed in the query.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Handlers\Check_Changes_Handler::check_changes_action_handler
	 *
	 * @return void
	 */
	public function test_check_changes_action_handler_no_id_in_query() {
		Monkey\Functions\expect( '\wp_die' )
			->once()
			->with( 'No post has been supplied!' );

		$this->instance->check_changes_action_handler();
	}

	/**
	 * Tests the check_changes_action_handler function when there is no post.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Handlers\Check_Changes_Handler::check_changes_action_handler
	 *
	 * @return void
	 */
	public function test_check_changes_action_handler_no_post() {
		$_GET['post']       = '123';
		$_REQUEST['action'] = 'duplicate_post_check_changes';

		Monkey\Functions\expect( '\check_admin_referer' )
			->once()
			->with( 'duplicate_post_check_changes_123' );

		Monkey\Functions\expect( '\get_post' )
			->once()
			->with( 123 )
			->andReturnNull();

		Monkey\Functions\expect( '\wp_die' )
			->once()
			->with( 'Changes overview failed, could not find post with ID 123.' );

		$this->instance->check_changes_action_handler();

		// Clean up after the test.
		unset( $_GET['post'], $_REQUEST['action'] );
	}

	/**
	 * Tests the check_changes_action_handler function when there is no original post.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Handlers\Check_Changes_Handler::check_changes_action_handler
	 *
	 * @return void
	 */
	public function test_check_changes_action_handler_no_original() {
		$_GET['post']       = '123';
		$_REQUEST['action'] = 'duplicate_post_check_changes';
		$post               = Mockery::mock( WP_Post::class );

		Monkey\Functions\expect( '\check_admin_referer' )
			->once()
			->with( 'duplicate_post_check_changes_123' );

		Monkey\Functions\expect( '\get_post' )
			->once()
			->with( 123 )
			->andReturn( $post );

		$this->copy_links->expects( 'get_original' )
			->with( $post )
			->andReturnNull();

		Monkey\Functions\expect( '\wp_die' )
			->once()
			->with( 'Changes overview failed, could not find original post.' );

		$this->instance->check_changes_action_handler();

		// Clean up after the test.
		unset( $_GET['post'], $_REQUEST['action'] );
	}
}
