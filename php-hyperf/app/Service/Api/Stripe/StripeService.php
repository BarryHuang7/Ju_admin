<?php

declare(strict_types=1);

namespace App\Service\Api\Stripe;

use function Hyperf\Config\config;
use function Hyperf\AsyncQueue\dispatch;

use Throwable;
use Stripe\ApiRequestor;
use Stripe\StripeClient;
use Stripe\Checkout\Session;
use App\Model\Member;
use App\Model\StripeJson;
use App\Model\MemberOrderDetail;
use App\Constants\AuthCode;
use App\Constants\OrderCode;
use App\Constants\WebSocketCode;
use App\Service\UtilsService;
use App\Service\LoggerService;
use App\Service\Api\Notice\EmailService;
use App\Job\Api\OrderOverdueJob;
use App\Model\MemberOrderMaster;
use App\Exception\BusinessException;
use Hyperf\Amqp\Producer;
use Hyperf\DbConnection\Db;
use Hyperf\Di\Annotation\Inject;
use Hyperf\Redis\Redis;
use App\Service\Api\Stripe\CoroutineStripeHttpClient;
use App\Amqp\Producers\MemberOrderProducer;

class StripeService
{
    #[Inject]
    protected LoggerService $loggerService;

    #[Inject]
    protected UtilsService $utilsService;

    #[Inject]
    protected EmailService $emailService;

    #[Inject]
    protected Redis $redis;

    #[Inject]
    private Producer $producer;

    private ?StripeClient $client = null;
    private string $secretKey;

    public function __construct(CoroutineStripeHttpClient $httpClient)
    {
        // 全局设置一次即可，确保后续所有 Stripe 调用都走协程客户端
        ApiRequestor::setHttpClient($httpClient);

        $this->secretKey = config('stripe.secret_key', '');

        if (empty($this->secretKey)) {
            throw new \RuntimeException('Stripe secret key is not configured.');
        }

        $this->client = new StripeClient($this->secretKey);
    }

    public function getClient(): StripeClient
    {
        if ($this->client === null) {
            $this->client = new StripeClient($this->secretKey);
        }
        return $this->client;
    }

    /**
     * 创建stripe结账会话
     * @param int $memberId
     * @param string $orderNo
     * @param string $ip
     * @return Session
     */
    public function createCheckoutSession(int $memberId, string $orderNo, string $ip): Session
    {
        try {
            $this->utilsService->acquireIdempotency(AuthCode::MEMBER_STRIPE_IDEMPOTENCY_KEY . $ip, 5);

            $points = 100;
            $params = [
                'line_items' => [[
                    'price_data' => [
                        'currency' => 'usd',
                        'product_data' => [
                            'name' => '测试沙盒套餐',
                        ],
                        // 单位是分，2000 = $20.00
                        'unit_amount' => $points * 100,
                    ],
                    'quantity' => 1,
                ]],
                'mode' => 'payment',
                'success_url' => 'https://hjpl.cn/#/stripe/success?session_id={CHECKOUT_SESSION_ID}&order_no='.$orderNo,
                'cancel_url' => 'https://hjpl.cn/#/stripe/cancel?order_no='.$orderNo,
                // 过期时间30分钟
                'expires_at' => time() + 30 * 60,
                'metadata' => [
                    'order_no' => $orderNo,
                ],
                'payment_intent_data' => [
                    'metadata' => [
                        'order_no' => $orderNo,
                    ],
                ],
            ];

            $this->loggerService->info('Stripe创建结账会话: '.json_encode($params));

            $session = $this->getClient()->checkout->sessions->create($params);

            $this->loggerService->info('Stripe创建结账会话成功: '.json_encode($session));

            $stripeCheckoutId = $session->id;

            $message = new MemberOrderProducer([
                'memberId' => $memberId,
                'stripeCheckoutId' => $stripeCheckoutId,
                'changePoints' => $points,
                'price' => $points,
                'orderNo' => $orderNo,
                'stripeCheckoutUrl' => $session->url,
            ]);
            $this->producer->produce($message);

            StripeJson::create([
                'order_no' => $orderNo,
                'checkout_session_json' => $session,
            ]);

            $this->loggerService->info('积分订单已推送到RabbitMQ', [
                'member_id' => $memberId,
                'stripe_checkout_id' => $stripeCheckoutId,
                'change_points' => $points,
                'order_no' => $orderNo,
                'ip' => $ip,
            ]);

            return $session;
        } catch (BusinessException $e) {
            throw $e;
        } catch (Throwable $e) {
            $this->loggerService->error('Stripe创建结账会话失败', [
                'order_no' => $orderNo,
                'error' => $e->getMessage(),
            ]);
            throw new BusinessException(500, 'Stripe创建结账会话失败，请稍后重试');
        }
    }

