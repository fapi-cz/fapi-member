<?php declare(strict_types = 1);

namespace FapiMember\Repository;

final class NotificationRepository
{
	private const PREFIX = 'fapi_member_notification_';

	/** @param array<int> $levelIds */
	public static function claim(int|null $invoiceId, int|null $voucherId, array $levelIds, int|null $days): string|null
	{
		global $wpdb;

		sort($levelIds);
		$key = self::PREFIX . hash('sha256', wp_json_encode([$invoiceId, $voucherId, $levelIds, $days]));

		$claimed = $wpdb->query($wpdb->prepare(
			"INSERT IGNORE INTO $wpdb->options (option_name, option_value, autoload) VALUES (%s, %d, 'no')",
			$key,
			current_datetime()->getTimestamp() + HOUR_IN_SECONDS,
		));

		return $claimed === 1 ? $key : null;
	}

	public static function deleteBefore(int $timestamp): void
	{
		global $wpdb;

		$wpdb->query($wpdb->prepare(
			"DELETE FROM $wpdb->options WHERE option_name LIKE %s AND option_value < %d",
			$wpdb->esc_like(self::PREFIX) . '%',
			$timestamp,
		));
	}
}
