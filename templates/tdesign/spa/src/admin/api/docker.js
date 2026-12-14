import { apiRequest } from '@/shared/api/http'

const S = { silent: true }

/**
 * Docker 管理（/v1/admin/docker/*）
 * 返回格式：{ code:0, msg, count, data }，data 为列表或节点/套餐选项
 */

const BASE = '/docker'

// ===== 节点 =====

/** 节点列表 */
export function listDockerNode() {
  return apiRequest('get', `${BASE}/nodes`, {}, S)
}

/** 添加节点 */
export function addDockerNode(data) {
  return apiRequest('post', `${BASE}/nodes`, data)
}

/** 编辑节点 */
export function editDockerNode(data) {
  return apiRequest('put', `${BASE}/nodes/${encodeURIComponent(data.id)}`, data)
}

/** 删除节点 */
export function delDockerNode(id) {
  return apiRequest('delete', `${BASE}/nodes/${encodeURIComponent(id)}`, {})
}

/** 节点 Docker 配置（检测安装状态） */
export function dockerNodeConfig(nodeId) {
  return apiRequest('get', `${BASE}/nodes/${encodeURIComponent(nodeId)}/config`, {}, S)
}

/** 节点容器列表 */
export function dockerNodeContainers(nodeId) {
  return apiRequest('get', `${BASE}/nodes/${encodeURIComponent(nodeId)}/containers`, {}, S)
}

// ===== 用户 =====

/** 用户列表（JOIN 节点名/套餐名） */
export function listDockerUser() {
  return apiRequest('get', `${BASE}/users`, {}, S)
}

/** 添加用户 */
export function addDockerUser(data) {
  return apiRequest('post', `${BASE}/users`, data)
}

/** 编辑用户 */
export function editDockerUser(data) {
  return apiRequest('put', `${BASE}/users/${encodeURIComponent(data.id)}`, data)
}

/** 删除用户 */
export function delDockerUser(id) {
  return apiRequest('delete', `${BASE}/users/${encodeURIComponent(id)}`, {})
}

/** 重置密码 */
export function resetDockerUser(id, password) {
  return apiRequest('post', `${BASE}/users/${encodeURIComponent(id)}/password`, { password })
}

/** 暂停 / 恢复 */
export function setDockerUserStatus(id, paused) {
  return apiRequest('post', `${BASE}/users/${encodeURIComponent(id)}/${paused ? 'pause' : 'resume'}`, {})
}

// ===== 套餐 =====

/** 套餐列表 */
export function listDockerPlan() {
  return apiRequest('get', `${BASE}/plans`, {}, S)
}

/** 添加套餐 */
export function addDockerPlan(data) {
  return apiRequest('post', `${BASE}/plans`, data)
}

/** 编辑套餐 */
export function editDockerPlan(data) {
  return apiRequest('put', `${BASE}/plans/${encodeURIComponent(data.id)}`, data)
}

/** 删除套餐 */
export function delDockerPlan(id) {
  return apiRequest('delete', `${BASE}/plans/${encodeURIComponent(id)}`, {})
}

// ===== 选项（节点/套餐下拉，密钥字段不回传） =====
export function dockerOptions() {
  return apiRequest('get', `${BASE}/options`, {}, S)
}
