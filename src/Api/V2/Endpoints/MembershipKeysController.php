<?php declare(strict_types = 1);

namespace FapiMember\Api\V2\Endpoints;

use FapiMember\Api\ApiError;
use FapiMember\Repository\MembershipKeyRepository;
use WP_REST_Request;

final class MembershipKeysController
{
	public function list(): array
	{
		$keys = [];
		foreach (MembershipKeyRepository::getAll() as $id => $entry) {
			$keys[] = ['id' => $id, 'name' => $entry['name'], 'suffix' => $entry['suffix']];
		}

		return $keys;
	}

	public function create(array $body): array
	{
		$name = is_string($body['name'] ?? null) ? sanitize_text_field($body['name']) : '';
		if ($name === '' || strlen($name) > 160) {
			throw new ApiError(['description' => 'Invalid connection name.']);
		}

		$key = MembershipKeyRepository::create($name);
		if ($key === null) {
			throw new ApiError(['description' => 'Unable to save the membership key.']);
		}

		return ['key' => $key, 'keys' => $this->list()];
	}

	public function revoke(WP_REST_Request $request): array
	{
		$id = $request->get_json_params()['id'] ?? null;
		if ($request->get_method() !== 'POST' || !is_string($id) || !MembershipKeyRepository::revoke($id)) {
			throw new ApiError(['description' => 'Unable to revoke the membership key.']);
		}

		return $this->list();
	}
}
