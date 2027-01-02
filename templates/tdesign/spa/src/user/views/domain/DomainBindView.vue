<template>
  <div class="td-page">
    <div class="td-page-head">
      <div>
        <h3 class="td-page-title"><i class="mdi mdi-web"></i>域名绑定</h3>
        <p class="td-page-subtitle">
          主域名 {{ main || '-' }}
          <span v-if="limit > 0">，最多可绑定 {{ limit }} 个域名</span>
        </p>
      </div>
      <div class="td-page-actions">
        <t-button theme="default" variant="outline" @click="load">
          <i class="mdi mdi-refresh"></i> 刷新
        </t-button>
        <t-button theme="primary" @click="openAdd">
          <i class="mdi mdi-plus"></i> 添加域名
        </t-button>
      </div>
    </div>

    <t-alert theme="info" :close="false" class="td-domain-hint">
      <template #message>
        自定义域名请先将 A 记录指向本节点 IP；本站提供的免费二级域名选择对应基础域名即可直接开通，
        DNSPod 通道会由系统自动创建解析记录。
      </template>
    </t-alert>

    <div class="td-table-wrap">
      <t-table row-key="name" :data="rows" :columns="columns" :loading="loading" table-layout="auto" stripe bordered>
        <template #name="{ row }">
          <a :href="`http://${row.name}${row.port ? ':' + row.port : ''}/`" target="_blank" rel="noopener">{{ row.name }}</a>
        </template>
        <template #operate="{ row }">
          <div class="td-row-actions">
            <t-button theme="default" variant="outline" size="small" @click="openRename(row)">修改前缀</t-button>
            <t-button theme="danger" variant="outline" size="small" @click="del(row)">删除</t-button>
          </div>
        </template>
      </t-table>
    </div>

    <!-- 添加域名 -->
    <t-dialog v-model:visible="addVisible" header="添加域名" :on-confirm="onAdd" width="520px" :confirm-btn="{ loading: saving }">
      <div class="td-form">
        <div class="td-form-row">
          <label>绑定方式</label>
          <t-radio-group v-model="addMode">
            <t-radio value="sub">免费二级域名</t-radio>
            <t-radio value="custom">自定义域名</t-radio>
          </t-radio-group>
        </div>

        <template v-if="addMode === 'sub'">
          <div class="td-form-row">
            <label>基础域名</label>
            <t-select v-model="addBase" placeholder="选择基础域名" @change="onBaseChange">
              <t-option v-for="d in available" :key="d.url" :value="d.url" :label="`${d.url}${d.js ? '（' + d.js + '）' : ''}`" />
            </t-select>
            <div class="td-form-hint" v-if="!available.length">当前节点暂未提供免费二级域名</div>
          </div>
          <div class="td-form-row">
            <label>前缀</label>
            <t-input v-model="addPrefix" placeholder="数字和字母，1~24 位" />
          </div>
          <div class="td-form-row" v-if="currentChannel">
            <label>开通通道</label>
            <t-tag :theme="currentChannel === 'dnspod' ? 'primary' : 'success'" variant="light">
              {{ currentChannel === 'dnspod' ? 'DNSPod API 自动解析' : 'CNAME 泛解析' }}
            </t-tag>
          </div>
        </template>

        <div class="td-form-row" v-else>
          <label>域名</label>
          <div v-if="dnsHint" class="td-domain-dns">
            <div class="td-domain-dns-title">域名解析说明</div>
            <div class="td-domain-dns-text">{{ dnsHint }}</div>
          </div>
          <t-input v-model="addCustom" placeholder="例如 www.example.com" />
        </div>

        <div class="td-form-row">
          <label>子目录</label>
          <t-select v-model="addPath">
            <t-option v-for="d in dirs" :key="d" :value="d" :label="d === '/' ? '/（整站）' : d" />
          </t-select>
        </div>
      </div>
    </t-dialog>

    <!-- 修改前缀 -->
    <t-dialog v-model:visible="renameVisible" header="修改域名前缀" :on-confirm="onRename" width="480px" :confirm-btn="{ loading: saving }">
      <div class="td-form" v-if="renameForm">
        <div class="td-form-row">
          <label>原域名</label>
          <t-input :value="renameForm.name" disabled />
        </div>
        <div class="td-form-row">
          <label>新前缀</label>
          <t-input v-model="renameForm.prefix" placeholder="数字和字母，1~24 位" />
        </div>
        <div class="td-form-row">
          <label>子目录</label>
          <t-select v-model="renameForm.path">
            <t-option v-for="d in dirs" :key="d" :value="d" :label="d === '/' ? '/（整站）' : d" />
          </t-select>
        </div>
      </div>
    </t-dialog>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { MessagePlugin, DialogPlugin } from 'tdesign-vue-next'
import {
  getDomainBindings,
  getAvailableDomains,
  addDomain,
  renameDomain,
  deleteDomain,
} from '@/user/api/domain'

