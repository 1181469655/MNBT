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

/** 下发违禁词扫描 */
export function nodeForbiddenScan(data) {
  return apiRequest('post', `${BASE}/${encodeURIComponent(data.node_id)}/scan`, data)
}

/** 节点任务列表 */
export function listNodeTask(params) {
  return apiRequest('get', `${BASE}/tasks`, params, S)
}

/** 扫描记录列表 */
export function listForbiddenScan(params) {
  return apiRequest('get', `${BASE}/scans`, params, S)
}

/** 命中记录列表 */
export function listForbiddenMatch(params) {
  return apiRequest('get', `${BASE}/scan-matches`, params, S)
}

/** 节点统计 */
export function nodeStats() {
  return apiRequest('get', `${BASE}/stats`, {}, S)
}

/** 全局违禁词 */
export function getGlobalKeywords() {
  return apiRequest('get', `${BASE}/keywords`, {}, S)
}

/** 清理旧扫描 */
export function clearOldScans(days) {
  return apiRequest('delete', `${BASE}/scans`, { days })
}

/** 保存扫描配置 */
export function saveScanCfg(data) {
  return apiRequest('put', `${BASE}/scan-config`, data)
}

/** 节点日志列表 */
export function nodeListLog(nodeId) {
  return apiRequest('get', `${BASE}/logs`, { node_id: nodeId }, S)
}

/** 节点日志内容 */
export function nodeLogContent(params) {
  return apiRequest('get', `${BASE}/logs/content`, params, S)
}
