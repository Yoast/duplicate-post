<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit\UI;

use Brain\Monkey;
use Mockery;
use WP_Post;
use Yoast\WP\Duplicate_Post\Plugin_Options;
use Yoast\WP\Duplicate_Post\Rewrite_Copies;
use Yoast\WP\Duplicate_Post\Tests\Unit\TestCase;
use Yoast\WP\Duplicate_Post\UI\Asset_Manager;
use Yoast\WP\Duplicate_Post\UI\Classic_Editor;
use Yoast\WP\Duplicate_Post\UI\Edit_Screen;
use Yoast\WP\Duplicate_Post\UI\Link_Builder;

/**
 * Test the Classic_Editor class.
 */
final class Classic_Editor_Test extends TestCase {

	/**
	 * Holds the object to create the action link to duplicate.
	 *
	 * @var Link_Builder|Mockery\MockInterface
	 */
	protected $link_builder;

	/**
	 * The relationship between a post and its Rewrite & Republish copy.
	 *
	 * @var Rewrite_Copies|Mockery\MockInterface
	 */
	protected $rewrite_copies;

	/**
	 * The edit screen of a post.
	 *
	 * @var Edit_Screen|Mockery\MockInterface
	 */
	protected $edit_screen;

	/**
	 * Holds the asset manager.
	 *
	 * @var Asset_Manager|Mockery\MockInterface
	 */
	protected $asset_manager;

	/**
	 * The instance.
	 *
	 * @var Classic_Editor&Mockery\MockInterface
	 */
	protected $instance;

	/**
	 * The options of the plugin.
	 *
	 * @var Plugin_Options|Mockery\MockInterface
	 */
	protected $plugin_options;

	/**
	 * Sets the instance.
	 *
	 * @return void
	 */
	protected function set_up() {
		parent::set_up();

		$this->plugin_options = Mockery::mock( Plugin_Options::class );

		$this->link_builder   = Mockery::mock( Link_Builder::class );
		$this->rewrite_copies = Mockery::mock( Rewrite_Copies::class );
		$this->edit_screen    = Mockery::mock( Edit_Screen::class );
		$this->asset_manager  = Mockery::mock( Asset_Manager::class );

		$this->instance = new Classic_Editor(
			$this->link_builder,
			$this->rewrite_copies,
			$this->edit_screen,
			$this->asset_manager,
			$this->plugin_options,
		);
	}

	/**
	 * Removes the global that the tests set.
	 *
	 * @return void
	 */
	protected function tear_down() {
		unset( $GLOBALS['pagenow'] );

		parent::tear_down();
	}

	/**
	 * Stubs the post that is edited.
	 *
	 * Without changes it is a Rewrite & Republish copy on the edit screen.
	 *
	 * @param array<string, bool|string> $changes What is different from that.
	 *
	 * @return void
	 */
	private function stub_edited_post( array $changes = [] ) {
		$state = ( $changes + [
			'pagenow'  => 'post.php',
			'has_post' => true,
			'is_copy'  => true,
		] );

		$GLOBALS['pagenow'] = $state['pagenow'];

		$post = null;
		if ( $state['has_post'] ) {
			$post            = Mockery::mock( WP_Post::class );
			$post->post_type = 'post';
		}

		Monkey\Functions\when( '\get_post' )
			->justReturn( $post );

		$this->rewrite_copies
			->allows( 'is_copy' )
			->with( $post )
			->andReturn( $state['is_copy'] );
	}

	/**
	 * Provides the two screens of the editor.
	 *
	 * @return array<string, array<string>>
	 */
	public static function provide_editor_screens() {
		return [
			'the edit screen'     => [ 'post.php' ],
			'the new post screen' => [ 'post-new.php' ],
		];
	}

	/**
	 * Provides the cases in which the texts of the editor stay as they are.
	 *
	 * Each case differs in one point from a Rewrite & Republish copy on the edit screen.
	 *
	 * @return array<string, array<array<string, bool|string>>>
	 */
	public static function provide_posts_with_unchanged_texts() {
		return [
			'another screen'                             => [ [ 'pagenow' => 'edit.php' ] ],
			'no post'                                    => [ [ 'has_post' => false ] ],
			'a post that is no Rewrite & Republish copy' => [ [ 'is_copy' => false ] ],
		];
	}

	/**
	 * Tests if the needed attributes are set correctly.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Classic_Editor::__construct
	 *
	 * @return void
	 */
	public function test_constructor() {
		$this->assertInstanceOf(
			Link_Builder::class,
			$this->getPropertyValue( $this->instance, 'link_builder' ),
		);

		$this->assertInstanceOf(
			Rewrite_Copies::class,
			$this->getPropertyValue( $this->instance, 'rewrite_copies' ),
		);

		$this->assertInstanceOf(
			Edit_Screen::class,
			$this->getPropertyValue( $this->instance, 'edit_screen' ),
		);
	}

