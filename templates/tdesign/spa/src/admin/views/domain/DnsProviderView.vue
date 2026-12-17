<template>
  <div class="td-page">
    <div class="td-page-head">
      <div>
        <h3 class="td-page-title"><i class="mdi mdi-dns"></i>DNS 服务商</h3>
        <p class="td-page-subtitle">DNSPod（腾讯云 API 3.0）密钥配置，SecretKey 密文存储且不回传</p>
      </div>
      <div class="td-page-actions">
        <t-button theme="default" variant="outline" @click="load">
          <i class="mdi mdi-refresh"></i> 刷新
        </t-button>
        <t-button theme="primary" @click="openEdit(null)">
          <i class="mdi mdi-plus"></i> 添加服务商
        </t-button>
      </div>
    </div>

    <div class="td-table-wrap">
      <t-table row-key="id" :data="rows" :columns="columns" :loading="loading" table-layout="auto" stripe bordered>
        <template #slug="{ row }">
          <t-tag theme="primary" variant="light" size="small">{{ row.slug }}</t-tag>
        </template>
        <template #api_id="{ row }">
          <span class="td-mono">{{ mask(row.api_id) }}</span>
        </template>
        <template #has_secret="{ row }">
          <t-tag :theme="row.has_secret ? 'success' : 'warning'" variant="light" size="small">
            {{ row.has_secret ? '已配置' : '未配置' }}
          </t-tag>
        </template>
        <template #qk="{ row }">
          <t-tag :theme="row.qk === 'true' ? 'success' : 'default'" variant="light" size="small">
            {{ row.qk === 'true' ? '启用' : '禁用' }}
          </t-tag>
        </template>
        <template #operate="{ row }">
          <div class="td-row-actions">
            <t-button theme="default" variant="outline" size="small" @click="openEdit(row)">编辑</t-button>
            <t-button theme="default" variant="outline" size="small" :loading="testingId === row.id" @click="test(row)">测试</t-button>
            <t-button theme="danger" variant="outline" size="small" @click="del(row)">删除</t-button>
          </div>
        </template>
      </t-table>
    </div>

    <t-dialog
      v-model:visible="editVisible"
      :header="editForm && editForm.id ? '编辑 DNS 服务商' : '添加 DNS 服务商'"
      :on-confirm="onSave"
      width="540px"
      :confirm-btn="{ loading: saving }"
    >
      <div class="td-form" v-if="editForm">
        <div class="td-form-row">
          <label>服务商类型</label>
          <t-input value="DNSPod（腾讯云）" disabled />
        </div>
        <div class="td-form-row">
          <label>显示名 <span class="td-text-danger">*</span></label>
          <t-input v-model="editForm.name" placeholder="如：我的 DNSPod 账号" />
        </div>
        <div class="td-form-row">
          <label>SecretId <span class="td-text-danger">*</span></label>
          <t-input v-model="editForm.api_id" placeholder="腾讯云 API 密钥 SecretId（AKID 开头）" />
        </div>
        <div class="td-form-row">
          <label>SecretKey <span class="td-text-danger" v-if="!editForm.id">*</span></label>
          <t-input v-model="editForm.api_secret" type="password" :placeholder="editForm.id ? '留空表示不修改' : '腾讯云 API 密钥 SecretKey'" />
          <div class="td-form-hint">DNSPod 旧版 API Token 已停用，请使用腾讯云 API 3.0 密钥</div>
        </div>
        <div class="td-form-row">
          <label>启用</label>
          <t-select v-model="editForm.qk">
            <t-option value="true" label="启用" />
            <t-option value="false" label="禁用" />
          </t-select>
        </div>
      </div>
    </t-dialog>
  </div>
</template>

<script setup>
import { ref, reactive, onMounted } from 'vue'
import { MessagePlugin, DialogPlugin } from 'tdesign-vue-next'
import {
  listDnsProvider,
  addDnsProvider,
  editDnsProvider,
  delDnsProvider,
  testDnsProvider,
} from '@/admin/api/domain'

const loading = ref(false)
const saving = ref(false)
const testingId = ref(0)
const rows = ref([])

const columns = [
  { colKey: 'id', title: 'ID', width: 70 },
  { colKey: 'slug', title: '类型', width: 110, align: 'center' },
  { colKey: 'name', title: '显示名', minWidth: 140 },
  { colKey: 'api_id', title: 'SecretId', minWidth: 160 },
  { colKey: 'has_secret', title: 'SecretKey', width: 110, align: 'center' },
  { colKey: 'qk', title: '状态', width: 90, align: 'center' },
  { colKey: 'created_at', title: '添加时间', width: 170 },
  { colKey: 'operate', title: '操作', width: 210, fixed: 'right' },
]

const editVisible = ref(false)
const editForm = ref(null)

function mask(value) {
  const s = String(value || '')
  return s.length > 8 ? `${s.slice(0, 8)}...` : s
}

async function load() {
  loading.value = true
  const r = await listDnsProvider()
  loading.value = false
  if (r.ok && r.data) {
    rows.value = r.data.data || []
  } else if (!r.ok) {
    MessagePlugin.error(r.message || '加载失败')
  }
}

function openEdit(row) {
  editForm.value = reactive({
    id: row ? row.id : 0,
    name: row ? row.name || '' : '',
    api_id: row ? row.api_id || '' : '',
    api_secret: '',
    qk: row ? (row.qk === 'true' ? 'true' : 'false') : 'true',
  })
  editVisible.value = true
}

async function onSave() {
  const f = editForm.value
  if (!f.name || !f.api_id || (!f.id && !f.api_secret)) {
    MessagePlugin.warning('显示名、SecretId 必填；新增时 SecretKey 也必填')
    return
  }
  saving.value = true
  const data = {
    id: f.id || undefined,
    name: f.name,
    api_id: f.api_id,
    api_secret: f.api_secret,
    qk: f.qk,
  }
  const r = f.id ? await editDnsProvider(data) : await addDnsProvider(data)
  saving.value = false
  if (r.ok) {
    MessagePlugin.success(r.message || '保存成功')
    editVisible.value = false
    load()
  } else {
    MessagePlugin.error(r.message || '保存失败')
  }
}

async function test(row) {
  testingId.value = row.id
  const r = await testDnsProvider(row.id)
  testingId.value = 0
  if (r.ok) {
    MessagePlugin.success(r.message || '测试成功')
  } else {
    MessagePlugin.error(r.message || '测试失败')
  }
}

function del(row) {
  const dlg = DialogPlugin.confirm({
    header: '删除 DNS 服务商',
    body: `确定删除「${row.name}」吗？其下本地 DNS 记录镜像会一并删除。`,
    theme: 'warning',
    onConfirm: async () => {
      const r = await delDnsProvider(row.id)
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

onMounted(load)
</script>

<style scoped>
.td-page-actions {
  display: flex;
  gap: 8px;
}
.td-mono {
  font-family: ui-monospace, SFMono-Regular, Consolas, monospace;
}
</style>
