import { apiRequest } from '@/shared/api/http'

// ============ PHP 版本 ============
/** 获取 PHP 版本列表 (section=php) */
export function getPhpList() {
  return apiRequest('get', '/panel/init', { section: 'php' }, { silent: true })
}
/** 切换 PHP 版本 (php=版本号) */
export function setPhpVersion(php) {
  return apiRequest('put', '/site/php', { php })
}

// ============ 域名 ============
/** 获取域名绑定列表 */
export function getDomainList() {
  return apiRequest('get', '/domains', {}, { silent: true })
}
/** 获取域名解析列表 */
export function getDomainDnsList() {
  return apiRequest('get', '/domains/resolve', {}, { silent: true })
}

// ============ 密码访问 ============
/** 获取密码访问目录列表 */
export function getPassList() {
  return apiRequest('get', '/site/password-dirs', {}, { silent: true })
}
/** 添加密码访问目录 (name, mbml, user, pass) */
export function addPassDir(name, mbml, user, pass) {
  return apiRequest('post', '/site/password-protection', { name, mbml, user, pass })
}
/** 删除密码访问目录 (mb=目录名) */
export function delPassDir(mb) {
  return apiRequest('delete', '/site/password-protection', { mb })
}

// ============ 默认文档 ============
/** 获取默认文档 (section=mrwd) */
export function getDefaultDoc() {
  return apiRequest('get', '/panel/init', { section: 'mrwd' }, { silent: true })
}
/** 修改默认文档 (ml=文档内容) */
export function setDefaultDoc(ml) {
  return apiRequest('put', '/site/default-doc', { ml })
}

// ============ 运行目录 ============
/** 获取运行目录 (section=yxml) */
export function getRunDir() {
  return apiRequest('get', '/panel/init', { section: 'yxml' }, { silent: true })
}
/** 设置运行目录 (wb=目录路径) */
export function setRunDir(wb) {
  return apiRequest('put', '/site/run-path', { wb })
}

// ============ 伪静态 ============
/** 获取伪静态规则模板列表 (section=wjt) */
export function getRewriteTemplates() {
  return apiRequest('get', '/panel/init', { section: 'wjt' }, { silent: true })
}
/** 获取伪静态规则内容 (xz=规则名; xz='0.当前' 读取当前站点规则) */
export function getRewrite(xz = '0.当前') {
  return apiRequest('get', '/site/rewrite', { xz }, { silent: true })
}
/** 设置伪静态规则 (wb=规则内容) */
export function setRewrite(wb) {
  return apiRequest('put', '/site/rewrite', { wb })
}

// ============ SSL ============
/** 获取 SSL 配置 */
export function getSsl() {
  return apiRequest('get', '/site/ssl', {}, { silent: true })
}
/** 设置 SSL 证书 (key=密钥, pem=证书PEM) */
export function setSsl(key, pem) {
  return apiRequest('put', '/site/ssl', { key, pem })
}
/** 关闭 SSL */
export function closeSsl() {
  return apiRequest('delete', '/site/ssl', {})
}
/** 申请/续签 Let's Encrypt SSL (list=域名数组, type=false申请/true续签) */
export function applySsl(list, type = false) {
  return apiRequest('post', '/site/ssl/apply', { list, type: type ? 'true' : 'false' })
}
/** 强制 HTTPS (qk=开关) */
export function forceHttps(enabled) {
  return apiRequest('put', '/site/force-https', { qk: enabled ? 'true' : 'false' })
}

// ============ 防盗链 ============
/** 获取防盗链配置 */
export function getHotlink() {
  return apiRequest('get', '/site/anti-leech', {}, { silent: true })
}
/** 设置防盗链 (fix=后缀, domains=域名, status=开关, return_rule, http_status) */
export function setHotlink(fix, domains, status, return_rule = '', http_status = '') {
  return apiRequest('put', '/site/anti-leech', { fix, domains, status, return_rule, http_status })
}

// ============ Gzip ============
/** 获取 Gzip 配置 (section=gzip) */
export function getGzipStatus() {
  return apiRequest('get', '/panel/init', { section: 'gzip' }, { silent: true })
}
/** 设置 Gzip (action=on/off; 开启时可带 level/min_len/types) */
export function setGzip(enabled, opts = {}) {
  const data = { action: enabled ? 'on' : 'off' }
  if (enabled) {
    data.level = opts.level ?? '6'
    data.min_len = opts.min_len ?? '1k'
    if (opts.types) data.types = opts.types
  }
  return apiRequest('put', '/site/gzip', data)
}

// ============ 缓存 ============
/** 设置缓存规则 (suffix=后缀, time_out=缓存时间) */
export function setCache(suffix, time_out) {
  return apiRequest('put', '/site/cache', { suffix, time_out })
}

// ============ 修改密码 ============
/** 修改 FTP/SQL 密码 (ftp=FTP密码, sql=SQL密码) */
export function changePassword(ftp = '', sql = '') {
  return apiRequest('put', '/profile/passwords', { ftp, sql })
}

// ============ SQL 权限 ============
/** 获取数据库访问权限 (section=mysqlcz) */
export function getSqlAuth() {
  return apiRequest('get', '/panel/init', { section: 'mysqlcz' }, { silent: true })
}
/** 设置数据库权限 (dataAccess=127.0.0.1 或 % 或指定IP) */
export function setSqlAuth(dataAccess) {
  return apiRequest('put', '/site/database/access', { dataAccess })
}

// ============ 邮箱绑定 ============
/** 绑定邮箱 (mail=邮箱地址) */
export function bindEmail(mail) {
  return apiRequest('put', '/profile/mail', { mail })
}