	/**
	 * Tests the registration of the hooks.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Classic_Editor::register_hooks
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	public function test_register_hooks() {
		$this->plugin_options->expects( 'get_key' )
			->with( 'duplicate_post_show_link_in', 'submitbox' )
			->twice()
			->andReturn( '1' );

		$this->plugin_options->expects( 'get_key' )
			->with( 'duplicate_post_show_link', 'new_draft' )
			->twice()
			->andReturn( '1' );

		$this->plugin_options->expects( 'get_key' )
			->with( 'duplicate_post_show_link', 'rewrite_republish' )
			->once()
			->andReturn( '1' );

		$this->instance->register_hooks();

		$this->assertNotFalse( \has_action( 'post_submitbox_start', [ $this->instance, 'add_new_draft_post_button' ] ), 'Does not have expected post_submitbox_start action' );
		$this->assertNotFalse( \has_action( 'post_submitbox_start', [ $this->instance, 'add_rewrite_and_republish_post_button' ] ), 'Does not have expected post_submitbox_start action' );
		$this->assertNotFalse( \has_action( 'post_submitbox_misc_actions', [ $this->instance, 'add_check_changes_link' ] ), 'Does not have expected post_submitbox_misc_actions action' );

		$this->assertNotFalse( \has_action( 'load-post.php', [ $this->instance, 'hook_translations' ] ), 'Does not have expected load-post.php action' );
		$this->assertNotFalse( \has_filter( 'post_updated_messages', [ $this->instance, 'change_scheduled_notice_classic_editor' ] ), 'Does not have expected post_updated_messages filter' );

		$this->assertNotFalse( \has_action( 'admin_enqueue_scripts', [ $this->instance, 'enqueue_classic_editor_scripts' ] ), 'Does not have expected admin_enqueue_scripts action (scripts)' );
		$this->assertNotFalse( \has_action( 'admin_enqueue_scripts', [ $this->instance, 'enqueue_classic_editor_styles' ] ), 'Does not have expected admin_enqueue_scripts action (styles)' );

		$this->assertNotFalse( \has_action( 'add_meta_boxes', [ $this->instance, 'remove_slug_meta_box' ] ), 'Does not have expected add_meta_boxes action' );
		$this->assertNotFalse( \has_filter( 'get_sample_permalink_html', [ $this->instance, 'remove_sample_permalink_slug_editor' ] ), 'Does not have expected get_sample_permalink_html filter' );
	}

	/**
	 * Tests the registration of the translation hooks.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Classic_Editor::hook_translations
	 *
	 * @return void
	 */
	public function test_hook_translations() {
		$this->instance->hook_translations();

		$this->assertNotFalse( \has_filter( 'gettext', [ $this->instance, 'change_republish_strings_classic_editor' ] ), 'Does not have expected gettext filter' );
		$this->assertNotFalse( \has_filter( 'gettext_with_context', [ $this->instance, 'change_schedule_strings_classic_editor' ] ), 'Does not have expected gettext_with_context filter' );
	}

	/**
	 * Tests the successful enqueue_classic_editor_scripts function.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Classic_Editor::enqueue_classic_editor_scripts
	 *
	 * @return void
	 */
	public function test_enqueue_classic_editor_scripts() {
		$_GET['post'] = '123';
		$post         = Mockery::mock( WP_Post::class );

		$this->edit_screen->expects( 'is_classic_editor' )
			->andReturnTrue();

		Monkey\Functions\expect( '\get_post' )
			->with( 123 )
			->andReturn( $post );

		$this->rewrite_copies->expects( 'is_copy' )
			->with( $post )
			->once()
			->andReturnTrue();

		$this->asset_manager
			->expects( 'enqueue_strings_script' );

		$this->instance->enqueue_classic_editor_scripts();

		// Clean up after the test.
		unset( $_GET['post'] );
	}

	/**
	 * Tests the successful enqueue_classic_editor_styles function.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Classic_Editor::enqueue_classic_editor_styles
	 *
	 * @return void
	 */
	public function test_enqueue_classic_editor_styles() {
		$_GET['post'] = '123';
		$post         = Mockery::mock( WP_Post::class );

		$this->edit_screen->expects( 'is_classic_editor' )
			->andReturnTrue();

		Monkey\Functions\expect( '\get_post' )
			->with( 123 )
			->andReturn( $post );

		$this->link_builder->expects( 'should_links_be_displayed' )
			->with( $post )
			->andReturnTrue();

		$this->asset_manager
			->expects( 'enqueue_styles' );

		$this->instance->enqueue_classic_editor_styles();

		// Clean up after the test.
		unset( $_GET['post'] );
	}

