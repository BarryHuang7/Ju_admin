<?php

declare(strict_types=1);

namespace App\Service\Api\Game;

use Hyperf\Di\Annotation\Inject;
use Hyperf\Redis\Redis;
use App\Service\WebSocketPushService;
use App\Service\UtilsService;
use App\Service\LoggerService;
use App\Constants\WebSocketCode;
use App\Constants\GobangCode;
use App\Exception\BusinessException;
use Throwable;

class GobangService
{
    #[Inject]
    protected Redis $redis;

    #[Inject]
    protected WebSocketPushService $webSocketPushService;

    #[Inject]
    protected UtilsService $utilsService;

    #[Inject]
    protected LoggerService $loggerService;

    /**
     * 路由分发处理
     * @param int $fd
     * @param int $memberId
     * @param string $memberName
     * @param array{
     *      action: string,
     *      room_number: int,
     *      row: int,
     *      col: int,
     *      admit_defeat_confirm: int
     * } $params
     * @return array
     */
    public function distributionHandle(int $fd, int $memberId, string $memberName, array $params): array
    {
        $result = array();

        if (!empty($params['action'])) {
            switch ($params['action']) {
                // 房间列表
                case 'room_list':
                    $result = $this->roomList();
                    break;
                // 创建房间
                case 'create_room':
                    $result = $this->createRoom($fd, $memberId, $memberName);
                    break;
                // 加入房间
                case 'join_room':
                    $result = $this->joinRoom($fd, $memberId, $memberName, $params);
                    break;
                // 退出房间
                case 'exit_room':
                    $result = $this->exitRoom($memberId);
                    break;
                // 准备
                case 'ready':
                    $result = $this->ready($memberId);
                    break;
                // 下棋落子
                case 'playing_chess':
                    $result = $this->playingChess($memberId, $params);
                    break;
                // 认输申请
                case 'application_of_surrender':
                    $result = $this->applicationOfSurrender($memberId);
                    break;
                // 认输确认
                case 'admit_defeat':
                    $result = $this->admitDefeat($memberId, $params);
                    break;
                default:
                    $result = $this->returnArray(WebSocketCode::CODE_WEBSOCKET_ERROR, [], WebSocketCode::TYPE_DEFAULT, '无效的操作类型');
            }
        }

        return $result;
    }

    /**
     * 统一返回格式
     * @param int $code
     * @param array $data
     * @param int $type
     * @param string $msg
     * @return array
     */
    private function returnArray(
        int $code = WebSocketCode::CODE_WEBSOCKET_ERROR,
        array $data = [],
        int $type = WebSocketCode::TYPE_DEFAULT,
        string $msg = ''
    ): array {
        return [
            'code' => $code,
            'data' => $data,
            'type' => $type,
            'msg' => $msg,
        ];
    }

    /**
     * 生成随机房间号
     * @return int
     */
    private function randomRoomNumber(): int
    {
        $chars = '0123456789';
        $code  = '';
        $max   = strlen($chars) - 1;

        for ($i = 0; $i < 6; $i++) {
            $code .= $chars[random_int(0, $max)];
        }

        $roomId = (int) $code;
        $added = $this->redis->sAdd(GobangCode::ALL_ROOM_LIST, $roomId);

        // 已存在，说明重复了
        if ($added === 0) {
            return $this->randomRoomNumber();
        }

        return $roomId;
    }

    /**
     * 通知房间内的所有玩家
     * @param array $players
     * @param int $code
     * @param array $data
     * @param int $type
     * @param string $msg
     * @param string $logMsg
     * @return void
     */
    private function notifyRoomPlayers(array $players, int $code, array $data, int $type, string $msg, string $logMsg): void
    {
        if (count($players) > 1) {
            foreach ($players as $playerId) {
                $this->webSocketPushService->pushToUser(
                    (int) $playerId,
                    $code,
                    $data,
                    $type,
                    $msg,
                    $logMsg
                );
            }
        }
    }

    /**
     * 获取玩家所在的房间号
     * @param int $memberId
     * @return int
     */
    private function getRoomNumber(int $memberId): int
    {
        $roomNumber = $this->redis->hGet(GobangCode::ROOM_LIST, (string) $memberId);

        if (empty($roomNumber)) {
            throw new BusinessException(400, '玩家不在房间内');
        }

        return (int) $roomNumber;
    }

    /**
     * 检查是否获胜
     * @param array $chessboard
     * @param int $r
     * @param int $c
     * @param int $color
     * @return bool
     */
    private function checkWin(array $chessboard, int $r, int $c, int $color): bool
    {
        // 四个方向的正向量
        $directions = [
            [0, 1],   // 横
            [1, 0],   // 纵
            [1, 1],   // 主对角线
            [1, -1],  // 副对角线
        ];

        $size = count($chessboard);

        foreach ($directions as [$dr, $dc]) {
            // 中心棋子本身
            $count = 1;

            // 正方向
            $count += $this->countDirection($chessboard, $r, $c, $dr, $dc, $color, $size);
            // 反方向
            $count += $this->countDirection($chessboard, $r, $c, -$dr, -$dc, $color, $size);

            if ($count >= 5) {
                return true;
            }
        }

        return false;
    }

