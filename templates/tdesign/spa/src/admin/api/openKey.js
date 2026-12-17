import { apiRequest } from '@/shared/api/http'

const S = { silent: true }
const BASE = '/open-keys'

/** 开放密钥列表（不返回 secret） */
export function listOpenKeys() {
  return apiRequest('get', BASE, {}, S)
}

/** 创建开放密钥（仅本次响应返回一次性 secret） */
export function createOpenKey(data) {
  return apiRequest('post', BASE, data)
}

/** 修改名称 / 启停 */
export function updateOpenKey(id, data) {
  return apiRequest('put', `${BASE}/${encodeURIComponent(id)}`, data)
}

/** 轮换 secret（旧 secret 立即失效，仅本次响应返回新 secret） */
export function rotateOpenKey(id) {
  return apiRequest('post', `${BASE}/${encodeURIComponent(id)}/rotate`, {}, S)
}

/** 删除密钥 */
export function deleteOpenKey(id) {
  return apiRequest('delete', `${BASE}/${encodeURIComponent(id)}`, {}, S)
}
