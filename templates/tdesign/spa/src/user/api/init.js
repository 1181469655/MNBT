/**
 * 设备初始化 API（复用用户端现有 /v1/user 原生接口）
 * 统一返回 {ok, code, data, raw}，code 即包络 msg 文案
 */
import { apiRequest } from '@/shared/api/http'

const S = { silent: true }

async function call(method, path, data = {}) {
  const r = await apiRequest(method, path, data, S)
  return { ok: r.ok, code: r.message, data: r.data, raw: r.raw }
}

/** 列出站点根目录全部条目：与文件管理器一致，含 .well-known 等隐藏目录（分页取全） */
export async function listRootEntries() {
  const names = []
  for (let page = 1; page <= 20; page++) {
    const r = await call('get', '/files', { path: '/', page, limit: 1000, sort: 'name', sortOrder: 'asc' })
    if (!r.ok) return r
    const rows = Array.isArray(r.data && r.data.rows) ? r.data.rows : []
    for (const item of rows) {
      const name = typeof item === 'string' ? item : item && item.name
      if (name && name !== '.user.ini') names.push(name)
    }
    const total = Number(r.data && r.data.total) || 0
    if (rows.length < 1000 || (total > 0 && names.length >= total)) break
  }
  return { ok: true, names: [...new Set(names)] }
}

/** 主机文件清除：删除站点根目录下文件管理器展示的所有文件与目录 */
export async function clearHostFiles() {
  const listed = await listRootEntries()
  if (!listed.ok) return listed
  const names = listed.names
  if (!names.length) return { ok: true, count: 0 }
  const r = await call('delete', '/files/batch', { path: '/', names })
  return { ok: r.ok, code: r.code, data: r.data, raw: r.raw, count: names.length }
}

/** 数据库清除：清空当前主机数据库中的所有表 */
export async function clearDatabase() {
  return call('delete', '/site/database/tables', {})
}

/** 伪静态清除：写入空的伪静态规则 */
export async function clearRewrite() {
  return call('put', '/site/rewrite', { wb: '' })
}

/** 全部初始化：主机文件 + 数据库所有数据 + 伪静态规则 */
export async function clearAll() {
  const files = await clearHostFiles()
  if (!files.ok) return files
  const db = await clearDatabase()
  if (!db.ok) return db
  const rewrite = await clearRewrite()
  if (!rewrite.ok) return rewrite
  return { ok: true, count: files.count || 0 }
}
