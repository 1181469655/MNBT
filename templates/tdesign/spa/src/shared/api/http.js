import axios from 'axios'
import { MessagePlugin } from 'tdesign-vue-next'

/**
 * SPA 统一请求封装（P1：/v1/{scope}/... 版本化通道）
 *
 * 内部核心接口自 P2-2 起全部返回统一包络
 * { success: boolean, code: number, msg: string, data: any, meta: { request_id, ts } }，
 * P2-6 已移除旧 qk / 字符串 code / 裸数据响应形状的临时兼容分支；
 * 非 JSON 文本通道（如 GET /v1/user/site/rewrite）仍按纯文本载荷解析。
 * A9 插件 AJAX（admin/ajax.php、user/ajax.php 及 /v1/{scope}/ajax）由插件页面 iframe 自行消费，
 * 不经过这里的 parseResult。
 */
const http = axios.create({
  timeout: 60000,
  headers: {
    'X-Requested-With': 'XMLHttpRequest',
  },
})

/**
 * 判断是否为统一响应包络（R13 / PRD §4.6.3）
 * { success: boolean, code: number, msg: string, data: any, meta: { request_id, ts } }
 */
function isUnifiedEnvelope(obj) {
  return (
    obj !== null &&
    typeof obj === 'object' &&
    !Array.isArray(obj) &&
    typeof obj.success === 'boolean' &&
    typeof obj.code === 'number' &&
    Object.prototype.hasOwnProperty.call(obj, 'msg') &&
    Object.prototype.hasOwnProperty.call(obj, 'data')
  )
}

/**
 * 解析 MNBT 响应
 *
 * 格式 0: { success:boolean, code:number, msg, data, meta } — 统一包络（唯一 JSON 形状）
 * 格式 E: 纯文本 — 非 JSON 通道（response=text，如伪静态规则读取）原样作为 data
 */
export function parseResult(data) {
  if (data == null || data === '') {
    return { ok: false, message: '无响应', data: null, raw: data }
  }

  if (typeof data === 'string') {
    const trimmed = data.trim()
    if (trimmed === '') {
      return { ok: false, message: '无响应', data: null, raw: data }
    }
    if (
      (trimmed.startsWith('{') && trimmed.endsWith('}')) ||
      (trimmed.startsWith('[') && trimmed.endsWith(']'))
    ) {
      try {
        return parseResult(JSON.parse(trimmed))
      } catch {
        /* 非 JSON，按文本通道载荷处理 */
      }
    }
    return { ok: true, message: 'ok', data, raw: data }
  }

  if (typeof data !== 'object' || Array.isArray(data)) {
    return { ok: true, message: 'ok', data, raw: data }
  }

  if (!isUnifiedEnvelope(data)) {
    // 内部 /v1 只允许统一包络，非包络对象按异常响应处理，避免误把旧形状当成功
    return { ok: false, message: '响应格式异常', data: null, raw: data }
  }

  const ok = data.success === true
  // 失败提示只取 msg，绝不把数值 code 当作用户可见文案（PRD §10.3）
  const msg = typeof data.msg === 'string' && data.msg.trim() !== ''
    ? data.msg
    : (ok ? 'ok' : '操作失败')
  return {
    ok,
    message: msg,
    data: data.data !== undefined ? data.data : null,
    raw: data,
  }
}

function reportResult(label, raw, silent) {
  const result = parseResult(raw)
  if (!result.ok) {
    console.warn(`[api] ${label} 失败:`, result.message, result.raw)
    if (!silent) {
      MessagePlugin.error(result.message || '请求失败')
    }
  }
  return result
}

function reportError(label, e, silent) {
  let msg = e.message || '网络错误'
  const body = e?.response?.data
  if (typeof body === 'string' && body.trim()) {
    const plain = body.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim()
    if (plain) msg = plain.slice(0, 160)
  } else if (body && typeof body === 'object') {
    // 统一包络失败提示以 body.msg 为准；数值 code 不能当提示文案（PRD §10.3）
    if (typeof body.msg === 'string' && body.msg.trim() !== '') {
      msg = body.msg
    }
  }
  console.error(`[api] ${label} 异常:`, e, body)
  if (!silent) MessagePlugin.error(msg)
  return { ok: false, message: msg, data: null, raw: body ?? null }
}

/**
 * 版本化通道请求（P1：/v1/{scope}/...）
 * apiBase 由 _spa_boot.php 注入，形如 index.php?_r=/v1/admin
 */
export async function apiRequest(method, path, data = {}, { silent = false } = {}) {
  const label = `${String(method).toUpperCase()} ${path}`
  try {
    const boot = window.__TD_BOOT__ || {}
    const base = boot.apiBase || '../index.php?_r=/v1/admin'
    const url = base + path
    const verb = String(method).toLowerCase()
    let res
    if (verb === 'get') {
      res = await http.get(url, { params: data })
    } else if (verb === 'delete') {
      res = await http.delete(url, { params: data })
    } else {
      res = await http.request({ method: verb, url, data })
    }
    return reportResult(label, res.data, silent)
  } catch (e) {
    return reportError(label, e, silent)
  }
}

export default http
