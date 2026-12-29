<?php declare(strict_types = 1);

if (PHP_SAPI !== 'cli' || $argc !== 2) {
	exit(1);
}

$archive = new ZipArchive();
if ($archive->open($argv[1], ZipArchive::RDONLY) !== true) {
	throw new RuntimeException('Cannot open the distribution ZIP.');
}

$failures = [];
$read = static function (string $path) use ($archive, &$failures): string {
	$content = $archive->getFromName('fapi-member/' . $path);
	if ($content === false || $content === '') {
		$failures[] = 'Missing or empty file ' . $path;
		return '';
	}

	return $content;
};

$entry = $read('app/dist/bundle.js');
$app = $entry;
if (!preg_match('~\{([^{}]+)\}\[[\w$]+\]\+"\.bundle\.js"~', $entry, $chunkMap)) {
	throw new RuntimeException('Cannot find the webpack chunk map in app/dist/bundle.js.');
}

$expectedChunks = [];
foreach (explode(',', $chunkMap[1]) as $mapping) {
	if (!preg_match('~^(\d+):"([a-f0-9]{8,})"$~', $mapping, $chunk)) {
		throw new RuntimeException('Invalid webpack chunk mapping in app/dist/bundle.js.');
	}
	$path = 'app/dist/' . $chunk[1] . '.' . $chunk[2] . '.bundle.js';
	$expectedChunks[$path] = true;
	$app .= "\n" . $read($path);
}

for ($index = 0; $index < $archive->numFiles; $index++) {
	$name = $archive->getNameIndex($index);
	if (!str_starts_with($name, 'fapi-member/') || preg_match('~/(?:\.|media/dist/|libs/nette/|node_modules/)~', $name)) {
		$failures[] = 'Unexpected entry ' . $name;
	}
	if (preg_match('~^fapi-member/(app/dist/[^/]+\.bundle\.js)$~', $name, $chunk) && !isset($expectedChunks[$chunk[1]])) {
		$failures[] = 'Unreferenced administration chunk ' . $chunk[1];
	}
}

$plugin = $read('fapi-member.php');
$readme = $read('readme.txt');
if (!preg_match('/^\s*\* Version:\s*(\S+)/m', $plugin, $version)
	|| !str_contains($plugin, "define('FAPI_MEMBER_PLUGIN_VERSION', '" . $version[1] . "');")
	|| !preg_match('/^Stable tag:\s*' . preg_quote($version[1], '/') . '\s*$/m', $readme)
) {
	$failures[] = 'Version, runtime version and Stable tag must match.';
}

foreach ([
	'composer.json', 'vendor/autoload.php', 'src/Utils/FormEmbed.php',
	'libs/smartemailing/types/src/Helpers/ExtractableHelpers.php',
	'libs/smartemailing/types/src/InvalidTypeException.php',
	'app/src/index.js', 'app/src/Services/AxiosService.js', 'app/src/Styles/settings.scss',
	'app/package.json', 'app/webpack.config.js', 'app/webpack.divi.config.js', 'app/yarn.lock',
	'multiple-blocks/package.json', 'multiple-blocks/yarn.lock', 'multiple-blocks/webpack.config.js',
	'src/Divi/includes/loader.js', 'src/Divi/includes/fields/MultiSelect/MultiSelect.jsx',
	'src/Divi/scripts/frontend.js', 'src/Divi/scripts/frontend-bundle.min.js',
	'media/fapi-member-public.scss',
] as $file) {
	$read($file);
}

if (!str_contains($read('media/fapi-member-public.css'), 'a.fapi-member-unlock-link')) {
	$failures[] = 'The public stylesheet is out of date.';
}

foreach (['window.fapi_member_admin', 'fapi_member_admin_chunks', 'X-WP-Nonce', 'fapi-member-settings'] as $required) {
	if (!str_contains($app, $required)) {
		$failures[] = 'Missing application binding ' . $required;
	}
}
foreach (['webpackChunkapp', 'fapiMemberAdmin', 'apiInternalAccessNonce', 'window.environmentData', 'fonts.googleapis.com', 'sourceURL=webpack'] as $obsolete) {
	if (str_contains($app, $obsolete)) {
		$failures[] = 'Obsolete application code ' . $obsolete;
	}
}

$divi = $read('src/Divi/scripts/builder-bundle.min.js');
if (!str_contains($divi, 'fapi_member_multi_select') || str_contains($divi, 'fmd_multi_select')) {
	$failures[] = 'The Divi builder bundle does not register the prefixed field.';
}
if (!str_contains($read('src/Divi/includes/FmDivi.php'), "'fapi-member-divi'")
	|| !str_contains($read('src/Divi5/FapiMemberDivi5.php'), "'fapi_member_divi5'")
	|| !str_contains($read('src/Divi5/builder.js'), 'window.fapi_member_divi5')
) {
	$failures[] = 'The Divi extension and configuration must use the plugin prefix.';
}

foreach (['block-extender', 'fapi-form-block'] as $block) {
	$source = 'multiple-blocks/includes/block-editor/blocks/' . $block . '/';
	$read($source . 'index.js');
	$metadata = json_decode($read($source . 'block.json'), true);
	if (($metadata['apiVersion'] ?? null) !== 3) {
		$failures[] = 'Expected Block API v3 for ' . $block;
	}
	$read('multiple-blocks/build/' . $block . '.asset.php');
	$script = $read('multiple-blocks/build/' . $block . '.js');
	if ($block === 'fapi-form-block' && !preg_match('/"?apiVersion"?\s*:\s*3\b/', $script)) {
		$failures[] = 'The form block bundle does not register API v3.';
	}
}

if ($failures !== []) {
	throw new RuntimeException(implode(PHP_EOL, $failures));
}

echo "Distribution ZIP checks passed.\n";
