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
	}

	public function updateActivity(int $userId): void
	{
		if ($this->tableName === null) {
			return;
		}

		$now = DateTimeHelper::getNow();
		$wpdb = $this->wpdb;
		$wpdb->query($wpdb->prepare(
			'UPDATE `' . esc_sql($this->tableName) . '`
			SET timestamp = %s WHERE user_id = %d AND DATE(timestamp) = %s',
			$now->format(Format::DATE_TIME_BASIC),
			$userId,
			$now->format(Format::DATE),
		));
	}

	public function findLastActivity(int $userId): DateTimeImmutable|null
	{
		if ($this->tableName === null) {
			return null;
		}

		$wpdb = $this->wpdb;
		$timestamp = $wpdb->get_var($wpdb->prepare(
			'SELECT MAX(timestamp) FROM `' . esc_sql($this->tableName) . '` WHERE user_id = %d',
			$userId,
		));

		return DateTimeHelper::createOrNull($timestamp, Format::DATE_TIME_BASIC);
	}

	public function getOneForPeriod(int $userId, DateTimeImmutable $dateFrom, DateTimeImmutable $dateTo): array
	{
		if ($this->tableName === null) {
			return [];
		}

		$wpdb = $this->wpdb;
		return $wpdb->get_results($wpdb->prepare(
			'SELECT * FROM `' . esc_sql($this->tableName) . '`
			WHERE user_id = %d AND timestamp BETWEEN %s AND %s
			ORDER BY timestamp DESC, id DESC LIMIT 1',
			$userId,
			$dateFrom->format(Format::DATE_TIME_BASIC),
			$dateTo->format(Format::DATE_TIME_BASIC),
		), ARRAY_A);
	}

	public function getAllForPeriod(DateTimeImmutable $dateFrom, DateTimeImmutable $dateTo): array
	{
		if ($this->tableName === null) {
			return [];
		}

		$wpdb = $this->wpdb;
		return $wpdb->get_results($wpdb->prepare(
			'SELECT * FROM `' . esc_sql($this->tableName) . '` WHERE id IN (
				SELECT MAX(id) FROM `' . esc_sql($this->tableName) . '`
				WHERE timestamp BETWEEN %s AND %s GROUP BY user_id
			)',
			$dateFrom->format(Format::DATE_TIME_BASIC),
			$dateTo->format(Format::DATE_TIME_BASIC),
		), ARRAY_A);
	}
}
