<template>
  <div class="td-page">
    <div class="td-page-head">
      <div>
        <h3 class="td-page-title"><i class="mdi mdi-file-search"></i>检查记录</h3>
        <p class="td-page-subtitle">按域名查看检查任务与命中明细</p>
      </div>
      <t-button theme="default" variant="outline" @click="openClear"><i class="mdi mdi-broom"></i> 清理旧记录</t-button>
    </div>

    <div class="td-table-wrap">
      <div class="td-toolbar">
        <t-input v-model="filter.domain" placeholder="域名搜索" clearable style="width: 220px" @enter="reload" />
        <t-select v-model="filter.level" placeholder="危险等级" style="width: 130px" @change="reload">
          <t-option :value="0" label="全部等级" />
          <t-option :value="1" label="L1 及以上" />
          <t-option :value="2" label="L2 及以上" />
          <t-option :value="3" label="L3 及以上" />
          <t-option :value="4" label="L4 严重" />
        </t-select>
        <t-select v-model="filter.days" placeholder="时间" style="width: 130px" @change="reload">
          <t-option :value="0" label="全部" />
          <t-option :value="1" label="今天" />
          <t-option :value="7" label="最近7天" />
          <t-option :value="30" label="最近30天" />
        </t-select>
        <div class="td-toolbar-spacer"></div>
        <t-button theme="default" variant="outline" @click="reload"><i class="mdi mdi-refresh"></i> 刷新</t-button>
      </div>

      <t-tabs v-model="tab">
        <t-tab-panel value="checks" label="检查任务">
          <t-table row-key="id" :data="checks" :columns="checkColumns" :loading="loading" :pagination="checkPage"
            table-layout="auto" stripe bordered @page-change="p => { checkPage.current = p.current; loadChecks() }">
            <template #status="{ row }">
              <span :class="statusClass(row.task_status || row.status)">{{ statusText(row.task_status || row.status) }}</span>
            </template>
            <template #max_level="{ row }"><LevelBadge :level="row.max_level" /></template>
            <template #created_at="{ row }">{{ fmt(row.created_at) }}</template>
            <template #operate="{ row }">
              <t-button theme="primary" variant="text" size="small" @click="viewTask(row)">命中明细</t-button>
            </template>
          </t-table>
        </t-tab-panel>
        <t-tab-panel value="matches" label="命中明细">
          <t-table row-key="id" :data="matches" :columns="matchColumns" :loading="loading" :pagination="matchPage"
            table-layout="auto" stripe bordered @page-change="p => { matchPage.current = p.current; loadMatches() }">
            <template #level="{ row }"><LevelBadge :level="row.level" /></template>
            <template #review_status="{ row }">
              <span :class="row.review_status === 'pending' ? 'td-chip td-chip-warning' : 'td-chip td-chip-success'">{{ reviewText(row.review_status) }}</span>
            </template>
            <template #created_at="{ row }">{{ fmt(row.created_at) }}</template>
            <template #operate="{ row }">
              <t-button theme="default" variant="text" size="small" @click="viewMatch(row)">详情</t-button>
            </template>
          </t-table>
        </t-tab-panel>
      </t-tabs>
    </div>

    <t-dialog v-model:visible="detailVisible" :header="detailTitle" width="680px">
      <div v-if="detail" class="td-form">
        <div class="td-form-row"><label>域名</label><div>{{ detail.domain }}</div></div>
        <div class="td-form-row"><label>文件/位置</label><div class="td-code-block">{{ detail.target || '-' }}</div></div>
        <div class="td-form-row" v-if="detail.line_no"><label>行号</label><div>{{ detail.line_no }}</div></div>
        <div class="td-form-row"><label>命中词</label><div>{{ detail.keyword || '-' }}</div></div>
        <div class="td-form-row"><label>分类</label><div>{{ detail.category || '-' }}</div></div>
        <div class="td-form-row"><label>危险等级</label><LevelBadge :level="detail.level" /></div>
        <div class="td-form-row"><label>上下文</label><pre class="hs-pre">{{ detail.excerpt || '-' }}</pre></div>
        <div class="td-form-row"><label>处置动作</label><div>{{ detail.action || '仅记录' }} / {{ detail.action_status || '-' }}</div></div>
      </div>
      <template #footer>
        <t-button v-if="detail && detail.id" theme="warning" variant="outline" @click="review('ignored')">标记忽略</t-button>
        <t-button v-if="detail && detail.id" theme="primary" @click="review('resolved')">标记已处理</t-button>
        <t-button theme="default" @click="detailVisible = false">关闭</t-button>
      </template>
    </t-dialog>

    <t-dialog v-model:visible="clearVisible" header="清理旧检查记录" :on-confirm="doClear" width="440px">
      <div class="td-form-row"><label>保留最近多少天</label><t-input-number v-model="clearDays" :min="1" :max="365" theme="normal" /></div>
    </t-dialog>
  </div>
</template>

