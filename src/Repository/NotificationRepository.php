<?php declare(strict_types = 1);

namespace FapiMember\Repository;

use FapiMember\Api\ApiError;
use FapiMember\Model\Enums\Keys\ScheduleKey;

final class NotificationRepository
{
	private const PREFIX = 'fapi_member_notification_';

	private const EVENT_PREFIX = 'fapi_member_event_';

	public static function claim(string $integration, string $eventId, string $digest): string|null
	{
		$key = self::EVENT_PREFIX . hash('sha256', $integration . ':' . $eventId);
		$completed = get_option($key);
		if ($completed === false && add_option($key . '_lock', '1', '', false)) {
			return $key;
		}

		if ($completed === false) {
			throw new ApiError(['description' => 'Membership event in progress. Retry with the same event_id.'], 503);
		}

		if ($completed !== $digest) {
			throw new ApiError(['description' => 'This event_id has already been used with different data.'], 409);
		}

		return null;
	}

	public static function complete(string $key, string $digest): void
	{
		if (!add_option($key, $digest, '', false)) {
			throw new ApiError(['description' => 'Unable to confirm membership event.'], 503);
		}
	}

	public static function uninstall(\wpdb $database): void
	{
		$names = $database->get_col($database->prepare(
			"SELECT option_name FROM $database->options WHERE option_name LIKE %s",
			$database->esc_like(self::EVENT_PREFIX) . '%',
		));
		foreach ($names as $name) {
			delete_option($name);
		}
	}

	public static function release(string $key): void
	{
		if (str_starts_with($key, self::PREFIX)) {
			wp_clear_scheduled_hook(ScheduleKey::EXPIRE_NOTIFICATION, [$key]);
			delete_option($key);
		}
	}
}