	/**
	 * Tests the add_new_draft_post_button function when a button is displayed.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Classic_Editor::add_new_draft_post_button
	 *
	 * @return void
	 */
	public function test_add_new_draft_post_button_successful() {
		$this->stubEscapeFunctions();
		$this->stubTranslationFunctions();

		$post            = Mockery::mock( WP_Post::class );
		$post->post_type = 'post';
		$url             = 'http://basic.wordpress.test/wp-admin/admin.php?action=duplicate_post_new_draft&post=201&_wpnonce=94038b7dee';

		$this->plugin_options->allows( 'get' )
			->with( 'duplicate_post_show_submitbox' )
			->andReturn( '1' );

		Monkey\Functions\expect( '\get_post' )
			->andReturn( $post )
			->never();

		$this->link_builder
			->expects( 'should_links_be_displayed' )
			->with( $post )
			->andReturnTrue();

		$this->link_builder
			->expects( 'build_new_draft_link' )
			->with( $post )
			->andReturn( $url );

		$this->expectOutputRegex(
			'`\s*<div id="duplicate-action">\s+<a class="submitduplicate duplication"\s+href="[^"]+">Copy to a new draft\s+</a>\s+</div>`',
		);

		$this->instance->add_new_draft_post_button( $post );
	}

	/**
	 * Tests the add_new_draft_post_button function when a button is displayed and the post ID comes from $_GET.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Classic_Editor::add_new_draft_post_button
	 *
	 * @return void
	 */
	public function test_add_new_draft_post_button_successful_post_from_GET() {
		$this->stubEscapeFunctions();
		$this->stubTranslationFunctions();

		$_GET['post']    = '123';
		$post            = Mockery::mock( WP_Post::class );
		$post->post_type = 'post';
		$url             = 'http://basic.wordpress.test/wp-admin/admin.php?action=duplicate_post_new_draft&post=123&_wpnonce=94038b7dee';

		$this->plugin_options->allows( 'get' )
			->with( 'duplicate_post_show_submitbox' )
			->andReturn( '1' );

		Monkey\Functions\expect( '\get_post' )
			->with( 123 )
			->andReturn( $post );

		$this->link_builder
			->expects( 'should_links_be_displayed' )
			->with( $post )
			->andReturnTrue();

		$this->link_builder
			->expects( 'build_new_draft_link' )
			->with( $post )
			->andReturn( $url );

		$this->expectOutputRegex(
			'`\s*<div id="duplicate-action">\s+<a class="submitduplicate duplication"\s+href="[^"]+">Copy to a new draft\s+</a>\s+</div>`',
		);

		$this->instance->add_new_draft_post_button();

		// Clean up after the test.
		unset( $_GET['post'] );
	}

	/**
	 * Tests the add_new_draft_post_button function when no post could be retrieved.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Classic_Editor::add_new_draft_post_button
	 *
	 * @return void
	 */
	public function test_add_new_draft_post_button_unsuccessful_no_post() {
		$this->plugin_options->allows( 'get' )
			->with( 'duplicate_post_show_submitbox' )
			->andReturn( '1' );

		Monkey\Functions\expect( '\get_post' )
			->never();

		$this->link_builder
			->expects( 'should_links_be_displayed' )
			->never();

		$this->link_builder
			->expects( 'build_new_draft_link' )
			->never();

		$this->instance->add_new_draft_post_button();
		$this->assertTrue( Monkey\Filters\applied( 'duplicate_post_show_link' ) === 0 );
	}

	/**
	 * Tests the add_new_draft_post_button function when the link cannot be displayed.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Classic_Editor::add_new_draft_post_button
	 *
	 * @return void
	 */
	public function test_add_new_draft_post_button_unsuccessful_no_link_allowed() {
		$post            = Mockery::mock( WP_Post::class );
		$post->post_type = 'post';

		$this->plugin_options->allows( 'get' )
			->with( 'duplicate_post_show_submitbox' )
			->andReturn( '1' );

		Monkey\Functions\expect( '\get_post' )
			->andReturn( $post )
			->never();

		$this->link_builder
			->expects( 'should_links_be_displayed' )
			->with( $post )
			->andReturnFalse();

		$this->link_builder
			->expects( 'build_new_draft_link' )
			->never();

		$this->instance->add_new_draft_post_button( $post );
	}

	/**
	 * Tests the add_rewrite_and_republish_post_button function when a button is displayed.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Classic_Editor::add_rewrite_and_republish_post_button
	 *
	 * @return void
	 */
	public function test_add_rewrite_and_republish_post_button_successful() {
		$this->stubEscapeFunctions();
		$this->stubTranslationFunctions();

		$post              = Mockery::mock( WP_Post::class );
		$post->post_type   = 'post';
		$post->post_status = 'publish';
		$url               = 'http://basic.wordpress.test/wp-admin/admin.php?action=duplicate_post_rewrite&post=201&_wpnonce=94038b7dee';

		$this->plugin_options->allows( 'get' )
			->with( 'duplicate_post_show_submitbox' )
			->andReturn( '1' );

		Monkey\Functions\expect( '\get_post' )
			->andReturn( $post )
			->never();

		$this->link_builder
			->expects( 'should_links_be_displayed' )
			->with( $post )
			->andReturnTrue();

		$this->rewrite_copies
			->expects( 'can_be_rewritten' )
			->with( $post )
			->andReturnTrue();

		$this->link_builder
			->expects( 'build_rewrite_and_republish_link' )
			->with( $post )
			->andReturn( $url );

		$this->expectOutputRegex(
			'`\s*<div id="rewrite-republish-action">\s+<a class="submitduplicate duplication" href="[^"]+">Rewrite & Republish\s+</a>\s+</div>`',
		);

		$this->instance->add_rewrite_and_republish_post_button( $post );
	}