    /**
     * 计算指定方向上的棋子数量
     * @param array $chessboard
     * @param int $r
     * @param int $c
     * @param int $dr
     * @param int $dc
     * @param int $color
     * @param int $size
     * @return int
     */
    private function countDirection(array $chessboard, int $r, int $c, int $dr, int $dc, int $color, int $size): int
    {
        $count = 0;
        $nr = $r + $dr;
        $nc = $c + $dc;

        while ($nr >= 1 && $nr < $size && $nc >= 1 && $nc < $size && $chessboard[$nr][$nc] === $color) {
            $count++;
            $nr += $dr;
            $nc += $dc;
        }

        return $count;
    }

    /**
     * 获取房间列表
     * @return array
     */
    public function roomList(): array
    {
        try {
            $data = array();
            $roomList = $this->redis->srandmember(GobangCode::ALL_ROOM_LIST, 5);

            if (count($roomList) > 0) {
                foreach ($roomList as $roomNumber) {
                    $roomInfoJson = $this->redis->get(GobangCode::ROOM_INFO . $roomNumber);

                    if ($roomInfoJson) {
                        $roomInfo = json_decode($roomInfoJson, true);

                        $data[] = [
                            'id' => $roomInfo['room_number'],
                            'name' => $roomInfo['room_name'],
                            'playerCount' => ($roomInfo['black_player'] ? 1 : 0) + ($roomInfo['white_player'] ? 1 : 0),
                            'maxPlayers' => 2,
                            'status' => $roomInfo['room_state'],
                        ];
                    }
                }
            }

            return $this->returnArray(
                WebSocketCode::CODE_WEBSOCKET_SUCCESS,
                ['room_list' => $data],
                WebSocketCode::TYPE_GOBANG_ALL_ROOM_LIST,
                'Success',
            );
        } catch (Throwable $e) {
            $this->loggerService->error('五子棋游戏-获取房间列表失败', [
                'error' => $e->getMessage(),
            ]);
            return $this->returnArray(WebSocketCode::CODE_SERVER_ERROR, [], WebSocketCode::TYPE_GOBANG_ALL_ROOM_LIST, '五子棋游戏获取房间列表失败，请稍后重试');
        }
    }

    /**
     * 重置房间信息
     */
    public function resetRoomInfo(int $roomNumber): void
    {
        $roomInfoJson = $this->redis->get(GobangCode::ROOM_INFO . $roomNumber);

        if ($roomInfoJson) {
            $roomInfo = json_decode($roomInfoJson, true);

            $roomInfo['black_player_ready'] = 0;
            $roomInfo['white_player_ready'] = 0;
            $roomInfo['room_state'] = GobangCode::ROOM_STATE_WAITING;
            $roomInfo['current_turn'] = 1;
            $roomInfo['number_of_rounds'] = 0;
            $roomInfo['chessboard'] = array_fill(0, 15, array_fill(0, 15, 0));
            $roomInfo['last_move_time'] = 0;
            $roomInfo['application_for_surrender'] = 0;
    
            $this->redis->set(GobangCode::ROOM_INFO . $roomNumber, json_encode($roomInfo), GobangCode::ROOM_TTL);
        }
    }

