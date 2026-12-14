import { apiRequest } from '@/shared/api/http'

/** 登录（验证码载荷：内置 {captchaVerification} / 插件 {captchaToken}） */
export function login(user, pass, captcha = {}) {
  return apiRequest('post', '/session', { user, pass, code: '', ...captcha })
}

/** 注销 */
export function logout() {
  return apiRequest('delete', '/session', {}, { silent: true })
}
