<?php declare(strict_types = 1);

namespace FapiMember\Repository;

use FapiMember\LegacyStorage;
use wpdb;

abstract class StatisticsRepository extends Repository
{
	protected readonly wpdb $wpdb;
	protected string|null $tableName;

	protected function __construct(string $legacyName, string $currentName)
	{
		global $wpdb;

		$this->wpdb = $wpdb;
		$this->tableName = LegacyStorage::getStatisticsTable($legacyName, $currentName);
	}

	public function tableExists(): bool|null
	{
		if ($this->tableName === null) {
			return null;
		}

		$wpdb = $this->wpdb;
		$table = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($this->tableName)));
		if ($wpdb->last_error !== '') {
			$this->tableName = null;
			return null;
		}

		return $table === $this->tableName;
	}
}
