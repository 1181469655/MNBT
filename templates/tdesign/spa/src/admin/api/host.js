import { apiRequest } from '@/shared/api/http'

const S = { silent: true }
const BASE = '/hosts'

/** 主机列表 */
export function listHost(params) {
  return apiRequest('get', BASE, params, S)
}

/** 添加主机 */
export function addHost(data) {
  return apiRequest('post', BASE, data)
}

/** 修改主机 */
export function updateHost(data) {
  return apiRequest('put', `${BASE}/${encodeURIComponent(data.id)}`, data)
}

/** 删除主机 */
export function deleteHost(id) {
  return apiRequest('delete', `${BASE}/${encodeURIComponent(id)}`, {}, S)
}

/** 批量删除主机 */
export function deleteHostBatch(idsz) {
  return apiRequest('delete', BASE, { idsz })
}
