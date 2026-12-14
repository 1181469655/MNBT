import { apiRequest } from '@/shared/api/http'

export function userLogin(user, pass, captcha = {}) {
  return apiRequest('post', '/session', { user, pass, code: '', ...captcha })
}

export function userLogout() {
  return apiRequest('delete', '/session', {}, { silent: true })
}
