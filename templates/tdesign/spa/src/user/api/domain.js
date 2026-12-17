import { apiRequest } from '@/shared/api/http'

const S = { silent: true }

// ============ 域名绑定 ============
/** 已绑定域名 + 子目录下拉 */
export function getDomainBindings() {
  return apiRequest('get', '/domains/bindings', {}, S)
}
/** 本节点可用的免费基础域名 */
export function getAvailableDomains() {
  return apiRequest('get', '/domains/available', {}, S)
}
/** 添加域名（domain=完整域名，path='/' 或子目录名） */
export function addDomain(domain, path) {
  return apiRequest('post', '/domains', { domain, path })
}
/** 修改域名前缀 */
export function renameDomain(domain, prefix, path, port) {
  return apiRequest('post', '/domains/rename', { domain, prefix, path, port })
}
/** 删除域名 */
export function deleteDomain(domain, path, port) {
  return apiRequest('delete', '/domains', { domain, path, port })
}

// ============ 我的 DNS 记录 ============
export function getMyDnsRecords() {
  return apiRequest('get', '/dns/records', {}, S)
}
/** 新增记录（domain/name/type/value/ttl） */
export function addDnsRecord(data) {
  return apiRequest('post', '/dns/records', data)
}
export function deleteDnsRecord(id) {
  return apiRequest('delete', `/dns/records/${encodeURIComponent(id)}`)
}
