<?php

declare(strict_types=1);

namespace App\Service\Api\Member;

use App\Exception\BusinessException;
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
                throw new BusinessException(401, '用户不存在');
            }

            return [
                'code' => 200,
                'type' => WebSocketCode::TYPE_MEMBER_INFO,
                'data' => $member,
                'msg' => 'Success',
            ];
        } catch (BusinessException $e) {
            throw $e;
        } catch (Throwable $e) {
            $this->loggerService->error('查询会员信息失败', [
                'memberId' => $memberId,
                'error' => $e->getMessage(),
            ]);
            throw new BusinessException(500, '查询会员信息失败，请稍后重试');
        }
    }
}
