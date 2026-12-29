<?php

namespace FapiMember\Repository;

use DateTimeImmutable;
use FapiMember\Model\Enums\Format;
use FapiMember\Utils\DateTimeHelper;

class MemberActivityRepository extends StatisticsRepository
{
	public function __construct()
	{
		parent::__construct('fm_member_activity', 'fapi_member_activity');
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
				timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
				PRIMARY KEY  (id),
				KEY idx_user_id (user_id),
				KEY idx_timestamp (timestamp)
			) $charsetCollate;";

		dbDelta($sql);
		$this->invalidateCache();
	}

	public function addActivity(int $userId): void
	{
		if ($this->tableName === null) {
			return;
		}

		$this->wpdb->insert(
			$this->tableName,
			[
				'user_id' => $userId,
				'timestamp' => DateTimeHelper::getNow()->format(Format::DATE_TIME_BASIC),
			],
		);
		$this->invalidateCache();
	}

	public function updateActivity(int $userId, int $activityId): void
	{
		if ($this->tableName === null) {
			return;
		}

		$this->wpdb->update(
			$this->tableName,
			['timestamp' => DateTimeHelper::getNow()->format(Format::DATE_TIME_BASIC)],
			['id' => $activityId, 'user_id' => $userId],
			['%s'],
			['%d', '%d'],
		);
		$this->invalidateCache();
	}

	public function findLastActivity(int $userId): DateTimeImmutable|null
	{
		if ($this->tableName === null) {
			return null;
		}

		$wpdb = $this->wpdb;
		$rows = $this->cachedRows(__FUNCTION__, [$userId], fn() => $this->wpdb->get_results($wpdb->prepare(
			'SELECT MAX(timestamp) AS last_activity FROM `' . esc_sql($this->tableName) . '` WHERE user_id = %d',
			$userId,
		), ARRAY_A));

		return DateTimeHelper::createOrNull($rows[0]['last_activity'] ?? null, Format::DATE_TIME_BASIC);
	}

	public function getOneForPeriod(int $userId, DateTimeImmutable $dateFrom, DateTimeImmutable $dateTo): array|null
	{
		if ($this->tableName === null) {
			return null;
		}

		$wpdb = $this->wpdb;
		$rows = $this->wpdb->get_results($wpdb->prepare(
			'SELECT * FROM `' . esc_sql($this->tableName) . '`
			WHERE user_id = %d AND timestamp BETWEEN %s AND %s
			ORDER BY timestamp DESC, id DESC LIMIT 1',
			$userId,
			$dateFrom->format(Format::DATE_TIME_BASIC),
			$dateTo->format(Format::DATE_TIME_BASIC),
		), ARRAY_A);

		return $this->wpdb->last_error === '' ? $rows : null;
	}

	public function getAllForPeriod(DateTimeImmutable $dateFrom, DateTimeImmutable $dateTo): array
	{
		if ($this->tableName === null) {
			return [];
		}

		$wpdb = $this->wpdb;
		$from = $dateFrom->format(Format::DATE_TIME_BASIC);
		$to = $dateTo->format(Format::DATE_TIME_BASIC);
		return $this->cachedRows(__FUNCTION__, [$from, $to], fn() => $this->wpdb->get_results($wpdb->prepare(
			'SELECT * FROM `' . esc_sql($this->tableName) . '` WHERE id IN (
				SELECT MAX(id) FROM `' . esc_sql($this->tableName) . '`
				WHERE timestamp BETWEEN %s AND %s GROUP BY user_id
			)',
			$from,
			$to,
		), ARRAY_A));
	}
}