	/**
	 * Tests the add_rewrite_and_republish_post_button function when a button is displayed and the post ID comes from $_GET.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Classic_Editor::add_rewrite_and_republish_post_button
	 *
	 * @return void
	 */
	public function test_add_rewrite_and_republish_post_button_post_from_GET() {
		$this->stubEscapeFunctions();
		$this->stubTranslationFunctions();

		$_GET['post']      = '123';
		$post              = Mockery::mock( WP_Post::class );
		$post->post_type   = 'post';
		$post->post_status = 'publish';
		$url               = 'http://basic.wordpress.test/wp-admin/admin.php?action=duplicate_post_rewrite&post=201&_wpnonce=94038b7dee';

		$this->plugin_options->allows( 'get' )
			->with( 'duplicate_post_show_submitbox' )
			->andReturn( '1' );

		Monkey\Functions\expect( '\get_post' )
			->with( 123 )
			->andReturn( $post );

		$this->link_builder
			->expects( 'should_links_be_displayed' )
			->with( $post )
			->andReturnTrue();

		$this->rewrite_copies
			->expects( 'can_be_rewritten' )
			->with( $post )
			->andReturnTrue();

		$this->link_builder
			->expects( 'build_rewrite_and_republish_link' )
			->with( $post )
			->andReturn( $url );

		$this->expectOutputRegex(
			'`\s*<div id="rewrite-republish-action">\s+<a class="submitduplicate duplication" href="[^"]+">Rewrite & Republish\s+</a>\s+</div>`',
		);

		$this->instance->add_rewrite_and_republish_post_button();

		// Clean up after the test.
		unset( $_GET['post'] );
	}

	/**
	 * Tests the add_rewrite_and_republish_post_button function when no post could be retrieved.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Classic_Editor::add_rewrite_and_republish_post_button
	 *
	 * @return void
	 */
	public function test_add_rewrite_and_republish_post_button_no_post() {
		$this->plugin_options->allows( 'get' )
			->with( 'duplicate_post_show_submitbox' )
			->andReturn( '1' );

		Monkey\Functions\expect( '\get_post' )
			->never();

		$this->link_builder
			->expects( 'should_links_be_displayed' )
			->never();

		$this->link_builder
			->expects( 'build_rewrite_and_republish_link' )
			->never();

		$this->instance->add_rewrite_and_republish_post_button();
		$this->assertTrue( Monkey\Filters\applied( 'duplicate_post_show_link' ) === 0 );
	}

	/**
	 * Tests the add_rewrite_and_republish_post_button function when the link cannot be displayed.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Classic_Editor::add_rewrite_and_republish_post_button
	 *
	 * @return void
	 */
	public function test_add_rewrite_and_republish_post_button_unsuccessful_is_for_rewrite_and_republish() {
		$post              = Mockery::mock( WP_Post::class );
		$post->post_type   = 'post';
		$post->post_status = 'publish';

		$this->plugin_options->allows( 'get' )
			->with( 'duplicate_post_show_submitbox' )
			->andReturn( '1' );

		Monkey\Functions\expect( '\get_post' )
			->andReturn( $post )
			->never();

		$this->link_builder
			->expects( 'should_links_be_displayed' )
			->with( $post )
			->never();

		$this->rewrite_copies
			->expects( 'can_be_rewritten' )
			->with( $post )
			->andReturnFalse();

		$this->link_builder
			->expects( 'build_rewrite_and_republish_link' )
			->never();

		$this->instance->add_rewrite_and_republish_post_button( $post );
	}

	/**
	 * Tests the add_rewrite_and_republish_post_button function when the post is not published.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Classic_Editor::add_rewrite_and_republish_post_button
	 *
	 * @return void
	 */
	public function test_add_rewrite_and_republish_post_button_not_publish() {
		$post              = Mockery::mock( WP_Post::class );
		$post->post_type   = 'post';
		$post->post_status = 'draft';

		$this->plugin_options->allows( 'get' )
			->with( 'duplicate_post_show_submitbox' )
			->andReturn( '1' );

		Monkey\Functions\expect( '\get_post' )
			->never();

		$this->link_builder
			->expects( 'should_links_be_displayed' )
			->never();

		$this->link_builder
			->expects( 'build_rewrite_and_republish_link' )
			->never();

		$this->instance->add_rewrite_and_republish_post_button();
		$this->assertTrue( Monkey\Filters\applied( 'duplicate_post_show_link' ) === 0 );
	}

