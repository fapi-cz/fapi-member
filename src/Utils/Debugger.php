<?php declare(strict_types=1);

namespace FapiMember\Utils;

final class Debugger
{
	public static function consoleLog(mixed $data): void
	{
		$json = wp_json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

		if ($json === false) {
			return;
		}

		wp_print_inline_script_tag('console.log(' . $json . ');');
	}

}
