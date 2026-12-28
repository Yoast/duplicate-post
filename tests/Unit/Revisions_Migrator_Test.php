<?php

namespace Yoast\WP\Duplicate_Post\Tests\Unit;

use Brain\Monkey;
use Mockery;
use WP_Post;
use Yoast\WP\Duplicate_Post\Revisions_Migrator;

/**
 * Test the Revisions_Migrator class.
 */
final class Revisions_Migrator_Test extends TestCase {

	/**
	 * The ID, the parent and the name of the revisions of the copy, after they became revisions of the original.
	 *
	 * @var array<array<int|string>>
	 */
	private const MOVED_REVISIONS = [
		[ 201, 64, '64-revision-v1' ],
		[ 202, 64, '64-revision-v1' ],
		[ 203, 64, '64-revision-v1' ],
		[ 204, 64, '64-revision-v1' ],
	];

	/**
	 * The instance.
	 *
	 * @var Revisions_Migrator
	 */
	protected $instance;

	/**
	 * Sets the instance.
	 *
	 * @return void
	 */
	protected function set_up() {
		parent::set_up();

		$this->instance = new Revisions_Migrator();
	}

	/**
	 * Tests the registration of the hooks.
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Revisions_Migrator::register_hooks
	 *
	 * @return void
	 */
	public function test_register_hooks() {
		Monkey\Actions\expectAdded( 'duplicate_post_after_rewriting' )
			->once()
			->with( [ $this->instance, 'migrate_revisions' ], 10, 2 );

		$this->instance->register_hooks();
	}

	/**
	 * Tests the migrate_revisions function with unlimited revisions allowed
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Revisions_Migrator::migrate_revisions
	 *
	 * @return void
	 */
	public function test_migrate_revisions_unlimited() {
		$post_id           = 128;
		$original_id       = 64;
		$post              = Mockery::mock( WP_Post::class );
		$original_post     = Mockery::mock( WP_Post::class );
		$original_post->ID = $original_id;
		$revisions         = [
			201 => $this->mock_revision( 201, '128-revision-v1' ),
			202 => $this->mock_revision( 202, '128-revision-v1' ),
			203 => $this->mock_revision( 203, '128-revision-v1' ),
			204 => $this->mock_revision( 204, '128-revision-v1' ),
		];

		Monkey\Functions\expect( '\get_post' )
			->once()
			->with( $post_id )
			->andReturn( $post );

		Monkey\Functions\expect( '\get_post' )
			->once()
			->with( $original_id )
			->andReturn( $original_post );

		Monkey\Functions\expect( '\wp_revisions_enabled' )
			->once()
			->with( $original_post )
			->andReturnTrue();

		Monkey\Functions\expect( '\wp_get_post_revisions' )
			->once()
			->with( $post )
			->andReturn( $revisions );

		$updated_revisions = [];
		$this->record_updated_revisions( $updated_revisions );

		Monkey\Functions\expect( '\wp_revisions_to_keep' )
			->once()
			->with( $original_post )
			->andReturn( -1 );

		Monkey\Functions\expect( '\wp_delete_post_revision' )
			->never();

		$this->instance->migrate_revisions( $post_id, $original_id );

		$this->assertSame( self::MOVED_REVISIONS, $updated_revisions );
	}