    /**
     * 创建充值积分订单
     * @param int $memberId
     * @param string $stripeCheckoutId
     * @param float|string $changePoints 充值积分，恒为正数
     * @param string $orderNo
     * @param string $stripeCheckoutUrl
     * @param float|string $price 套餐支付金额（USD）
     * @return array
     */
    public function createRechargeOrder(int $memberId, string $stripeCheckoutId, float|string $changePoints, string $orderNo, string $stripeCheckoutUrl, float|string $price = '0.00'): array
    {
        if ((float) $changePoints <= 0) {
            throw new BusinessException(400, '充值积分必须大于0');
        }

        // 数据库字段为 decimal(12,2)，统一保留两位小数，避免浮点误差
        $changePoints = number_format((float) $changePoints, 2, '.', '');
        $price = number_format((float) $price, 2, '.', '');

        try {
            return Db::transaction(function () use ($memberId, $stripeCheckoutId, $changePoints, $orderNo, $stripeCheckoutUrl, $price) {
                $master = MemberOrderMaster::create([
                    'order_no' => $orderNo,
                    'member_id' => $memberId,
                    'payment_status' => OrderCode::PAYMENT_STATUS_PENDING,
                    'stripe_checkout_id' => $stripeCheckoutId,
                    'stripe_checkout_url' => $stripeCheckoutUrl,
                    'flag' => OrderCode::FLAG_INCREASE,
                    'change_points' => $changePoints,
                    'price' => $price,
                    'version' => 0,
                ]);

                $orderMasterId = $master->order_master_id;

                MemberOrderDetail::create([
                    'order_master_id' => $orderMasterId,
                    'member_id' => $memberId,
                    'status' => OrderCode::DETAIL_STATUS_NOT_ACTIVE,
                    'change_points' => $changePoints,
                    'version' => 0,
                ]);

                // 创建30分钟订单超时任务
                dispatch(new OrderOverdueJob($orderNo), 1800);

                return [
                    'order_master_id' => $orderMasterId,
                    'order_no' => $orderNo,
                    'member_id' => $memberId,
                    'change_points' => $changePoints,
                    'stripe_checkout_id' => $stripeCheckoutId,
                ];
            });
        } catch (BusinessException $e) {
            throw $e;
        } catch (Throwable $e) {
            $this->loggerService->error('创建积分订单失败', [
                'member_id' => $memberId,
                'stripe_checkout_id' => $stripeCheckoutId,
                'change_points' => $changePoints,
                'error' => $e->getMessage(),
            ]);
            throw new BusinessException(500, '创建积分订单失败，请稍后重试');
        }
    }

