import { apiRequest } from '@/shared/api/http'
import { MessagePlugin } from 'tdesign-vue-next'

/**
 * Docker 控制台 API 封装（P1：原 docker/ajax.php?gn=* 已收敛为 /v1/docker/* 路由）
 *
 * 后端响应形状沿用旧接口：{ success, code, msg, ...extra }
 * 这里保留 { ok, message, data, raw } 的返回契约，data 即整个响应对象，
 * 视图按需取 data.container / data.me / data.node / data.data 等。
 *
 * @param {string} method  get / post / delete
 * @param {string} path    /v1/docker 之后的路由片段
 * @param {object} data    查询串或 JSON 请求体
 * @param {{silent?:boolean}} opts  silent=true 时失败不弹窗
 */
async function dkApi(method, path, data = {}, { silent = false } = {}) {
  const r = await apiRequest(method, path, data, { silent: true })
  const raw = r.raw
  const obj = raw && typeof raw === 'object' ? raw : null

  // 会话过期：ScopeGateway 输出 {code:1000}，统一跳回登录页
  if (obj && (obj.code === 1000 || obj.code === '1000')) {
    MessagePlugin.warning('登录已过期，正在跳转登录页…')
    setTimeout(() => { window.location.href = './login.php' }, 800)
    return { ok: false, message: '登录已过期', data: null, raw }
  }

  const ok = !!obj && (obj.success === true || obj.code === 200)
  let message = ''
  if (obj) {
    message = typeof obj.msg === 'string' && obj.msg !== '' ? obj.msg : (typeof obj.code === 'string' ? obj.code : '')
  }
  if (!ok && !silent) {
    MessagePlugin.error(message || r.message || '请求失败')
  }
  return { ok, message, data: obj, raw }
}

// ===== 认证 =====

/** 登录（captcha 为验证载荷对象：内置滑块 {captchaVerification} / 插件 {captchaToken}，服务端二次校验） */
export function dockerLogin(username, password, captcha = {}) {
  return dkApi('post', '/session', { username, password, ...captcha })
}

/** 登出 */
export function dockerLogout() {
  return dkApi('delete', '/session', {}, { silent: true })
}

// ===== 我的容器 =====

/** 获取我的容器 + 用户信息 + 节点信息 */
export function getMyContainer() {
  return dkApi('get', '/container', {}, { silent: true })
}

/** 容器启动 */
export function containerStart() {
  return dkApi('post', '/container/start')
}

/** 容器停止 */
export function containerStop() {
  return dkApi('post', '/container/stop')
}

/** 容器重启 */
export function containerRestart() {
  return dkApi('post', '/container/restart')
}

// ===== 应用商店 =====

/** 应用列表 */
export function listApp() {
  return dkApi('get', '/apps', {}, { silent: true })
}

/** 应用详情 */
export function getAppDetail(appname) {
  return dkApi('get', `/apps/${encodeURIComponent(appname)}`, {}, { silent: true })
}

/** 应用依赖 */
export function getAppDependence(appname) {
  return dkApi('get', `/apps/${encodeURIComponent(appname)}/dependence`, {}, { silent: true })
}

/** 创建应用（开通容器） */
export function createApp(params) {
  return dkApi('post', '/apps', params)
}

// ===== 容器操作 =====

/** 删除容器（卸载应用） */
export function containerRemove() {
  return dkApi('delete', '/container')
}

/** 获取容器端口列表 */
export function getContainerPorts() {
  return dkApi('get', '/container/ports', {}, { silent: true })
}

// ===== 反向代理 =====

/** 反向代理列表 */
export function listProxy() {
  return dkApi('get', '/proxies', {}, { silent: true })
}

/** 创建反向代理 */
export function createProxy(params) {
  return dkApi('post', '/proxies', params)
}

/** 删除反向代理 */
export function deleteProxy(id, siteName) {
  return dkApi('delete', `/proxies/${encodeURIComponent(id)}`, { site_name: siteName })
}

// ===== 镜像 =====

/** 镜像列表 */
export function listImage() {
  return dkApi('get', '/images', {}, { silent: true })
}

// ===== 数据卷 =====

/** 数据卷列表 */
export function listVolume() {
  return dkApi('get', '/volumes', {}, { silent: true })
}

// ===== Compose =====

/** Compose 模板 + 项目 */
export function listCompose() {
  return dkApi('get', '/compose', {}, { silent: true })
}
