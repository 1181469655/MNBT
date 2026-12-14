import { apiGn, apiRequest } from '@/shared/api/http'

/** 备份列表 (gn=backup_list，仍走旧通道) */
export function listSqlBackup() {
  return apiGn('backup_list', {}, { silent: true })
}
/** 创建备份 (id=数据库ID，即 backup_list 返回的 db_id) */
export function createBackup(id) {
  return apiRequest('post', '/site/database/backups', { id })
}
/** 下载备份 (filename=备份文件名，返回 url 字段为下载链接) */
export function downloadBackup(filename) {
  return apiRequest('get', '/site/database/backups/download', { filename })
}
/** 恢复备份 (user=数据库用户名, filename=备份文件名) */
export function restoreBackup(user, filename) {
  return apiRequest('post', '/site/database/backups/restore', { user, filename })
}
/** 删除备份 (id=备份ID) */
export function deleteBackup(id) {
  return apiRequest('delete', `/site/database/backups/${encodeURIComponent(id)}`, {})
}
