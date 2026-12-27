<template>
  <div class="td-page">
    <div class="td-page-head">
      <div>
        <h3 class="td-page-title"><i class="mdi mdi-format-list-bulleted-type"></i>词库设置</h3>
        <p class="td-page-subtitle">开源词库快照 + 自定义词；按危险等级标记，默认只记录不拦截</p>
      </div>
      <div>
        <t-button theme="default" variant="outline" @click="openImport"><i class="mdi mdi-import"></i> 导入开源词库</t-button>
        <t-button theme="primary" @click="openAdd" style="margin-left: 8px"><i class="mdi mdi-plus"></i> 添加词</t-button>
      </div>
    </div>

    <div class="hs-stat-row">
      <div class="hs-stat"><span>总词条</span><b>{{ stats.total || 0 }}</b></div>
      <div class="hs-stat"><span>启用词条</span><b>{{ stats.enabled || 0 }}</b></div>
      <div class="hs-stat" v-for="l in byLevel" :key="l.level"><span>L{{ l.level }}</span><b>{{ l.n }}</b></div>
    </div>

    <div class="td-set-card" v-if="Object.keys(sources).length">
      <div class="td-set-card-bd">
        <div class="td-form-note">
          <b>词库来源:</b>
          <span v-for="(s, k) in sources" :key="k" class="hs-source">
            {{ s.name }}（{{ s.license }}）<a v-if="s.url" :href="s.url" target="_blank" rel="noopener">仓库</a>
          </span>
          <br />
          上游词库仅提供词与分类，危险等级由本系统按分类映射后可在列表中逐条修改。
          词表快照请按 NOTICE 放置后导入；词库只作辅助检测，内容合规性请自行评估。
        </div>
      </div>
    </div>

    <div class="td-table-wrap">
      <div class="td-toolbar">
        <t-input v-model="filter.keyword" placeholder="搜索词" clearable style="width: 200px" @enter="reload" />
        <t-select v-model="filter.level" placeholder="等级" style="width: 110px" @change="reload">
          <t-option :value="0" label="全部" />
          <t-option :value="1" label="L1 低" />
          <t-option :value="2" label="L2 中" />
          <t-option :value="3" label="L3 高" />
          <t-option :value="4" label="L4 严重" />
        </t-select>
        <t-select v-model="filter.source" placeholder="来源" style="width: 140px" @change="reload">
          <t-option value="" label="全部来源" />
          <t-option v-for="(s, k) in sources" :key="k" :value="k" :label="s.name" />
        </t-select>
        <t-select v-model="filter.enabled" placeholder="状态" style="width: 110px" @change="reload">
          <t-option value="" label="全部状态" />
          <t-option value="1" label="启用" />
          <t-option value="0" label="停用" />
        </t-select>
        <div class="td-toolbar-spacer"></div>
        <t-button theme="default" variant="outline" @click="reload"><i class="mdi mdi-refresh"></i> 刷新</t-button>
      </div>
      <t-table row-key="id" :data="rows" :columns="columns" :loading="loading" :pagination="page"
        table-layout="auto" stripe bordered @page-change="p => { page.current = p.current; load() }">
        <template #level="{ row }"><LevelBadge :level="row.level" /></template>
        <template #enabled="{ row }">
          <t-switch :value="Number(row.enabled) === 1" @change="v => toggle(row, v)" />
        </template>
        <template #source="{ row }">{{ sources[row.source]?.name || row.source }}</template>
        <template #operate="{ row }">
          <t-button theme="default" variant="text" size="small" @click="edit(row)">编辑</t-button>
          <t-popconfirm content="确定删除该词？" @confirm="del(row)">
            <t-button theme="danger" variant="text" size="small">删除</t-button>
          </t-popconfirm>
        </template>
      </t-table>
    </div>

    <t-dialog v-model:visible="addVisible" :header="editId ? '编辑词条' : '添加词条'" :on-confirm="save" width="520px">
      <div class="td-form">
        <div class="td-form-row"><label>词 <span class="td-text-danger">*</span></label><t-input v-model="form.word" /></div>
        <div class="td-form-row"><label>分类</label><t-input v-model="form.category" placeholder="如 porn / politics / custom" /></div>
        <div class="td-form-row">
          <label>危险等级</label>
          <t-select v-model="form.level">
            <t-option :value="1" label="L1 低（广告/垃圾信息）" />
            <t-option :value="2" label="L2 中（辱骂/低俗）" />
            <t-option :value="3" label="L3 高（色情/赌博/诈骗/政治）" />
            <t-option :value="4" label="L4 严重（暴恐/违禁品/重大违法）" />
          </t-select>
        </div>
      </div>
    </t-dialog>

    <t-dialog v-model:visible="importVisible" header="导入开源词库快照" :on-confirm="doImport" width="680px">
      <div class="td-form">
        <div class="td-form-note">
          每行一个词；也可用 <code>词,分类,等级</code> 三列格式。支持 <code>#</code> 注释。单次最多 20000 行。
        </div>
        <div class="td-form-row">
          <label>来源</label>
          <t-select v-model="importForm.source">
            <t-option v-for="(s, k) in sources" :key="k" :value="k" :label="`${s.name}（${s.license}）`" />
          </t-select>
        </div>
        <div class="td-form-row"><label>版本/文件标记</label><t-input v-model="importForm.source_ref" placeholder="如 commit 或词库文件名" /></div>
        <div class="td-form-row"><label>默认分类</label><t-input v-model="importForm.category" placeholder="留空则按来源分类映射" /></div>
        <div class="td-form-row">
          <label>默认等级</label>
          <t-select v-model="importForm.level">
            <t-option :value="0" label="按分类自动映射" />
            <t-option :value="1" label="L1" /><t-option :value="2" label="L2" />
            <t-option :value="3" label="L3" /><t-option :value="4" label="L4" />
          </t-select>
        </div>
        <div class="td-form-switch">
          <div class="td-form-switch-txt"><strong>覆盖已有词的等级/分类</strong><span>关闭则只新增不存在的词</span></div>
          <t-switch v-model="importForm.overwrite" />
        </div>
        <div class="td-form-row"><label>词表内容</label><t-textarea v-model="importForm.lines" :autosize="{ minRows: 8, maxRows: 16 }" placeholder="每行一个词" /></div>
      </div>
    </t-dialog>
  </div>
