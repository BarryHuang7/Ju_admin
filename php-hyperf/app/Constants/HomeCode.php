<?php

declare(strict_types=1);

namespace App\Constants;

use Hyperf\Constants\AbstractConstants;
use Hyperf\Constants\Annotation\Constants;

#[Constants]
class HomeCode extends AbstractConstants
{
    /**
     * 访客记录
     */
    public const GUEST_RECORD = 'guest_record:';

    /**
     * 今日访客数
     */
    public const VISITOR_NUMBER = 'visitor_number:';

    /**
     * 过期时间
     */
    public const EXPIRY_TIME = 7200;
}
