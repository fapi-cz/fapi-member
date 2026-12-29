<?php

namespace FapiMember\Model\Enums\Keys;

use FapiMember\Library\SmartEmailing\Types\Enum;

class OptionKey extends Enum
{
	const SETTINGS = 'fapi_member_settings';

	const FAPI_MEMBER_VERSION = 'fapi_member_version';

	const API_USER = 'fapi_member_api_email';

	const API_KEY = 'fapi_member_api_key';

	const API_CREDENTIALS = 'fapi_member_api_credentials';

	const API_URL = 'fapi_member_api_url';

	const API_CHECKED = 'fapi_member_api_checked';

	const TOKEN = 'fapi_member_api_token';

	const MEMBERSHIP_KEYS = 'fapi_member_membership_keys';

	const IS_DEVELOPMENT = 'fapi_member_is_development';

	const LEGACY_OPTIONS_MIGRATED = 'fapi_member_legacy_options_migrated';

	const LEGACY_STATISTICS_TABLES = 'fapi_member_legacy_statistics_tables';

	const POST_TYPES = 'fapi_member_post_types';

	const LEVELS_ORDER = 'fapi_levels_order_new';

}
