<?php

declare(strict_types=1);

namespace App\Service;

use App\Constants\WebSocketCode;
use App\Service\LoggerService;
use App\Service\WebSocketService;
use Hyperf\Redis\Redis;
use Hyperf\Di\Annotation\Inject;
use Hyperf\WebSocketServer\Sender;
use Throwable;

class WebSocketPushService
{
    #[Inject]
    protected LoggerService $loggerService;

    #[Inject]
    protected Sender $sender;

    #[Inject]
    protected Redis $redis;

    /**
     * 推送消息给指定用户
     * @param int $memberId 会员id
     * @param int $code 响应码
     * @param array $data 数据
     * @param int $type 当前消息的类型
     * @param string $msg 消息
     * @param string $logMsg 日志消息
     * @return void
     */
    public function pushToUser(int $memberId, int $code, array $data, int $type, string $msg = '', string $logMsg = ''): void
    {
        try {
            $target = $this->redis->hGet(WebSocketCode::WEBSOCKET_USERS, (string) $memberId);
            $websocketMsg = '失败';

            if (!empty($target)) {
                $fd = WebSocketService::parseField((string) $target)['fd'];

                $this->sender->push($fd, json_encode([
                    'code' => $code,
                    'data' => $data,
                    'type' => $type,
                    'msg' => $msg,
                ]));
                $websocketMsg = '成功';
            }

            $this->loggerService->info($logMsg . '通知 WebSocket 推送' . $websocketMsg, [
                'member_id' => $memberId,
                'target' => $target,
                'data' => $data,
            ]);
        } catch (Throwable $e) {
            $this->loggerService->error($logMsg . '通知 WebSocket 推送异常', [
                'member_id' => $memberId,
                'data' => $data,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
