<?php

declare(strict_types=1);

namespace App\Constants;

use Hyperf\Constants\AbstractConstants;
use Hyperf\Constants\Annotation\Constants;

#[Constants]
class GobangCode extends AbstractConstants
{
    /**
     * 创建房间幂等性
     */
    public const CREATE_ROOM_IDEMPOTENCY_KEY = 'idempotency:gobang:create_room:';

    /**
     * 加入房间幂等性
     */
    public const JOIN_ROOM_IDEMPOTENCY_KEY = 'idempotency:gobang:join_room:';

    /**
     * 下棋落子幂等性
     */
    public const PLAYING_CHESS_IDEMPOTENCY_KEY = 'idempotency:gobang:playing_chess:';

    /**
     * 认输申请幂等性
     */
    public const APPLICATION_OF_SURRENDER_IDEMPOTENCY_KEY = 'idempotency:gobang:application_of_surrender:';

    /**
     * 创建房间
     */
    public const ROOM_INFO = 'gobang:room_number:';

    /**
     * 房间过期时间
     */
    public const ROOM_TTL = 7200;

    /**
     * 房间列表
     */
    public const ROOM_LIST = 'gobang:room_list';

    /**
     * 所有房间列表
     */
    public const ALL_ROOM_LIST = 'gobang:all_room_list';

    /**
     * 房间状态：等待
     */
    public const ROOM_STATE_WAITING = 'waiting';

    /**
     * 房间状态：进行中
     */
    public const ROOM_STATE_PLAYING = 'playing';
}
