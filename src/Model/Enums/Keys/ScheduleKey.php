<?php

namespace FapiMember\Model\Enums\Keys;

use FapiMember\Library\SmartEmailing\Types\Enum;

class ScheduleKey extends Enum
{
	const LEVEL_UNLOCK = 'fapi_member_level_unlock_update';

	public const LEGACY_LEVEL_UNLOCK = 'scheduled_level_unlock_update';

	public const EXPIRE_NOTIFICATION = 'fapi_member_expire_notification';

}
