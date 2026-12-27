import { createRouter, createWebHashHistory } from 'vue-router'

const LoginView = () => import('@/admin/views/LoginView.vue')
const LayoutView = () => import('@/admin/layouts/AdminLayout.vue')
const DashboardView = () => import('@/admin/views/DashboardView.vue')

const SettingsWebsite = () => import('@/admin/views/settings/WebsiteView.vue')
const SettingsAdmin = () => import('@/admin/views/settings/AdminView.vue')
const SettingsApi = () => import('@/admin/views/settings/ApiView.vue')
const SettingsLegacyApi = () => import('@/admin/views/settings/LegacyApiView.vue')
const SettingsMail = () => import('@/admin/views/settings/MailView.vue')
const SettingsPanel = () => import('@/admin/views/settings/PanelView.vue')
const SettingsMonitor = () => import('@/admin/views/settings/MonitorView.vue')
const SettingsTheme = () => import('@/admin/views/settings/ThemeView.vue')

const HostListView = () => import('@/admin/views/host/HostListView.vue')
const HostAddView = () => import('@/admin/views/host/HostAddView.vue')
const BaotaListView = () => import('@/admin/views/baota/BaotaListView.vue')
const BaotaAddView = () => import('@/admin/views/baota/BaotaAddView.vue')
const NodeListView = () => import('@/admin/views/node/NodeListView.vue')

const HostSecCheckView = () => import('@/admin/views/hostsec/HostSecCheckView.vue')
const HostSecRecordsView = () => import('@/admin/views/hostsec/HostSecRecordsView.vue')
const HostSecWordsView = () => import('@/admin/views/hostsec/HostSecWordsView.vue')
const HostSecPoliciesView = () => import('@/admin/views/hostsec/HostSecPoliciesView.vue')

const ProgramListView = () => import('@/admin/views/program/ProgramListView.vue')
const ProgramAddView = () => import('@/admin/views/program/ProgramAddView.vue')
const ProgramImportView = () => import('@/admin/views/program/ProgramImportView.vue')
const OrderListView = () => import('@/admin/views/order/OrderListView.vue')
const LogListView = () => import('@/admin/views/log/LogListView.vue')
const PluginListView = () => import('@/admin/views/plugin/PluginListView.vue')
const PluginPageView = () => import('@/admin/views/PluginPageView.vue')
const PaySettingsView = () => import('@/admin/views/pay/PaySettingsView.vue')
const TutorialView = () => import('@/admin/views/TutorialView.vue')
const UpdateView = () => import('@/admin/views/UpdateView.vue')
const RepairView = () => import('@/admin/views/RepairView.vue')

const DockerNodeView = () => import('@/admin/views/docker/DockerNodeView.vue')
const DockerNodeAddView = () => import('@/admin/views/docker/DockerNodeAddView.vue')
const DockerUserView = () => import('@/admin/views/docker/DockerUserView.vue')
const DockerPlanView = () => import('@/admin/views/docker/DockerPlanView.vue')

const DomainProductView = () => import('@/admin/views/domain/DomainProductView.vue')
const DnsProviderView = () => import('@/admin/views/domain/DnsProviderView.vue')
const DnsRecordView = () => import('@/admin/views/domain/DnsRecordView.vue')

