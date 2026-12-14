import { apiGn, apiRequest } from '@/shared/api/http'

const S = { silent: true }

/** 网站设置: gg / qq / yzm / zjyxbd */
export function setWebsite(data) {
  return apiRequest('post', '/settings/site', data)
}

/** API 设置: apikey / apiqk / linux / windows / api_compat */
export function setApi(data) {
  return apiRequest('post', '/settings/api', data)
}

/** 控制面板: name / yzm / kg / bq,可选的 loa / lob / loc 三个 Logo 文件(传 FormData),可选的 ssl_strict / ssl_insecure */
export function setPanel(data) {
  return apiRequest('post', '/settings/panel', data)
}

/** 出站 TLS 校验开关回显: { ssl_strict, ssl_insecure },值为 'true' / 'false' */
export function getPanelTls() {
  return apiRequest('get', '/settings/panel-tls', {}, S)
}

/** 管理账号: yuser / ypass / xuser / xpass */
export function setAdmin(data) {
  return apiRequest('post', '/settings/admin-account', data)
}

/** 邮箱: host / user / password / port */
export function setMail(data) {
  return apiRequest('post', '/settings/mail', data)
}

/** 监控设置: ymkg / ymyjkg / ymtsyz / wjkg / wjyjkg / wjtsyz / option */
export function setMonitor(data) {
  return apiRequest('post', '/settings/monitor', data)
}

/** 主题切换: usertheme / admintheme / dockertheme */
export function setTheme(usertheme, admintheme, dockertheme = '') {
  return apiRequest('post', '/settings/theme', { usertheme, admintheme, dockertheme })
}

/** 支付方式列表(走 panel API,如启用支付插件) */
export function listPaymentMethods() {
  return apiGn('list_payment_methods', {}, { silent: true })
}

/** 保存支付方式 */
export function savePaymentMethods(methods) {
  return apiRequest('post', '/settings/payment-methods', { methods })
}