    /**
     * 创建房间
     * @param int $fd
     * @param int $memberId
     * @param string $memberName
     * @return array
     */
    public function createRoom(int $fd, int $memberId, string $memberName): array
    {
        try {
            $this->utilsService->acquireIdempotency(GobangCode::CREATE_ROOM_IDEMPOTENCY_KEY . $memberId, 5);

            $roomNumber = $this->redis->hGet(GobangCode::ROOM_LIST, (string) $memberId);

            if (empty($roomNumber)) {
                $roomNumber = $this->randomRoomNumber();
                $roomInfo = [
                    // 房间创建者
                    'creator' => $memberId,
                    // 房间号
                    'room_number' => $roomNumber,
                    // 房间名称
                    'room_name' => '[' . $memberName . ']的五子棋房间',
                    // 黑棋玩家
                    'black_player' => $memberId,
                    // 黑棋玩家的连接ID
                    'black_player_fd' => $fd,
                    // 黑棋玩家的昵称
                    'black_player_name' => $memberName,
                    // 黑棋玩家是否准备就绪, 未准备0, 已准备1
                    'black_player_ready' => 0,
                    // 白棋玩家
                    'white_player' => 0,
                    // 白棋玩家的连接ID
                    'white_player_fd' => 0,
                    // 白棋玩家的昵称
                    'white_player_name' => '',
                    // 白棋玩家是否准备就绪, 未准备0, 已准备1
                    'white_player_ready' => 0,
                    // 房间状态
                    'room_state' => GobangCode::ROOM_STATE_WAITING,
                    // 房间创建时间
                    'created_at' => time(),
                    // 当前回合玩家, 黑方1, 白方2
                    'current_turn' => 1,
                    // 回合数
                    'number_of_rounds' => 0,
                    // 棋盘 15x15, [[0,0,0,...], [0,0,0,...], ...]
                    'chessboard' => array_fill(0, 15, array_fill(0, 15, 0)),
                    // 最后落子时间, 时间戳
                    'last_move_time' => 0,
                    // 认输申请, 未申请0, 黑方已申请1, 白方已申请2
                    'application_for_surrender' => 0,
                ];

                $this->redis->set(GobangCode::ROOM_INFO . $roomNumber, json_encode($roomInfo), GobangCode::ROOM_TTL);
                $this->redis->hSet(GobangCode::ROOM_LIST, (string) $memberId, $roomNumber);

                $this->loggerService->wsinfo('五子棋游戏-房间创建', [
                    'member_id' => $memberId,
                    'room_number' => $roomNumber,
                ]);
            } else {
                $roomInfo = json_decode($this->redis->get(GobangCode::ROOM_INFO . $roomNumber), true);
            }

            return $this->returnArray(
                WebSocketCode::CODE_WEBSOCKET_SUCCESS,
                [
                    'room_number' => $roomNumber,
                    'room_info' => $roomInfo
                ],
                WebSocketCode::TYPE_GOBANG_CREATE_ROOM,
                '五子棋游戏房间创建成功'
            );
        } catch (BusinessException $e) {
            return $this->returnArray(WebSocketCode::CODE_WEBSOCKET_ERROR, [], WebSocketCode::TYPE_GOBANG_CREATE_ROOM, $e->getMessage());
        } catch (Throwable $e) {
            $this->loggerService->error('五子棋游戏-房间创建失败', [
                'member_id' => $memberId,
                'error' => $e->getMessage(),
            ]);
            return $this->returnArray(WebSocketCode::CODE_SERVER_ERROR, [], WebSocketCode::TYPE_GOBANG_CREATE_ROOM, '五子棋游戏房间创建失败，请稍后重试');
        }
    }

    /**
     * 加入房间
     * @param int $fd
     * @param int $memberId
     * @param string $memberName
     * @param array{room_number: int} $params
     * @return array
     */
    public function joinRoom(int $fd, int $memberId, string $memberName, array $params): array
    {
        try {
            $this->utilsService->acquireIdempotency(GobangCode::JOIN_ROOM_IDEMPOTENCY_KEY . $memberId, 5);

            if (empty($params['room_number'])) {
                throw new BusinessException(400, '房间号不能为空');
            }

            $roomNumber = $params['room_number'];
            $roomKey = GobangCode::ROOM_INFO . $roomNumber;
            $roomListKey = GobangCode::ROOM_LIST;
            $luaScript = <<<LUA
                -- KEYS[1] = roomKey
                -- KEYS[2] = roomListKey
                -- ARGV[1] = memberId
                -- ARGV[2] = memberName
                -- ARGV[3] = fd
                -- ARGV[4] = ttl
                -- ARGV[5] = roomNumber

                local roomJson = redis.call('GET', KEYS[1])
                if not roomJson then
                    return cjson.encode({code = 400, msg = '房间不存在或已过期'})
                end

                local room = cjson.decode(roomJson)

                -- 已存在白棋玩家且不是自己 -> 拒绝
                local wp = tonumber(room.white_player)
                if wp and wp ~= 0 and wp ~= tonumber(ARGV[1]) then
                    return cjson.encode({code = 400, msg = '房间已满'})
                end

                -- 已是白棋玩家（重复加入）-> 幂等返回成功，刷新 fd
                if wp and wp ~= 0 and wp == tonumber(ARGV[1]) then
                    room.white_player_fd = tonumber(ARGV[3])
                    room.white_player_name = ARGV[2]
                    redis.call('SET', KEYS[1], cjson.encode(room), 'EX', tonumber(ARGV[4]))
                    return cjson.encode({code = 200, msg = 'ok'})
                end

                -- 正常加入
                room.white_player = tonumber(ARGV[1])
                room.white_player_fd = tonumber(ARGV[3])
                room.white_player_name = ARGV[2]

                redis.call('SET', KEYS[1], cjson.encode(room), 'EX', tonumber(ARGV[4]))
                redis.call('HSET', KEYS[2], ARGV[1], ARGV[5])

                return cjson.encode({code = 200, msg = 'ok', room = room})
            LUA;

            $result = $this->redis->eval(
                $luaScript,
                [
                    $roomKey,
                    $roomListKey,
                    (string) $memberId,
                    $memberName,
                    (string) $fd,
                    (string) GobangCode::ROOM_TTL,
                    $roomNumber,
                ],
                // 前 2 个是 KEYS，其余是 ARGV
                2
            );

            $res = json_decode((string) $result, true);

            if ((int) $res['code'] !== 200) {
                throw new BusinessException((int) $res['code'], $res['msg']);
            }

            $roomInfo = $res['room'] ?? [];

            $this->loggerService->wsinfo('五子棋游戏-房间加入成功', [
                'member_id' => $memberId,
                'room_number' => $roomNumber,
            ]);

            return $this->returnArray(
                WebSocketCode::CODE_WEBSOCKET_SUCCESS,
                ['room_info' => $roomInfo],
                WebSocketCode::TYPE_GOBANG_JOIN_ROOM,
                '五子棋游戏房间加入成功'
            );
        } catch (BusinessException $e) {
            return $this->returnArray(WebSocketCode::CODE_WEBSOCKET_ERROR, [], WebSocketCode::TYPE_GOBANG_JOIN_ROOM, $e->getMessage());
        } catch (Throwable $e) {
            $this->loggerService->error('五子棋游戏-房间加入失败', [
                'member_id' => $memberId,
                'params' => $params,
                'error' => $e->getMessage(),
            ]);
            return $this->returnArray(WebSocketCode::CODE_SERVER_ERROR, [], WebSocketCode::TYPE_GOBANG_JOIN_ROOM, '五子棋游戏房间加入失败，请稍后重试');
        }
    }

