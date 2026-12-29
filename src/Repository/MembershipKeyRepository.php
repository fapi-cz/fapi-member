<?php declare(strict_types = 1);

namespace FapiMember\Repository;

use FapiMember\Model\Enums\Keys\OptionKey;

final class MembershipKeyRepository
{
	public static function getAll(): array
	{
		$keys = get_option(OptionKey::MEMBERSHIP_KEYS, []);

		return is_array($keys) ? $keys : [];
	}

	public static function identify(string $key): string|null
	{
		if (!preg_match('/^fm_[a-f0-9]{64}$/D', $key)) {
			return null;
		}

		$digest = hash('sha256', $key);
		foreach (self::getAll() as $id => $entry) {
			if (hash_equals($entry['digest'], $digest)) {
				return $id;
			}
		}

		return null;
	}

	public static function create(string $name): string|null
	{
		$keys = self::getAll();
		$key = 'fm_' . bin2hex(random_bytes(32));
		$keys[wp_generate_uuid4()] = [
			'name' => $name,
			'suffix' => substr($key, -4),
			'digest' => hash('sha256', $key),
		];

		return update_option(OptionKey::MEMBERSHIP_KEYS, $keys, false) ? $key : null;
	}

	public static function revoke(string $id): bool
	{
		$keys = self::getAll();
		if (!isset($keys[$id])) {
			return false;
		}

		unset($keys[$id]);

		return update_option(OptionKey::MEMBERSHIP_KEYS, $keys, false);
	}
}
