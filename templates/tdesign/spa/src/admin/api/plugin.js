import { apiRequest } from '@/shared/api/http'

const S = { silent: true }
const BASE = '/plugins'

/** 插件列表 */
export function listPlugin() {
  return apiRequest('get', BASE, {}, S)
}

/** 启用/禁用插件 */
export function setPluginEnabled(slug, enabled) {
  return apiRequest('post', `${BASE}/${encodeURIComponent(slug)}/enable`, {
    enabled: enabled ? 'true' : 'false',
  })
}

/** 安装插件 */
export function installPlugin(slug) {
  return apiRequest('post', `${BASE}/${encodeURIComponent(slug)}/install`, {})
}

/** 卸载插件 */
export function uninstallPlugin(slug) {
  return apiRequest('delete', `${BASE}/${encodeURIComponent(slug)}`, {})
}
