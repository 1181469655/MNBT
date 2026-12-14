import { apiRequest } from '@/shared/api/http'

/**
 * 获取用户端首页配置（公告、空间、PHP版本、FTP/SQL信息等）
 * 统一包络 {success, code, msg, data, meta}，data 含 gg/web/sql/lls/php/config/qk
 */
export function getIndexConf() {
  return apiRequest('get', '/overview', {}, { silent: true })
}

/**
 * 刷新空间用量（网页/数据库/流量）
 */
export function refreshSpace() {
  return apiRequest('post', '/site/refresh-usage', {}, { silent: true })
}
