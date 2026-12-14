import { apiRequest } from '@/shared/api/http'

// ============ 计划任务（虚拟主机） ============
const BASE = '/site/crontabs'

/** 任务列表 */
export function listCronTasks() {
  return apiRequest('get', BASE, {}, { silent: true })
}
/** 新建任务 */
export function addCronTask(data) {
  return apiRequest('post', BASE, data)
}
/** 编辑任务：仅名称与周期，类型/目标服务端锁定 */
export function editCronTask(data) {
  return apiRequest('put', `${BASE}/${encodeURIComponent(data.id)}`, data)
}
/** 删除任务 */
export function deleteCronTask(id) {
  return apiRequest('delete', `${BASE}/${encodeURIComponent(id)}`, {})
}
/** 启用/暂停 (status: '1'|'0') */
export function toggleCronTask(id, status) {
  return apiRequest('post', `${BASE}/${encodeURIComponent(id)}/toggle`, { status })
}
/** 立即执行一次 */
export function execCronTask(id) {
  return apiRequest('post', `${BASE}/${encodeURIComponent(id)}/run`, {})
}
/** 执行日志 */
export function cronTaskLogs(id) {
  return apiRequest('get', `${BASE}/${encodeURIComponent(id)}/logs`, {}, { silent: true })
}