    /**
     * 退出房间
     * @param int $memberId
     * @return array
     */
    public function exitRoom(int $memberId): array
    {
        try {
            $roomNumber = $this->getRoomNumber($memberId);
            $roomKey = GobangCode::ROOM_INFO . $roomNumber;
            $roomListKey = GobangCode::ROOM_LIST;
            $allRoomListKey = GobangCode::ALL_ROOM_LIST;
            $luaScript = <<<LUA
                -- KEYS[1] = roomKey
                -- KEYS[2] = roomListKey
                -- KEYS[3] = allRoomListKey
                -- ARGV[1] = memberId
                -- ARGV[2] = ttl
                -- ARGV[3] = roomNumber

                local roomJson = redis.call('GET', KEYS[1])
                if not roomJson then
                    return cjson.encode({code = 400, msg = '房间不存在或已过期'})
                end

                local room = cjson.decode(roomJson)
                local isWhite = (room.white_player == tonumber(ARGV[1]))
                local isBlack = (room.black_player == tonumber(ARGV[1]))

                if not (isWhite or isBlack) then
                    return cjson.encode({code = 400, msg = '该玩家不在房间内'})
                end

                if isWhite then
                    room.white_player = 0
                    room.white_player_fd = 0
                    room.white_player_name = ''

                    redis.call('SET', KEYS[1], cjson.encode(room), 'EX', tonumber(ARGV[2]))
                    redis.call('HDEL', KEYS[2], ARGV[1])

                    return cjson.encode({code = 200, isWhite = 1, hasWhite = 0})
                elseif isBlack then
                    local whiteId = room.white_player

                    redis.call('DEL', KEYS[1])
                    redis.call('HDEL', KEYS[2], ARGV[1])
                    if whiteId > 0 then redis.call('HDEL', KEYS[2], whiteId) end
                    redis.call('SREM', KEYS[3], ARGV[3])

                    return cjson.encode({code = 200, isWhite = 0, hasWhite = whiteId > 0 and 1 or 0, whiteId = whiteId})
                end
            LUA;

            $result = $this->redis->eval(
                $luaScript,
                [
                    $roomKey,
                    $roomListKey,
                    $allRoomListKey,
                    (string) $memberId,
                    (string) GobangCode::ROOM_TTL,
                    (string) $roomNumber,
                ],
                3
            );

            $res = json_decode((string) $result, true);

            if ((int) $res['code'] !== 200) {
                throw new BusinessException((int)$res['code'], $res['msg']);
            }

            $this->loggerService->wsinfo('五子棋游戏-房间退出', [
                'member_id' => $memberId,
                'room_number' => $roomNumber,
                'role' => $res['isWhite'] ? 'white' : 'black',
            ]);

            if (!$res['isWhite'] && !empty($res['hasWhite'])) {
                $whiteId = $res['whiteId'] ?? 0;

                if ($whiteId > 0) {
                    $this->webSocketPushService->pushToUser(
                        $whiteId,
                        WebSocketCode::CODE_WEBSOCKET_SUCCESS,
                        ['room_number' => $roomNumber],
                        WebSocketCode::TYPE_GOBANG_EXIT_ROOM,
                        '房间已关闭',
                        '通知白棋玩家房间已关闭'
                    );
                }
            }

            return $this->returnArray(WebSocketCode::CODE_WEBSOCKET_SUCCESS, ['room_number' => $roomNumber], WebSocketCode::TYPE_GOBANG_EXIT_ROOM, '五子棋游戏退出房间成功');
        } catch (BusinessException $e) {
            return $this->returnArray(WebSocketCode::CODE_WEBSOCKET_ERROR, [], WebSocketCode::TYPE_GOBANG_EXIT_ROOM, $e->getMessage());
        } catch (Throwable $e) {
            $this->loggerService->error('五子棋游戏-房间退出失败', [
                'member_id' => $memberId,
                'error' => $e->getMessage(),
            ]);
            return $this->returnArray(WebSocketCode::CODE_SERVER_ERROR, [], WebSocketCode::TYPE_GOBANG_EXIT_ROOM, '五子棋游戏房间退出失败，请稍后重试');
        }
    }

