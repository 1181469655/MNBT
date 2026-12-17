<template>
  <div class="td-page">
    <div class="td-page-head">
      <div>
        <h3 class="td-page-title"><i class="mdi mdi-web"></i>域名商品</h3>
        <p class="td-page-subtitle">基础域名与开通通道：CNAME 泛解析（提前配置）或 DNSPod API 自动解析</p>
      </div>
      <div class="td-page-actions">
        <t-button theme="default" variant="outline" @click="load">
          <i class="mdi mdi-refresh"></i> 刷新
        </t-button>
        <t-button theme="primary" @click="openEdit(null)">
          <i class="mdi mdi-plus"></i> 添加域名
        </t-button>
      </div>
    </div>

    <div class="td-table-wrap">
      <t-table row-key="id" :data="rows" :columns="columns" :loading="loading" table-layout="auto" stripe bordered>
        <template #channel="{ row }">
          <t-tag v-if="row.channel === 'dnspod'" theme="primary" variant="light" size="small">DNSPod API</t-tag>
          <t-tag v-else theme="success" variant="light" size="small">CNAME 泛解析</t-tag>
        </template>
        <template #provider="{ row }">
          {{ row.channel === 'dnspod' ? (row.provider_name || `#${row.provider_id}`) : '-' }}
        </template>
        <template #qk="{ row }">
          <t-tag :theme="row.qk === 'true' ? 'success' : 'default'" variant="light" size="small">
            {{ row.qk === 'true' ? '上架' : '下架' }}
          </t-tag>
        </template>
        <template #operate="{ row }">
          <div class="td-row-actions">
            <t-button theme="default" variant="outline" size="small" @click="openEdit(row)">编辑</t-button>
            <t-button theme="danger" variant="outline" size="small" @click="del(row)">删除</t-button>
          </div>
        </template>
      </t-table>
    </div>

    <t-dialog
      v-model:visible="editVisible"
      :header="editForm && editForm.id ? '编辑域名商品' : '添加域名商品'"
      :on-confirm="onSave"
      width="560px"
      :confirm-btn="{ loading: saving }"
    >
      <div class="td-form" v-if="editForm">
        <div class="td-form-row">
          <label>基础域名 <span class="td-text-danger">*</span></label>
          <t-input v-model="editForm.url" placeholder="如 example.com" />
          <div class="td-form-hint">用户将在其下开通 &lt;前缀&gt;.example.com 形式的免费二级域名</div>
        </div>
        <div class="td-form-row">
          <label>宝塔节点 <span class="td-text-danger">*</span></label>
          <t-select v-model="editForm.btdh" filterable placeholder="选择宝塔节点">
            <t-option v-for="n in nodes" :key="n.btdh" :value="n.btdh" :label="`${n.btdh}（${n.btip || '无IP'}）`" />
          </t-select>
        </div>
        <div class="td-form-row">
          <label>开通通道 <span class="td-text-danger">*</span></label>
          <t-select v-model="editForm.channel">
            <t-option value="cname" label="CNAME 泛解析（提前把 *.基础域名 解析到节点）" />
            <t-option value="dnspod" label="DNSPod API（绑定时自动建 A 记录）" />
          </t-select>
        </div>
        <div class="td-form-row" v-if="editForm.channel === 'dnspod'">
          <label>DNS 服务商 <span class="td-text-danger">*</span></label>
          <t-select v-model="editForm.provider_id" placeholder="选择已启用的服务商">
            <t-option v-for="p in providers" :key="p.id" :value="p.id" :label="`${p.name}（${p.slug}）`" />
          </t-select>
          <div class="td-form-hint" v-if="!providers.length">暂无启用的服务商，请先在「DNS 服务商」中配置</div>
        </div>
        <div class="td-form-row">
          <label>说明</label>
          <t-input v-model="editForm.js" placeholder="展示给用户的域名说明" />
        </div>
        <div class="td-form-row">
          <label>上架</label>
          <t-select v-model="editForm.qk">
            <t-option value="true" label="上架" />
            <t-option value="false" label="下架" />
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
  listDomainProduct,
  addDomainProduct,
  editDomainProduct,
  delDomainProduct,
  domainOptions,
} from '@/admin/api/domain'

const loading = ref(false)
const saving = ref(false)
const rows = ref([])
const nodes = ref([])
const providers = ref([])

const columns = [
  { colKey: 'id', title: 'ID', width: 70 },
  { colKey: 'url', title: '基础域名', minWidth: 180 },
  { colKey: 'btdh', title: '宝塔节点', minWidth: 140 },
  { colKey: 'channel', title: '通道', width: 140, align: 'center' },
  { colKey: 'provider', title: '服务商', minWidth: 120 },
  { colKey: 'js', title: '说明', minWidth: 160, ellipsis: true },
  { colKey: 'qk', title: '状态', width: 90, align: 'center' },
  { colKey: 'created_at', title: '添加时间', width: 170 },
  { colKey: 'operate', title: '操作', width: 150, fixed: 'right' },
]

const editVisible = ref(false)
const editForm = ref(null)

async function load() {
  loading.value = true
  const r = await listDomainProduct()
  loading.value = false
  if (r.ok && r.data) {
    rows.value = r.data.data || []
  } else if (!r.ok) {
    MessagePlugin.error(r.message || '加载失败')
  }
}

async function loadOptions() {
  const r = await domainOptions()
  if (r.ok && r.data) {
    nodes.value = r.data.nodes || []
    providers.value = r.data.providers || []
  }
}

function openEdit(row) {
  editForm.value = reactive({
    id: row ? row.id : 0,
    url: row ? row.url || '' : '',
    btdh: row ? row.btdh || '' : '',
    channel: row ? (row.channel === 'dnspod' ? 'dnspod' : 'cname') : 'cname',
    provider_id: row && row.provider_id ? Number(row.provider_id) : null,
    js: row ? row.js || '' : '',
    qk: row ? (row.qk === 'true' ? 'true' : 'false') : 'true',
  })
  editVisible.value = true
}

async function onSave() {
  const f = editForm.value
  if (!f.url || !f.btdh) {
    MessagePlugin.warning('基础域名与宝塔节点必填')
    return
  }
  if (f.channel === 'dnspod' && !f.provider_id) {
    MessagePlugin.warning('DNSPod 通道必须选择 DNS 服务商')
    return
  }
  saving.value = true
  const data = {
    id: f.id || undefined,
    url: f.url.trim(),
    btdh: f.btdh,
    channel: f.channel,
    provider_id: f.channel === 'dnspod' ? Number(f.provider_id) : 0,
    js: f.js,
    qk: f.qk,
  }
  const r = f.id ? await editDomainProduct(data) : await addDomainProduct(data)
  saving.value = false
  if (r.ok) {
    MessagePlugin.success(r.message || '保存成功')
    editVisible.value = false
    load()
  } else {
    MessagePlugin.error(r.message || '保存失败')
  }
}

function del(row) {
  const dlg = DialogPlugin.confirm({
    header: '删除域名商品',
    body: `确定删除基础域名「${row.url}」吗？已绑定的域名不受影响。`,
    theme: 'warning',
    onConfirm: async () => {
      const r = await delDomainProduct(row.id)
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
  loadOptions()
})
</script>

<style scoped>
.td-page-actions {
  display: flex;
  gap: 8px;
}
</style>
