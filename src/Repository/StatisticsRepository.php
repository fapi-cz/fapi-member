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
		if ($this->tableName !== null && !preg_match('/\A[A-Za-z0-9_]+\z/', $this->tableName)) {
			$this->tableName = null;
		}
	}

	public function tableExists(): bool|null
	{
		if ($this->tableName === null) {
			return null;
		}

		$wpdb = $this->wpdb;
		$table = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($this->tableName)));
		if ($this->wpdb->last_error !== '') {
			$this->tableName = null;
			return null;
		}

		return $table === $this->tableName;
	}

	public function getAll(): array
	{
		if ($this->tableName === null) {
			return [];
		}

		return $this->wpdb->get_results('SELECT * FROM `' . esc_sql($this->tableName) . '`', ARRAY_A);
	}

	public function dropTable(): void
	{
		if ($this->tableName !== null) {
			$this->wpdb->query('DROP TABLE IF EXISTS `' . esc_sql($this->tableName) . '`');
		}
	}
}
