<template>
  <div class="td-page">
    <div class="td-page-head">
      <div>
        <h3 class="td-page-title"><i class="mdi mdi-shield-search"></i>违禁词检查</h3>
        <p class="td-page-subtitle">按域名审查站点内容；命中按危险等级标记，不自动拦截</p>
      </div>
    </div>

    <div class="hs-stat-row">
      <div class="hs-stat"><span>累计检查</span><b>{{ stats.checks || 0 }}</b></div>
      <div class="hs-stat"><span>今日检查</span><b>{{ stats.today_checks || 0 }}</b></div>
      <div class="hs-stat"><span>累计命中</span><b>{{ stats.matches || 0 }}</b></div>
      <div class="hs-stat"><span>启用词条</span><b>{{ stats.words || 0 }}</b></div>
    </div>

    <div class="td-set-card">
      <div class="td-set-card-bd">
        <div class="td-form">
          <div class="td-form-note">
            选择域名后仅扫描该域名对应的站点目录（由系统解析，不接受手动传目录）。词库为全局词库，
            命中写入检查记录并按危险等级执行已配置的动作；默认只标记，不暂停站点或停用主机。
          </div>
          <div class="td-form-row">
            <label>选择域名 <span class="td-text-danger">*</span></label>
            <t-select
              v-model="selected"
              placeholder="可搜索并选择多个域名"
              multiple
              filterable
              clearable
              :loading="loadingDomains"
              style="max-width: 620px"
            >
              <t-option
                v-for="d in domains"
                :key="d.domain"
                :value="d.domain"
                :label="`${d.domain}${d.node_status === 'online' ? '' : '（节点离线）'}`"
              />
            </t-select>
            <div v-if="!domains.length && !loadingDomains" class="td-form-hint">暂无可检查域名，请先在「主机管理」添加主机</div>
          </div>
          <div class="td-form-row">
            <label>扫描方式</label>
            <t-radio-group v-model="form.scan_changed_only">
              <t-radio :value="false">全量扫描</t-radio>
              <t-radio :value="true">增量扫描（仅变更文件）</t-radio>
            </t-radio-group>
          </div>
          <div class="td-form-row">
            <label>单文件上限(MB)</label>
            <t-input-number v-model="form.max_file_size_mb" :min="1" :max="50" theme="normal" />
          </div>
          <div class="td-form-row">
            <label>单域名命中上限</label>
            <t-input-number v-model="form.max_matches" :min="1" :max="5000" theme="normal" />
          </div>
          <div class="td-form-actions">
            <t-button theme="primary" :loading="busy" :disabled="!selected.length" @click="start">
              <i class="mdi mdi-radar"></i> 开始检查
            </t-button>
            <t-button theme="default" variant="outline" @click="$router.push('/hostsec/records')">查看检查记录</t-button>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, reactive, onMounted } from 'vue'
import { MessagePlugin } from 'tdesign-vue-next'
import { listHostsecDomains, hostsecStats, runHostsecCheck } from '@/admin/api/hostsec'

const domains = ref([])
const selected = ref([])
const loadingDomains = ref(false)
const busy = ref(false)
const stats = ref({})
const form = reactive({ scan_changed_only: false, max_file_size_mb: 5, max_matches: 1000 })

async function load() {
  loadingDomains.value = true
  const [d, s] = await Promise.all([
    listHostsecDomains({ page: 1, limit: 200 }),
    hostsecStats(),
  ])
  loadingDomains.value = false
  if (d.ok && d.data) domains.value = d.data.rows || []
  if (s.ok && s.data) stats.value = s.data
}

async function start() {
  busy.value = true
  const r = await runHostsecCheck({
    domains: selected.value,
    scan_changed_only: form.scan_changed_only ? 'true' : 'false',
    max_file_size_mb: form.max_file_size_mb,
    max_matches: form.max_matches,
  })
  busy.value = false
  if (!r.ok) {
    MessagePlugin.error(r.message || '下发失败')
    return
  }
  const failed = (r.data?.failed || [])
  if (failed.length) {
    MessagePlugin.warning(`已下发 ${(r.data?.tasks || []).length} 个，失败 ${failed.length} 个：${failed[0].msg}`)
  } else {
    MessagePlugin.success(r.message || '检查任务已下发')
  }
  selected.value = []
}

onMounted(load)
</script>

<style scoped>
.hs-stat-row { display: flex; gap: 12px; margin-bottom: 16px; flex-wrap: wrap; }
.hs-stat { flex: 1; min-width: 130px; background: var(--td-bg-color-container); border: 1px solid var(--td-border); border-radius: var(--td-radius); padding: 14px 16px; display: flex; flex-direction: column; gap: 4px; }
.hs-stat span { color: var(--td-text-color-secondary); font-size: 12px; }
.hs-stat b { font-size: 22px; }
</style>
