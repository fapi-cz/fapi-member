<?php declare(strict_types = 1);

use FapiMember\Api\V2\ApiController;
use FapiMember\Container\Container;
use FapiMember\Divi5\FormModule;
use FapiMember\FapiMemberPlugin;
use FapiMember\Library\SmartEmailing\Types\BoolType;
use FapiMember\Library\SmartEmailing\Types\IntType;
use FapiMember\Library\SmartEmailing\Types\InvalidTypeException;
use FapiMember\Model\Enums\Keys\MetaKey;
use FapiMember\Model\Enums\Keys\OptionKey;
use FapiMember\Model\Enums\Keys\ScheduleKey;
use FapiMember\Model\Enums\Keys\SessionKey;
use FapiMember\Model\Enums\PostValue;
use FapiMember\Repository\LevelRepository;
use FapiMember\Repository\MemberActivityRepository;
use FapiMember\Repository\MembershipChangeRepository;
use FapiMember\Repository\MembershipRepository;
use FapiMember\Repository\NotificationRepository;
use FapiMember\Repository\PageRepository;
use FapiMember\Service\MembershipService;
use FapiMember\Service\RedirectService;
use FapiMember\Service\StatisticsService;
use FapiMember\Utils\FormEmbed;

if (PHP_SAPI !== 'cli' || !defined('ABSPATH') || !str_starts_with($wpdb->prefix, 'fapi_member_test_')) {
	exit(1);
}

$failures = [];
$check = static function (bool $passed, string $message) use (&$failures): void {
	if (!$passed) {
		$failures[] = $message;
	}
};

$check(FormEmbed::getScriptUrl('abc_1-2') === 'https://form.fapi.cz/script.php?id=abc_1-2', 'Valid form path was rejected.');
$embed = FormModule::renderEmbed(['formPath' => ['innerContent' => ['desktop' => ['value' => 'abc_1-2']]]]);
$check(str_contains($embed, 'src="https://form.fapi.cz/script.php?id=abc_1-2"'), 'Divi lost the form embed.');
$check(FormModule::renderEmbed([]) === '', 'An empty form must not load a script.');
$check(BoolType::from('TRUE') && !BoolType::from('FaLsE'), 'Boolean settings must accept mixed case.');
$check(IntType::from('-3') === -3 && IntType::from('42.0') === 42, 'Stored numeric values must still load.');
try {
	IntType::extract(['<key>' => '<secret>'], '<key>');
	$check(false, 'An invalid integer was accepted.');
} catch (InvalidTypeException $error) {
	$check(!str_contains($error->getMessage(), '<') && !str_contains($error->getMessage(), 'secret'), 'Input leaked into a validation error.');
}
foreach (['', 'a"b', 'a&other=1', [], null] as $path) {
	$check(FormEmbed::getScriptUrl($path) === null, 'Invalid form path was accepted.');
}

foreach (['fapi_member_activity', 'fapi_membership_changes'] as $name) {
	$table = $wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS LIKE %s', $wpdb->esc_like($wpdb->prefix . $name)));
	$check($table !== null && $table->Collation === $wpdb->collate, $name . ' must use the WordPress collation.');
}

$check(get_role('fapi_member')?->has_cap('read') === true && get_role('member') === null, 'A fresh site must only register the plugin role.');
$check(wp_roles()->get_names()['fapi_member'] === __('Člen', 'fapi-member') . ' (FAPI)', 'The new role must keep the translated member label.');
$check(get_option('fapi_member_api_token', '') !== '' && get_option('fapiMemberApiToken') === false, 'A fresh site must use the prefixed token.');
add_role('member', 'Člen', ['read' => true, 'edit_posts' => true]);
$foreignUser = wp_insert_user(['user_login' => 'foreign', 'user_pass' => wp_generate_password(), 'role' => 'member']);
wp_set_current_user($foreignUser);
$check(apply_filters('show_admin_bar', true), 'An unrelated member role must not change toolbar visibility.');
Container::get(MembershipService::class)->timeUnlockLevelsForAllUsers();
$check(!metadata_exists('user', $foreignUser, MetaKey::MEMBERSHIP), 'Timed unlock must not create empty membership metadata.');
update_user_meta($foreignUser, MetaKey::MEMBERSHIP, []);
$check(apply_filters('show_admin_bar', true), 'Empty memberships must not hide another plugin’s toolbar.');
Container::get(StatisticsService::class)->handleUserActive();
$check(Container::get(MemberActivityRepository::class)->findLastActivity($foreignUser) === null, 'Empty memberships must not trigger activity tracking.');
wp_set_current_user(0);

