import { apiRequest } from '@/shared/api/http'

const S = { silent: true }
const BASE = '/host-security'

/** 可检查域名 */
export function listHostsecDomains(params) {
  return apiRequest('get', `${BASE}/domains`, params, S)
}
/** 总览 */
export function hostsecStats() {
  return apiRequest('get', `${BASE}/stats`, {}, S)
}
/** 下发检查（domains: 域名数组或单个域名） */
export function runHostsecCheck(data) {
  return apiRequest('post', `${BASE}/checks`, data)
}
/** 检查记录 */
export function listHostsecChecks(params) {
  return apiRequest('get', `${BASE}/checks`, params, S)
}
/** 命中明细 */
export function listHostsecMatches(params) {
  return apiRequest('get', `${BASE}/matches`, params, S)
}
/** 清理旧记录 */
export function clearHostsecChecks(days) {
  return apiRequest('delete', `${BASE}/checks`, { days })
}
/** 复核命中 */
export function reviewHostsecMatch(id, reviewStatus) {
  return apiRequest('post', `${BASE}/matches/${encodeURIComponent(id)}/review`, { review_status: reviewStatus })
}

/** 词库 */
export function listHostsecWords(params) {
  return apiRequest('get', `${BASE}/words`, params, S)
}
export function hostsecWordStats() {
  return apiRequest('get', `${BASE}/words/stats`, {}, S)
}
export function addHostsecWord(data) {
  return apiRequest('post', `${BASE}/words`, data)
}
export function updateHostsecWord(id, data) {
  return apiRequest('put', `${BASE}/words/${encodeURIComponent(id)}`, data)
}
export function deleteHostsecWord(id) {
  return apiRequest('delete', `${BASE}/words/${encodeURIComponent(id)}`, {})
}
export function importHostsecWords(data) {
  return apiRequest('post', `${BASE}/words/import`, data)
}

/** 分级处置策略 */
export function listHostsecPolicies() {
  return apiRequest('get', `${BASE}/policies`, {}, S)
}
export function updateHostsecPolicy(level, data) {
  return apiRequest('put', `${BASE}/policies/${encodeURIComponent(level)}`, data)
}
/** 白名单 */
export function listHostsecWhitelist(params) {
  return apiRequest('get', `${BASE}/whitelist`, params, S)
}
export function addHostsecWhitelist(data) {
  return apiRequest('post', `${BASE}/whitelist`, data)
}
export function deleteHostsecWhitelist(id) {
  return apiRequest('delete', `${BASE}/whitelist/${encodeURIComponent(id)}`, {})
}
/** 处置审计与回滚 */
export function listHostsecActionLogs(params) {
  return apiRequest('get', `${BASE}/action-logs`, params, S)
}
export function rollbackHostsecAction(id) {
  return apiRequest('post', `${BASE}/action-logs/${encodeURIComponent(id)}/rollback`, {})
}
