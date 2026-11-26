<?php

declare(strict_types=1);

namespace App\Constants;

use Hyperf\Constants\AbstractConstants;
use Hyperf\Constants\Annotation\Constants;

#[Constants]
class OrderCode extends AbstractConstants
{
    /**
     * 支付状态：无需支付
     */
    public const PAYMENT_STATUS_NONE = 0;

    /**
     * 支付状态：待支付
     */
    public const PAYMENT_STATUS_PENDING = 1;

    /**
     * 支付状态：已支付完成
     */
    public const PAYMENT_STATUS_PAID = 2;

    /**
     * 支付状态：支付失败
     */
    public const PAYMENT_STATUS_FAILED = 3;

    /**
     * 支付状态：支付超时
     */
    public const PAYMENT_STATUS_TIMEOUT = 4;

    /**
     * 积分变动方向：减少
     */
    public const FLAG_DECREASE = 0;

    /**
     * 积分变动方向：新增
     */
    public const FLAG_INCREASE = 1;

    /**
     * 详情表积分状态：未激活
     */
    public const DETAIL_STATUS_NOT_ACTIVE = 0;

    /**
     * 详情表积分状态：激活
     */
    public const DETAIL_STATUS_ACTIVE = 1;

    /**
     * 详情表积分状态：已消耗完
     */
    public const DETAIL_STATUS_USED = 2;

    /**
     * 详情表积分状态：已过期
     */
    public const DETAIL_STATUS_EXPIRED = 3;
}
