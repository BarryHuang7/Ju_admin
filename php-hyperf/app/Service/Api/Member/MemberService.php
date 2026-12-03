<?php

declare(strict_types=1);

namespace App\Service\Api\Member;

use App\Model\Member;
use App\Service\LoggerService;
use App\Constants\WebSocketCode;
use Hyperf\Di\Annotation\Inject;
use Throwable;

class MemberService
{
    #[Inject]
    protected LoggerService $loggerService;

    /**
     * 查询会员信息
     * @param int $memberId
     * @return array
     */
    public function getMemberInfo(int $memberId): array
    {
        try {
            $member = Member::query()
                ->select('member_id', 'member_name', 'points')
                ->where('member_id', $memberId)
                ->first()
                ->toArray();

            if (!$member) {
                return [
                    'code' => WebSocketCode::CODE_WEBSOCKET_ERROR,
                    'data' => [],
                    'type' => WebSocketCode::TYPE_MEMBER_INFO,
                    'msg' => '用户不存在',
                ];
            }

            return [
                'code' => WebSocketCode::CODE_WEBSOCKET_SUCCESS,
                'data' => $member,
                'type' => WebSocketCode::TYPE_MEMBER_INFO,
                'msg' => 'Success',
            ];
        } catch (Throwable $e) {
            $this->loggerService->error('查询会员信息失败', [
                'memberId' => $memberId,
                'error' => $e->getMessage(),
            ]);
            return [
                'code' => WebSocketCode::CODE_SERVER_ERROR,
                'data' => [],
                'type' => WebSocketCode::TYPE_MEMBER_INFO,
                'msg' => $e->getMessage(),
            ];
        }
    }
}
