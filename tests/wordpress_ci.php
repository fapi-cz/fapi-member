<?php declare(strict_types = 1);

use FapiMember\Container\Container;
use FapiMember\LegacyStorage;
use FapiMember\Model\Enums\Keys\OptionKey;
use FapiMember\Model\Enums\Keys\ScheduleKey;
use FapiMember\Repository\LevelRepository;
use FapiMember\Repository\MemberActivityRepository;
use FapiMember\Repository\MembershipChangeRepository;
use FapiMember\Repository\NotificationRepository;
use FapiMember\Service\RedirectService;

if (PHP_SAPI !== 'cli' || getenv('WORDPRESS_TABLE_PREFIX') !== 'fapi_member_test_ci_') {
	exit(1);
}

$_SERVER['HTTP_HOST'] = 'example.test';
$_SERVER['SERVER_PROTOCOL'] = 'HTTP/1.1';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/';
define('WP_HTTP_BLOCK_EXTERNAL', true);
define('DISABLE_WP_CRON', true);
define('WP_DEBUG_LOG', true);

if ($argv[1] === 'install') {
	define('WP_INSTALLING', true);
	require 'wp-load.php';
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	if (is_blog_installed()) {
		throw new RuntimeException('WordPress tests require an empty installation.');
	}
	add_filter('pre_wp_mail', '__return_true');
	wp_install('Review', 'review', 'admin@example.test', false, '', wp_generate_password(32));
	echo 'Installed WordPress ' . get_bloginfo('version') . PHP_EOL;
	exit;
}

if (in_array($argv[1], ['option-error', 'schema-error'], true)) {
	require_once 'wp-includes/plugin.php';
	$optionRead = $argv[1] === 'option-error';
	$target = $argv[2];
	$failedRead = false;
	add_filter('query', static function (string $sql) use ($optionRead, $target, &$failedRead): string {
		global $wpdb;

		$matches = $optionRead
			? str_starts_with($sql, 'SELECT') && str_contains($sql, $wpdb->options) && str_contains($sql, "'$target'")
			: str_contains($sql, 'information_schema.COLUMNS') && str_contains($sql, $wpdb->prefix . $target);
		if ($matches && !$failedRead) {
			$failedRead = true;
			$wpdb->flush();
			$wpdb->last_error = "Simulated read failure for $target.";
			return '';
		}

		return $sql;
	});
}

$testUnlockMigration = in_array($argv[1], ['schedule-error', 'unschedule-error', 'schedule-retry'], true);
if ($testUnlockMigration) {
	require_once 'wp-includes/plugin.php';
	$phase = $argv[1];
	$scheduleAttempts = 0;
	add_filter('pre_schedule_event', static function (mixed $result, object $event) use ($phase, &$scheduleAttempts): mixed {
		if ($event->hook === 'fapi_member_level_unlock_update') {
			$scheduleAttempts++;
			if ($phase === 'schedule-error') {
				return false;
			}
		}
		return $result;
	}, 10, 2);
	if ($phase === 'unschedule-error') {
		add_filter('pre_unschedule_event', static fn(mixed $result, int $timestamp, string $hook): mixed =>
			$hook === 'scheduled_level_unlock_update' ? false : $result, 10, 3);
	}
}

if (in_array($argv[1], ['partial-statistics', 'partial-upgrade'], true)) {
	require_once 'wp-includes/plugin.php';
	$failedOption = $argv[1] === 'partial-statistics' ? 'fapi_member_legacy_statistics_tables' : 'fapi_member_api_token';
	$failedWrite = false;
	add_filter('query', static function (string $sql) use (&$failedWrite, $failedOption): string {
		if (!$failedWrite && str_starts_with($sql, 'INSERT INTO') && str_contains($sql, "'$failedOption'")) {
			$failedWrite = true;
			return '';
		}

		return $sql;
	});
}

require 'wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
$plugin = 'fapi-member/fapi-member.php';
if ($argv[1] === 'activate') {
	if (array_keys(get_plugins('/fapi-member')) !== ['fapi-member.php']) {
		throw new RuntimeException('WordPress must detect only the main FAPI Member plugin after ZIP upload.');
	}

	add_filter('pre_http_request', static function (): never {
		throw new RuntimeException('Unexpected HTTP request during activation.');
	});
	$result = activate_plugin($plugin);
	if (is_wp_error($result)) {
		throw new RuntimeException($result->get_error_message());
	}
	exit;
}

