import { apiRequest } from '@/shared/api/http'

const S = { silent: true }

/**
 * Docker 管理（/v1/admin/docker/*）
 * 统一返回 {ok,message,data,raw}：data 为包络 data，列表为 {count,data}，选项为 {nodes,plans}
 * 全部调用静默（silent），由视图统一展示成功/失败提示，避免非 2xx 时重复弹窗
 */

const BASE = '/docker'

// ===== 节点 =====

/** 节点列表 */
export function listDockerNode() {
  return apiRequest('get', `${BASE}/nodes`, {}, S)
}

/** 添加节点 */
export function addDockerNode(data) {
  return apiRequest('post', `${BASE}/nodes`, data, S)
}

/** 编辑节点 */
export function editDockerNode(data) {
  return apiRequest('put', `${BASE}/nodes/${encodeURIComponent(data.id)}`, data, S)
}

/** 删除节点 */
export function delDockerNode(id) {
  return apiRequest('delete', `${BASE}/nodes/${encodeURIComponent(id)}`, {}, S)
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
  return apiRequest('post', `${BASE}/users`, data, S)
}

/** 编辑用户 */
export function editDockerUser(data) {
  return apiRequest('put', `${BASE}/users/${encodeURIComponent(data.id)}`, data, S)
}

/** 删除用户 */
export function delDockerUser(id) {
  return apiRequest('delete', `${BASE}/users/${encodeURIComponent(id)}`, {}, S)
}

/** 重置密码 */
export function resetDockerUser(id, password) {
  return apiRequest('post', `${BASE}/users/${encodeURIComponent(id)}/password`, { password }, S)
}

/** 暂停 / 恢复 */
export function setDockerUserStatus(id, paused) {
  return apiRequest('post', `${BASE}/users/${encodeURIComponent(id)}/${paused ? 'pause' : 'resume'}`, {}, S)
}

// ===== 套餐 =====

/** 套餐列表 */
export function listDockerPlan() {
  return apiRequest('get', `${BASE}/plans`, {}, S)
}

/** 添加套餐 */
export function addDockerPlan(data) {
  return apiRequest('post', `${BASE}/plans`, data, S)
}

/** 编辑套餐 */
export function editDockerPlan(data) {
  return apiRequest('put', `${BASE}/plans/${encodeURIComponent(data.id)}`, data, S)
}

/** 删除套餐 */
export function delDockerPlan(id) {
  return apiRequest('delete', `${BASE}/plans/${encodeURIComponent(id)}`, {}, S)
}

// ===== 选项（节点/套餐下拉，密钥字段不回传） =====
export function dockerOptions() {
  return apiRequest('get', `${BASE}/options`, {}, S)
}
