<?php

declare(strict_types=1);

namespace App\Controller\Api\Member;

use App\Controller\AbstractController;
use App\Service\UtilsService;
use App\Service\Api\Member\AuthService;
use App\Validation\Api\LoginRequest;
use App\Validation\Api\SendEmailRequest;
use Hyperf\Di\Annotation\Inject;
use Psr\Http\Message\ResponseInterface as PsrResponseInterface;

class AuthController extends AbstractController
{
    #[Inject]
    protected AuthService $authService;

    #[Inject]
    protected UtilsService $utilsService;

    /**
     * 登录
     */
    public function login(LoginRequest $request): PsrResponseInterface
    {
        $memberName = $request->input('member_name');
        $password = $request->input('password');
        $verifyCode = $request->input('verify_code');
        $verifyCodeUUID = $this->request->header('VerifyCode', '');
        $ip = $this->utilsService->getClientRealIp($this->request);

        $result = $this->authService->login($memberName, $password, $verifyCode, $verifyCodeUUID, $ip);

        return $this->returnData($result);
    }

    /**
     * 登出
     */
    public function logout(): PsrResponseInterface
    {
        $bearerToken = $this->utilsService->getAuthorizationToken($this->request);
        $memberId = $this->utilsService->getMemberId($this->request);

        $result = $this->authService->logout($memberId, $bearerToken);

        return $this->returnData($result);
    }

    /**
     * 获取验证码
     */
    public function getVerificationCode(): PsrResponseInterface
    {
        $headerVerifyCode = $this->request->header('VerifyCode') ?: '';

        $result = $this->authService->getVerificationCode($headerVerifyCode);

        return $this->returnData($result);
    }

    /**
     * 发送测试邮箱
     */
    public function sendEmail(SendEmailRequest $request): PsrResponseInterface
    {
        $emails = $request->input('emails');
        $ip = $this->utilsService->getClientRealIp($this->request);

        $result = $this->authService->sendEmail($emails, $ip);

        return $this->returnData($result);
    }
}
