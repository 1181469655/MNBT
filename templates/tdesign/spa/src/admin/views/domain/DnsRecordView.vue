<template>
  <div class="td-page">
    <div class="td-page-head">
      <div>
        <h3 class="td-page-title"><i class="mdi mdi-format-list-bulleted"></i>DNS 记录</h3>
        <p class="td-page-subtitle">全站 DNS 记录总览（最近 500 条）；删除会同步删除服务商上的记录</p>
      </div>
      <div class="td-page-actions">
        <t-button theme="default" variant="outline" @click="load">
          <i class="mdi mdi-refresh"></i> 刷新
        </t-button>
      </div>
    </div>

    <div class="td-table-wrap">
      <t-table row-key="id" :data="rows" :columns="columns" :loading="loading" table-layout="auto" stripe bordered>
        <template #type="{ row }">
          <t-tag theme="primary" variant="light" size="small">{{ row.type }}</t-tag>
        </template>
        <template #provider="{ row }">
          {{ row.provider_name ? `${row.provider_name}（${row.provider_slug}）` : `#${row.provider_id}` }}
        </template>
        <template #auto="{ row }">
          <t-tag :theme="row.auto == 1 ? 'default' : 'warning'" variant="light" size="small">
            {{ row.auto == 1 ? '自动' : '手动' }}
          </t-tag>
        </template>
        <template #operate="{ row }">
          <t-button theme="danger" variant="outline" size="small" @click="del(row)">删除</t-button>
        </template>
      </t-table>
    </div>
  </div>
</template>

<script setup>
import { ref, onMounted } from 'vue'
import { MessagePlugin, DialogPlugin } from 'tdesign-vue-next'
import { listDnsRecord, delDnsRecord } from '@/admin/api/domain'

const loading = ref(false)
const rows = ref([])

const columns = [
  { colKey: 'id', title: 'ID', width: 70 },
  { colKey: 'user', title: '用户', width: 130 },
  { colKey: 'provider', title: '服务商', minWidth: 160 },
  { colKey: 'domain', title: '主域名', minWidth: 150 },
  { colKey: 'name', title: '主机记录', width: 110 },
  { colKey: 'type', title: '类型', width: 90, align: 'center' },
  { colKey: 'value', title: '记录值', minWidth: 180 },
  { colKey: 'ttl', title: 'TTL', width: 90, align: 'center' },
  { colKey: 'auto', title: '来源', width: 90, align: 'center' },
  { colKey: 'created_at', title: '创建时间', width: 170 },
  { colKey: 'operate', title: '操作', width: 100, fixed: 'right' },
]

async function load() {
  loading.value = true
  const r = await listDnsRecord()
  loading.value = false
  if (r.ok && r.data) {
    rows.value = r.data.data || []
  } else if (!r.ok) {
    MessagePlugin.error(r.message || '加载失败')
  }
}

function del(row) {
  const dlg = DialogPlugin.confirm({
    header: '删除 DNS 记录',
    body: `确定删除 ${row.name}.${row.domain} 的 ${row.type} 记录吗？服务商上的记录也会被删除。`,
    theme: 'warning',
    onConfirm: async () => {
      const r = await delDnsRecord(row.id)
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
</style>
