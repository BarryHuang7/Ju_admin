<?php

declare(strict_types=1);

namespace App\Service\Api\Member;

use function Hyperf\Config\config;

use App\Exception\BusinessException;
use App\Model\Member;
use App\Model\LoginInfo;
use App\Model\SendEmailInfo;
use App\Service\LoggerService;
use Hyperf\Di\Annotation\Inject;
use Hyperf\Redis\Redis;
use Ramsey\Uuid\Uuid;
use App\Service\UtilsService;
use App\Service\Api\Notice\EmailService;
use App\Constants\AuthCode;
use App\Constants\HomeCode;
use Throwable;

class AuthService
{
    #[Inject]
    protected Redis $redis;

    #[Inject]
    protected LoggerService $loggerService;
    
    #[Inject]
    protected UtilsService $utilsService;

    #[Inject]
    protected EmailService $emailService;

    /**
     * 登录
     * @param string $memberName
     * @param string $password
     * @param string $verifyCode
     * @param string $verifyCodeUUID
     * @param string $ip
     * @return array
     */
    public function login(
        string $memberName,
        string $password,
        string $verifyCode,
        string $verifyCodeUUID,
        string $ip
    ): array {
        try {
            if (empty($gaCode)) {
                if (empty($verifyCode) || empty($verifyCodeUUID)) {
                    throw new BusinessException(400, '验证码不能为空');
                }
    
                $redisVerifyCode = $this->redis->get(AuthCode::LOGIN_VERIFICATION_CODE . $verifyCodeUUID);
                if (!$redisVerifyCode || strtolower($redisVerifyCode) !== strtolower($verifyCode)) {
                    throw new BusinessException(400, '验证码已过期或无效');
                }
            }

            $memberName = trim($memberName);

            $member = Member::query()
                ->select('member_id', 'member_name', 'password', 'points')
                ->where('member_name', $memberName)
                ->first();

            // 用户不存在或密码错误
            if (!$member || !password_verify($password, $member->password)) {
                throw new BusinessException(401, '用户名或密码错误或已封禁');
            }

            $memberId = $member->member_id;
            $memberName = $member->member_name;
            $memberArray = [
                'member_id' => $memberId,
                'member_name' => $memberName,
                'points' => $member->points,
            ];

            $this->utilsService->acquireIdempotency(AuthCode::MEMBER_LOGIN_IDEMPOTENCY_KEY . $memberId, 3);

            $currentTokenKey = AuthCode::MEMBER_CURRENT_TOKEN . $memberId;
            $isToken = $this->redis->get($currentTokenKey);

            if ($isToken) {
                $this->loggerService->info('用户重复登录', $memberArray + ['token' => $isToken]);

                return [
                    'code' => 200,
                    'status' => 200,
                    'data' => [
                        'token' => $isToken,
                        'expires_in' => $this->redis->ttl(AuthCode::MEMBER_LOGIN_KEY . $isToken),
                        'member' => $memberArray,
                    ],
                    'msg' => '已登录',
                ];
            }

            $token = $this->utilsService->getToken($memberId, $memberName, AuthCode::MEMBER_JWT_SECRET, AuthCode::MEMBER_TOKEN_TTL);
            $bearerToken = 'Bearer ' . $token;

            // 保存到 Redis，2 小时过期
            $memberInfo = json_encode([
                'member_id' => $memberId,
                'member_name' => $memberName,
            ], JSON_UNESCAPED_UNICODE);

            $this->redis->set(AuthCode::MEMBER_LOGIN_KEY . $bearerToken, $memberInfo, AuthCode::MEMBER_TOKEN_TTL);
            $this->redis->del(AuthCode::LOGIN_VERIFICATION_CODE . $verifyCodeUUID);
            if (!$isToken) {
                $this->redis->set($currentTokenKey, $bearerToken, AuthCode::MEMBER_TOKEN_TTL);
            }

            $this->loggerService->info('用户登录成功', $memberArray);

            LoginInfo::insert([
                'member_id' => $memberId,
                'member_name' => $memberName,
                'ip' => $ip,
                'date' => date('Y-m-d')
            ]);

            if ((int) $memberId != 1) {
                $this->redis->del(HomeCode::GUEST_RECORD);
                $this->redis->del(HomeCode::VISITOR_NUMBER);
                $this->sendEmail([config('mail.visitor_address')], $ip, 2);
            }

            return [
                'code' => 200,
                'status' => 200,
                'data' => [
                    'token' => $bearerToken,
                    'expires_in' => AuthCode::MEMBER_TOKEN_TTL,
                    'member' => $memberArray,
                ],
                'msg' => '登录成功',
            ];
        } catch (BusinessException $e) {
            throw $e;
        } catch (Throwable $e) {
            $this->loggerService->error('用户登录失败', [
                'member_name' => $memberName,
                'error' => $e->getMessage(),
            ]);
            throw new BusinessException(500, '用户登录失败，请稍后重试');
        }
    }

