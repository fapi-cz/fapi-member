<?php declare(strict_types = 1);

namespace FapiMember\Api;

use RuntimeException;
use WP_REST_Response;

final class ApiError extends RuntimeException
{
	/** @param array<string, mixed> $data */
	public function __construct(private readonly array $data, private readonly int $status = 400)
	{
		parent::__construct(esc_html($data['description'] ?? $data['alert']['message']));
	}

	public function toResponse(): WP_REST_Response
	{
		return new WP_REST_Response(['success' => false, 'data' => $this->data], $this->status);
	}
}
