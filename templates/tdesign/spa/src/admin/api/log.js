import { apiRequest } from '@/shared/api/http'

const S = { silent: true }
const BASE = '/logs'

/** 操作日志列表 */
export function listLog(params) {
  return apiRequest('get', BASE, params, S)
}

/** 删除日志 */
export function deleteLog(id) {
  return apiRequest('delete', `${BASE}/${encodeURIComponent(id)}`, {}, S)
}

/** 批量删除日志(接口接受逗号分隔 id) */
export function deleteLogBatch(idsz) {
  const ids = Array.isArray(idsz) ? idsz.join(',') : String(idsz)
  return apiRequest('delete', BASE, { ids }, S)
}

/** 清空日志 */
export function clearLog() {
  return apiRequest('delete', `${BASE}/all`, {}, S)
}
