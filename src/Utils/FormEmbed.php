<?php declare(strict_types = 1);

namespace FapiMember\Utils;

final class FormEmbed
{
	public static function getScriptUrl(mixed $path): string|null
	{
		if (!is_string($path) || !preg_match('/\A[a-zA-Z0-9_-]+\z/', $path)) {
			return null;
		}

		return 'https://form.fapi.cz/script.php?id=' . rawurlencode($path);
	}
}
