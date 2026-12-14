<?php declare(strict_types = 1);

namespace FapiMember;

use FapiMember\Model\Enums\Keys\OptionKey;
use FapiMember\Model\Enums\Keys\ScheduleKey;

final class LegacyStorage
{
	private const OPTIONS = [
		'fapiSettings' => OptionKey::SETTINGS,
		'fapiMemberApiEmail' => OptionKey::API_USER,
		'fapiMemberApiKey' => OptionKey::API_KEY,
		'fapiMemberApiCredentials' => OptionKey::API_CREDENTIALS,
		'fapiMemberApiUrl' => OptionKey::API_URL,
		'fapiMemberApiChecked' => OptionKey::API_CHECKED,
		'fapiMemberApiToken' => OptionKey::TOKEN,
		'fapiIsDevelopment' => OptionKey::IS_DEVELOPMENT,
		'fapiMemberVersion' => OptionKey::FAPI_MEMBER_VERSION,
	];

	private const STATISTICS_COLUMNS = [
		'fm_member_activity' => ['id', 'user_id', 'timestamp'],
		'fm_membership_changes' => ['id', 'user_id', 'level_id', 'timestamp', 'registered', 'until', 'type'],
	];

	/** @var array<string, array<string, bool|null>> */
	private static array $legacyTablesByPrefix = [];

	/** @var array<string, true> */
	private static array $failedOptionReads = [];

	public static function optionsAvailable(): bool
	{
		global $wpdb;

		return !isset(self::$failedOptionReads[$wpdb->prefix]);
	}

	public static function migrate(): void
	{
		global $wpdb;

		if (get_option(OptionKey::LEGACY_OPTIONS_MIGRATED) === '1') {
			unset(self::$failedOptionReads[$wpdb->prefix]);
			return;
		}

		$keys = array_merge(array_keys(self::OPTIONS), array_values(self::OPTIONS));
		$options = $wpdb->get_results($wpdb->prepare(
			"SELECT option_name, option_value FROM $wpdb->options WHERE option_name IN ("
				. implode(', ', array_fill(0, count($keys), '%s')) . ')',
			$keys,
		), OBJECT_K);
		if ($options === null || $wpdb->last_error !== '') {
			self::$legacyTablesByPrefix[$wpdb->prefix] = [];
			self::$failedOptionReads[$wpdb->prefix] = true;
			foreach (self::OPTIONS as $newKey) {
				add_filter(
					'pre_update_option_' . $newKey,
					static fn(mixed $value, mixed $oldValue): mixed => self::optionsAvailable() ? $value : $oldValue,
					10,
					2,
				);
			}
			return;
		}

		unset(self::$failedOptionReads[$wpdb->prefix]);
		$statisticsReady = self::preserveStatistics();
		$unlockReady = self::migrateLevelUnlock();
		$complete = $statisticsReady && $unlockReady;

		foreach (self::OPTIONS as $oldKey => $newKey) {
			if (!isset($options[$oldKey]) || (!$complete && $newKey === OptionKey::FAPI_MEMBER_VERSION)) {
				continue;
			}

			if (!isset($options[$newKey]) && !add_option($newKey, maybe_unserialize($options[$oldKey]->option_value))) {
				add_filter('default_option_' . $newKey, static fn(mixed $default): mixed => get_option($oldKey, $default));
				$complete = false;
				continue;
			}

			if (!delete_option($oldKey)) {
				$complete = false;
			}
		}

		if ($complete) {
			add_option(OptionKey::LEGACY_OPTIONS_MIGRATED, '1');
		}
	}

	private static function migrateLevelUnlock(): bool
	{
		$unlock = wp_next_scheduled(ScheduleKey::LEGACY_LEVEL_UNLOCK);
		if ($unlock === false) {
			return true;
		}

		if (wp_get_scheduled_event(ScheduleKey::LEVEL_UNLOCK, [], $unlock) === false
			&& !wp_schedule_single_event($unlock, ScheduleKey::LEVEL_UNLOCK)
		) {
			return false;
		}

		return wp_unschedule_event($unlock, ScheduleKey::LEGACY_LEVEL_UNLOCK)
			&& wp_next_scheduled(ScheduleKey::LEGACY_LEVEL_UNLOCK) === false;
	}

	public static function deleteOption(string $key): void
	{
		$legacyKey = array_search($key, self::OPTIONS, true);
		if ($legacyKey !== false) {
			delete_option($legacyKey);
		}

		delete_option($key);
	}

	public static function getStatisticsTable(string $legacyName, string $currentName): string|null
	{
		global $wpdb;

		$tables = self::$legacyTablesByPrefix[$wpdb->prefix] ??= self::loadStatisticsTables();
		$useLegacy = $tables[$legacyName] ?? null;
		if ($useLegacy === null) {
			return null;
		}

		return $wpdb->prefix . ($useLegacy ? $legacyName : $currentName);
	}

	/** @return array<string, bool> */
	private static function loadStatisticsTables(): array
	{
		global $wpdb;

		$row = $wpdb->get_row($wpdb->prepare(
			"SELECT option_value FROM $wpdb->options WHERE option_name = %s",
			OptionKey::LEGACY_STATISTICS_TABLES,
		));
		if ($wpdb->last_error !== '') {
			return [];
		}

		$legacyTables = $row === null ? [] : maybe_unserialize($row->option_value);
		if (!is_array($legacyTables)) {
			return [];
		}

		$tables = [];
		foreach (array_keys(self::STATISTICS_COLUMNS) as $name) {
			$tables[$name] = in_array($name, $legacyTables, true);
		}

		return $tables;
	}

	private static function preserveStatistics(): bool
	{
		global $wpdb;

		$tables = [];
		foreach (self::STATISTICS_COLUMNS as $name => $requiredColumns) {
			$columns = $wpdb->get_col($wpdb->prepare(
				'SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s',
				$wpdb->prefix . $name,
			));
			$tables[$name] = $wpdb->last_error === '' ? array_diff($requiredColumns, $columns) === [] : null;
		}

		self::$legacyTablesByPrefix[$wpdb->prefix] = $tables;
		if (in_array(null, $tables, true)) {
			return false;
		}

		$legacyTables = array_keys($tables, true, true);
		update_option(OptionKey::LEGACY_STATISTICS_TABLES, $legacyTables);
		return get_option(OptionKey::LEGACY_STATISTICS_TABLES) === $legacyTables;
	}
}
