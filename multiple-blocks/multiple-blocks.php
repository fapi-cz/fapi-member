<?php

if (!defined('ABSPATH')) {
	exit;
}

function fapi_member_register_blocks() {

	$blocks = array(
		'block-extender/',
		'fapi-form-block/',
	);

	foreach( $blocks as $block ) {
		register_block_type( __DIR__ . '/includes/block-editor/blocks/' . $block );
	}
}
add_action('init', 'fapi_member_register_blocks');

function fapi_member_register_category( $categories ) {

	$categories[] = array(
		'slug'  => 'fapi',
		'title' => __('FAPI', 'fapi-member')
	);

	return $categories;
}

add_filter('block_categories_all', 'fapi_member_register_category');