    /**
     * 登出
     * @param int $memberId
     * @param string $bearerToken
     * @return array
     */
    public function logout(int $memberId, string $bearerToken): array
    {
        try {
            // 删除 Redis 中的 token
            $currentTokenKey = AuthCode::MEMBER_CURRENT_TOKEN . $memberId;
            if ($this->redis->get($currentTokenKey) === $bearerToken) {
                $this->redis->del($currentTokenKey);
            }
            $deleted = $this->redis->del(AuthCode::MEMBER_LOGIN_KEY . $bearerToken);

            if ($deleted === 0) {
                throw new BusinessException(400, '无效的 token 或已过期');
            }

            $this->loggerService->info('用户登出成功', [
                'token' => $bearerToken,
            ]);

            return [
                'code' => 200,
                'status' => 200,
                'data' => null,
                'msg' => '登出成功',
            ];
        } catch (BusinessException $e) {
            throw $e;
        } catch (Throwable $e) {
            $this->loggerService->error('用户登出失败', [
                'token' => $bearerToken,
                'error' => $e->getMessage(),
            ]);
            throw new BusinessException(500, '用户登出失败，请稍后重试');
        }
    }

    /**
     * 生成登录验证码
     * @param string $headerVerifyCode
     * @return array
     */
    public function getVerificationCode(string $headerVerifyCode): array
    {
        try {
            $uuid = '';
            $result = $this->utilsService->render();

            if ($headerVerifyCode) {
                $uuid = $headerVerifyCode;
            } else {
                $uuid = Uuid::uuid4()->toString();
            }

            if (!empty($result['key'])) {
                $this->redis->set(AuthCode::LOGIN_VERIFICATION_CODE . $uuid, $result['key'], AuthCode::MEMBER_VERIFICATION_CODE_TTL);

                return [
                    'code' => 200,
                    'status' => 200,
                    'data' => [
                        'uuid' => $uuid,
                        'img' => $result['img']
                    ],
                ];
            } else {
                throw new BusinessException(500, '验证码生成失败，请稍后重试');
            }
        } catch (BusinessException $e) {
            throw $e;
        } catch (Throwable $e) {
            $this->loggerService->error('获取验证码失败', [
                'error' => $e->getMessage(),
            ]);
            throw new BusinessException(500, '获取验证码失败，请稍后重试');
        }
    }

    /**
     * 发送邮箱
     * @param array $emails
     * @param string $ip
     * @param int $type
     * @return array
     */
    public function sendEmail(array $emails, string $ip, int $type = 1): array
    {
        try {
            $this->utilsService->acquireIdempotency(AuthCode::MEMBER_IDEMPOTENCY_KEY . $ip, 60);

            if (count($emails) > 5) {
                throw new BusinessException(400, '最大发送5个邮箱');
            }

            $subject = '新增访客';
            $recipient = 'Admin';
            $html = '访客+1 ip:' . $ip;

            if ($type === 1) {
                $subject = '测试邮箱';
                $recipient = 'Guest';
                $html = '你好 Guest!';
            }

            $records = [];

            foreach ($emails as $email) {
                $email = strtolower(trim($email));
    
                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    throw new BusinessException(400, '无效的邮箱地址');
                }

                $records[] = [
                    'email' => $email,
                    'ip' => $ip,
                ];

                $this->emailService->sendEmail($email, $recipient, $html, $subject);
            }

            if (!empty($records)) {
                SendEmailInfo::insert($records);
            }

            return [
                'code' => 200,
                'status' => 200,
                'data' => null,
                'msg' => '邮箱发送成功，请注意查收',
            ];
        } catch (BusinessException $e) {
            throw $e;
        } catch (Throwable $e) {
            $this->loggerService->error('发送邮箱失败', [
                'email' => $email,
                'error' => $e->getMessage(),
            ]);
            throw new BusinessException(500, '发送邮箱失败，请稍后重试');
        }
    }
}
