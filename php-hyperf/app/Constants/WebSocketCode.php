<?php

declare(strict_types=1);

namespace App\Constants;

use Hyperf\Constants\AbstractConstants;
use Hyperf\Constants\Annotation\Constants;

#[Constants]
class WebSocketCode extends AbstractConstants
{
    /**
     * redis的用户fd key
     */
    public const WEBSOCKET_FDS = 'websocket:fds';

    /**
     * redis的用户id key
     */
    public const WEBSOCKET_USERS = 'websocket:users';

    /**
     * redis的在线用户 key
     */
    public const WEBSOCKET_ONLINE_USERS = 'websocket:onlineUsers';

    /**
     * 通知类型：支付成功 Payment successful
     */
    public const TYPE_PAYMENT_SUCCESSFUL = 1;

    /**
     * 通知类型：订单支付信息
     */
    public const TYPE_ORDER_STATUS = 2;

    /**
     * 通知类型：会员信息
     */
    public const TYPE_MEMBER_INFO = 3;
}