    /**
     * 准备
     * @param int $memberId
     * @return array
     */
    public function ready(int $memberId): array
    {
        try {
            $roomNumber = $this->getRoomNumber($memberId);
            $roomKey = GobangCode::ROOM_INFO . $roomNumber;
            $roomListKey = GobangCode::ROOM_LIST;
            $luaScript = <<<LUA
                -- KEYS[1] = roomKey
                -- KEYS[2] = roomListKey
                -- ARGV[1] = memberId
                -- ARGV[2] = ttl

                local roomJson = redis.call('GET', KEYS[1])
                if not roomJson then
                    return cjson.encode({code = 400, msg = '房间不存在或已过期'})
                end

                local room = cjson.decode(roomJson)
                local isWhite = (room.white_player == tonumber(ARGV[1]))
                local isBlack = (room.black_player == tonumber(ARGV[1]))

                if not (isWhite or isBlack) then
                    return cjson.encode({code = 400, msg = '该玩家不在房间内'})
                end

                if isWhite then
                    room.white_player_ready = 1
                else
                    room.black_player_ready = 1
                end

                if room.white_player_ready == 1 and room.black_player_ready == 1 then
                    room.room_state = 'playing'
                end

                redis.call('SET', KEYS[1], cjson.encode(room), 'EX', tonumber(ARGV[2]))
                return cjson.encode({code = 200, room_state = room.room_state})
            LUA;

            $result = $this->redis->eval(
                $luaScript,
                [
                    $roomKey,
                    $roomListKey,
                    (string) $memberId,
                    (string) GobangCode::ROOM_TTL,
                ],
                2
            );

            $res = json_decode((string) $result, true);

            if ((int) $res['code'] !== 200) {
                throw new BusinessException((int) $res['code'], $res['msg']);
            }

            $roomInfo = json_decode($this->redis->get($roomKey), true);

            if ($roomInfo) {
                $blackId = $roomInfo['black_player'] ?? 0;
                $whiteId = $roomInfo['white_player'] ?? 0;

                if ($blackId > 0 && $whiteId > 0) {
                    // 通知对方，本方已准备
                    if ($memberId === $blackId && $roomInfo['black_player_ready'] === 1) {
                        $this->webSocketPushService->pushToUser(
                            $whiteId,
                            WebSocketCode::CODE_WEBSOCKET_SUCCESS,
                            ['room_number' => $roomNumber],
                            WebSocketCode::TYPE_GOBANG_READY,
                            '黑方已准备',
                            '通知玩家黑方已准备'
                        );
                    } else if ($memberId === $whiteId && $roomInfo['white_player_ready'] === 1) {
                        $this->webSocketPushService->pushToUser(
                            $blackId,
                            WebSocketCode::CODE_WEBSOCKET_SUCCESS,
                            ['room_number' => $roomNumber],
                            WebSocketCode::TYPE_GOBANG_READY,
                            '白方已准备',
                            '通知玩家白方已准备'
                        );
                    }

                    // 双方都已准备，游戏开始
                    if ($res['room_state'] === GobangCode::ROOM_STATE_PLAYING) {
                        $this->notifyRoomPlayers(
                            [$blackId, $whiteId],
                            WebSocketCode::CODE_WEBSOCKET_SUCCESS,
                            ['room_number' => $roomNumber],
                            WebSocketCode::TYPE_GOBANG_START,
                            '游戏已开始',
                            '通知房间内所有玩家游戏开始'
                        );

                        $this->loggerService->wsinfo('五子棋游戏-开始', [
                            'member_id'   => $memberId,
                            'room_number' => $roomNumber,
                        ]);
                    }
                }
            }

            return $this->returnArray(WebSocketCode::CODE_WEBSOCKET_SUCCESS, [], WebSocketCode::TYPE_GOBANG_READY, '准备就绪');
        } catch (BusinessException $e) {
            return $this->returnArray(WebSocketCode::CODE_WEBSOCKET_ERROR, [], WebSocketCode::TYPE_GOBANG_READY, $e->getMessage());
        } catch (Throwable $e) {
            $this->loggerService->error('五子棋游戏-准备失败', [
                'member_id' => $memberId,
                'error' => $e->getMessage(),
            ]);
            return $this->returnArray(WebSocketCode::CODE_SERVER_ERROR, [], WebSocketCode::TYPE_GOBANG_READY, '五子棋游戏准备失败，请稍后重试');
        }
    }