if ($argv[1] === 'review') {
	require __DIR__ . '/wordpress_review_tests.php';

	update_option('fapi_member_test_level_id', $levelId);
	$legacyUserId = (int) email_exists('learner@example.test');
	$wpdb->query("RENAME TABLE {$wpdb->prefix}fapi_member_activity TO {$wpdb->prefix}fm_member_activity,
		{$wpdb->prefix}fapi_membership_changes TO {$wpdb->prefix}fm_membership_changes");
	$wpdb->insert($wpdb->prefix . 'fm_member_activity', ['user_id' => $legacyUserId]);
	update_option('fapiMemberVersion', FAPI_MEMBER_PLUGIN_VERSION, false);
	update_option('fapiSettings', ['login_page' => 42]);
	update_option('fapiMemberApiCredentials', wp_json_encode([['username' => 'original@example.test', 'token' => 'original']]));
	delete_option(OptionKey::LEGACY_OPTIONS_MIGRATED);
	delete_option(OptionKey::LEGACY_STATISTICS_TABLES);
	delete_option(OptionKey::FAPI_MEMBER_VERSION);
	delete_option(OptionKey::SETTINGS);
	delete_option(OptionKey::API_CREDENTIALS);
	wp_clear_scheduled_hook(ScheduleKey::LEVEL_UNLOCK);
	wp_schedule_single_event(time() + HOUR_IN_SECONDS, 'scheduled_level_unlock_update');
	get_userdata($legacyUserId)->set_role('member');
	add_filter('get_available_languages', static fn(array $languages): array => [...$languages, 'cs_CZ']);
	update_option('WPLANG', 'cs_CZ');
	remove_role('fapi_member');
	exit;
}

if ($argv[1] === 'option-error' && $argv[2] === OptionKey::LEGACY_STATISTICS_TABLES) {
	$activity = Container::get(MemberActivityRepository::class);
	$changes = Container::get(MembershipChangeRepository::class);
	$memberId = (int) email_exists('learner@example.test');
	$queryCount = $wpdb->num_queries;
	$activity->addActivity($memberId);
	if (!$failedRead || $activity->tableExists() !== null || $changes->tableExists() !== null
		|| $changes->getForUser($memberId) !== [] || $wpdb->num_queries !== $queryCount
		|| get_option(OptionKey::LEGACY_OPTIONS_MIGRATED) !== '1'
		|| $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($wpdb->prefix . 'fapi_member_activity'))) !== null
	) {
		throw new RuntimeException('An unreadable table selection must suspend statistics without creating a replacement table.');
	}
	echo "Interrupted statistics table selection checks passed.\n";
	exit;
}

if ($argv[1] === 'statistics-retry') {
	$memberId = (int) email_exists('learner@example.test');
	if (Container::get(MemberActivityRepository::class)->findLastActivity($memberId) === null
		|| Container::get(MembershipChangeRepository::class)->getForUser($memberId) === []
	) {
		throw new RuntimeException('The next request must resume using both original histories.');
	}
	echo "Statistics table selection retry checks passed.\n";

	delete_option(OptionKey::LEGACY_OPTIONS_MIGRATED);
	delete_option(OptionKey::LEGACY_STATISTICS_TABLES);
	delete_option(OptionKey::FAPI_MEMBER_VERSION);
	wp_clear_scheduled_hook(ScheduleKey::LEVEL_UNLOCK);
	wp_schedule_single_event((int) get_option('fapi_member_test_unlock_at'), ScheduleKey::LEGACY_LEVEL_UNLOCK);
	exit;
}

