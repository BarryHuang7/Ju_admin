<?php

declare(strict_types=1);

use Hyperf\HttpServer\Router\Router;

/**
 * php bin/hyperf.php gen:controller 控制器名Controller
 * php bin/hyperf.php gen:model 数据表名
 */

// Router::addRoute(['GET', 'POST', 'HEAD'], '/', 'App\Controller\IndexController@index');

Router::addGroup('/api', function () {
    // 登录
    Router::post('/login', 'App\Controller\Api\Member\AuthController@login');
    // 获取验证码
    Router::get('/verification-code', 'App\Controller\Api\Member\AuthController@getVerificationCode');
    // 登出
    Router::post('/logout', 'App\Controller\Api\Member\AuthController@logout');
    // 创建Stripe结账会话
    Router::post('/create-checkout-session', 'App\Controller\Api\Stripe\StripeController@createCheckoutSession');
    // Stripe支付回调
    Router::post('/stripe/webhook', 'App\Controller\Api\WebHook\StripeController@handle');
    // 获取访客记录、今日访客数
    Router::get('/getIndexInfo', 'App\Controller\Api\Home\IndexController@getIndexInfo');
    // 发送测试邮箱
    Router::post('/sendEmail', 'App\Controller\Api\Member\AuthController@sendEmail');
});

Router::addServer('ws', function () {
    Router::get('/websocket', 'App\Controller\WS\WebSocketController');
});