	/**
	 * Tests that the texts of the publish button are changed for a Rewrite & Republish copy.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Classic_Editor::change_republish_strings_classic_editor
	 * @covers \Yoast\WP\Duplicate_Post\UI\Classic_Editor::should_change_rewrite_republish_copy
	 *
	 * @dataProvider provide_editor_screens
	 *
	 * @param string $pagenow The screen.
	 *
	 * @return void
	 */
	public function test_change_republish_strings( $pagenow ) {
		$this->stubTranslationFunctions();
		$this->stub_edited_post( [ 'pagenow' => $pagenow ] );

		$this->assertSame( 'Republish', $this->instance->change_republish_strings_classic_editor( 'Publish', 'Publish', 'default' ) );
		$this->assertSame( 'Republish on: %s', $this->instance->change_republish_strings_classic_editor( 'Publish on: %s', 'Publish on: %s', 'default' ) );
	}

	/**
	 * Tests that the texts of the publish button stay as they are for another post and on another screen.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Classic_Editor::change_republish_strings_classic_editor
	 * @covers \Yoast\WP\Duplicate_Post\UI\Classic_Editor::should_change_rewrite_republish_copy
	 *
	 * @dataProvider provide_posts_with_unchanged_texts
	 *
	 * @param array<string, bool|string> $changes What is different from a Rewrite & Republish copy on the edit screen.
	 *
	 * @return void
	 */
	public function test_change_republish_strings_keeps_the_texts( $changes ) {
		$this->stubTranslationFunctions();
		$this->stub_edited_post( $changes );

		$this->assertSame( 'Publish', $this->instance->change_republish_strings_classic_editor( 'Publish', 'Publish', 'default' ) );
		$this->assertSame( 'Publish on: %s', $this->instance->change_republish_strings_classic_editor( 'Publish on: %s', 'Publish on: %s', 'default' ) );
	}

	/**
	 * Tests that only the two texts of the publish button, from WordPress itself, are changed.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Classic_Editor::change_republish_strings_classic_editor
	 *
	 * @return void
	 */
	public function test_change_republish_strings_keeps_other_texts() {
		$this->stubTranslationFunctions();
		$this->stub_edited_post();

		$this->assertSame( 'Test', $this->instance->change_republish_strings_classic_editor( 'Test', 'Test', 'default' ) );
		$this->assertSame( 'Publish', $this->instance->change_republish_strings_classic_editor( 'Publish', 'Publish', 'other' ) );
	}

	/**
	 * Tests that the text of the schedule button is changed for a Rewrite & Republish copy.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Classic_Editor::change_schedule_strings_classic_editor
	 * @covers \Yoast\WP\Duplicate_Post\UI\Classic_Editor::should_change_rewrite_republish_copy
	 *
	 * @dataProvider provide_editor_screens
	 *
	 * @param string $pagenow The screen.
	 *
	 * @return void
	 */
	public function test_change_schedule_strings( $pagenow ) {
		$this->stubTranslationFunctions();
		$this->stub_edited_post( [ 'pagenow' => $pagenow ] );

		$this->assertSame( 'Schedule republish', $this->instance->change_schedule_strings_classic_editor( 'Schedule', 'Schedule', 'post action/button label', 'default' ) );
	}

	/**
	 * Tests that the text of the schedule button stays as it is for another post and on another screen.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Classic_Editor::change_schedule_strings_classic_editor
	 * @covers \Yoast\WP\Duplicate_Post\UI\Classic_Editor::should_change_rewrite_republish_copy
	 *
	 * @dataProvider provide_posts_with_unchanged_texts
	 *
	 * @param array<string, bool|string> $changes What is different from a Rewrite & Republish copy on the edit screen.
	 *
	 * @return void
	 */
	public function test_change_schedule_strings_keeps_the_text( $changes ) {
		$this->stubTranslationFunctions();
		$this->stub_edited_post( $changes );

		$this->assertSame( 'Schedule', $this->instance->change_schedule_strings_classic_editor( 'Schedule', 'Schedule', 'post action/button label', 'default' ) );
	}

	/**
	 * Tests that only the text of the schedule button, from WordPress itself, is changed.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Classic_Editor::change_schedule_strings_classic_editor
	 *
	 * @return void
	 */
	public function test_change_schedule_strings_keeps_other_texts() {
		$this->stubTranslationFunctions();
		$this->stub_edited_post();

		$this->assertSame( 'Test', $this->instance->change_schedule_strings_classic_editor( 'Test', 'Test', 'post action/button label', 'default' ) );
		$this->assertSame( 'Schedule', $this->instance->change_schedule_strings_classic_editor( 'Schedule', 'Schedule', 'post action/button label', 'other' ) );
		$this->assertSame( 'Schedule', $this->instance->change_schedule_strings_classic_editor( 'Schedule', 'Schedule', 'other', 'default' ) );
	}

