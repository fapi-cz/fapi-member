<?php

namespace FapiMember;

use function define;

/**
 * Plugin Name:       FAPI Member
 * Plugin URI:        https://fapi.cz/
 * Description:       Plugin FAPI pro jednoduchou správu členských sekcí na webu.
 * Version:           2.3.5
 * Requires at least: 5.9
 * Requires PHP:      8.1
 * Author:            FAPI Business s.r.o.
 * Author URI:        https://fapi.cz/
 * License:           GPLv2 or later
 * Text Domain:       fapi-member
 * Domain Path:       /languages
 */

if (!defined('ABSPATH')) {
	exit;
}

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/multiple-blocks/multiple-blocks.php';
require __DIR__ . '/src/Elementor/fapi-member.php';
require __DIR__ . '/src/Utils/functions.php';

define('FAPI_MEMBER_PLUGIN_VERSION', '2.3.5');
define('FAPI_MEMBER_PLUGIN_PATH', plugin_dir_path(__FILE__));
define('FAPI_MEMBER_PLUGIN_URL', plugin_dir_url(__FILE__));

new FapiMemberPlugin();
