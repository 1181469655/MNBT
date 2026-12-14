import { apiRequest } from '@/shared/api/http'

const S = { silent: true }
const BASE = '/orders'

/** 订单列表 */
export function listOrder(params) {
  return apiRequest('get', BASE, params, S)
}

/** 删除订单 */
export function deleteOrder(id) {
  return apiRequest('delete', `${BASE}/${encodeURIComponent(id)}`, {}, S)
}

/** 批量删除订单 */
export function deleteOrderBatch(idsz) {
  return apiRequest('delete', BASE, { idsz })
}