	/**
	 * Tests that the notices stay as they are for another post and on another screen.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Classic_Editor::change_scheduled_notice_classic_editor
	 * @covers \Yoast\WP\Duplicate_Post\UI\Classic_Editor::should_change_rewrite_republish_copy
	 *
	 * @dataProvider provide_posts_with_unchanged_texts
	 *
	 * @param array<string, bool|string> $changes What is different from a Rewrite & Republish copy on the edit screen.
	 *
	 * @return void
	 */
	public function test_change_scheduled_notice_keeps_the_notices( $changes ) {
		$this->stub_edited_post( $changes );

		$messages = [
			'post' => [ 9 => 'Post scheduled.' ],
			'page' => [ 9 => 'Page scheduled.' ],
		];

		$this->assertSame( $messages, $this->instance->change_scheduled_notice_classic_editor( $messages ) );
	}

	/**
	 * Tests the change_scheduled_notice_classic_editor function when the copy should be changed for a post.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Classic_Editor::change_scheduled_notice_classic_editor
	 * @covers \Yoast\WP\Duplicate_Post\UI\Classic_Editor::should_change_rewrite_republish_copy
	 *
	 * @return void
	 */
	public function test_should_change_scheduled_notice_post() {
		$this->stubTranslationFunctions();
		$this->stubEscapeFunctions();

		$post             = Mockery::mock( WP_Post::class );
		$post->post_type  = 'post';
		$post->post_title = 'example_post';
		$post->ID         = 1;

		$permalink      = 'http://basic.wordpress.test/example_post';
		$date_format    = 'F j, Y';
		$scheduled_date = 'December 18, 2020';
		$time_format    = 'g:i a';
		$scheduled_time = '2:30 pm';

		$messages         = [];
		$messages['post'] = [
			0  => '', // Unused. Messages start at index 1.
			1  => 'Post updated.',
			2  => 'Custom field updated.',
			3  => 'Custom field deleted.',
			4  => 'Post updated.',
			5  => 'Post restored to revision.',
			6  => 'Post published.',
			7  => 'Post saved.',
			8  => 'Post submitted.',
			9  => 'Post scheduled for: <strong>' . $scheduled_date . ' ' . $scheduled_time . '</strong>',
			10 => 'Post draft updated.',
		];
		$messages['page'] = [
			0  => '', // Unused. Messages start at index 1.
			1  => 'Page updated.',
			2  => 'Custom field updated.',
			3  => 'Custom field deleted.',
			4  => 'Page updated.',
			5  => 'Page restored to revision.',
			6  => 'Page published.',
			7  => 'Page saved.',
			8  => 'Page submitted.',
			9  => 'Page scheduled for: <strong>' . $scheduled_date . ' ' . $scheduled_time . '</strong>',
			10 => 'Page draft updated.',
		];

		$new_copy = 'This rewritten post <a href="' . $permalink . '">' . $post->post_title . '</a> is now scheduled to replace the original post. It will be published on <strong>' . $scheduled_date . ' ' . $scheduled_time . '</strong>.';

		$result         = [];
		$result['post'] = [
			0  => '', // Unused. Messages start at index 1.
			1  => 'Post updated.',
			2  => 'Custom field updated.',
			3  => 'Custom field deleted.',
			4  => 'Post updated.',
			5  => 'Post restored to revision.',
			6  => 'Post published.',
			7  => 'Post saved.',
			8  => 'Post submitted.',
			9  => $new_copy,
			10 => 'Post draft updated.',
		];
		$result['page'] = [
			0  => '', // Unused. Messages start at index 1.
			1  => 'Page updated.',
			2  => 'Custom field updated.',
			3  => 'Custom field deleted.',
			4  => 'Page updated.',
			5  => 'Page restored to revision.',
			6  => 'Page published.',
			7  => 'Page saved.',
			8  => 'Page submitted.',
			9  => 'Page scheduled for: <strong>' . $scheduled_date . ' ' . $scheduled_time . '</strong>',
			10 => 'Page draft updated.',
		];

		Monkey\Functions\expect( '\get_post' )
			->once()
			->andReturn( $post );

		$GLOBALS['pagenow'] = 'post.php';

		$this->rewrite_copies->expects( 'is_copy' )
			->with( $post )
			->once()
			->andReturnTrue();

		Monkey\Functions\expect( '\get_permalink' )
			->once()
			->with( $post->ID )
			->andReturn( $permalink );

		Monkey\Functions\expect( '\get_option' )
			->once()
			->with( 'date_format' )
			->andReturn( $date_format );

		Monkey\Functions\expect( '\get_option' )
			->once()
			->with( 'time_format' )
			->andReturn( $time_format );

		Monkey\Functions\expect( '\get_the_time' )
			->once()
			->with( $date_format, $post )
			->andReturn( $scheduled_date );

		Monkey\Functions\expect( '\get_the_time' )
			->once()
			->with( $time_format, $post )
			->andReturn( $scheduled_time );

		$this->assertSame( $result, $this->instance->change_scheduled_notice_classic_editor( $messages ) );
	}

