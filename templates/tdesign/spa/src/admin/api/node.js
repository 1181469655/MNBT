import { apiRequest } from '@/shared/api/http'

const S = { silent: true }
const BASE = '/nodes'

/** 节点列表 */
export function listNode(params) {
  return apiRequest('get', BASE, params, S)
}

/** 新增节点 */
export function addNode(data) {
  return apiRequest('post', BASE, data)
}

/** 删除节点 */
export function deleteNode(id) {
  return apiRequest('delete', `${BASE}/${encodeURIComponent(id)}`, {})
}

/** 启用/停用节点 */
export function setNodeStatus(id, enabled) {
  return apiRequest('post', `${BASE}/${encodeURIComponent(id)}/status`, { enabled: enabled ? 'true' : 'false' })
}

/** 获取节点配置 */
export function nodeConfig(id) {
  return apiRequest('get', `${BASE}/${encodeURIComponent(id)}/config`, {}, S)
}

/** 下发 Ping 任务 */
export function nodePing(id) {
  return apiRequest('post', `${BASE}/${encodeURIComponent(id)}/ping`, {})
}

/** 节点任务列表（ping / domain_scan） */
export function listNodeTask(params) {
  return apiRequest('get', `${BASE}/tasks`, params, S)
}

/** 节点统计 */
export function nodeStats() {
  return apiRequest('get', `${BASE}/stats`, {}, S)
}

/** 节点日志列表 */
export function nodeListLog(nodeId) {
  return apiRequest('get', `${BASE}/logs`, { node_id: nodeId }, S)
}

/** 节点日志内容 */
export function nodeLogContent(params) {
  return apiRequest('get', `${BASE}/logs/content`, params, S)
}
