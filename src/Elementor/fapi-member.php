<?php

use FapiMember\Elementor\Category\CategoryRegister;
use FapiMember\Elementor\Filters\ContentProtector;
use FapiMember\Elementor\Widgets\FapiFormWidget;
use FapiMember\Elementor\WidgetSettingsExtender\WidgetsSettingsExtender;

if (!defined('ABSPATH')) {
	return; // Exit if accessed directly.
}

add_action(
	'elementor/widgets/register',
	function ( $widgetsManager ) {
		$widgetsManager->register(new FapiFormWidget());
	}
);

CategoryRegister::register();
WidgetsSettingsExtender::register();
ContentProtector::register();