    /**
     * 下棋落子
     * @param int $memberId
     * @param array{row: int, col: int} $params
     * @return array
     */
    public function playingChess(int $memberId, array $params): array
    {
        try {
            $this->utilsService->acquireIdempotency(GobangCode::PLAYING_CHESS_IDEMPOTENCY_KEY . $memberId, 1);

            if (!empty($params['row']) && !is_numeric($params['row'])) {
                throw new BusinessException(400, '行号必须为数字');
            }
            if (!empty($params['col']) && !is_numeric($params['col'])) {
                throw new BusinessException(400, '列号必须为数字');
            }

            $rowOriginal = (int) $params['row'];
            $colOriginal = (int) $params['col'];
            // 棋盘是 0-based 的，Lua 脚本中是 1-based 的，所以这里加 1
            $row = $rowOriginal + 1;
            $col = $colOriginal + 1;
            $roomNumber = $this->getRoomNumber($memberId);
            $roomKey = GobangCode::ROOM_INFO . $roomNumber;
            $luaScript = <<<LUA
                -- KEYS[1] = roomKey
                -- ARGV[1] = memberId, ARGV[2] = row, ARGV[3] = col, ARGV[4] = ttl, ARGV[5] = last_move_time, ARGV[6] = chessboardLength

                local roomJson = redis.call('GET', KEYS[1])
                if not roomJson then return cjson.encode({code = 404, msg = '房间不存在'}) end

                local room = cjson.decode(roomJson)

                -- 判断当前玩家颜色与轮次
                local color
                if tonumber(room.black_player) == tonumber(ARGV[1]) then color = 1
                elseif tonumber(room.white_player) == tonumber(ARGV[1]) then color = 2
                else return cjson.encode({code = 400, msg = '不在房间'}) end

                if tonumber(room.current_turn) ~= color then
                    return cjson.encode({code = 400, msg = '还没轮到你'})
                end

                local r, c = tonumber(ARGV[2]), tonumber(ARGV[3])
                local size = tonumber(ARGV[6])

                -- cjson 解码后 chessboard 是 1-based 的 table, 注意索引
                if r < 1 or r > size or c < 1 or c > size then
                    return cjson.encode({code = 400, msg = '坐标越界'})
                end

                if room.chessboard[r][c] ~= 0 then
                    return cjson.encode({code = 400, msg = '该位置已有棋子'})
                end

                room.chessboard[r][c] = color
                room.current_turn = (color == 1) and 2 or 1
                room.last_move_time = tonumber(ARGV[5])
                room.number_of_rounds = tonumber(room.number_of_rounds) + 1

                redis.call('SET', KEYS[1], cjson.encode(room), 'EX', tonumber(ARGV[4]))
                return cjson.encode({
                    code = 200,
                    msg = 'ok',
                    chessboard = room.chessboard,
                    color = color,
                    black_player = room.black_player,
                    white_player = room.white_player,
                })
            LUA;

            $result = $this->redis->eval(
                $luaScript,
                [
                    $roomKey,
                    (string) $memberId,
                    (string) $row,
                    (string) $col,
                    (string) GobangCode::ROOM_TTL,
                    (string) time(),
                    (string) 15,
                ],
                1
            );

            $res = json_decode((string) $result, true);

            if ((int) $res['code'] !== 200) {
                throw new BusinessException((int) $res['code'], $res['msg']);
            }

            $this->loggerService->wsinfo('五子棋游戏-下棋落子', [
                'member_id'   => $memberId,
                'room_number' => $roomNumber,
                'params' => $params,
            ]);

            // 棋盘
            $chessboard = $res['chessboard'];
            // 当前回合玩家颜色, 黑方1, 白方2
            $color = (int) $res['color'];
            $win = $this->checkWin($chessboard, $rowOriginal, $colOriginal, $color);
            $blackId = (int) $res['black_player'];
            $whiteId = (int) $res['white_player'];

            if ($win) {
                $this->resetRoomInfo($roomNumber);

                $winNotice = ($color === 1 ? '黑' : '白') . '方胜利！';

                $this->notifyRoomPlayers(
                    [$blackId, $whiteId],
                    WebSocketCode::CODE_WEBSOCKET_SUCCESS,
                    [
                        'over' => 1,
                        'winner_color' => $color,
                        'winner_member' => $memberId,
                    ],
                    WebSocketCode::TYPE_GOBANG_VICTORY,
                    '游戏结束！' . $winNotice,
                    '通知房间内所有玩家游戏结束'
                );

                $this->loggerService->wsinfo('五子棋游戏-结束-' . $winNotice, [
                    'member_id'   => $memberId,
                    'room_number' => $roomNumber,
                    'chessboard' => $chessboard,
                    'winner_color' => $color,
                    'winner_member' => $memberId,
                ]);
            }

            $this->webSocketPushService->pushToUser(
                $memberId === $blackId ? $whiteId : $blackId,
                WebSocketCode::CODE_WEBSOCKET_SUCCESS,
                [
                    'over' => 0,
                    'row' => $rowOriginal,
                    'col' => $colOriginal,
                    'color' => $color,
                ],
                WebSocketCode::TYPE_GOBANG_PLAYING_CHESS,
                '落子成功'
            );

            return $this->returnArray(
                WebSocketCode::CODE_WEBSOCKET_SUCCESS,
                [
                    'over' => 0,
                    'row' => $rowOriginal,
                    'col' => $colOriginal,
                    'color' => $color,
                ],
                WebSocketCode::TYPE_GOBANG_PLAYING_CHESS,
                '落子成功'
            );
        } catch (BusinessException $e) {
            return $this->returnArray(WebSocketCode::CODE_WEBSOCKET_ERROR, [], WebSocketCode::TYPE_GOBANG_PLAYING_CHESS, $e->getMessage());
        } catch (Throwable $e) {
            $this->loggerService->error('五子棋游戏-下棋落子失败', [
                'member_id' => $memberId,
                'params' => $params,
                'error' => $e->getMessage(),
            ]);
            return $this->returnArray(WebSocketCode::CODE_SERVER_ERROR, [], WebSocketCode::TYPE_GOBANG_PLAYING_CHESS, '五子棋游戏下棋落子失败，请稍后重试');
        }
    }

