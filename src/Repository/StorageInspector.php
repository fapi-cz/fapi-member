<?php declare(strict_types = 1);

namespace FapiMember\Repository;

use wpdb;

final class StorageInspector
{
	public function __construct(private readonly wpdb $wpdb)
	{
	}

	/**
	 * @param non-empty-list<string> $keys
	 * @return array<string, string>|null
	 */
	public function readOptions(array $keys): array|null
	{
		$wpdb = $this->wpdb;
		$rows = $this->wpdb->get_results($wpdb->prepare(
			"SELECT option_name, option_value FROM $wpdb->options WHERE option_name IN ("
				. implode(', ', array_fill(0, count($keys), '%s')) . ')',
			$keys,
		), ARRAY_A);

		return $rows === null || $wpdb->last_error !== '' ? null : array_column($rows, 'option_value', 'option_name');
	}

	/** @return list<string>|null */
	public function getColumns(string $table): array|null
	{
		$wpdb = $this->wpdb;
		$columns = $this->wpdb->get_col($wpdb->prepare(
			'SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s',
			$table,
		));

		return $wpdb->last_error === '' ? $columns : null;
	}

	public function tableExists(string $table): bool|null
	{
		$wpdb = $this->wpdb;
		$name = $this->wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table)));

		return $wpdb->last_error === '' ? $name === $table : null;
	}
}