if ($argv[1] === 'upgrade-without-version') {
	$memberId = (int) email_exists('learner@example.test');
	if (get_option(OptionKey::LEGACY_OPTIONS_MIGRATED) !== '1'
		|| get_option(OptionKey::LEGACY_STATISTICS_TABLES) !== ['fm_member_activity']
		|| Container::get(MemberActivityRepository::class)->findLastActivity($memberId) === null
		|| Container::get(MembershipChangeRepository::class)->getForUser($memberId) === []
		|| wp_next_scheduled(ScheduleKey::LEGACY_LEVEL_UNLOCK) !== false
		|| wp_next_scheduled(ScheduleKey::LEVEL_UNLOCK) !== (int) get_option('fapi_member_test_unlock_at')
	) {
		throw new RuntimeException('An upgrade without a version option must preserve both histories and the scheduled unlock time.');
	}
	echo "Upgrade without a version option passed.\n";

	delete_option(OptionKey::LEGACY_OPTIONS_MIGRATED);
	$wpdb->query("RENAME TABLE {$wpdb->prefix}fm_member_activity TO {$wpdb->prefix}fapi_member_activity");
	$keepSelection = static fn(mixed $value, mixed $oldValue): mixed => $oldValue;
	add_filter('pre_update_option_' . OptionKey::LEGACY_STATISTICS_TABLES, $keepSelection, 10, 2);
	LegacyStorage::migrate();
	remove_filter('pre_update_option_' . OptionKey::LEGACY_STATISTICS_TABLES, $keepSelection);
	if (get_option(OptionKey::LEGACY_OPTIONS_MIGRATED) !== false) {
		throw new RuntimeException('A failed write of an empty table selection must allow a retry.');
	}

	LegacyStorage::migrate();
	if (get_option(OptionKey::LEGACY_OPTIONS_MIGRATED) !== '1' || get_option(OptionKey::LEGACY_STATISTICS_TABLES) !== []) {
		throw new RuntimeException('The migration retry must finish after switching to the current tables.');
	}
	exit;
}

if ($argv[1] === 'current-statistics') {
	$memberId = (int) email_exists('learner@example.test');
	if (Container::get(MemberActivityRepository::class)->findLastActivity($memberId) === null
		|| Container::get(MembershipChangeRepository::class)->getForUser($memberId) === []
		|| $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($wpdb->prefix . 'fm_member_activity'))) !== null
	) {
		throw new RuntimeException('The next request must use both current histories without recreating the old activity table.');
	}
	echo "Empty legacy table selection checks passed.\n";
	$claim = NotificationRepository::claim('test', '510', 'test-digest');
	if ($claim === null) {
		throw new RuntimeException('Missing notification receipt before uninstall.');
	}
	NotificationRepository::complete($claim, 'test-digest');
	update_option('fapi_member_test_claim', $claim);
	deactivate_plugins($plugin);
	exit;
}

if ($argv[1] === 'option-error') {
	$failedOption = $argv[2];
	$versionFailed = $failedOption === 'fapiMemberVersion';
	$expectedValue = $versionFailed ? FAPI_MEMBER_PLUGIN_VERSION : 'legacy-test-token';
	$newKey = $versionFailed ? OptionKey::FAPI_MEMBER_VERSION : OptionKey::TOKEN;
	$storedValue = static fn(string $key): string|null => $wpdb->get_var($wpdb->prepare(
		"SELECT option_value FROM $wpdb->options WHERE option_name = %s",
		$key,
	));
	if (!$failedRead || get_option(OptionKey::LEGACY_OPTIONS_MIGRATED)
		|| $storedValue($failedOption) !== $expectedValue || $storedValue($newKey) !== null
	) {
		throw new RuntimeException("A failed read of $failedOption must keep the original option for a retry.");
	}
	if ($versionFailed) {
		if (has_action('template_redirect', [Container::get(RedirectService::class), 'checkPageForRedirects']) === false) {
			throw new RuntimeException('An unreadable migration must not disable content restrictions.');
		}
		wp_set_current_user(get_users(['role' => 'administrator', 'fields' => 'ID'])[0]);
		foreach ([
			['pages', 'updateCommonPagesForLevel', ['pages' => ['login_page_id' => 99]]],
			['apiConnections', 'create', ['api_user' => 'replacement@example.test', 'api_key' => 'replacement']],
			['apiConnections', 'remove', ['api_key' => 'original']],
		] as [$endpoint, $action, $body]) {
			$request = new WP_REST_Request('POST', '/fapi/v2/' . $endpoint);
			$request->set_header('X-WP-Nonce', wp_create_nonce('wp_rest'));
			$request->set_query_params(['action' => $action]);
			$request->set_body(wp_json_encode($body));
			$rejected = rest_do_request($request);
			if ($rejected->get_status() !== 400 || $rejected->get_data()['success'] !== false) {
				throw new RuntimeException("An unreadable migration must reject $endpoint/$action.");
			}
		}
		if (update_option(OptionKey::SETTINGS, []) || update_option(OptionKey::API_CREDENTIALS, '[]')
			|| $storedValue(OptionKey::SETTINGS) !== null || $storedValue(OptionKey::API_CREDENTIALS) !== null
		) {
			throw new RuntimeException('An unreadable migration must prevent writes to the new option keys.');
		}

		foreach (['fapi_member_activity', 'fapi_membership_changes'] as $name) {
			if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($wpdb->prefix . $name))) !== null) {
				throw new RuntimeException("A failed version read must not create $name.");
			}
		}
	}
	echo "Interrupted option read checks passed for $failedOption.\n";
	exit;
}

