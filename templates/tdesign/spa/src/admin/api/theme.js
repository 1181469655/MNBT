/**
 * 主题列表
 *
 * 主题清单由 _spa_boot.php 注入 boot.themeList（含 active_admin_theme / active_user_theme），
 * 无独立后端接口，这里直接读 boot，避免再走已下线的 listthemes 动作。
 */
export function listThemes() {
  const boot = window.__TD_BOOT__ || {}
  const list = Array.isArray(boot.themeList) ? boot.themeList : []
  return Promise.resolve({ ok: true, message: 'ok', data: list, raw: list })
}
