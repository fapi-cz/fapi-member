<?php declare(strict_types = 1);

namespace FapiMember\Repository;

use FapiMember\Model\Enums\Keys\ScheduleKey;

final class NotificationRepository
{
	private const PREFIX = 'fapi_member_notification_';

	/** @param array<int> $levelIds */
	public static function claim(int|null $invoiceId, int|null $voucherId, array $levelIds, int|null $days): string|null
	{
		sort($levelIds);
		$key = self::PREFIX . hash('sha256', wp_json_encode([$invoiceId, $voucherId, $levelIds, $days]));
		if (!add_option($key, '1', '', false)) {
			return null;
		}

		$expires = current_datetime()->getTimestamp() + HOUR_IN_SECONDS;
		if (!wp_schedule_single_event($expires, ScheduleKey::EXPIRE_NOTIFICATION, [$key])) {
			delete_option($key);
			return null;
		}

		return $key;
	}

	public static function release(string $key): void
	{
		if (str_starts_with($key, self::PREFIX)) {
			wp_clear_scheduled_hook(ScheduleKey::EXPIRE_NOTIFICATION, [$key]);
			delete_option($key);
		}
	}
}
