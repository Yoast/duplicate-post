<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit\UI;

use Brain\Monkey\Functions;
use Mockery;
use WP_Screen;
use Yoast\WP\Duplicate_Post\Tests\Unit\TestCase;
use Yoast\WP\Duplicate_Post\UI\Edit_Screen;

/**
 * Test the Edit_Screen class.
 */
final class Edit_Screen_Test extends TestCase {

	/**
	 * The instance.
	 *
	 * @var Edit_Screen
	 */
	protected $instance;

	/**
	 * Sets the instance.
	 *
	 * @return void
	 */
	protected function set_up() {
		parent::set_up();

		$this->instance = new Edit_Screen();
	}

	/**
	 * Stubs the current screen.
	 *
	 * @param string    $base            The base of the screen.
	 * @param string    $action          The action of the screen.
	 * @param bool|null $is_block_editor Whether the screen has the block editor. Null when nobody may ask.
	 *
	 * @return void
	 */
	private function stub_screen( $base, $action, $is_block_editor = null ) {
		$screen         = Mockery::mock( WP_Screen::class );
		$screen->base   = $base;
		$screen->action = $action;

		if ( $is_block_editor === null ) {
			$screen->expects( 'is_block_editor' )->never();
		}
		else {
			$screen->expects( 'is_block_editor' )->once()->andReturn( $is_block_editor );
		}

		Functions\when( 'get_current_screen' )->justReturn( $screen );
	}

	/**
	 * Tests the is_edit_post and is_new_post functions.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Edit_Screen::is_edit_post
	 * @covers \Yoast\WP\Duplicate_Post\UI\Edit_Screen::is_new_post
	 *
	 * @dataProvider provide_screens
	 *
	 * @param string $base             The base of the screen.
	 * @param string $action           The action of the screen.
	 * @param bool   $is_edit_expected The expected answer of is_edit_post.
	 * @param bool   $is_new_expected  The expected answer of is_new_post.
	 *
	 * @return void
	 */
	public function test_is_edit_post_and_is_new_post( $base, $action, $is_edit_expected, $is_new_expected ) {
		Functions\when( 'is_admin' )->justReturn( true );
		$this->stub_screen( $base, $action );

		$this->assertSame( $is_edit_expected, $this->instance->is_edit_post() );
		$this->assertSame( $is_new_expected, $this->instance->is_new_post() );
	}

	/**
	 * Provides screens of wp-admin.
	 *
	 * @return array<string, array{0: string, 1: string, 2: bool, 3: bool}>
	 */
	public static function provide_screens() {
		return [
			'the screen to edit a post'      => [ 'post', '', true, false ],
			'the screen to add a post'       => [ 'post', 'add', false, true ],
			'another screen'                 => [ 'edit', '', false, false ],
			'another screen that adds'       => [ 'not-post', 'add', false, false ],
		];
	}

	/**
	 * Tests that no screen is asked for outside wp-admin.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Edit_Screen::is_edit_post
	 * @covers \Yoast\WP\Duplicate_Post\UI\Edit_Screen::is_new_post
	 * @covers \Yoast\WP\Duplicate_Post\UI\Edit_Screen::is_classic_editor
	 *
	 * @return void
	 */
	public function test_outside_wp_admin() {
		Functions\when( 'is_admin' )->justReturn( false );
		Functions\expect( 'get_current_screen' )->never();

		$this->assertFalse( $this->instance->is_edit_post() );
		$this->assertFalse( $this->instance->is_new_post() );
		$this->assertFalse( $this->instance->is_classic_editor() );
	}

	/**
	 * Tests the is_classic_editor function.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\UI\Edit_Screen::is_classic_editor
	 *
	 * @dataProvider provide_editors
	 *
	 * @param string    $base            The base of the screen.
	 * @param string    $action          The action of the screen.
	 * @param bool|null $is_block_editor Whether the screen has the block editor. Null when nobody may ask.
	 * @param bool      $expected        The expected answer.
	 *
	 * @return void
	 */
	public function test_is_classic_editor( $base, $action, $is_block_editor, $expected ) {
		Functions\when( 'is_admin' )->justReturn( true );
		$this->stub_screen( $base, $action, $is_block_editor );

		$this->assertSame( $expected, $this->instance->is_classic_editor() );
	}

	/**
	 * Provides screens with their editor.
	 *
	 * @return array<string, array{0: string, 1: string, 2: bool|null, 3: bool}>
	 */
	public static function provide_editors() {
		return [
			'editing a post in the classic editor' => [ 'post', '', false, true ],
			'adding a post in the classic editor'  => [ 'post', 'add', false, true ],
			'editing a post in the block editor'   => [ 'post', '', true, false ],
			'adding a post in the block editor'    => [ 'post', 'add', true, false ],
			'the list of posts'                    => [ 'edit', '', null, false ],
		];
	}
}