    /**
     * 监听还未支付的积分订单
     * @param string $orderNo
     * @return array
     */
    public function orderOverdue(string $orderNo): array
    {
        $recordArray = ['order_no' => $orderNo];

        if (empty($orderNo)) {
            $this->loggerService->error('积分订单超时检查缺少订单编号', $recordArray);
            return $recordArray + ['result' => 'missing_order_no'];
        }

        try {
            $master = MemberOrderMaster::select('payment_status', 'order_master_id', 'member_id', 'version')
                ->where('order_no', $orderNo)
                ->first();
            if ($master === null) {
                $this->loggerService->error('积分订单超时检查未找到订单', $recordArray);
                return $recordArray + ['result' => 'order_not_found'];
            }

            $paymentStatus = (int) $master->payment_status;
            $recordArray['order_master_id'] = $master->order_master_id;
            $recordArray['member_id'] = $master->member_id;
            $recordArray['payment_status'] = $paymentStatus;
            $recordArray['version'] = $master->version;

            // 只处理待支付的订单，其余状态（无需支付/已支付/支付失败）无需变更
            if ($paymentStatus !== OrderCode::PAYMENT_STATUS_PENDING) {
                $this->loggerService->info('积分订单超时检查跳过：订单状态非待支付', $recordArray);
                return $recordArray + ['result' => 'skipped'];
            }

            // 乐观锁：仅在「待支付」且版本号未变化时改为「支付超时」
            // 用 query(true) 让模型缓存构建器在更新后自动失效该订单缓存。
            $updated = MemberOrderMaster::query(true)
                ->where('order_master_id', $master->order_master_id)
                ->where('payment_status', OrderCode::PAYMENT_STATUS_PENDING)
                ->where('version', $master->version)
                ->update([
                    'payment_status' => OrderCode::PAYMENT_STATUS_TIMEOUT,
                    'version' => $master->version + 1,
                ]);

            if ($updated === 0) {
                // 版本号或状态已变化，说明支付回调等流程已处理过该订单，不重复操作
                $this->loggerService->warning('积分订单超时检查状态冲突，订单已被其他流程处理', $recordArray);
                return $recordArray + ['result' => 'version_conflict'];
            }

            $this->loggerService->info('积分订单超时检查成功：订单已置为支付超时', $recordArray);

            $member = Member::query()
                ->select('member_name')
                ->where('member_id', $master->member_id)
                ->first();

            if ($member === null) {
                $this->loggerService->warning('积分订单超时检查会员不存在', $recordArray);
                return $recordArray + ['result' => 'member_not_exist'];
            }

            return $recordArray + ['result' => 'timeout'];
        } catch (Throwable $e) {
            // 记日志后抛给队列重试（网络抖动等临时故障重试可恢复）
            $this->loggerService->error('积分订单超时检查异常', $recordArray + [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            throw $e;
        }
    }

    /**
     * 查询订单支付状态
     * @param string $orderNo 订单编号
     * @return array
     */
    public function getOrderStatus(string $orderNo): array
    {
        try {
            if (empty($orderNo)) {
                return [
                    'code' => WebSocketCode::CODE_WEBSOCKET_ERROR,
                    'data' => ['order_no' => $orderNo],
                    'type' => WebSocketCode::TYPE_ORDER_STATUS,
                    'msg' => '缺少订单编号',
                ];
            }

            $master = MemberOrderMaster::select('order_no', 'member_id', 'payment_status', 'change_points', 'stripe_checkout_url', 'created_at')
                ->where('order_no', $orderNo)
                ->first();

            if ($master === null) {
                $this->loggerService->warning('查询积分订单状态：订单不存在', ['order_no' => $orderNo]);
                return [
                    'code' => WebSocketCode::CODE_WEBSOCKET_ERROR,
                    'data' => ['order_no' => $orderNo],
                    'type' => WebSocketCode::TYPE_ORDER_STATUS,
                    'msg' => '订单不存在',
                ];
            }

            $paymentStatus = (int) $master->payment_status;

            return [
                'code' => WebSocketCode::CODE_WEBSOCKET_SUCCESS,
                'data' => [
                    'order_no' => $orderNo,
                    'payment_status' => $paymentStatus,
                    'change_points' => (string) $master->change_points,
                    'stripe_checkout_url' => (string) $master->stripe_checkout_url,
                    'created_at' => $master->created_at ? $master->created_at->toDateTimeString() : '',
                ],
                'type' => WebSocketCode::TYPE_ORDER_STATUS,
                'msg' => 'Success'
            ];
        } catch (Throwable $e) {
            $this->loggerService->error('查询积分订单状态失败', [
                'order_no' => $orderNo,
                'error' => $e->getMessage(),
            ]);
            return [
                'code' => WebSocketCode::CODE_SERVER_ERROR,
                'data' => ['order_no' => $orderNo],
                'type' => WebSocketCode::TYPE_ORDER_STATUS,
                'msg' => '查询订单状态失败，请稍后重试',
            ];
        }
    }
}