if ($argv[1] === 'schema-error') {
	$failedTable = $argv[2];
	if (!$failedRead || get_option(OptionKey::LEGACY_OPTIONS_MIGRATED)
		|| get_option('fapiMemberVersion') !== FAPI_MEMBER_PLUGIN_VERSION
		|| get_option(OptionKey::LEGACY_STATISTICS_TABLES) !== false
	) {
		throw new RuntimeException("A failed schema read for $failedTable must allow a retry.");
	}
	foreach (['fapi_member_activity', 'fapi_membership_changes'] as $name) {
		if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($wpdb->prefix . $name))) !== null) {
			throw new RuntimeException("A failed schema read for $failedTable must not create $name.");
		}
	}
	$memberId = (int) email_exists('learner@example.test');
	$hasActivity = (new MemberActivityRepository())->findLastActivity($memberId) !== null;
	$hasChanges = (new MembershipChangeRepository())->getForUser($memberId) !== [];
	if ($hasActivity !== ($failedTable !== 'fm_member_activity') || $hasChanges !== ($failedTable !== 'fm_membership_changes')) {
		throw new RuntimeException("Only the history with an unreadable schema should be unavailable for $failedTable.");
	}
	echo "Interrupted schema read checks passed for $failedTable.\n";
	exit;
}

if ($argv[1] === 'partial-statistics') {
	$memberId = (int) email_exists('learner@example.test');
	if (!$failedWrite || get_option(OptionKey::LEGACY_OPTIONS_MIGRATED)
		|| get_option('fapiMemberVersion') !== FAPI_MEMBER_PLUGIN_VERSION
		|| (new MemberActivityRepository())->findLastActivity($memberId) === null
		|| (new MembershipChangeRepository())->getForUser($memberId) === []
	) {
		throw new RuntimeException('An interrupted statistics migration must retain the legacy version and both histories.');
	}
	$wpdb->query("RENAME TABLE {$wpdb->prefix}fm_membership_changes TO {$wpdb->prefix}fapi_membership_changes");
	$wpdb->query("CREATE TABLE {$wpdb->prefix}fm_membership_changes (unrelated int)");
	update_option('fapiMemberApiToken', 'legacy-test-token', false);
	delete_option(OptionKey::TOKEN);
	echo "Interrupted statistics migration checks passed.\n";
	exit;
}

if ($argv[1] === 'partial-upgrade') {
	$request = new WP_REST_Request('GET', '/fapi/v2/sections');
	$request->set_body(wp_json_encode(['token' => 'legacy-test-token']));
	if (!$failedWrite || get_option(OptionKey::LEGACY_OPTIONS_MIGRATED)
		|| get_option('fapiMemberApiToken') !== 'legacy-test-token'
		|| get_option(OptionKey::TOKEN) !== 'legacy-test-token'
		|| get_option(OptionKey::SETTINGS) !== ['login_page' => 42]
		|| rest_do_request($request)->get_status() !== 401
	) {
		throw new RuntimeException('An interrupted migration must preserve the token without granting administrative access.');
	}
	update_option('fapiSettings', ['login_page' => 21]);
	echo "Interrupted migration checks passed.\n";
	exit;
}