	/**
	 * Tests the migrate_revisions function with limited revisions allowed
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Revisions_Migrator::migrate_revisions
	 *
	 * @return void
	 */
	public function test_migrate_revisions_limited() {
		$post_id            = 128;
		$original_id        = 64;
		$post               = Mockery::mock( WP_Post::class );
		$original_post      = Mockery::mock( WP_Post::class );
		$original_post->ID  = $original_id;
		$revisions          = [
			201 => $this->mock_revision( 201, '128-revision-v1' ),
			202 => $this->mock_revision( 202, '128-revision-v1' ),
			203 => $this->mock_revision( 203, '128-revision-v1' ),
			204 => $this->mock_revision( 204, '128-revision-v1' ),
		];
		$original_revisions = ( [
			101 => $this->mock_revision( 101, '64-revision-v1' ),
			102 => $this->mock_revision( 102, '64-autosave-v1' ),
			103 => $this->mock_revision( 103, '64-revision-v1' ),
			104 => $this->mock_revision( 104, '64-revision-v1' ),
			105 => $this->mock_revision( 105, '64-revision-v1' ),
			106 => $this->mock_revision( 106, '64-revision-v1' ),
		] + $revisions );
		$revisions_to_keep  = 6;

		Monkey\Functions\expect( '\get_post' )
			->once()
			->with( $post_id )
			->andReturn( $post );

		Monkey\Functions\expect( '\get_post' )
			->once()
			->with( $original_id )
			->andReturn( $original_post );

		Monkey\Functions\expect( '\wp_revisions_enabled' )
			->once()
			->with( $original_post )
			->andReturnTrue();

		Monkey\Functions\expect( '\wp_get_post_revisions' )
			->once()
			->with( $post )
			->andReturn( $revisions );

		Monkey\Functions\expect( '\wp_get_post_revisions' )
			->once()
			->with( $original_post, [ 'order' => 'ASC' ] )
			->andReturn( $original_revisions );

		$updated_revisions = [];
		$this->record_updated_revisions( $updated_revisions );

		Monkey\Functions\expect( '\wp_revisions_to_keep' )
			->once()
			->with( $original_post )
			->andReturn( $revisions_to_keep );

		$deleted_revision_ids = [];
		Monkey\Functions\when( '\wp_delete_post_revision' )->alias(
			static function ( $revision_id ) use ( &$deleted_revision_ids ) {
				$deleted_revision_ids[] = $revision_id;
			},
		);

		$this->instance->migrate_revisions( $post_id, $original_id );

		$this->assertSame( self::MOVED_REVISIONS, $updated_revisions );
		$this->assertSame( [ 101, 103, 104 ], $deleted_revision_ids );
	}

	/**
	 * Tests the migrate_revisions function with no revisions allowed
	 *
	 * @covers \Yoast\WP\Duplicate_Post\Revisions_Migrator::migrate_revisions
	 *
	 * @return void
	 */
	public function test_migrate_revisions_none() {
		$post_id       = 128;
		$original_id   = 64;
		$post          = Mockery::mock( WP_Post::class );
		$original_post = Mockery::mock( WP_Post::class );

		Monkey\Functions\expect( '\get_post' )
			->once()
			->with( $post_id )
			->andReturn( $post );

		Monkey\Functions\expect( '\get_post' )
			->once()
			->with( $original_id )
			->andReturn( $original_post );

		Monkey\Functions\expect( '\wp_revisions_enabled' )
			->once()
			->with( $original_post )
			->andReturnFalse();

		Monkey\Functions\expect( '\wp_get_post_revisions' )
			->never();

		Monkey\Functions\expect( '\wp_update_post' )
			->never();

		Monkey\Functions\expect( '\wp_revisions_to_keep' )
			->never();

		Monkey\Functions\expect( '\wp_delete_post_revision' )
			->never();

		$this->instance->migrate_revisions( $post_id, $original_id );
	}

	/**
	 * Makes a stand-in for a revision of the Rewrite & Republish copy or of the original.
	 *
	 * @param int    $id        The ID of the revision.
	 * @param string $post_name The name of the revision, which starts with the ID of its post.
	 *
	 * @return WP_Post|Mockery\MockInterface The revision.
	 */
	private function mock_revision( $id, $post_name ) {
		$revision              = Mockery::mock( WP_Post::class );
		$revision->ID          = $id;
		$revision->post_name   = $post_name;
		$revision->post_parent = (int) $post_name;

		return $revision;
	}

	/**
	 * Records the values of each revision at the moment that it is saved.
	 *
	 * @param array<array<int|string>> $updated_revisions The ID, the parent and the name of each saved revision.
	 *
	 * @return void
	 */
	private function record_updated_revisions( array &$updated_revisions ) {
		Monkey\Functions\when( '\wp_update_post' )->alias(
			static function ( $revision ) use ( &$updated_revisions ) {
				$updated_revisions[] = [ $revision->ID, $revision->post_parent, $revision->post_name ];
			},
		);
	}
}
