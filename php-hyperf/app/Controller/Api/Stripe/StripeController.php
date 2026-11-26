<?php

declare(strict_types=1);

namespace App\Controller\Api\Stripe;

use Hyperf\Di\Annotation\Inject;
use App\Controller\AbstractController;
use App\Service\Api\Stripe\StripeService;
use Psr\Http\Message\ResponseInterface as PsrResponseInterface;
use App\Service\UtilsService;

class StripeController extends AbstractController
{
    #[Inject]
    protected StripeService $stripeService;

    #[Inject]
    protected UtilsService $utilsService;

    /**
     * 创建stripe结账会话
     */
    public function createCheckoutSession(): PsrResponseInterface
    {
        $memberId = $this->utilsService->getMemberId($this->request);
        $orderNo = $this->utilsService->generateNo();
        $ip = $this->utilsService->getClientRealIp($this->request);

        $session = $this->stripeService->createCheckoutSession($memberId, $orderNo, $ip);

        return $this->returnData([
            'code' => 200,
            'data' => [
                'stripe_checkout_id' => $session->id,
                'url' => $session->url,
                'order_no' => $orderNo,
            ],
            'msg' => '',
            'error' => '',
            'status' => 200,
        ]);
    }

    /**
     * 查询订单支付状态
     */
    public function getOrderStatus(string $orderNo): array
    {
        return $this->stripeService->getOrderStatus($orderNo);
    }
}
