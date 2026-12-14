import { apiRequest } from '@/shared/api/http'

// ============ 监控任务 ============
/** 监控任务列表 */
export function listMonitorTasks() {
  return apiRequest('get', '/monitor/tasks', {}, { silent: true })
}
/** 保存监控任务 */
export function saveMonitorTask(data) {
  return apiRequest('post', '/monitor/tasks', data)
}
/** 删除监控任务 */
export function deleteMonitorTask(id) {
  return apiRequest('delete', `/monitor/tasks/${encodeURIComponent(id)}`, {})
}
/** 切换监控任务开关 */
export function toggleMonitorTask(id) {
  return apiRequest('post', `/monitor/tasks/${encodeURIComponent(id)}/toggle`, {})
}

// ============ 监控日志 ============
/** 监控日志列表 (id=任务ID, page, page_size) */
export function listMonitorLog(id = 0, page = 1, page_size = 20) {
  return apiRequest('get', '/monitor/logs', { id, page, page_size }, { silent: true })
}

// ============ 通知 ============
/** 通知列表 (page, page_size) */
export function listNoticeLog(page = 1, page_size = 15) {
  return apiRequest('get', '/notices', { page, page_size }, { silent: true })
}
/** 标记通知已读 (id=通知ID) */
export function markNoticeRead(id) {
  return apiRequest('post', '/notices/read', { id })
}
