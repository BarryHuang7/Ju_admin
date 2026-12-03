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
     * 通知类型：默认
     */
    public const TYPE_DEFAULT = 0;
    
    /**
     * 响应类型：请求成功
     */
    public const CODE_WEBSOCKET_SUCCESS = 200;

    /**
     * 响应类型：请求错误
     */
    public const CODE_WEBSOCKET_ERROR = 400;

    /**
     * 响应类型：服务器错误
     */
    public const CODE_SERVER_ERROR = 500;

    /**
     * 通知类型：支付成功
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

    /**
     * 通知类型：五子棋-获取房间列表
     */
    public const TYPE_GOBANG_ALL_ROOM_LIST = 4;

    /**
     * 通知类型：五子棋-创建房间
     */
    public const TYPE_GOBANG_CREATE_ROOM = 5;

    /**
     * 通知类型：五子棋-加入房间
     */
    public const TYPE_GOBANG_JOIN_ROOM = 6;

    /**
     * 通知类型：五子棋-退出房间
     */
    public const TYPE_GOBANG_EXIT_ROOM = 7;

    /**
     * 通知类型：五子棋-准备
     */
    public const TYPE_GOBANG_READY = 8;

    /**
     * 通知类型：五子棋-开始
     */
    public const TYPE_GOBANG_START = 9;

    /**
     * 通知类型：五子棋-下棋落子
     */
    public const TYPE_GOBANG_PLAYING_CHESS = 10;

    /**
     * 通知类型：五子棋-认输申请
     */
    public const TYPE_GOBANG_APPLICATION_OF_SURRENDER = 11;

    /**
     * 通知类型：五子棋-认输同意
     */
    public const TYPE_GOBANG_ADMIT_DEFEAT = 12;

    /**
     * 通知类型：五子棋-胜利
     */
    public const TYPE_GOBANG_VICTORY = 13;

    /**
     * 通知类型：五子棋-认输拒绝
     */
    public const TYPE_GOBANG_VICTORY_REFUSE = 14;
}