const routes = [
  { path: '/login', name: 'login', component: LoginView, meta: { guest: true, title: '登录' } },
  {
    path: '/',
    component: LayoutView,
    meta: { auth: true },
    children: [
      { path: '', redirect: '/dashboard' },
      { path: 'dashboard', name: 'dashboard', component: DashboardView, meta: { title: '仪表盘' } },

      { path: 'settings/website', name: 'settings-website', component: SettingsWebsite, meta: { title: '网站设置' } },
      { path: 'settings/admin', name: 'settings-admin', component: SettingsAdmin, meta: { title: '管理设置' } },
      { path: 'settings/api', name: 'settings-api', component: SettingsApi, meta: { title: 'API 密钥' } },
      { path: 'settings/legacy-api', name: 'settings-legacy-api', component: SettingsLegacyApi, meta: { title: '旧版API' } },
      { path: 'settings/mail', name: 'settings-mail', component: SettingsMail, meta: { title: '邮箱设置' } },
      { path: 'settings/panel', name: 'settings-panel', component: SettingsPanel, meta: { title: '控制面板' } },
      { path: 'settings/monitor', name: 'settings-monitor', component: SettingsMonitor, meta: { title: '监控设置' } },
      { path: 'settings/theme', name: 'settings-theme', component: SettingsTheme, meta: { title: '前端模板' } },

      { path: 'host', name: 'host', component: HostListView, meta: { title: '主机列表' } },
      { path: 'host/add', name: 'host-add', component: HostAddView, meta: { title: '添加主机' } },
      { path: 'baota', name: 'baota', component: BaotaListView, meta: { title: '宝塔列表' } },
      { path: 'baota/add', name: 'baota-add', component: BaotaAddView, meta: { title: '添加宝塔' } },
      { path: 'node', name: 'node', component: NodeListView, meta: { title: '节点列表' } },

      { path: 'hostsec/check', name: 'hostsec-check', component: HostSecCheckView, meta: { title: '违禁词检查' } },
      { path: 'hostsec/records', name: 'hostsec-records', component: HostSecRecordsView, meta: { title: '检查记录' } },
      { path: 'hostsec/words', name: 'hostsec-words', component: HostSecWordsView, meta: { title: '词库设置' } },
      { path: 'hostsec/policies', name: 'hostsec-policies', component: HostSecPoliciesView, meta: { title: '处置策略' } },

      { path: 'docker/node', name: 'docker-node', component: DockerNodeView, meta: { title: 'Docker 节点' } },
      { path: 'docker/node/add', name: 'docker-node-add', component: DockerNodeAddView, meta: { title: '添加 Docker 节点' } },
      { path: 'docker/user', name: 'docker-user', component: DockerUserView, meta: { title: 'Docker 用户' } },
      { path: 'docker/plan', name: 'docker-plan', component: DockerPlanView, meta: { title: 'Docker 套餐' } },

      { path: 'domain/product', name: 'domain-product', component: DomainProductView, meta: { title: '域名商品' } },
      { path: 'domain/provider', name: 'domain-provider', component: DnsProviderView, meta: { title: 'DNS 服务商' } },
      { path: 'domain/record', name: 'domain-record', component: DnsRecordView, meta: { title: 'DNS 记录' } },

      { path: 'program', name: 'program', component: ProgramListView, meta: { title: '程序列表' } },
      { path: 'program/add', name: 'program-add', component: ProgramAddView, meta: { title: '添加程序' } },
      { path: 'program/import', name: 'program-import', component: ProgramImportView, meta: { title: '导入程序' } },
      { path: 'order', name: 'order', component: OrderListView, meta: { title: '订单列表' } },
      { path: 'log', name: 'log', component: LogListView, meta: { title: '操作日志' } },
      { path: 'plugin', name: 'plugin', component: PluginListView, meta: { title: '插件管理' } },
      { path: 'plugin/page', name: 'plugin-page', component: PluginPageView, meta: { title: '插件页面' } },
      { path: 'pay', name: 'pay', component: PaySettingsView, meta: { title: '支付设置' } },
      { path: 'tutorial', name: 'tutorial', component: TutorialView, meta: { title: '教程与监控' } },
      { path: 'update', name: 'update', component: UpdateView, meta: { title: '系统更新' } },
      { path: 'repair', name: 'repair', component: RepairView, meta: { title: '系统修复' } },
    ],
  },
  { path: '/:pathMatch(.*)*', redirect: '/dashboard' },
]

const router = createRouter({
  history: createWebHashHistory(),
  routes,
  scrollBehavior() {
    return { top: 0 }
  },
})

router.beforeEach((to, _from, next) => {
  const boot = window.__TD_BOOT__ || {}
  const loggedIn = !!boot.loggedIn
  document.title = `${to.meta.title || '管理后台'} · ${boot.siteName || 'MNBT'}`

  if (to.meta.guest && loggedIn) {
    next('/dashboard')
    return
  }
  if (to.meta.auth && !loggedIn && to.path !== '/login') {
    next('/login')
    return
  }
  next()
})

export default router
