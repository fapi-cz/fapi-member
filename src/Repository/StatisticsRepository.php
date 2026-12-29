<?php declare(strict_types = 1);

namespace FapiMember\Repository;

use FapiMember\LegacyStorage;
use wpdb;

abstract class StatisticsRepository extends Repository
{
	private const MAX_CACHED_ROWS = 100;

	protected readonly wpdb $wpdb;
	private readonly string $cacheGroup;
	protected string|null $tableName;

	protected function __construct(string $legacyName, string $currentName)
	{
		global $wpdb;

		$this->wpdb = $wpdb;
		$this->tableName = LegacyStorage::getStatisticsTable($legacyName, $currentName);
		$this->cacheGroup = 'fapi_member_statistics_' . $this->tableName;
		if ($this->tableName !== null && !preg_match('/\A[A-Za-z0-9_]+\z/', $this->tableName)) {
			$this->tableName = null;
		}
	}

	public function tableExists(): bool|null
	{
		if ($this->tableName === null) {
			return null;
		}

		$exists = (new StorageInspector($this->wpdb))->tableExists($this->tableName);
		if ($exists === null) {
			$this->tableName = null;
		}

		return $exists;
	}

	public function getAll(): array
	{
		if ($this->tableName === null) {
			return [];
		}

		return $this->cachedRows(__FUNCTION__, [], fn() => $this->wpdb->get_results(
			'SELECT * FROM `' . esc_sql($this->tableName) . '`',
			ARRAY_A,
		));
	}

	public function dropTable(): void
	{
		if ($this->tableName !== null) {
			$this->wpdb->query('DROP TABLE IF EXISTS `' . esc_sql($this->tableName) . '`');
			$this->invalidateCache();
		}
	}

	/**
	 * @param array<mixed> $parameters
	 * @param callable(): (array|null) $read
	 */
	protected function cachedRows(string $query, array $parameters, callable $read): array
	{
		$key = hash('sha256', wp_cache_get_last_changed($this->cacheGroup) . $query . wp_json_encode($parameters));
		$rows = wp_cache_get($key, $this->cacheGroup);
		if (is_array($rows)) {
			return $rows;
		}

		$rows = $read();
		if ($rows === null || $this->wpdb->last_error !== '') {
			return [];
		}

		if (count($rows) <= self::MAX_CACHED_ROWS) {
			wp_cache_set($key, $rows, $this->cacheGroup, MINUTE_IN_SECONDS);
		}

		return $rows;
	}

	protected function invalidateCache(): void
	{
		wp_cache_delete('last_changed', $this->cacheGroup);
	}
}