if ($testUnlockMigration) {
	$unlock = (int) get_option('fapi_member_test_unlock_at');
	$finished = $phase === 'schedule-retry';
	if (wp_next_scheduled('scheduled_level_unlock_update') !== ($finished ? false : $unlock)
		|| wp_next_scheduled(ScheduleKey::LEVEL_UNLOCK) !== ($phase === 'schedule-error' ? false : $unlock)
		|| $scheduleAttempts !== ($finished ? 0 : 1)
		|| get_option(OptionKey::LEGACY_OPTIONS_MIGRATED) !== ($finished ? '1' : false)
		|| get_option('fapiMemberVersion') !== ($finished ? false : FAPI_MEMBER_PLUGIN_VERSION)
	) {
		throw new RuntimeException("The level unlock must keep its original time and allow a retry after $phase.");
	}
	if ($finished) {
		$tables = get_option(OptionKey::LEGACY_STATISTICS_TABLES);
		delete_option(OptionKey::LEGACY_STATISTICS_TABLES);
		add_option(OptionKey::LEGACY_STATISTICS_TABLES, $tables, '', false);
	}
	echo "Level unlock migration checks passed for $phase.\n";
	exit;
}

if ($argv[1] === 'uninstall') {
	$claim = get_option('fapi_member_test_claim');
	update_option('fapiMemberApiToken', 'unmigrated-test-token');
	$levelId = (int) get_option('fapi_member_test_level_id');
	if ((get_option('fapi_member_post_types')[$levelId] ?? null) !== ['lesson_type']) {
		throw new RuntimeException('The test site must have a post type restriction before uninstall.');
	}
	if (!uninstall_plugin($plugin) || get_option(OptionKey::TOKEN) !== false || get_option('fapiMemberApiToken') !== false) {
		throw new RuntimeException('Uninstall must remove both current and legacy tokens.');
	}
	if (get_option(OptionKey::POST_TYPES) !== false) {
		throw new RuntimeException('Uninstall must remove post type restrictions.');
	}
	if (get_option($claim) !== false || get_option($claim . '_lock') !== false || get_option(OptionKey::MEMBERSHIP_KEYS) !== false) {
		throw new RuntimeException('Uninstall must remove notification receipts and cleanup events.');
	}
	exit;
}

if ($argv[1] === 'reinstalled') {
	if (get_terms(['taxonomy' => 'fapi_levels', 'hide_empty' => false]) !== []
		|| get_term_meta((int) get_option('fapi_member_test_level_id')) !== []
	) {
		throw new RuntimeException('Uninstall must remove sections, levels and their metadata.');
	}
	$request = new WP_REST_Request('GET', '/fapi/v2/sections');
	$token = get_option(OptionKey::TOKEN);
	$previousTokens = ['legacy-test-token', 'unmigrated-test-token'];
	if (!is_string($token) || $token === '' || in_array($token, $previousTokens, true)) {
		throw new RuntimeException('The reinstalled plugin must issue a new token for imports.');
	}
	foreach ([...$previousTokens, $token] as $siteToken) {
		$request->set_body(wp_json_encode(['token' => $siteToken]));
		if (rest_do_request($request)->get_status() !== 401) {
			throw new RuntimeException('A site token granted access to section settings after reinstallation.');
		}
	}
	echo "Reinstallation checks passed.\n";
	exit;
}

if ($argv[1] === 'import') {
	wp_set_current_user(get_users(['role' => 'administrator', 'fields' => 'ID'])[0]);
	add_filter('pre_wp_mail', '__return_true');
	add_filter('is_email', static function (string|false $valid, string $email): string|false {
		if ($email === 'second@example.test') {
			throw new RuntimeException('Simulated import failure.');
		}
		return $valid;
	}, 10, 2);
	$environment = wp_get_environment_type();
	$row = [
		'level' => [Container::get(LevelRepository::class)->create('Import ' . $environment)],
		'token' => get_option(OptionKey::TOKEN),
		'debug' => true,
		'send_email' => false,
	];
	$firstEmail = 'first-' . $environment . '@example.test';
	$request = new WP_REST_Request('POST', '/fapi/v2/memberships');
	$request->set_header('X-WP-Nonce', wp_create_nonce('wp_rest'));
	$request->set_query_params(['action' => 'createMultiple']);
	$request->set_body(wp_json_encode([
		['email' => $firstEmail] + $row,
		['email' => 'second@example.test'] + $row,
		['email' => 'third@example.test'] + $row,
	]));
	$response = rest_do_request($request);
	$expectedDescription = $environment === 'local' ? 'Simulated import failure.' : 'An internal error occurred.';
	if ($response->get_status() !== 400 || $response->get_data()['success'] !== false
		|| $response->get_data()['data']['description'] !== $expectedDescription
		|| !email_exists($firstEmail) || email_exists('second@example.test') || email_exists('third@example.test')
	) {
		throw new RuntimeException("The import must stop at the failed second row and return the correct error in $environment.");
	}
	echo "Interrupted import checks passed in $environment.\n";
	exit;
}