</template>

<script setup>
import { ref, reactive, h, onMounted } from 'vue'
import { MessagePlugin } from 'tdesign-vue-next'
import {
  listHostsecWords, hostsecWordStats, addHostsecWord, updateHostsecWord,
  deleteHostsecWord, importHostsecWords,
} from '@/admin/api/hostsec'

const LevelBadge = (props) => h('span', { class: 'td-chip ' + (props.level >= 4 ? 'td-chip-danger' : props.level >= 3 ? 'td-chip-warning' : 'td-chip-info') }, 'L' + (props.level || 1))
LevelBadge.props = ['level']

const rows = ref([])
const stats = ref({})
const byLevel = ref([])
const sources = ref({})
const loading = ref(false)
const page = reactive({ current: 1, pageSize: 20, total: 0, showJumper: true })
const filter = reactive({ keyword: '', level: 0, source: '', enabled: '' })
const addVisible = ref(false)
const editId = ref(0)
const form = reactive({ word: '', category: 'custom', level: 1 })
const importVisible = ref(false)
const importForm = reactive({ source: 'konsheng', source_ref: '', category: '', level: 0, overwrite: true, lines: '' })

const columns = [
  { colKey: 'word_raw', title: '词', width: 200, ellipsis: true },
  { colKey: 'category', title: '分类', width: 130, ellipsis: true },
  { colKey: 'level', title: '等级', width: 90 },
  { colKey: 'source', title: '来源', width: 140 },
  { colKey: 'enabled', title: '启用', width: 80 },
  { colKey: 'created_at', title: '添加时间', width: 160 },
  { colKey: 'operate', title: '操作', width: 130, fixed: 'right' },
]

async function load() {
  loading.value = true
  const p = { page: page.current, limit: page.pageSize }
  Object.assign(p, filter)
  const [list, st] = await Promise.all([listHostsecWords(p), hostsecWordStats()])
  loading.value = false
  if (list.ok && list.data) { rows.value = list.data.rows || []; page.total = list.data.total || 0 }
  if (st.ok && st.data) {
    stats.value = st.data.stats || {}
    byLevel.value = st.data.stats?.by_level || []
    sources.value = st.data.sources || {}
  }
}
function reload() { page.current = 1; load() }
function openAdd() { editId.value = 0; form.word = ''; form.category = 'custom'; form.level = 1; addVisible.value = true }
function edit(row) { editId.value = row.id; form.word = row.word_raw; form.category = row.category; form.level = Number(row.level); addVisible.value = true }
async function save() {
  if (!form.word.trim()) { MessagePlugin.warning('请填写词'); return }
  const r = editId.value ? await updateHostsecWord(editId.value, { word_raw: form.word, category: form.category, level: form.level })
    : await addHostsecWord({ word: form.word, category: form.category, level: form.level })
  if (r.ok) { MessagePlugin.success('已保存'); addVisible.value = false; load() }
  else MessagePlugin.error(r.message || '保存失败')
}
async function toggle(row, v) {
  const r = await updateHostsecWord(row.id, { enabled: v ? 1 : 0 })
  if (r.ok) row.enabled = v ? 1 : 0
  else MessagePlugin.error(r.message || '失败')
}
async function del(row) {
  const r = await deleteHostsecWord(row.id)
  if (r.ok) { MessagePlugin.success('已删除'); load() }
  else MessagePlugin.error(r.message || '失败')
}
function openImport() { importForm.lines = ''; importVisible.value = true }
async function doImport() {
  if (!importForm.lines.trim()) { MessagePlugin.warning('请粘贴词表内容'); return }
  const r = await importHostsecWords({ ...importForm, overwrite: importForm.overwrite ? 'true' : 'false' })
  if (r.ok) { MessagePlugin.success(r.message || '导入完成'); importVisible.value = false; load() }
  else MessagePlugin.error(r.message || '导入失败')
}

onMounted(load)
</script>

<style scoped>
.hs-stat-row { display: flex; gap: 12px; margin-bottom: 16px; flex-wrap: wrap; }
.hs-stat { flex: 1; min-width: 110px; background: var(--td-bg-color-container); border: 1px solid var(--td-border); border-radius: var(--td-radius); padding: 12px 14px; display: flex; flex-direction: column; gap: 4px; }
.hs-stat span { color: var(--td-text-color-secondary); font-size: 12px; }
.hs-stat b { font-size: 20px; }
.hs-source { margin-left: 10px; }
.hs-source a { margin-left: 4px; }
</style>
