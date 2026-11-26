import { http, httpBlob, httpTwo, httpHyperf } from '@/utils/http/axios';

export interface BasicResponseModel<T = any> {
  data: T;
  code: number;
  message: string;
  result: T;
}

export interface BasicPageParams {
  pageNumber: number;
  pageSize: number;
  total: number;
}

/**
 * @description: 获取用户信息
 */
export function getUserInfo() {
  return http.request({
    url: '/admin_info',
    method: 'get',
  });
}

/**
 * @description: 用户登录
 */
export function login(params, headerVerifyCode) {
  return httpHyperf.request<BasicResponseModel>(
    {
      url: '/login',
      method: 'POST',
      params,
      headers: {
        VerifyCode: headerVerifyCode,
      },
    },
    {
      isTransformResponse: false,
    }
  );
}

/**
 * @description: 用户修改密码
 */
export function changePassword(params, uid) {
  return http.request(
    {
      url: `/user/u${uid}/changepw`,
      method: 'POST',
      params,
    },
    {
      isTransformResponse: false,
    }
  );
}

/**
 * @description: 用户登出
 */
export function logout() {
  return httpHyperf.request({
    url: '/logout',
    method: 'POST',
  });
}

/**
 * @description: 获取登录验证码
 */
export function getVerificationCode(headerVerifyCode) {
  return httpHyperf.request({
    url: '/verification-code',
    method: 'GET',
    headers: {
      VerifyCode: headerVerifyCode,
    },
  });
}