	/**
	 * Tests the change_scheduled_notice_classic_editor function when the copy should be changed for a page.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Classic_Editor::change_scheduled_notice_classic_editor
	 * @covers \Yoast\WP\Duplicate_Post\UI\Classic_Editor::should_change_rewrite_republish_copy
	 *
	 * @return void
	 */
	public function test_should_change_scheduled_notice_page() {
		$this->stubTranslationFunctions();
		$this->stubEscapeFunctions();

		$post             = Mockery::mock( WP_Post::class );
		$post->post_type  = 'page';
		$post->post_title = 'example_page';
		$post->ID         = 1;

		$permalink      = 'http://basic.wordpress.test/example_page';
		$date_format    = 'F j, Y';
		$scheduled_date = 'December 18, 2020';
		$time_format    = 'g:i a';
		$scheduled_time = '2:30 pm';

		$messages         = [];
		$messages['post'] = [
			0  => '', // Unused. Messages start at index 1.
			1  => 'Post updated.',
			2  => 'Custom field updated.',
			3  => 'Custom field deleted.',
			4  => 'Post updated.',
			5  => 'Post restored to revision.',
			6  => 'Post published.',
			7  => 'Post saved.',
			8  => 'Post submitted.',
			9  => 'Post scheduled for: <strong>' . $scheduled_date . ' ' . $scheduled_time . '</strong>',
			10 => 'Post draft updated.',
		];
		$messages['page'] = [
			0  => '', // Unused. Messages start at index 1.
			1  => 'Page updated.',
			2  => 'Custom field updated.',
			3  => 'Custom field deleted.',
			4  => 'Page updated.',
			5  => 'Page restored to revision.',
			6  => 'Page published.',
			7  => 'Page saved.',
			8  => 'Page submitted.',
			9  => 'Page scheduled for: <strong>' . $scheduled_date . ' ' . $scheduled_time . '</strong>',
			10 => 'Page draft updated.',
		];

		$new_copy = 'This rewritten page <a href="' . $permalink . '">' . $post->post_title . '</a> is now scheduled to replace the original page. It will be published on <strong>' . $scheduled_date . ' ' . $scheduled_time . '</strong>.';

		$result         = [];
		$result['post'] = [
			0  => '', // Unused. Messages start at index 1.
			1  => 'Post updated.',
			2  => 'Custom field updated.',
			3  => 'Custom field deleted.',
			4  => 'Post updated.',
			5  => 'Post restored to revision.',
			6  => 'Post published.',
			7  => 'Post saved.',
			8  => 'Post submitted.',
			9  => 'Post scheduled for: <strong>' . $scheduled_date . ' ' . $scheduled_time . '</strong>',
			10 => 'Post draft updated.',
		];
		$result['page'] = [
			0  => '', // Unused. Messages start at index 1.
			1  => 'Page updated.',
			2  => 'Custom field updated.',
			3  => 'Custom field deleted.',
			4  => 'Page updated.',
			5  => 'Page restored to revision.',
			6  => 'Page published.',
			7  => 'Page saved.',
			8  => 'Page submitted.',
			9  => $new_copy,
			10 => 'Page draft updated.',
		];

		Monkey\Functions\expect( '\get_post' )
			->once()
			->andReturn( $post );

		$GLOBALS['pagenow'] = 'post.php';

		$this->rewrite_copies->expects( 'is_copy' )
			->with( $post )
			->once()
			->andReturnTrue();

		Monkey\Functions\expect( '\get_permalink' )
			->once()
			->with( $post->ID )
			->andReturn( $permalink );

		Monkey\Functions\expect( '\get_option' )
			->once()
			->with( 'date_format' )
			->andReturn( $date_format );

		Monkey\Functions\expect( '\get_option' )
			->once()
			->with( 'time_format' )
			->andReturn( $time_format );

		Monkey\Functions\expect( '\get_the_time' )
			->once()
			->with( $date_format, $post )
			->andReturn( $scheduled_date );

		Monkey\Functions\expect( '\get_the_time' )
			->once()
			->with( $time_format, $post )
			->andReturn( $scheduled_time );

		$this->assertSame( $result, $this->instance->change_scheduled_notice_classic_editor( $messages ) );
	}

