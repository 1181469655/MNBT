import { apiRequest } from '@/shared/api/http'

const S = { silent: true }

/**
 * 域名服务（/v1/admin/domain/*）
 * 列表统一为 {count,data}，选项为 {nodes,providers}；全部静默，由视图统一提示
 */

const BASE = '/domain'

// ===== 域名商品 =====

export function listDomainProduct() {
  return apiRequest('get', `${BASE}/products`, {}, S)
}

export function addDomainProduct(data) {
  return apiRequest('post', `${BASE}/products`, data, S)
}

export function editDomainProduct(data) {
  return apiRequest('put', `${BASE}/products/${encodeURIComponent(data.id)}`, data, S)
}

export function delDomainProduct(id) {
  return apiRequest('delete', `${BASE}/products/${encodeURIComponent(id)}`, {}, S)
}

/** 表单下拉：宝塔节点 / 已启用服务商 */
export function domainOptions() {
  return apiRequest('get', `${BASE}/options`, {}, S)
}

// ===== DNS 服务商 =====

export function listDnsProvider() {
  return apiRequest('get', `${BASE}/providers`, {}, S)
}

export function addDnsProvider(data) {
  return apiRequest('post', `${BASE}/providers`, data, S)
}

export function editDnsProvider(data) {
  return apiRequest('put', `${BASE}/providers/${encodeURIComponent(data.id)}`, data, S)
}

export function delDnsProvider(id) {
  return apiRequest('delete', `${BASE}/providers/${encodeURIComponent(id)}`, {}, S)
}

export function testDnsProvider(id) {
  return apiRequest('post', `${BASE}/providers/${encodeURIComponent(id)}/test`, {}, S)
}

// ===== DNS 记录 =====

export function listDnsRecord() {
  return apiRequest('get', `${BASE}/dns-records`, {}, S)
}

export function delDnsRecord(id) {
  return apiRequest('delete', `${BASE}/dns-records/${encodeURIComponent(id)}`, {}, S)
}
