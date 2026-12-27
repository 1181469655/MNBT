<template>
  <div class="td-page">
    <div class="td-page-head">
      <div>
        <h3 class="td-page-title"><i class="mdi mdi-shield-cog"></i>处置策略</h3>
        <p class="td-page-subtitle">按危险等级配置处置动作；默认只标记，自动动作需显式开启并先试运行</p>
      </div>
    </div>

    <div class="td-form-note hs-warn">
      <b>安全提示：</b>「暂停站点 / 停用主机」属于自动处置，误报可能造成业务中断。请先保持「试运行」开启观察一段时间，
      确认命中准确后再关闭试运行启用自动动作；所有动作都可在审计记录里回滚。
    </div>

    <div class="hs-policy-grid">
      <div v-for="p in policies" :key="p.level" class="td-set-card">
        <div class="td-set-card-hd">
          <div class="td-set-icon" :style="levelStyle(p.level)"><i class="mdi mdi-alert-octagram"></i></div>
          <div><h4>L{{ p.level }} {{ levelName(p.level) }}</h4><p>该等级命中时执行的动作</p></div>
        </div>
        <div class="td-set-card-bd">
          <div class="td-form">
            <div class="td-form-row">
              <label>处置动作</label>
              <t-checkbox-group v-model="p._actions">
                <t-checkbox v-for="a in actions" :key="a.value" :value="a.value">{{ a.label }}</t-checkbox>
              </t-checkbox-group>
            </div>
            <div class="td-form-switch">
              <div class="td-form-switch-txt"><strong>试运行（dry_run）</strong><span>开启时只记录不真正执行自动动作</span></div>
              <t-switch v-model="p._dry" />
            </div>
            <div class="td-form-row">
              <label>冷却(分钟)</label>
              <t-input-number v-model="p.cooldown_minutes" :min="0" :max="1440" theme="normal" />
            </div>
            <div class="td-form-row">
              <label>单次自动上限</label>
              <t-input-number v-model="p.max_auto_per_run" :min="1" :max="20" theme="normal" />
            </div>
            <div class="td-form-actions">
              <t-button theme="primary" :loading="saving === p.level" @click="save(p)">保存 L{{ p.level }} 策略</t-button>
            </div>
          </div>
        </div>
      </div>
    </div>

    <div class="td-set-card">
      <div class="td-set-card-hd">
        <div class="td-set-icon" style="background: #e8f8f0; color: #00a870"><i class="mdi mdi-shield-off"></i></div>
        <div><h4>白名单</h4><p>命中白名单的域名或路径前缀不做处置，只保留记录</p></div>
      </div>
      <div class="td-set-card-bd">
        <div class="td-toolbar">
          <t-input v-model="wlForm.domain" placeholder="域名（* 表示全部）" style="width: 200px" />
          <t-input v-model="wlForm.path_pattern" placeholder="路径前缀（留空=整域名豁免）" style="width: 280px" />
          <t-button theme="primary" @click="addWl">添加</t-button>
        </div>
        <t-table row-key="id" :data="whitelist" :columns="wlColumns" table-layout="auto" stripe bordered size="small">
          <template #operate="{ row }">
            <t-popconfirm content="确定删除？" @confirm="delWl(row)"><t-button theme="danger" variant="text" size="small">删除</t-button></t-popconfirm>
          </template>
        </t-table>
      </div>
    </div>

    <div class="td-set-card">
      <div class="td-set-card-hd">
        <div class="td-set-icon" style="background: #f3f3f3; color: #666"><i class="mdi mdi-history"></i></div>
        <div><h4>处置审计</h4><p>每次处置的前后状态与操作人；可回滚已执行的自动动作</p></div>
      </div>
      <div class="td-set-card-bd">
        <t-table row-key="id" :data="logs" :columns="logColumns" :pagination="logPage" table-layout="auto" stripe bordered
          @page-change="p => { logPage.current = p.current; loadLogs() }">
          <template #level="{ row }"><span class="td-chip td-chip-info">L{{ row.level }}</span></template>
          <template #status="{ row }">
            <span :class="row.status === 'success' ? 'td-chip td-chip-success' : row.status === 'dry_run' ? 'td-chip td-chip-default' : 'td-chip td-chip-danger'">{{ statusText(row.status) }}</span>
          </template>
          <template #operate="{ row }">
            <t-popconfirm v-if="row.status === 'success' && ['pause_site','disable_host'].includes(row.action)" content="确定回滚？" @confirm="rollback(row)">
              <t-button theme="primary" variant="text" size="small">回滚</t-button>
            </t-popconfirm>
            <span v-else>-</span>
          </template>
        </t-table>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, reactive, onMounted } from 'vue'
