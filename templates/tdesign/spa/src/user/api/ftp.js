/**
 * 在线文件管理 API（/v1/user/files*）
 * 后端统一返回 MNBT\Http\Response 包络：{success, code, msg, data, meta}
 * 路径一律站点相对路径（/ 开头，站点根为 /），详见 docs/api/user.md §3.3
 */
import { apiRequest } from '@/shared/api/http'
import http from '@/shared/api/http'

const S = { silent: true }

/** 统一包装：views 只关心 {ok, code, data, raw}（code 即包络 msg 文案） */
async function call(method, path, data = {}) {
  const r = await apiRequest(method, path, data, S)
  return { ok: r.ok, code: r.message, data: r.data, raw: r.raw }
}

export const listDir = (path, page, limit, sort, sortOrder) =>
  call('get', '/files', { path, page, limit, sort, sortOrder })

export const readFile = (path) => call('get', '/files/content', { path })

export const saveFile = (path, content) => call('put', '/files/content', { path, content })

export const createEntry = (path, name, type) => call('post', '/files', { path, name, type })

export const deleteOne = (path, name, type) => call('delete', '/files', { path, name, type })

export const deleteBatch = (path, names) => call('delete', '/files/batch', { path, names })

export const rename = (path, oldname, newname) => call('put', '/files/name', { path, oldname, newname })

export const copyPaste = (ypath, xpath, names, type) => call('post', '/files/copy', { ypath, xpath, names, type })

export const compress = (path, names, type, dest) => call('post', '/files/archive', { path, names, type, dest })

export const unzip = (path, name, dest, password, coding) =>
  call('post', '/files/extract', { path, name, dest, password, coding })

export const dirSize = (path) => call('get', '/files/size', { path })

export const fileDownload = (path, name) => call('get', '/files/download', { path, name })

export const getAccess = (path) => call('get', '/files/access', { path })

export const setAccess = (path, access) => call('put', '/files/access', { path, access })

/** 从文件管理器导入 SQL 文件 */
export async function importSql(path, filename) {
  const r = await apiRequest('post', '/site/import-sql', { path, filename })
  return { ok: r.ok, code: r.message, data: r.data, raw: r.raw }
}

/** 断点续传：查询节点已接收字节数（返回 {ok, size}) */
export async function uploadPrepare(path, name, size) {
  const r = await call('post', '/files/upload/prepare', { path, name, size: String(size) })
  const d = r.data && typeof r.data === 'object' ? r.data : {}
  return { ok: r.ok, code: r.code, size: r.ok ? Number(d.size) || 0 : 0 }
}

/**
 * 分片上传（返回统一包络原始体：成功 data={size:下一偏移, done:false} / {done:true}，失败为非 2xx 抛错）
 * signal: AbortSignal，用于取消上传
 */
export function uploadChunk(path, name, start, size, blob, signal) {
  const boot = window.__TD_BOOT__ || {}
  const base = boot.apiBase || '../index.php?_r=/v1/user'
  const fd = new FormData()
  fd.append('path', path)
  fd.append('name', name)
  fd.append('start', String(start))
  fd.append('size', String(size))
  fd.append('file', blob)
  return http.post(`${base}/files/upload`, fd, {
    headers: { 'Content-Type': 'multipart/form-data' },
    signal,
  }).then((res) => res.data)
}

export default http
