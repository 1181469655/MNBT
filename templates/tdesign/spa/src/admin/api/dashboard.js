import { apiRequest } from '@/shared/api/http'

const S = { silent: true }

/** 检查更新 / 版本信息 */
export function checkUpdate() {
  return apiRequest('get', '/update/summary', {}, S)
}

/** 系统信息(仪表盘) */
export function systemInfo() {
  return apiRequest('get', '/dashboard/system-info', {}, S)
}

/** 系统更新 */
export function systemUpdate() {
  return apiRequest('post', '/update/run', {})
}

/** 重新检查更新（跳过服务端缓存，返回 GitHub Release 检查结果原始载荷） */
export function updaterCheck(force = 1) {
  return apiRequest('get', '/update/check', { force }, S)
}

/** 保存更新设置（GitHub / Gitee 仓库 / 下载策略 / 可选 Token） */
export function saveUpdaterConfig(data) {
  return apiRequest('post', '/update/config', data)
}

/** 更新进度（只读进度文件，未在更新时返回 has=0） */
export function updaterProgress() {
  return apiRequest('get', '/update/progress', {}, S)
}

/** 系统修复 */
export function systemRepair(xx, xe) {
  return apiRequest('post', '/repair', { xx, xe })
}