import { MessagePlugin } from 'tdesign-vue-next'
import {
  listHostsecPolicies, updateHostsecPolicy, listHostsecWhitelist, addHostsecWhitelist,
  deleteHostsecWhitelist, listHostsecActionLogs, rollbackHostsecAction,
} from '@/admin/api/hostsec'

const policies = ref([])
const actions = [
  { value: 'record', label: '仅记录' },
  { value: 'flag', label: '标记待复核' },
  { value: 'notify', label: '站内通知' },
  { value: 'pause_site', label: '暂停站点（自动）' },
  { value: 'disable_host', label: '停用主机（自动）' },
]
const levelNames = { 1: '低', 2: '中', 3: '高', 4: '严重' }
const levelColors = { 1: '#e8f3ff', 2: '#fff7e6', 3: '#fff1e0', 4: '#fdecee' }
const levelFg = { 1: '#0052d9', 2: '#d68400', 3: '#e37318', 4: '#d54941' }
const saving = ref(0)

const whitelist = ref([])
const wlForm = reactive({ domain: '', path_pattern: '' })
const logs = ref([])
const logPage = reactive({ current: 1, pageSize: 10, total: 0, showJumper: true })

const wlColumns = [
  { colKey: 'domain', title: '域名', width: 200 },
  { colKey: 'path_pattern', title: '路径前缀', width: 260, ellipsis: true },
  { colKey: 'note', title: '备注', width: 180, ellipsis: true },
  { colKey: 'operate', title: '操作', width: 80, fixed: 'right' },
]
const logColumns = [
  { colKey: 'domain', title: '域名', width: 180, ellipsis: true },
  { colKey: 'level', title: '等级', width: 70 },
  { colKey: 'action', title: '动作', width: 130 },
  { colKey: 'before_status', title: '前', width: 90 },
  { colKey: 'after_status', title: '后', width: 90 },
  { colKey: 'status', title: '结果', width: 90 },
  { colKey: 'created_at', title: '时间', width: 160 },
  { colKey: 'operate', title: '回滚', width: 80, fixed: 'right' },
]

function levelName(l) { return levelNames[l] || '' }
function levelStyle(l) { return { background: levelColors[l] || '#f3f3f3', color: levelFg[l] || '#666' } }
function statusText(s) { return { success: '已执行', dry_run: '试运行', failed: '失败', skipped: '豁免', rolled_back: '已回滚' }[s] || s }

async function loadPolicies() {
  const r = await listHostsecPolicies()
  if (r.ok && r.data) {
    policies.value = (r.data.rows || []).map(p => ({
      ...p,
      _actions: (() => { try { return JSON.parse(p.actions) } catch (e) { return ['record'] } })(),
      _dry: Number(p.dry_run) === 1,
    }))
  }
}
async function save(p) {
  saving.value = p.level
  const r = await updateHostsecPolicy(p.level, {
    actions: p._actions,
    dry_run: p._dry ? 'true' : 'false',
    cooldown_minutes: p.cooldown_minutes,
    max_auto_per_run: p.max_auto_per_run,
  })
  saving.value = 0
  if (r.ok) MessagePlugin.success('策略已保存')
  else MessagePlugin.error(r.message || '保存失败')
}
async function loadWl() {
  const r = await listHostsecWhitelist({ page: 1, limit: 100 })
  if (r.ok && r.data) whitelist.value = r.data.rows || []
}
async function addWl() {
  if (!wlForm.domain.trim()) { MessagePlugin.warning('请填写域名'); return }
  const r = await addHostsecWhitelist(wlForm)
  if (r.ok) { MessagePlugin.success('已添加'); wlForm.domain = ''; wlForm.path_pattern = ''; loadWl() }
  else MessagePlugin.error(r.message || '失败')
}
async function delWl(row) {
  const r = await deleteHostsecWhitelist(row.id)
  if (r.ok) { MessagePlugin.success('已删除'); loadWl() }
}
async function loadLogs() {
  const r = await listHostsecActionLogs({ page: logPage.current, limit: logPage.pageSize })
  if (r.ok && r.data) { logs.value = r.data.rows || []; logPage.total = r.data.total || 0 }
}
async function rollback(row) {
  const r = await rollbackHostsecAction(row.id)
  if (r.ok) { MessagePlugin.success('已回滚'); loadLogs() }
  else MessagePlugin.error(r.message || '回滚失败')
}

onMounted(() => { loadPolicies(); loadWl(); loadLogs() })
</script>

<style scoped>
.hs-warn { margin-bottom: 16px; color: var(--td-warning); }
.hs-policy-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(360px, 1fr)); gap: 14px; margin-bottom: 16px; }
</style>
