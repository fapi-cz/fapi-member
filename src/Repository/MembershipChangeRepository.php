<?php

namespace FapiMember\Repository;

use DateTimeImmutable;
use FapiMember\Container\Container;
use FapiMember\Model\Enums\Format;
use FapiMember\Model\Enums\Types\MembershipChangeType;
use FapiMember\Model\MembershipChange;

class MembershipChangeRepository extends StatisticsRepository
{
	private LevelRepository $levelRepository;

	public function __construct()
	{
		parent::__construct('fm_membership_changes', 'fapi_membership_changes');
		$this->levelRepository = Container::get(LevelRepository::class);
	}

	public function createTableIfNeeded(): void
	{
		if ($this->tableName === null) {
			return;
		}

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charsetCollate = $this->wpdb->get_charset_collate();

		$sql = "
			CREATE TABLE $this->tableName (
				id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
				user_id BIGINT(20) UNSIGNED NOT NULL,
				level_id BIGINT(20) UNSIGNED NOT NULL,
				timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
				registered TIMESTAMP NULL,
				`until` TIMESTAMP NULL,
				type VARCHAR(100) NOT NULL,
				PRIMARY KEY  (id),
				KEY idx_user_id (user_id),
				KEY idx_level_id (level_id),
				KEY idx_timestamp (timestamp)
			) $charsetCollate;";

		dbDelta($sql);
		$this->invalidateCache();
	}

	public function addChange(MembershipChange $membershipChange): void
	{
		if ($this->tableName === null) {
			return;
		}

		$this->wpdb->insert(
			$this->tableName,
			$membershipChange->toArray(),
		);
		$this->invalidateCache();
	}

	/** @return array<MembershipChange>*/
	public function getForUser(int $userId): array
	{
		if ($this->tableName === null) {
			return [];
		}

		$wpdb = $this->wpdb;
		$results = $this->cachedRows(__FUNCTION__, [$userId], fn() => $this->wpdb->get_results($wpdb->prepare(
			'SELECT * FROM `' . esc_sql($this->tableName) . '`
			WHERE user_id = %d ORDER BY timestamp DESC, id DESC',
			$userId,
		), ARRAY_A));

		return $this->toEntities($results, true);
	}

	/** @return array<MembershipChange> */
	public function getForLevels(array $levelIds): array
	{
		$ids = array_column($levelIds, 'id');
		if ($this->tableName === null || $ids === []) {
			return [];
		}

		$wpdb = $this->wpdb;
		$results = $this->cachedRows(__FUNCTION__, $ids, fn() => $this->wpdb->get_results($wpdb->prepare(
			'SELECT * FROM `' . esc_sql($this->tableName) . '`
			WHERE level_id IN (' . implode(', ', array_fill(0, count($ids), '%d')) . ')
			ORDER BY timestamp DESC, id DESC',
			$ids,
		), ARRAY_A));

		return $this->toEntities($results, true);
	}

	public function findLastChange(int $userId, int $levelId, DateTimeImmutable $date): MembershipChange|null
	{
		if ($this->tableName === null) {
			return null;
		}

		$wpdb = $this->wpdb;
		$cutoff = $date->format(Format::DATE_TIME_BASIC);
		$results = $this->cachedRows(__FUNCTION__, [$userId, $levelId, $cutoff], fn() => $this->wpdb->get_results($wpdb->prepare(
			'SELECT * FROM `' . esc_sql($this->tableName) . '`
			WHERE user_id = %d AND level_id = %d AND timestamp <= %s
			ORDER BY timestamp DESC, id DESC LIMIT 1',
			$userId,
			$levelId,
			$cutoff,
		), ARRAY_A));

		return $results === [] ? null : new MembershipChange($results[0]);
	}

	/** @return array<MembershipChange> */
	public function getLastChangesForLevels(array $levelIds, DateTimeImmutable $timestamp): array
	{
		if ($this->tableName === null) {
			return [];
		}

		$ids = $levelIds === [] ? $this->levelRepository->getAllAsLevelIds() : $levelIds;
		if ($ids === []) {
			return [];
		}

		$wpdb = $this->wpdb;
		$parameters = array_merge([$timestamp->format(Format::DATE_TIME_BASIC)], $ids);
		$results = $this->cachedRows(__FUNCTION__, $parameters, fn() => $this->wpdb->get_results($wpdb->prepare(
			'SELECT t1.* FROM `' . esc_sql($this->tableName) . '` t1
			JOIN (
				SELECT user_id, level_id, MAX(timestamp) AS max_timestamp
				FROM `' . esc_sql($this->tableName) . '`
				WHERE timestamp <= %s AND level_id IN (' . implode(', ', array_fill(0, count($ids), '%d')) . ')
				GROUP BY user_id, level_id
			) t2 ON t1.user_id = t2.user_id AND t1.level_id = t2.level_id AND t1.timestamp = t2.max_timestamp
			ORDER BY t1.user_id, t1.level_id, t1.id DESC',
			$parameters,
		), ARRAY_A));

		return $this->toEntities($results);
	}

	/** @return array<MembershipChange> */
	public function getFirstCreatedForLevels(array $levelIds): array
	{
		if ($this->tableName === null) {
			return [];
		}

		$ids = $levelIds === [] ? $this->levelRepository->getAllAsLevelIds() : $levelIds;
		if ($ids === []) {
			return [];
		}

		$wpdb = $this->wpdb;
		$parameters = array_merge([MembershipChangeType::CREATED], $ids, [MembershipChangeType::CREATED]);
		$results = $this->cachedRows(__FUNCTION__, $parameters, fn() => $this->wpdb->get_results($wpdb->prepare(
			'SELECT t1.* FROM `' . esc_sql($this->tableName) . '` t1
			JOIN (
				SELECT user_id, level_id, MIN(timestamp) AS min_timestamp
				FROM `' . esc_sql($this->tableName) . '`
				WHERE type = %s AND level_id IN (' . implode(', ', array_fill(0, count($ids), '%d')) . ')
				GROUP BY user_id, level_id
			) t2 ON t1.user_id = t2.user_id AND t1.level_id = t2.level_id AND t1.timestamp = t2.min_timestamp
			WHERE t1.type = %s ORDER BY t1.user_id, t1.level_id, t1.id',
			$parameters,
		), ARRAY_A));

		return $this->toEntities($results);
	}

	/** @return array<MembershipChange>*/
	private function toEntities(array $results, bool $allowMultiple = false): array
	{
		$entities = [];

		foreach ($results as $result) {
			$change = new MembershipChange($result);

			if ($allowMultiple) {
				$entities[] = $change;
				continue;
			}
			$entities[$change->getLevelId() . '-' . $change->getUserId()] = $change;
		}

		return $entities;
	}
}