	/**
	 * Tests that change_scheduled_notice_classic_editor escapes a malicious post title (CVE-2026-53740).
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Classic_Editor::change_scheduled_notice_classic_editor
	 * @covers \Yoast\WP\Duplicate_Post\UI\Classic_Editor::should_change_rewrite_republish_copy
	 *
	 * @return void
	 */
	public function test_change_scheduled_notice_escapes_malicious_title() {
		$this->stubTranslationFunctions();

		Monkey\Functions\when( '\esc_html' )->alias(
			static function ( $text ) {
				return \htmlspecialchars( (string) $text, \ENT_QUOTES, 'UTF-8' );
			},
		);
		Monkey\Functions\when( '\esc_url' )->alias(
			static function ( $url ) {
				return \htmlspecialchars( (string) $url, \ENT_QUOTES, 'UTF-8' );
			},
		);

		$post             = Mockery::mock( WP_Post::class );
		$post->post_type  = 'post';
		$post->post_title = '</a><script>alert(1)</script>';
		$post->ID         = 1;

		$permalink      = 'http://basic.wordpress.test/example_post';
		$date_format    = 'F j, Y';
		$scheduled_date = 'December 18, 2020';
		$time_format    = 'g:i a';
		$scheduled_time = '2:30 pm';

		Monkey\Functions\expect( '\get_post' )
			->once()
			->andReturn( $post );

		$GLOBALS['pagenow'] = 'post.php';

		$this->rewrite_copies->expects( 'is_copy' )
			->with( $post )
			->once()
			->andReturnTrue();

		Monkey\Functions\expect( '\get_permalink' )
			->once()
			->with( $post->ID )
			->andReturn( $permalink );

		Monkey\Functions\expect( '\get_option' )
			->once()
			->with( 'date_format' )
			->andReturn( $date_format );

		Monkey\Functions\expect( '\get_option' )
			->once()
			->with( 'time_format' )
			->andReturn( $time_format );

		Monkey\Functions\expect( '\get_the_time' )
			->once()
			->with( $date_format, $post )
			->andReturn( $scheduled_date );

		Monkey\Functions\expect( '\get_the_time' )
			->once()
			->with( $time_format, $post )
			->andReturn( $scheduled_time );

		$result = $this->instance->change_scheduled_notice_classic_editor( [] );

		$expected_link = '<a href="' . $permalink . '">&lt;/a&gt;&lt;script&gt;alert(1)&lt;/script&gt;</a>';

		$this->assertStringContainsString( $expected_link, $result['post'][9] );
		$this->assertStringNotContainsString( '<script>', $result['post'][9] );
	}

	/**
	 * Tests the remove_slug_meta_box function when the post is a Rewrite & Republish copy.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Classic_Editor::remove_slug_meta_box
	 *
	 * @return void
	 */
	public function test_remove_slug_meta_box() {
		$post            = Mockery::mock( WP_Post::class );
		$post->post_type = 'post';

		$this->rewrite_copies->expects( 'is_copy' )
			->once()
			->with( $post )
			->andReturnTrue();

		Monkey\Functions\expect( '\remove_meta_box' )
			->once()
			->with( 'slugdiv', $post->post_type, 'normal' );

		$this->instance->remove_slug_meta_box( $post->post_type, $post );
	}

	/**
	 * Tests the remove_slug_meta_box function when the post is not a Rewrite & Republish copy.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Classic_Editor::remove_slug_meta_box
	 *
	 * @return void
	 */
	public function test_remove_slug_meta_box_not_rewrite_and_republish_copy() {
		$post            = Mockery::mock( WP_Post::class );
		$post->post_type = 'post';

		$this->rewrite_copies->expects( 'is_copy' )
			->once()
			->with( $post )
			->andReturnFalse();

		Monkey\Functions\expect( '\remove_meta_box' )
			->never();

		$this->instance->remove_slug_meta_box( $post->post_type, $post );
	}

	/**
	 * Tests the remove_sample_permalink_slug_editor function when the post is a Rewrite & Republish copy.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Classic_Editor::remove_sample_permalink_slug_editor
	 *
	 * @return void
	 */
	public function test_remove_sample_permalink_slug_editor() {
		$return          = 'sample-permalink-html';
		$post_id         = '123';
		$new_title       = null;
		$new_slug        = null;
		$post            = Mockery::mock( WP_Post::class );
		$post->post_type = 'post';

		$this->rewrite_copies->expects( 'is_copy' )
			->once()
			->with( $post )
			->andReturnTrue();

		$this->assertSame( '', $this->instance->remove_sample_permalink_slug_editor( $return, $post_id, $new_title, $new_slug, $post ) );
	}

	/**
	 * Tests the remove_sample_permalink_slug_editor function when the post is not a Rewrite & Republish copy.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Classic_Editor::remove_sample_permalink_slug_editor
	 *
	 * @return void
	 */
	public function test_remove_sample_permalink_slug_editor_not_rewrite_and_republish_copy() {
		$return          = 'sample-permalink-html';
		$post_id         = '123';
		$new_title       = null;
		$new_slug        = null;
		$post            = Mockery::mock( WP_Post::class );
		$post->post_type = 'post';

		$this->rewrite_copies->expects( 'is_copy' )
			->once()
			->with( $post )
			->andReturnFalse();

		$this->assertSame( 'sample-permalink-html', $this->instance->remove_sample_permalink_slug_editor( $return, $post_id, $new_title, $new_slug, $post ) );
	}
}
