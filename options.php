<?php

namespace Yoast\WP\Duplicate_Post;

use Yoast\WP\Duplicate_Post\Admin\Options_Page;

if ( ! \defined( 'ABSPATH' ) ) {
	exit();
}

$duplicate_post_options_page = Service_Provider::get_container()->get( Options_Page::class );

$duplicate_post_options_page->register_hooks();