<script setup>
import { ref, reactive, computed, h, onMounted } from 'vue'
import { MessagePlugin, DialogPlugin } from 'tdesign-vue-next'
import { listHostsecChecks, listHostsecMatches, clearHostsecChecks, reviewHostsecMatch } from '@/admin/api/hostsec'

const LevelBadge = (props) => h('span', { class: 'td-chip ' + (props.level >= 4 ? 'td-chip-danger' : props.level >= 3 ? 'td-chip-warning' : 'td-chip-info') }, 'L' + (props.level || 0))
LevelBadge.props = ['level']

const tab = ref('checks')
const checks = ref([])
const matches = ref([])
const loading = ref(false)
const filter = reactive({ domain: '', level: 0, days: 0 })
const checkPage = reactive({ current: 1, pageSize: 10, total: 0, showJumper: true })
const matchPage = reactive({ current: 1, pageSize: 10, total: 0, showJumper: true })
const detailVisible = ref(false)
const detail = ref(null)
const detailTitle = ref('')
const clearVisible = ref(false)
const clearDays = ref(30)

const checkColumns = [
  { colKey: 'domain', title: '域名', width: 200, ellipsis: true },
  { colKey: 'status', title: '状态', width: 100 },
  { colKey: 'max_level', title: '最高等级', width: 100 },
  { colKey: 'matches_count', title: '命中数', width: 90 },
  { colKey: 'scanned_files', title: '扫描文件', width: 100 },
  { colKey: 'created_at', title: '时间', width: 160 },
  { colKey: 'operate', title: '操作', width: 110, fixed: 'right' },
]
const matchColumns = [
  { colKey: 'domain', title: '域名', width: 170, ellipsis: true },
  { colKey: 'target', title: '文件/位置', width: 260, ellipsis: true },
  { colKey: 'keyword', title: '命中词', width: 120, ellipsis: true },
  { colKey: 'level', title: '等级', width: 80 },
  { colKey: 'review_status', title: '复核', width: 90 },
  { colKey: 'created_at', title: '时间', width: 160 },
  { colKey: 'operate', title: '操作', width: 90, fixed: 'right' },
]

function fmt(v) {
  if (!v) return '-'
  const d = new Date(v)
  return isNaN(d.getTime()) ? String(v) : d.toLocaleString('zh-CN', { hour12: false })
}
function statusClass(s) {
  return s === 'success' ? 'td-chip td-chip-success' : s === 'failed' ? 'td-chip td-chip-danger' : 'td-chip td-chip-default'
}
function statusText(s) {
  return { success: '成功', failed: '失败', pending: '等待', running: '进行中' }[s] || s || '-'
}
function reviewText(s) {
  return { pending: '待复核', ignored: '已忽略', resolved: '已处理' }[s] || s || '-'
}

function params(page) {
  const p = { page: page.current, limit: page.pageSize }
  if (filter.domain) p.domain = filter.domain
  if (filter.level) p.level = filter.level
  if (filter.days) p.days = filter.days
  return p
}
async function loadChecks() {
  loading.value = true
  const r = await listHostsecChecks(params(checkPage))
  loading.value = false
  if (r.ok && r.data) { checks.value = r.data.rows || []; checkPage.total = r.data.total || 0 }
}
async function loadMatches() {
  loading.value = true
  const r = await listHostsecMatches(params(matchPage))
  loading.value = false
  if (r.ok && r.data) { matches.value = r.data.rows || []; matchPage.total = r.data.total || 0 }
}
function reload() {
  checkPage.current = 1; matchPage.current = 1
  loadChecks(); loadMatches()
}
function viewTask(row) {
  filter.domain = ''
  tab.value = 'matches'
  // 通过临时条件按 task_id 展示
  loadTaskMatches(row.task_id)
}
async function loadTaskMatches(taskId) {
  loading.value = true
  const r = await listHostsecMatches({ page: 1, limit: 100, task_id: taskId })
  loading.value = false
  if (r.ok && r.data) { matches.value = r.data.rows || []; matchPage.total = r.data.total || 0 }
  else matches.value = []
}
function viewMatch(row) {
  detail.value = row
  detailTitle.value = '命中详情'
  detailVisible.value = true
}
async function review(status) {
  if (!detail.value?.id) return
  const r = await reviewHostsecMatch(detail.value.id, status)
  if (r.ok) { MessagePlugin.success('已更新'); detailVisible.value = false; loadMatches() }
  else MessagePlugin.error(r.message || '失败')
}
function openClear() { clearVisible.value = true }
async function doClear() {
  const r = await clearHostsecChecks(clearDays.value)
  if (r.ok) { MessagePlugin.success(r.message || '已清理'); reload() }
  else MessagePlugin.error(r.message || '失败')
}

onMounted(() => { loadChecks(); loadMatches() })
</script>

<style scoped>
.td-code-block { word-break: break-all; font-family: Consolas, Monaco, monospace; font-size: 12px; }
.hs-pre { background: var(--td-bg-color-page); padding: 10px; border-radius: 4px; white-space: pre-wrap; word-break: break-all; max-height: 200px; overflow: auto; }
</style>
