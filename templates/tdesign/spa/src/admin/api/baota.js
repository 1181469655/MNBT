import { apiRequest } from '@/shared/api/http'

const S = { silent: true }
const BASE = '/bt-nodes'

/** 宝塔列表 */
export function listBaota(params) {
  return apiRequest('get', BASE, params, S)
}

/** 添加宝塔 */
export function addBaota(data) {
  return apiRequest('post', BASE, data)
}

/** 修改宝塔 */
export function updateBaota(data) {
  return apiRequest('put', `${BASE}/${encodeURIComponent(data.id)}`, data)
}

/** 删除宝塔 */
export function deleteBaota(id) {
  return apiRequest('delete', `${BASE}/${encodeURIComponent(id)}`, {}, S)
}

/** 获取单条宝塔数据 */
export function getBaota(id) {
  return apiRequest('get', `${BASE}/${encodeURIComponent(id)}`, {}, S)
}

/** 宝塔通信检测 */
export function checkBaotaConnect(btid) {
  return apiRequest('get', `${BASE}/${encodeURIComponent(btid)}/status`, {}, S)
}

/** 连接检测（支持未保存的表单参数） */
export function probeBaotaConnect(data) {
  return apiRequest('post', `${BASE}/check`, data, S)
}

/** 检测宝塔已安装 PHP 版本（支持未保存的表单参数或已存节点 ID） */
export function probeBaotaPhpVersions(data) {
  return apiRequest('post', `${BASE}/php-versions/probe`, data, S)
}

/** 节点 PHP 版本列表 */
export function listNodePhp(btdh) {
  return apiRequest('get', `${BASE}/php-versions`, { btdh }, S)
}

/** 自动检测节点 PHP */
export function autoDetectNodePhp(btdh) {
  return apiRequest('post', `${BASE}/php-versions/auto-detect`, { btdh })
}

/** 设置节点默认 PHP */
export function setNodePhp(btdh, version) {
  return apiRequest('post', `${BASE}/php-versions`, { btdh, version })
}
