<template>
  <div class="td-page">
    <div class="td-page-head">
      <div>
        <h3 class="td-page-title"><i class="mdi mdi-dns-outline"></i>我的 DNS 记录</h3>
        <p class="td-page-subtitle">仅 DNSPod API 通道的基础域名支持在此自助管理解析记录</p>
      </div>
      <div class="td-page-actions">
        <t-button theme="default" variant="outline" @click="load">
          <i class="mdi mdi-refresh"></i> 刷新
        </t-button>
        <t-button theme="primary" :disabled="!dnsDomains.length" @click="openAdd">
          <i class="mdi mdi-plus"></i> 添加记录
        </t-button>
      </div>
    </div>

    <div class="td-table-wrap">
      <t-table row-key="id" :data="rows" :columns="columns" :loading="loading" table-layout="auto" stripe bordered>
        <template #type="{ row }">
          <t-tag theme="primary" variant="light" size="small">{{ row.type }}</t-tag>
        </template>
        <template #auto="{ row }">
          <t-tag :theme="row.auto == 1 ? 'default' : 'warning'" variant="light" size="small">
            {{ row.auto == 1 ? '系统自动' : '手动' }}
          </t-tag>
        </template>
        <template #operate="{ row }">
          <t-button theme="danger" variant="outline" size="small" @click="del(row)">删除</t-button>
        </template>
      </t-table>
    </div>

    <t-dialog v-model:visible="addVisible" header="添加 DNS 记录" :on-confirm="onAdd" width="520px" :confirm-btn="{ loading: saving }">
      <div class="td-form">
        <div class="td-form-row">
          <label>主域名</label>
          <t-select v-model="form.domain" placeholder="选择已开通的域名">
            <t-option v-for="d in dnsDomains" :key="d.url" :value="d.url" :label="d.url" />
          </t-select>
        </div>
        <div class="td-form-row">
          <label>主机记录</label>
          <t-input v-model="form.name" placeholder="@ 表示主域名，如 www" />
        </div>
        <div class="td-form-row">
          <label>记录类型</label>
          <t-select v-model="form.type">
            <t-option value="A" label="A" />
            <t-option value="AAAA" label="AAAA" />
            <t-option value="CNAME" label="CNAME" />
            <t-option value="TXT" label="TXT" />
            <t-option value="MX" label="MX" />
          </t-select>
        </div>
        <div class="td-form-row">
          <label>记录值</label>
          <t-input v-model="form.value" :placeholder="form.type === 'A' ? '如 1.2.3.4' : '目标地址或文本'" />
        </div>
        <div class="td-form-row">
          <label>TTL（秒）</label>
          <t-input-number v-model="form.ttl" :min="1" :max="86400" :step="60" />
        </div>
      </div>
    </t-dialog>
  </div>
</template>

<script setup>
import { ref, reactive, computed, onMounted } from 'vue'
import { MessagePlugin, DialogPlugin } from 'tdesign-vue-next'
import { getMyDnsRecords, getAvailableDomains, addDnsRecord, deleteDnsRecord } from '@/user/api/domain'

const loading = ref(false)
const saving = ref(false)
const rows = ref([])
const available = ref([])

const dnsDomains = computed(() => available.value.filter((d) => d.channel === 'dnspod'))

const columns = [
  { colKey: 'domain', title: '主域名', minWidth: 150 },
  { colKey: 'name', title: '主机记录', width: 120 },
  { colKey: 'type', title: '类型', width: 90, align: 'center' },
  { colKey: 'value', title: '记录值', minWidth: 200 },
  { colKey: 'ttl', title: 'TTL', width: 90, align: 'center' },
  { colKey: 'auto', title: '来源', width: 110, align: 'center' },
  { colKey: 'created_at', title: '创建时间', width: 170 },
  { colKey: 'operate', title: '操作', width: 100, fixed: 'right' },
]

const addVisible = ref(false)
const form = reactive({ domain: '', name: '@', type: 'A', value: '', ttl: 600 })

async function load() {
  loading.value = true
  const r = await getMyDnsRecords()
  loading.value = false
  if (r.ok && r.data) {
    rows.value = r.data.data || []
  } else if (!r.ok) {
    MessagePlugin.error(r.message || '加载失败')
  }
}

async function loadAvailable() {
  const r = await getAvailableDomains()
  if (r.ok && r.data) {
    available.value = r.data || []
  }
}

function openAdd() {
  form.domain = dnsDomains.value.length ? dnsDomains.value[0].url : ''
  form.name = '@'
  form.type = 'A'
  form.value = ''
  form.ttl = 600
  addVisible.value = true
}

async function onAdd() {
  if (!form.domain) {
    MessagePlugin.warning('请选择主域名')
    return
  }
  if (!form.value) {
    MessagePlugin.warning('请填写记录值')
    return
  }
  saving.value = true
  const r = await addDnsRecord({
    domain: form.domain,
    name: form.name || '@',
    type: form.type,
    value: form.value,
    ttl: form.ttl,
  })
  saving.value = false
  if (r.ok) {
    MessagePlugin.success(r.message || '添加成功')
    addVisible.value = false
    load()
  } else {
    MessagePlugin.error(r.message || '添加失败')
  }
}

function del(row) {
  const dlg = DialogPlugin.confirm({
    header: '删除 DNS 记录',
    body: `确定删除 ${row.name}.${row.domain} 的 ${row.type} 记录吗？`,
    theme: 'warning',
    onConfirm: async () => {
      const r = await deleteDnsRecord(row.id)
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
</style>
