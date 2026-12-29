<?php

if (!defined('ABSPATH')) {
	exit;
}

if ( ! class_exists( 'ET_Builder_Element' ) ) {
	return;
}

// Load custom Divi Builder modules
foreach (glob(__DIR__ . '/modules/*/*.php') ?: [] as $fapiMemberModuleFile) {
	if (basename($fapiMemberModuleFile, '.php') === basename(dirname($fapiMemberModuleFile))) {
		require_once $fapiMemberModuleFile;
	}
}
