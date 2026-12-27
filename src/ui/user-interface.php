<?php

namespace Yoast\WP\Duplicate_Post\UI;

/**
 * Duplicate Post user interface.
 *
 * @internal This class is not part of the public surface of the plugin. It can change or go away in any release.
 */
class User_Interface {

	/**
	 * Holds the object to manage the row actions for the post.
	 *
	 * @var Row_Actions
	 */
	protected $row_actions;

	/**
	 * Holds the object to manage the classic editor UI.
	 *
	 * @var Classic_Editor
	 */
	protected $classic_editor;

	/**
	 * Holds the object to manage the block editor UI.
	 *
	 * @var Block_Editor
	 */
	protected $block_editor;

	/**
	 * Holds the object to manage the admin bar links.
	 *
	 * @var Admin_Bar
	 */
	protected $admin_bar;

	/**
	 * Holds the object to manage the bulk actions dropdown.
	 *
	 * @var Bulk_Actions
	 */
	protected $bulk_actions;

	/**
	 * Post states object.
	 *
	 * @var Post_States
	 */
	protected $post_states;

	/**
	 * Metabox object.
	 *
	 * @var Metabox
	 */
	protected $metabox;

	/**
	 * Column object.
	 *
	 * @var Column
	 */
	protected $column;

	/**
	 * Holds the object to enqueue the assets.
	 *
	 * @var Asset_Manager
	 */
	protected $asset_manager;

	/**
	 * Holds the object that shows the notice about who can copy a post.
	 *
	 * @var Permissions_Notice
	 */
	protected $permissions_notice;

	/**
	 * Initializes the class.
	 *
	 * @param Asset_Manager      $asset_manager      The Asset_Manager object.
	 * @param Admin_Bar          $admin_bar          The Admin_Bar object.
	 * @param Block_Editor       $block_editor       The Block_Editor object.
	 * @param Bulk_Actions       $bulk_actions       The Bulk_Actions object.
	 * @param Column             $column             The Column object.
	 * @param Metabox            $metabox            The Metabox object.
	 * @param Post_States        $post_states        The Post_States object.
	 * @param Classic_Editor     $classic_editor     The Classic_Editor object.
	 * @param Row_Actions        $row_actions        The Row_Actions object.
	 * @param Permissions_Notice $permissions_notice The Permissions_Notice object.
	 */
	public function __construct(
		Asset_Manager $asset_manager,
		Admin_Bar $admin_bar,
		Block_Editor $block_editor,
		Bulk_Actions $bulk_actions,
		Column $column,
		Metabox $metabox,
		Post_States $post_states,
		Classic_Editor $classic_editor,
		Row_Actions $row_actions,
		Permissions_Notice $permissions_notice
	) {
		$this->asset_manager      = $asset_manager;
		$this->admin_bar          = $admin_bar;
		$this->block_editor       = $block_editor;
		$this->bulk_actions       = $bulk_actions;
		$this->column             = $column;
		$this->metabox            = $metabox;
		$this->post_states        = $post_states;
		$this->classic_editor     = $classic_editor;
		$this->row_actions        = $row_actions;
		$this->permissions_notice = $permissions_notice;
	}

	/**
	 * Adds hooks to integrate with WordPress.
	 *
	 * @return void
	 */
	public function register_hooks() {
		$this->asset_manager->register_hooks();
		$this->admin_bar->register_hooks();
		$this->block_editor->register_hooks();
		$this->bulk_actions->register_hooks();
		$this->column->register_hooks();
		$this->metabox->register_hooks();
		$this->post_states->register_hooks();
		$this->classic_editor->register_hooks();
		$this->row_actions->register_hooks();
		$this->permissions_notice->register_hooks();
	}
}
