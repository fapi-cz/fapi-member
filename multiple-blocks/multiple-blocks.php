<?php
/**
 * Plugin Name:       FAPI Member
 * Description:       FAPI Member block and extensions.
 * Requires at least: 5.8
 * Requires PHP:      5.6
 * Version:           0.1.2
 * Author:            FAPI Business s.r.o.
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       fapi-member
 *
 * @package           fapi-member
 */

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
