<?php

namespace FapiMember;

// if uninstall.php is not called by WordPress, die
use FapiMember\Model\Enums\Keys\MetaKey;
use FapiMember\Model\Enums\Keys\OptionKey;
use FapiMember\Model\Enums\Keys\ScheduleKey;
use FapiMember\Repository\NotificationRepository;

if (!defined('WP_UNINSTALL_PLUGIN')) {
	die;
}

require_once __DIR__ . '/vendor/autoload.php';

global $wpdb;
NotificationRepository::uninstall($wpdb);

foreach (get_option('cron', []) as $fapiMemberEvents) {
	foreach ($fapiMemberEvents[ScheduleKey::EXPIRE_NOTIFICATION] ?? [] as $fapiMemberEvent) {
		NotificationRepository::release($fapiMemberEvent['args'][0]);
	}
}

foreach ([
	OptionKey::API_CHECKED,
	OptionKey::SETTINGS,
	OptionKey::POST_TYPES,
	OptionKey::API_USER,
	OptionKey::API_KEY,
	OptionKey::API_CREDENTIALS,
	OptionKey::TOKEN,
	OptionKey::MEMBERSHIP_KEYS,
	OptionKey::LEGACY_OPTIONS_MIGRATED,
] as $fapiMemberOption) {
	LegacyStorage::deleteOption($fapiMemberOption);
}

if (!taxonomy_exists('fapi_levels')) {
	Bootstrap::registerLevelsTaxonomy();
}

$fapiMemberTerms = get_terms(['taxonomy' => 'fapi_levels', 'hide_empty' => false]);
if (!is_wp_error($fapiMemberTerms)) {
	foreach ($fapiMemberTerms as $fapiMemberTerm) {
		wp_delete_term($fapiMemberTerm->term_id, 'fapi_levels');
	}
}
unregister_taxonomy('fapi_levels');

foreach ([MetaKey::MEMBERSHIP, MetaKey::MEMBERSHIP_HISTORY] as $fapiMemberMetaKey) {
	delete_metadata('user', 0, $fapiMemberMetaKey, '', true);
}