    /**
     * 认输申请
     * @param int $memberId
     * @return array
     */
    public function applicationOfSurrender(int $memberId): array
    {
        try {
            $this->utilsService->acquireIdempotency(GobangCode::APPLICATION_OF_SURRENDER_IDEMPOTENCY_KEY . $memberId, 10);

            $roomNumber = $this->getRoomNumber($memberId);

            $roomKey = GobangCode::ROOM_INFO . $roomNumber;
            $luaScript = <<<LUA
                -- KEYS[1] = roomKey
                -- ARGV[1] = memberId, ARGV[2] = ttl

                local roomJson = redis.call('GET', KEYS[1])
                if not roomJson then return cjson.encode({code = 404, msg = '房间不存在'}) end

                local room = cjson.decode(roomJson)

                if tonumber(room.application_for_surrender) ~= 0 then
                    return cjson.encode({code = 400, msg = '已有玩家申请认输'})
                end

                if tonumber(room.application_for_surrender) == tonumber(ARGV[1]) then
                    return cjson.encode({code = 400, msg = '已申请认输，等待对方确认'})
                end

                local white_player = room.white_player
                local black_player = room.black_player

                room.application_for_surrender = tonumber(ARGV[1])

                redis.call('SET', KEYS[1], cjson.encode(room), 'EX', tonumber(ARGV[2]))
                return cjson.encode({
                    code = 200,
                    msg = 'ok',
                    black_player = room.black_player,
                    white_player = room.white_player
                })
            LUA;

            $result = $this->redis->eval(
                $luaScript,
                [
                    $roomKey,
                    (string) $memberId,
                    (string) GobangCode::ROOM_TTL,
                ],
                1
            );

            $res = json_decode((string) $result, true);

            if ((int) $res['code'] !== 200) {
                throw new BusinessException((int) $res['code'], $res['msg']);
            }

            $this->loggerService->wsinfo('五子棋游戏-认输申请', [
                'member_id'   => $memberId,
                'room_number' => $roomNumber,
            ]);

            $blackId = (int) $res['black_player'];
            $whiteId = (int) $res['white_player'];

            $this->webSocketPushService->pushToUser(
                $memberId === $blackId ? $whiteId : $blackId,
                WebSocketCode::CODE_WEBSOCKET_SUCCESS,
                [
                    'applicant' => $memberId,
                ],
                WebSocketCode::TYPE_GOBANG_APPLICATION_OF_SURRENDER,
                '对方申请认输，请确认是否接受',
                '通知对方玩家认输申请'
            );

            return $this->returnArray(WebSocketCode::CODE_WEBSOCKET_SUCCESS, [], WebSocketCode::TYPE_GOBANG_APPLICATION_OF_SURRENDER, '认输申请成功');
        } catch (BusinessException $e) {
            return $this->returnArray(WebSocketCode::CODE_WEBSOCKET_ERROR, [], WebSocketCode::TYPE_GOBANG_APPLICATION_OF_SURRENDER, $e->getMessage());
        } catch (Throwable $e) {
            $this->loggerService->error('五子棋游戏-认输申请失败', [
                'member_id' => $memberId,
                'error' => $e->getMessage(),
            ]);
            return $this->returnArray(WebSocketCode::CODE_SERVER_ERROR, [], WebSocketCode::TYPE_GOBANG_APPLICATION_OF_SURRENDER, '五子棋游戏-认输申请失败，请稍后重试');
        }
    }

