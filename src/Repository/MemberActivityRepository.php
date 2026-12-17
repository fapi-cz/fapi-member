<?php



namespace FapiMember\Repository;

use DateTimeImmutable;
use FapiMember\Model\Enums\Format;
use FapiMember\Model\MembershipChange;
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

		$sql = $this->wpdb->prepare("
			UPDATE $this->tableName 
     		SET timestamp = %s 
     		WHERE user_id = %d 
     		AND DATE(timestamp) = %s",
			DateTimeHelper::getNow()->format(Format::DATE_TIME_BASIC),
			$userId,
			DateTimeHelper::getNow()->format(Format::DATE)
		);

		$this->wpdb->query($sql);
	}

	/** @return array<MembershipChange>*/
	public function findLastActivity(int $userId): DateTimeImmutable|null
	{
		if ($this->tableName === null) {
			return null;
		}

		$query = $this->wpdb->prepare("
			SELECT * FROM $this->tableName
			WHERE user_id = %d
			ORDER BY timestamp DESC, id DESC
			LIMIT 1;
		", $userId);

		$result = $this->wpdb->get_row($query, ARRAY_A);

		if ($result === null) {
			return null;
		}

		return DateTimeHelper::createOrNull($result['timestamp'], Format::DATE_TIME_BASIC);
	}

	public function getOneForPeriod(int $userId, DateTimeImmutable $dateFrom, DateTimeImmutable $dateTo)
	{
		if ($this->tableName === null) {
			return [];
		}

		$query = $this->wpdb->prepare("
			SELECT * FROM $this->tableName
			WHERE user_id = %d
			AND timestamp >= %s
			AND timestamp <= %s
			GROUP BY user_id
			;
		",
			[
				$userId,
				$dateFrom->format(Format::DATE_TIME_BASIC),
				$dateTo->format(Format::DATE_TIME_BASIC),
			],
		);

		$results = $this->wpdb->get_results($query, ARRAY_A);

		return $results;
	}

	public function getAllForPeriod(DateTimeImmutable $dateFrom, DateTimeImmutable $dateTo)
	{
		if ($this->tableName === null) {
			return [];
		}

		$query = $this->wpdb->prepare("
			SELECT * FROM $this->tableName
			WHERE timestamp >= %s
			AND timestamp <= %s
			GROUP BY user_id
			;
		",
			[
				$dateFrom->format(Format::DATE_TIME_BASIC),
				$dateTo->format(Format::DATE_TIME_BASIC),
			],
		);

		$results = $this->wpdb->get_results($query, ARRAY_A);

		return $results;
	}

	/** @return array<MembershipChange>*/
	private function toEntities(array|null $results, bool $allowMultiple = false): array
	{
		if ($results === null) {
			return [];
		}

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

	public function getAll()
	{
		if ($this->tableName === null) {
			return [];
		}

		$query = $this->wpdb->prepare("
			SELECT * FROM $this->tableName;
		");

		$result = $this->wpdb->get_results($query, ARRAY_A);

		return $result;
	}

	public function dropTable()
	{
		if ($this->tableName === null) {
			return;
		}

		$sql = "DROP TABLE IF EXISTS $this->tableName";

		$this->wpdb->query($sql);
	}

}