$adminId = get_users(['role' => 'administrator', 'fields' => 'ID'])[0];
wp_set_current_user($adminId);
$postId = wp_insert_post(['import_id' => 42, 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Lesson']);
$levels = Container::get(LevelRepository::class);
$pages = Container::get(PageRepository::class);
$sectionId = $levels->create('Course');
$levelId = $levels->create('Part one', $sectionId);
register_post_type('lesson_type', ['public' => true]);
register_post_type('42', ['public' => true]);
$listPages = new WP_REST_Request('GET', '/fapi/v2/pages');
$listPages->set_header('X-WP-Nonce', wp_create_nonce('wp_rest'));
$listPages->set_query_params(['action' => 'listWithCpts']);
$availableIds = array_column(rest_do_request($listPages)->get_data(), 'id');
$check(in_array(42, $availableIds, true) && in_array('42', $availableIds, true), 'Admin must be offered both the page and the numeric post type.');
$assignPages = new WP_REST_Request('POST', '/fapi/v2/pages');
$assignPages->set_header('X-WP-Nonce', wp_create_nonce('wp_rest'));
$assignPages->set_query_params(['action' => 'updatePagesForLevel']);
$assignPages->set_body(wp_json_encode(['level_id' => $levelId, 'pages' => [42, '42', 42, '42']]));
$check(rest_do_request($assignPages)->get_status() === 200, 'Admin could not save a numeric post type and page together.');
$check($pages->getPageIdsByLevelId($levelId) === [42, '42'], 'The page and the numeric post type must each be stored once.');
$assignPages->set_body(wp_json_encode(['level_id' => $levelId, 'pages' => [$postId, 'lesson_type']]));
$check(rest_do_request($assignPages)->get_status() === 200, 'Admin could not assign a page and a custom post type.');
$assignPages->set_query_params(['action' => 'getIdsByLevel']);
$assignPages->set_body(wp_json_encode(['level_id' => $levelId]));
$check(rest_do_request($assignPages)->get_data() === [$postId, 'lesson_type'], 'Page ID or post type changed on save.');
$lessonId = wp_insert_post(['post_type' => 'lesson_type', 'post_status' => 'publish', 'post_title' => 'New lesson']);
update_term_meta($levelId, MetaKey::AFTER_LOGIN_PAGE, $postId);

require_once ABSPATH . 'wp-admin/includes/admin.php';
set_current_screen('page');
do_action('add_meta_boxes', 'page', get_post($postId));
ob_start();
do_meta_boxes('page', 'side', get_post($postId));
$metaBox = ob_get_clean();
$lastCheckbox = strrpos($metaBox, 'type="checkbox"');
$endMarker = strpos($metaBox, 'name="fapi_member_sections_complete"');
$check($lastCheckbox !== false && $endMarker !== false && $endMarker > $lastCheckbox, 'The completion marker must follow all section checkboxes.');

$save = static function (array $form) use ($postId): void {
	$_POST = $form;
	do_action('save_post', $postId, get_post($postId), true);
	$_POST = [];
};
$complete = ['fapi_member_sections_complete' => '1'];
$clear = [PostValue::SECTIONS => ['-1']] + $complete;
$nonce = ['fapi_member_sections_nonce' => wp_create_nonce('fapi_member_sections_' . $postId)];
$save($clear);
$check($pages->getPageIdsByLevelId($levelId) === [$postId, 'lesson_type'], 'Missing nonce removed a restriction.');
$save(['fapi_member_sections_nonce' => wp_create_nonce('fapi_member_sections_0')] + $clear);
$check($pages->getPageIdsByLevelId($levelId) === [$postId, 'lesson_type'], 'Nonce for another post was accepted.');
$save($nonce + [PostValue::SECTIONS => ['-1', 'invalid']] + $complete);
$check($pages->getPageIdsByLevelId($levelId) === [$postId, 'lesson_type'], 'Malformed selection cleared a restriction.');
$save($nonce + [PostValue::SECTIONS => ['-1']]);
$check($pages->getPageIdsByLevelId($levelId) === [$postId, 'lesson_type'], 'A truncated form cleared the last page restriction.');
$save($nonce + ['fapi_member_sections_complete' => '0'] + $clear);
$check($pages->getPageIdsByLevelId($levelId) === [$postId, 'lesson_type'], 'An invalid completion marker allowed a restriction change.');
$save($nonce + [PostValue::SECTIONS => ['-1', (string) $sectionId]]);
$check($pages->getPageIdsByLevelId($levelId) === [$postId, 'lesson_type'] && $pages->getPageIdsByLevelId($sectionId) === [],
	'An incomplete selection changed page restrictions.');
wp_set_current_user(0);
$wp_query->post = get_post($lessonId);
$captureRedirect = static function (string $url): never {
	throw new UnexpectedValueException($url);
};
add_filter('wp_redirect', $captureRedirect);
try {
	Container::get(RedirectService::class)->checkPageForRedirects();
	$check(false, 'Guests could access a new post of a restricted type.');
} catch (UnexpectedValueException $redirect) {
	$check($redirect->getMessage() === home_url(), 'A guest should be redirected to the home page.');
} finally {
	remove_filter('wp_redirect', $captureRedirect);
	unset($wp_query->post);
}
$save(['fapi_member_sections_nonce' => wp_create_nonce('fapi_member_sections_' . $postId)] + $clear);
$check($pages->getPageIdsByLevelId($levelId) === [$postId, 'lesson_type'], 'Guest could change restrictions.');
wp_set_current_user($adminId);
$save($nonce + $clear);
$check($pages->getPageIdsByLevelId($levelId) === ['lesson_type'], 'Clearing the page must preserve the post type.');
$save($nonce + [PostValue::SECTIONS => ['-1', (string) $levelId]] + $complete);
$check($pages->getPageIdsByLevelId($levelId) === [$postId, 'lesson_type'], 'Valid save must assign the page.');

$requests = 0;
add_filter('pre_http_request', static function () use (&$requests): WP_Error {
	$requests++;
	return new WP_Error('unexpected_request');
});
set_current_screen('dashboard');
do_action('admin_enqueue_scripts', 'index.php');
$check(!wp_script_is('fm-react-app') && !wp_script_is('fapi-member-app'), 'Dashboard loaded the plugin application.');
set_current_screen('toplevel_page_fapi-member-settings');
do_action('admin_enqueue_scripts', 'toplevel_page_fapi-member-settings');
$check(wp_script_is('fapi-member-app'), 'Plugin settings did not load the application.');
$script = wp_scripts()->registered['fapi-member-app'];
$check($script->ver === FAPI_MEMBER_PLUGIN_VERSION && str_contains($script->src, 'bundle.js?build='), 'The application cache must refresh even on a same-version update.');
$check(str_contains(implode('', $script->extra['before']), 'window.fapi_member_admin = '), 'The application requires its own settings object.');
foreach (['et_pb_section', 'et_pb_row', 'et_pb_column'] as $module) {
	$fields = apply_filters('et_pb_all_fields_unprocessed_' . $module, []);
	$check($fields['fm-level-field']['type'] === 'fapi_member_multi_select', 'The Divi field type must use the plugin prefix.');
	$outline = apply_filters('divi.moduleLibrary.conversion.moduleConversionOutline', [], $module);
	$check($outline['module']['fm-action-field'] === 'fapiMemberAction.innerContent.*'
		&& $outline['module']['fm-level-field'] === 'fapiMemberLevels.innerContent.*', 'Stored Divi restrictions must survive conversion.');
}
foreach (['fapi-member/fapi-form-block', 'fapi-member/block-extender'] as $name) {
	$check(WP_Block_Type_Registry::get_instance()->get_registered($name)?->api_version === 3, 'Expected Block API v3 for ' . $name);
}
$check(rest_do_request('/fapi/v1/list-users')->get_data() === '[]', 'Unconfigured account list must be empty.');
$check(rest_do_request('/fapi/v1/list-forms/all')->get_data() === [], 'Unconfigured form list must be empty.');
$check($requests === 0, 'Unconnected site sent an HTTP request.');

do_action('wp_enqueue_scripts');
$check(!wp_style_is('fapi-member-public-style'), 'Unrelated pages must not load the public stylesheet.');
$filter = static fn(string $text): string => $text . ' <marker>';
add_filter('gettext_fapi-member', $filter);
$login = do_shortcode('[fapi-member-login]');
$check(wp_style_is('fapi-member-public-style'), 'Login shortcode did not enqueue its stylesheet.');
remove_filter('gettext_fapi-member', $filter);
$check(str_contains($login, '&lt;marker&gt;') && !str_contains($login, '<marker>'), 'Login labels must be escaped.');
$unlock = html_entity_decode(do_shortcode('[fapi-member-unlock-level level="' . $levelId . '"]'));
$check(str_contains($unlock, '_wpnonce=' . wp_create_nonce('wp_rest')), 'Unlock link must authenticate the member.');

wp_set_current_user(0);
$sections = rest_do_request('/fapi/v1/sections')->get_data();
$restrictedModule = [
	'name' => 'divi/section',
	'attrs' => [
		'fapiMemberAction' => ['innerContent' => ['desktop' => ['value' => 'show_if']]],
		'fapiMemberLevels' => ['innerContent' => ['desktop' => ['value' => wp_json_encode((object) [$sectionId])]]],
	],
];
$check(apply_filters('divi_module_wrapper_render', 'lesson', $restrictedModule) === '', 'Guests must not see a restricted Divi section.');
$check($sections === [[
	'id' => $sectionId,
	'name' => 'Course',
	'levels' => [['id' => $levelId, 'name' => 'Part one']],
]], 'Public section list must expose only the FAPI picker fields.');
$check(rest_do_request('/fapi/v1/list-users')->get_status() === 401, 'Connection accounts must remain private.');
$check(rest_do_request('/fapi/v2/sections')->get_status() === 401, 'Section settings must remain private.');
$unlockRequest = new WP_REST_Request('GET', '/fapi/v2/memberships');
$unlockRequest->set_query_params(['action' => 'unlockLevelForLoggedInUser', 'level_id' => $levelId]);
wp_set_current_user($adminId);
$check(rest_do_request($unlockRequest)->get_status() === 403, 'Unlock without a REST nonce must be rejected.');
$sectionRequest = new WP_REST_Request('GET', '/fapi/v2/sections');
$sectionRequest->set_header('X-WP-Nonce', wp_create_nonce('wp_rest'));
$adminSections = rest_do_request($sectionRequest)->get_data();
$check(($adminSections[0]['levels'][0]['page_ids'] ?? null) === [$postId], 'Admin must see assigned page IDs.');
$createSection = new WP_REST_Request('POST', '/fapi/v2/sections');
$createSection->set_query_params(['action' => 'create']);
$createSection->set_header('X-WP-Nonce', wp_create_nonce('wp_rest'));
$createSection->set_body(wp_json_encode(['name' => 'Another course']));
$created = rest_do_request($createSection);
$check($created->get_status() === 200 && $created->get_data()['data']['name'] === 'Another course', 'Admin must be able to create a section.');
$createSection->set_body(wp_json_encode(['name' => '']));
$rejected = rest_do_request($createSection);
$check($rejected->get_status() === 400 && $rejected->get_data()['success'] === false, 'Section errors must retain the REST error format.');
$adminSections = rest_do_request($sectionRequest)->get_data();

wp_set_current_user(0);
$token = get_option(OptionKey::TOKEN);
$connection = new WP_REST_Request('POST', '/fapi/v1/check-connection');
$connection->set_body(http_build_query(['token' => $token]));
$check(rest_do_request($connection)->get_data() === ['success' => true], 'FAPI connection check failed.');
$sectionRequest = new WP_REST_Request('GET', '/fapi/v2/sections');
$sectionRequest->set_body(wp_json_encode(['token' => $token]));
$check(rest_do_request($sectionRequest)->get_data() === $adminSections, 'Token must retain access to section settings.');
$apiController = Container::get(ApiController::class);
$sectionRequest->set_route('/fapi/v2/sections/');
$check($apiController->canAccess($sectionRequest)
	&& $apiController->handleRequest($sectionRequest) === $adminSections, 'A trailing slash must not change the section settings response.');

add_filter('pre_wp_mail', '__return_true');
$createMembership = new WP_REST_Request('POST', '/fapi/v2/memberships');
$createMembership->set_query_params(['action' => 'create']);
foreach ([true, [$sectionId, true]] as $invalidLevel) {
	$createMembership->set_body(wp_json_encode([
		'level' => $invalidLevel,
		'token' => $token,
		'email' => 'invalid-level@example.test',
		'send_email' => false,
	]));
	$rejected = rest_do_request($createMembership);
	$check($rejected->get_status() === 400 && ($rejected->get_data()['data']['description'] ?? null) === "Invalid parameter 'level'"
		&& !email_exists('invalid-level@example.test'), 'A boolean level ID must be rejected before creating a member.');
}

$callback = new WP_REST_Request('POST', '/fapi/v1/callback');
$callback->set_query_params(['level' => [$sectionId], 'days' => 10]);
$email = 'learner@example.test';
$callback->set_body(http_build_query(['token' => 'invalid', 'email' => $email]));
$check(rest_do_request($callback)->get_status() === 401 && !email_exists($email), 'Invalid token created a member.');
$callback->set_body(http_build_query(['token' => $token, 'email' => $email, 'send_email' => 'false']));
$callback->set_query_params(['level' => [$sectionId . 'invalid']]);
$check(rest_do_request($callback)->get_status() === 400 && !email_exists($email), 'Malformed level was converted into a valid ID.');
$callback->set_query_params(['level' => [$sectionId], 'days' => 10]);
$check(rest_do_request($callback)->get_data() === [
	'success' => true,
	'data' => [FapiMemberPlugin::FAPI_MEMBER_PLUGIN_VERSION_KEY => FAPI_MEMBER_PLUGIN_VERSION],
], 'FAPI callback response changed.');
$memberId = (int) email_exists($email);
$check(get_userdata($memberId)->roles === ['fapi_member'] && !user_can($memberId, 'edit_posts'), 'A new member inherited another plugin’s role.');
$memberships = Container::get(MembershipRepository::class);
$parent = $memberships->getOneByUserIdAndLevelId($memberId, $sectionId);
$check($memberId > 0 && $parent?->getUntil() !== null, 'Callback must create a limited section membership.');
$check($memberships->getOneByUserIdAndLevelId($memberId, $levelId) === null, 'Section unexpectedly granted a child level.');

update_term_meta($levelId, MetaKey::BUTTON_UNLOCK, true);
wp_set_current_user($memberId);
$check(apply_filters('divi_module_wrapper_render', 'lesson', $restrictedModule) === 'lesson', 'Members must see their existing Divi section.');
$unlock = html_entity_decode(do_shortcode('[fapi-member-unlock-level level="' . $levelId . '"]'));
preg_match('/href="([^"]+)"/', $unlock, $matches);
parse_str(wp_parse_url($matches[1], PHP_URL_QUERY), $params);
$unlockRequest->set_query_params($params);
$destination = null;
add_filter('wp_redirect', static function (string $url) use (&$destination): bool {
	$destination = $url;
	return false;
});
$check(rest_do_request($unlockRequest)->get_status() === 200, 'Member could not use the generated link.');
$child = $memberships->getOneByUserIdAndLevelId($memberId, $levelId);
$check($child !== null && $child->getUntil() == $parent?->getUntil(), 'Unlocked level must inherit the section expiry.');
$check($destination === home_url() . '/?page_id=' . $postId, 'Unlock must lead to the selected page.');

update_option('show_on_front', 'page');
update_option('page_on_front', $postId);
$wp_query->post = get_post($postId);
$redirectService = Container::get(RedirectService::class);
$check($redirectService->checkPageForRedirects(), 'A member could not access the restricted front page.');
wp_set_current_user($adminId);
$check($redirectService->checkPageForRedirects(), 'An administrator could not access the restricted front page.');
wp_set_current_user(0);
add_filter('wp_redirect', $captureRedirect, 1);
try {
	$redirectService->checkPageForRedirects();
	$check(false, 'A guest could access the restricted front page.');
} catch (UnexpectedValueException $redirect) {
	$check($redirect->getMessage() === wp_login_url(get_permalink($postId)), 'The front page redirected to itself.');
}
update_term_meta($levelId, MetaKey::NO_ACCESS_PAGE, $lessonId);
try {
	$redirectService->checkPageForRedirects();
	$check(false, 'A guest bypassed the no-access page.');
} catch (UnexpectedValueException $redirect) {
	$check($redirect->getMessage() === get_permalink($lessonId), 'The no-access page was ignored.');
}
delete_term_meta($levelId, MetaKey::NO_ACCESS_PAGE);
remove_filter('wp_redirect', $captureRedirect, 1);
wp_set_current_user($foreignUser);
$denyAccess = static fn() => static function ($message, $title, $args): never {
	throw new UnexpectedValueException($message, $args['response']);
};
add_filter('wp_die_handler', $denyAccess);
try {
	$redirectService->checkPageForRedirects();
	$check(false, 'A user without membership could access the front page.');
} catch (UnexpectedValueException $error) {
	$check($error->getCode() === 403, 'The restricted front page must deny a non-member without a redirect loop.');
}
remove_filter('wp_die_handler', $denyAccess);
wp_set_current_user($memberId);
unset($wp_query->post);
update_option('page_on_front', 0);
update_option('show_on_front', 'posts');

update_term_meta($levelId, MetaKey::AFTER_LOGIN_PAGE, $lessonId);
add_filter('wp_redirect', $captureRedirect, 1);
foreach ([
	[[$postId], ['42'], $postId],
	[['42'], [$postId], $postId],
	[[], ['42'], $lessonId],
] as [$sectionPages, $levelPages, $expectedPageId]) {
	$pages->updatePagesForLevel($sectionId, $sectionPages);
	$pages->updatePagesForLevel($levelId, $levelPages);
	session_start();
	$_SESSION[SessionKey::LAST_PAGE_ID] = $postId;
	session_write_close();
	try {
		$loginUrl = Container::get(RedirectService::class)->loginRedirect($memberId);
	} catch (UnexpectedValueException $redirect) {
		$loginUrl = $redirect->getMessage();
	}
	$check($loginUrl === get_permalink($expectedPageId), 'Unexpected login destination for page assignments ' . wp_json_encode([$sectionPages, $levelPages]));
}
remove_filter('wp_redirect', $captureRedirect, 1);
update_term_meta($levelId, MetaKey::AFTER_LOGIN_PAGE, $postId);
$pages->updatePagesForLevel($levelId, [$postId, 'lesson_type']);

$unlockRequest->set_route('/fapi/v2/memberships/');
$check($apiController->canAccess($unlockRequest), 'A trailing slash must not reject the member’s unlock nonce.');
unset($params['_wpnonce']);
$unlockRequest->set_query_params($params);
$unlockRequest->set_body(wp_json_encode(['token' => $token]));
$check(!$apiController->canAccess($unlockRequest), 'A plugin token must not replace the member’s unlock nonce.');

wp_set_current_user(0);
add_filter('pre_option_' . OptionKey::API_CREDENTIALS, static fn() => wp_json_encode([
	['username' => 'other@example.test', 'token' => 'another-account'],
	['username' => 'merchant@example.test', 'token' => 'test'],
]));
add_filter('pre_option_' . OptionKey::API_URL, static fn() => 'https://api.example.test/');
add_filter('pre_http_request', static function ($pre, $args, $url): array {
	if ($args['headers']['Authorization'] !== 'Basic ' . base64_encode('merchant@example.test:test')) {
		throw new RuntimeException('Request used the wrong merchant account.');
	}
	$data = match ($url) {
		'https://api.example.test/invoices/101' => [
			'id' => 101, 'number' => 202601, 'customer' => ['email' => 'invoice@example.test'], 'items' => [], 'paid' => true,
		],
		'https://api.example.test/invoices/104' => [
			'id' => 104, 'number' => 202604, 'customer' => ['email' => 'existing@example.test'],
			'partial_parent' => 103, 'repayment_number' => 1,
		],
		'https://api.example.test/invoices/?partial_parent=103' => ['invoices' => [
			['repayment_number' => 1], ['repayment_number' => 2], ['repayment_number' => 3],
		]],
		'https://api.example.test/vouchers/102' => [
			'id' => 102, 'code' => 'sample', 'item_template_code' => 'product', 'status' => 'applied',
			'applicant' => ['email' => 'voucher@example.test'],
		],
		'https://api.example.test/item_templates/?code=product' => ['item_templates' => [['id' => 103, 'code' => 'product']]],
		default => throw new RuntimeException('Unexpected API request.'),
	};
	return ['body' => wp_json_encode($data), 'response' => ['code' => 200]];
}, 10, 3);

$now = current_datetime()->getTimestamp();
$notifications = [
	'invoice' => ['id' => 101, 'security' => sha1($now . '101202601'), 'send_email' => '0'],
	'voucher' => ['voucher' => 102, 'security' => sha1($now . '102sample' . md5('103product'))],
];
$sign = static function (array $body, array $query, string|null $site = null): string {
	$fields = $body + $query;
	ksort($fields);
	$message = "fapi-member-v1\n" . untrailingslashit($site ?? get_site_url()) . "\n" . http_build_query($fields, '', '&');
	$body['member_signatures'] = hash_hmac('sha256', $message, 'unrelated') . ',' . hash_hmac('sha256', $message, 'test');

	return http_build_query($body);
};
foreach ($notifications as $kind => $data) {
	$request = new WP_REST_Request('POST', '/fapi/v1/callback');
	$query = ['level' => [$levelId], 'days' => 10];
	$request->set_query_params($query);
	$body = ['time' => $now] + $data;
	$request->set_body(http_build_query($body));
	$check(rest_do_request($request)->get_status() === 401, 'Legacy notification without a grant signature was accepted.');
	$request->set_body($sign($body, $query, 'https://other.example.test'));
	$check(rest_do_request($request)->get_status() === 401, 'Another site’s notification was accepted.');
	foreach ([['time' => $now - 301], ['time' => $now + 600], ['registered' => '2025-01-01'], ['until' => '2050-01-01'],
		['id' => 101, 'voucher' => 102], ['token' => $token]] as $invalid) {
		$request->set_body($sign($invalid + $body, $query));
		$check(rest_do_request($request)->get_status() === 401, 'Unexpected notification field was accepted.');
	}
	$request->set_body($sign(['security' => 'invalid'] + $body, $query));
	$check(rest_do_request($request)->get_status() === 400, 'Invalid document security was accepted.');
	$signed = $sign($body, $query);
	$request->set_body($signed);
	foreach ([['level' => [$sectionId], 'days' => 10], ['level' => [$levelId, $sectionId], 'days' => 10],
		['level' => [$levelId]], ['level' => [$levelId], 'days' => 11]] as $tampered) {
		$request->set_query_params($tampered);
		$check(rest_do_request($request)->get_status() === 401, 'The requested membership could be changed.');
	}
	$request->set_query_params($query);
	$request->set_body($signed . '&send_email=1');
	$check(rest_do_request($request)->get_status() === 401, 'Email delivery could be changed.');
	$check(!email_exists($kind . '@example.test'), 'An invalid notification created a user.');
	$request->set_body($signed);
	$check(rest_do_request($request)->get_data()['success'] === true, 'Valid notification was rejected.');
	$userId = (int) email_exists($kind . '@example.test');
	$check(!is_user_logged_in(), 'A notification logged the new user in.');
	$check(get_userdata($userId)->roles === ['fapi_member'] && !user_can($userId, 'edit_posts'), 'Unexpected member permissions.');
	$check($userId > 0 && count($memberships->getActiveByUserId($userId, true)) === 2, 'Level must also grant its section.');
	$membership = $memberships->getOneByUserIdAndLevelId($userId, $levelId);
	$until = $membership?->getUntil();
	$check($until !== null && $membership->getRegistered()->diff($until)->days === 10, 'Signed duration was not applied.');
	$history = Container::get(MembershipChangeRepository::class)->getForUser($userId);
	$check($history !== [] && $history[0]->toArray()['until'] !== null, 'The history did not store the expiry date.');
	$check(rest_do_request($request)->get_status() === 400, 'A replayed notification was accepted.');
	$check($memberships->getOneByUserIdAndLevelId($userId, $levelId)?->getUntil() == $until, 'A replay extended access.');
}

$changes = Container::get(MembershipChangeRepository::class);
$cutoff = current_datetime()->modify('+1 day');
$check($changes->getForLevels([]) === [], 'An empty list must not result in invalid SQL.');
$check($changes->getForLevels([['id' => $levelId]]) !== [], 'History missing for selected level.');
$check($changes->findLastChange($userId, $levelId, $cutoff)?->getLevelId() === $levelId, 'Latest change missing.');
$check($changes->findLastChange($userId, $levelId, $cutoff->modify('-2 days')) === null, 'History ignored the cutoff.');
foreach ([[$levelId, $sectionId], []] as $filterIds) {
	$first = $changes->getFirstCreatedForLevels($filterIds);
	$last = $changes->getLastChangesForLevels($filterIds, $cutoff);
	foreach ([$levelId, $sectionId] as $id) {
		$check(isset($first[$id . '-' . $userId], $last[$id . '-' . $userId]), 'Missing first or last change for a level.');
	}
}
$activity = Container::get(MemberActivityRepository::class);
$start = $cutoff->modify('-2 days');
$check($activity->getAllForPeriod($start, $cutoff) === [], 'Unexpected activity before the first visit.');
$queries = $wpdb->num_queries;
$check($activity->getAllForPeriod($start, $cutoff) === [] && $wpdb->num_queries === $queries, 'Empty activity was not cached.');
wp_set_current_user($userId);
$statistics = Container::get(StatisticsService::class);
$statistics->handleUserActive();
$visits = $activity->getAllForPeriod($start, $cutoff);
$check(array_map('intval', array_column($visits, 'user_id')) === [$userId], 'An insert must invalidate cached empty activity.');
$queries = $wpdb->num_queries;
$check(
	(new MemberActivityRepository())->getAllForPeriod($start, $cutoff) === $visits && $wpdb->num_queries === $queries,
	'Repeated activity read missed the cache.',
);
$statistics->handleUserActive();
$queries = $wpdb->num_queries;
$check(
	count($activity->getAllForPeriod($start, $cutoff)) === 1 && $wpdb->num_queries > $queries,
	'An update must invalidate cached activity.',
);
$failRead = static function (string $sql) use ($wpdb): string {
	if (str_starts_with($sql, 'SELECT') && str_contains($sql, $wpdb->prefix . 'fapi_member_activity')) {
		$wpdb->flush();
		$wpdb->last_error = 'Simulated activity read failure.';
		return '';
	}
	return $sql;
};
add_filter('query', $failRead);
$statistics->handleUserActive();
$check($activity->findLastActivity($userId) === null, 'Unexpected activity on a failed read.');
remove_filter('query', $failRead);
wp_set_current_user(0);
$check($activity->findLastActivity($userId) !== null, 'A failed read must not be cached.');
$check(count($activity->getAll()) === 1, 'A repeat visit or failed lookup must not create another daily activity.');
$history = $changes->getForUser($userId);
$changes->addChange($history[0]);
$check(count($changes->getForUser($userId)) === count($history) + 1, 'An insert must invalidate cached membership history.');

$preventExpiry = static fn($result, $event) => $event->hook === ScheduleKey::EXPIRE_NOTIFICATION ? false : $result;
add_filter('pre_schedule_event', $preventExpiry, 10, 2);
$check(NotificationRepository::claim(501, null, [$levelId], 15) === null, 'A failed expiry schedule must reject the claim.');
remove_filter('pre_schedule_event', $preventExpiry, 10);
$claim = NotificationRepository::claim(501, null, [$levelId], 15);
$check($claim !== null && wp_next_scheduled(ScheduleKey::EXPIRE_NOTIFICATION, [$claim]) > $now, 'Failed scheduling blocked a retry.');
$check(NotificationRepository::claim(501, null, [$levelId], 15) === null, 'Duplicate claim accepted.');
do_action(ScheduleKey::EXPIRE_NOTIFICATION, $claim);
$check(get_option($claim) === false && !wp_next_scheduled(ScheduleKey::EXPIRE_NOTIFICATION, [$claim]), 'Expired receipt still present.');

$existingId = wp_insert_user([
	'user_login' => 'existing', 'user_email' => 'existing@example.test', 'user_pass' => wp_generate_password(), 'role' => 'subscriber',
]);
$request = new WP_REST_Request('POST', '/fapi/v1/callback');
$body = ['time' => $now, 'id' => 104, 'security' => sha1($now . '104202604'), 'send_email' => '0'];
foreach ([10, null] as $days) {
	$query = ['level' => [$levelId]];
	if ($days !== null) {
		$query['days'] = $days;
	}
	$request->set_query_params($query);
	$request->set_body($sign($body, $query));
	$check(rest_do_request($request)->get_data()['success'] === true, 'An existing user could not receive membership.');
	$membership = $memberships->getOneByUserIdAndLevelId($existingId, $levelId);
	$check($membership !== null && $membership->isUnlimited() === ($days === null), 'Unexpected membership type.');
	if ($days !== null) {
		$check($membership->getRegistered()->diff($membership->getUntil())->days === 4, 'Wrong first installment duration.');
	}
	$check(!is_user_logged_in() && get_userdata($existingId)->roles === ['subscriber'], 'A notification changed the login or role.');
}

if ($failures !== []) {
	throw new RuntimeException(implode(PHP_EOL, $failures));
}

echo "WordPress review checks passed.\n";