    /**
     * 认输确认
     * @param int $memberId
     * @param array{admit_defeat_confirm: int} $params
     * @return array
     */
    public function admitDefeat(int $memberId, array $params): array
    {
        try {
            $this->utilsService->acquireIdempotency(GobangCode::APPLICATION_OF_SURRENDER_IDEMPOTENCY_KEY . $memberId, 5);

            if (!empty($params['admit_defeat_confirm']) && !is_numeric($params['admit_defeat_confirm'])) {
                throw new BusinessException(400, '认输确认参数缺少或格式错误');
            }

            $admitDefeatConfirm = (int) $params['admit_defeat_confirm'];
            $roomNumber = $this->getRoomNumber($memberId);
            $roomKey = GobangCode::ROOM_INFO . $roomNumber;
            $roomListKey = GobangCode::ROOM_LIST;
            $luaScript = <<<LUA
                -- KEYS[1] = roomKey
                -- KEYS[2] = roomListKey
                -- ARGV[1] = memberId, ARGV[2] = admitDefeatConfirm, ARGV[3] = ttl, ARGV[4] = roomStateWaiting, ARGV[5] = chessboard

                local roomJson = redis.call('GET', KEYS[1])
                if not roomJson then return cjson.encode({code = 404, msg = '房间不存在'}) end

                local room = cjson.decode(roomJson)
                local isBlack = (room.black_player == tonumber(ARGV[1]))
                local opponent = isBlack and room.white_player or room.black_player

                if tonumber(room.application_for_surrender) == opponent then
                    if tonumber(ARGV[2]) == 1 then
                        return cjson.encode({
                            code = 200,
                            msg = '认输同意',
                            type = 1,
                            opponent = opponent,
                            chessboard = room.chessboard,
                            color = isBlack and 1 or 2
                        })
                    else
                        room.application_for_surrender = 0
                        redis.call('SET', KEYS[1], cjson.encode(room), 'EX', tonumber(ARGV[3]))
                        return cjson.encode({code = 200, msg = '认输拒绝', type = 0, opponent = opponent})
                    end
                end

                return cjson.encode({code = 400, msg = '认输确认数据非法'})
            LUA;

            $result = $this->redis->eval(
                $luaScript,
                [
                    $roomKey,
                    $roomListKey,
                    (string) $memberId,
                    (string) $admitDefeatConfirm,
                    (string) GobangCode::ROOM_TTL,
                    GobangCode::ROOM_STATE_WAITING,
                    array_fill(0, 15, array_fill(0, 15, 0)),
                ],
                2
            );

            $res = json_decode((string) $result, true);

            if ((int) $res['code'] !== 200) {
                throw new BusinessException((int) $res['code'], $res['msg']);
            }

            $confirmType = (int) $res['type'];
            $opponent = (int) $res['opponent'];

            if ($confirmType === 1) {
                $this->resetRoomInfo($roomNumber);

                $color = (int) $res['color'];
                $chessboard = $res['chessboard'];
                $winNotice = ($color === 1 ? '黑' : '白') . '方胜利！';

                $this->notifyRoomPlayers(
                    [$memberId, $opponent],
                    WebSocketCode::CODE_WEBSOCKET_SUCCESS,
                    [
                        'over' => 1,
                        'winner_color' => $color,
                        'winner_member' => $memberId,
                    ],
                    WebSocketCode::TYPE_GOBANG_ADMIT_DEFEAT,
                    ($color === 1 ? '白' : '黑') . '方认输！游戏结束！' . $winNotice,
                    '通知房间内所有玩家游戏结束'
                );

                $this->loggerService->wsinfo('五子棋游戏-认输结束-' . $winNotice, [
                    'member_id'   => $memberId,
                    'room_number' => $roomNumber,
                    'chessboard' => $chessboard,
                    'winner_color' => $color,
                    'winner_member' => $memberId,
                    'admit_defeat_member' => $opponent,
                ]);
            } else {
                $this->webSocketPushService->pushToUser(
                    $opponent,
                    WebSocketCode::CODE_WEBSOCKET_SUCCESS,
                    ['room_number' => $roomNumber],
                    WebSocketCode::TYPE_GOBANG_VICTORY_REFUSE,
                    $res['msg'],
                    '通知玩家认输被拒绝'
                );
            }

            return $this->returnArray(WebSocketCode::CODE_WEBSOCKET_SUCCESS, [], WebSocketCode::TYPE_GOBANG_ADMIT_DEFEAT, '认输确认成功');
        } catch (BusinessException $e) {
            return $this->returnArray(WebSocketCode::CODE_WEBSOCKET_ERROR, [], WebSocketCode::TYPE_GOBANG_ADMIT_DEFEAT, $e->getMessage());
        } catch (Throwable $e) {
            $this->loggerService->error('五子棋游戏-认输确认失败', [
                'member_id' => $memberId,
                'error' => $e->getMessage(),
            ]);
            return $this->returnArray(WebSocketCode::CODE_SERVER_ERROR, [], WebSocketCode::TYPE_GOBANG_ADMIT_DEFEAT, '五子棋游戏-认输确认失败，请稍后重试');
        }
    }
}