const loading = ref(false)
const saving = ref(false)
const rows = ref([])
const dirs = ref(['/'])
const main = ref('')
const limit = ref(0)
const dnsHint = ref('')
const available = ref([])


const columns = [
  { colKey: 'name', title: '域名', minWidth: 220 },
  { colKey: 'port', title: '端口', width: 90, align: 'center' },
  { colKey: 'path', title: '目录', minWidth: 120 },
  { colKey: 'addtime', title: '添加时间', width: 170 },
  { colKey: 'operate', title: '操作', width: 190, fixed: 'right' },
]

const addVisible = ref(false)
const addMode = ref('sub')
const addBase = ref('')
const addPrefix = ref('')
const addCustom = ref('')
const addPath = ref('/')

const currentChannel = computed(() => {
  const hit = available.value.find((d) => d.url === addBase.value)
  return hit ? hit.channel : ''
})

const renameVisible = ref(false)
const renameForm = ref(null)

async function load() {
  loading.value = true
  const r = await getDomainBindings()
  loading.value = false
  if (r.ok && r.data) {
    rows.value = r.data.urls || []
    dirs.value = r.data.dirs && r.data.dirs.length ? r.data.dirs : ['/']
    main.value = r.data.main || ''
    dnsHint.value = r.data.als || ''
    limit.value = r.data.limit || 0
  } else if (!r.ok) {
    MessagePlugin.error(r.message || '加载失败')
  }
}

async function loadAvailable() {
  const r = await getAvailableDomains()
  if (r.ok && r.data) {
    available.value = r.data || []
    if (!addBase.value && available.value.length) {
      addBase.value = available.value[0].url
    }
  }
}

function onBaseChange() {
  addPrefix.value = ''
}

function openAdd() {
  addMode.value = available.value.length ? 'sub' : 'custom'
  addPrefix.value = ''
  addCustom.value = ''
  addPath.value = '/'
  addVisible.value = true
}

async function onAdd() {
  let domain = ''
  if (addMode.value === 'sub') {
    if (!addBase.value) {
      MessagePlugin.warning('请选择基础域名')
      return
    }
    if (!/^[0-9a-zA-Z]{1,24}$/.test(addPrefix.value)) {
      MessagePlugin.warning('前缀只能为数字和字母（1~24 位）')
      return
    }
    domain = `${addPrefix.value.toLowerCase()}.${addBase.value}`
  } else {
    domain = (addCustom.value || '').trim().toLowerCase()
    if (!domain) {
      MessagePlugin.warning('请填写域名')
      return
    }
  }

  saving.value = true
  const r = await addDomain(domain, addPath.value)
  saving.value = false
  if (r.ok) {
    if (r.data && r.data.dns_ok === false) {
      MessagePlugin.warning(r.message || '域名已添加，但解析记录创建失败')
    } else {
      MessagePlugin.success(r.message || '添加成功')
    }
    addVisible.value = false
    load()
  } else {
    MessagePlugin.error(r.message || '添加失败')
  }
}

function openRename(row) {
  const dot = row.name.indexOf('.')
  renameForm.value = {
    name: row.name,
    prefix: dot > 0 ? row.name.substring(0, dot) : row.name,
    path: row.path || '/',
    port: row.port || '80',
  }
  renameVisible.value = true
}

async function onRename() {
  const f = renameForm.value
  if (!f) return
  if (!/^[0-9a-zA-Z]{1,24}$/.test(f.prefix)) {
    MessagePlugin.warning('前缀只能为数字和字母（1~24 位）')
    return
  }
  saving.value = true
  const r = await renameDomain(f.name, f.prefix.toLowerCase(), f.path, f.port)
  saving.value = false
  if (r.ok) {
    MessagePlugin.success(r.message || '修改成功')
    renameVisible.value = false
    load()
  } else {
    MessagePlugin.error(r.message || '修改失败')
  }
}

function del(row) {
  const dlg = DialogPlugin.confirm({
    header: '删除域名',
    body: `确定删除域名「${row.name}」吗？`,
    theme: 'warning',
    onConfirm: async () => {
      const r = await deleteDomain(row.name, row.path || '/', row.port || '80')
      if (r.ok) {
        MessagePlugin.success('删除成功')
        load()
      } else {
        MessagePlugin.error(r.message || '删除失败')
      }
      dlg.destroy()
    },
  })
}

onMounted(() => {
  load()
  loadAvailable()
})
</script>

<style scoped>
.td-page-actions {
  display: flex;
  gap: 8px;
}
.td-domain-hint {
  margin-bottom: 12px;
}
.td-domain-dns {
  margin-bottom: 8px;
  padding: 9px 12px;
  background: #e8f3ff;
  border: 1px solid #bbd8ff;
  border-radius: 6px;
  font-size: 12px;
  line-height: 1.55;
  color: #4b5563;
  white-space: pre-wrap;
  word-break: break-all;
}
.td-domain-dns-title {
  font-weight: 600;
  color: #0052d9;
  margin-bottom: 2px;
}
.td-domain-dns-text {
  color: #1f2329;
}
</style>
