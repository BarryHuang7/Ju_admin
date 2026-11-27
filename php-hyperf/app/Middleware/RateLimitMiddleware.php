<?php

declare(strict_types=1);

namespace App\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Hyperf\Redis\Redis;
use Hyperf\Di\Annotation\Inject;
use Hyperf\HttpServer\Contract\ResponseInterface as HttpResponse;
use App\Service\UtilsService;

class RateLimitMiddleware implements MiddlewareInterface
{
    #[Inject]
    protected UtilsService $utilsService;

    /**
     * 令牌限制数
     */
    private const LIMIT = 10;

    /**
     * 时间窗口（秒）
     */
    private const WINDOW = 1;

    public function __construct(protected HttpResponse $response, protected Redis $redis)
    {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $ip = $this->utilsService->getClientRealIp($request);

        // 按 IP + 当前秒（时间戳）作为 key，实现固定窗口
        $key = sprintf('rate:ip:%s:%d', $ip, time());

        // 原子性：INCR 后如果是第一次设置过期
        $current = $this->redis->incr($key);
        if ($current === 1) {
            // 过期时间稍微大于窗口，避免 key 永久存在
            $this->redis->expire($key, self::WINDOW + 1);
        }

        if ($current > self::LIMIT) {
            return $this->response->json([
                'code' => 429,
                'msg' => 'Too Many Requests'
            ])->withStatus(429);
        }

        return $handler->handle($request);
    }
}