if ($argv[1] !== 'upgrade') {
	exit(1);
}

$memberId = (int) email_exists('learner@example.test');
wp_set_current_user($memberId);
$roleNames = wp_roles()->get_names();
if ($roleNames['member'] !== 'Člen' || $roleNames['fapi_member'] !== 'Člen (FAPI)'
	|| !get_role('member')->has_cap('edit_posts') || get_role('fapi_member')->has_cap('edit_posts')
) {
	throw new RuntimeException('An upgrade must distinguish both member roles and preserve their capabilities.');
}
if (get_option('fapiSettings') !== false || get_option(OptionKey::SETTINGS) !== ['login_page' => 42]
	|| get_option('fapiMemberApiCredentials') !== false
	|| get_option(OptionKey::API_CREDENTIALS) !== wp_json_encode([['username' => 'original@example.test', 'token' => 'original']])
	|| !get_option(OptionKey::LEGACY_OPTIONS_MIGRATED)
) {
	throw new RuntimeException('The prefixed settings must win a conflict and allow the migration to finish.');
}
if (get_option(OptionKey::TOKEN) !== 'legacy-test-token'
	|| get_option('fapiMemberApiToken') !== false
	|| get_option('fapiMemberVersion') !== false
	|| get_option(OptionKey::FAPI_MEMBER_VERSION) !== FAPI_MEMBER_PLUGIN_VERSION
	|| get_option(OptionKey::LEGACY_STATISTICS_TABLES) !== ['fm_member_activity']
	|| (new MemberActivityRepository())->findLastActivity($memberId) === null
	|| !wp_next_scheduled(ScheduleKey::LEVEL_UNLOCK)
	|| wp_next_scheduled('scheduled_level_unlock_update') !== false
	|| apply_filters('show_admin_bar', true)
) {
	throw new RuntimeException('Same-version upgrade failed to preserve existing site data.');
}

$activity = Container::get(MemberActivityRepository::class);
$changes = Container::get(MembershipChangeRepository::class);
$history = $changes->getForUser($memberId);
if ($history === [] || $activity->findLastActivity($memberId) === null) {
	throw new RuntimeException('Both histories must be available before the table checks fail.');
}
$failTableCheck = static function (string $sql) use ($wpdb): string {
	if (str_starts_with($sql, 'SHOW TABLES LIKE')) {
		$wpdb->flush();
		$wpdb->last_error = 'Simulated table check failure.';
		return '';
	}
	return $sql;
};
foreach ([$activity, $changes] as $repository) {
	add_filter('query', $failTableCheck);
	$exists = $repository->tableExists();
	remove_filter('query', $failTableCheck);
	if ($exists !== null) {
		throw new RuntimeException('A failed table check must not report a missing or existing table.');
	}
}
$queryCount = $wpdb->num_queries;
$activity->addActivity($memberId);
$changes->addChange($history[0]);
if ($activity->findLastActivity($memberId) !== null || $changes->getForUser($memberId) !== []
	|| $activity->tableExists() !== null || $changes->tableExists() !== null || $wpdb->num_queries !== $queryCount
) {
	throw new RuntimeException('Failed table checks must suspend all statistics queries for the rest of the request.');
}
echo "Post-migration table check failure tests passed.\n";

echo "Same-version upgrade checks passed.\n";

delete_option(OptionKey::LEGACY_OPTIONS_MIGRATED);
update_option('fapiMemberVersion', FAPI_MEMBER_PLUGIN_VERSION);
wp_clear_scheduled_hook(ScheduleKey::LEVEL_UNLOCK);
$unlock = time() + 2 * HOUR_IN_SECONDS;
update_option('fapi_member_test_unlock_at', $unlock);
wp_schedule_single_event($unlock, 'scheduled_level_unlock_update');
