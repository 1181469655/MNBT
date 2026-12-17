<template>
  <div class="td-page">
    <div class="td-page-head">
      <div>
        <h3 class="td-page-title"><i class="mdi mdi-key-chain"></i>API 密钥</h3>
        <p class="td-page-subtitle">新版本开放接口（/v1/open）签名密钥管理，按渠道绑定节点</p>
      </div>
    </div>

    <div class="td-set-card">
      <div class="td-set-card-bd">
        <div class="td-form-note">
          <b>如何获取密钥:</b> 点击下方「创建密钥」，选择渠道并绑定节点，创建成功后会弹窗显示
          <code>Key ID</code> 与 <code>secret</code>。<code>secret</code> 仅显示一次，请立即妥善保存；
          请求时携带 <code>X-MNBT-Key</code>、<code>X-MNBT-Timestamp</code> 与
          <code>X-MNBT-Signature</code>。旧版 <code>api/api.php</code> 密钥请前往
          <router-link to="/settings/legacy-api">旧版API</router-link>。
        </div>
      </div>
    </div>

    <div class="td-table-wrap">
      <div class="td-toolbar">
        <t-button theme="primary" @click="openCreate">
          <i class="mdi mdi-plus"></i> 创建密钥
        </t-button>
        <t-button theme="default" variant="outline" :loading="loading" @click="load">
          <i class="mdi mdi-refresh"></i> 刷新
        </t-button>
      </div>

      <t-table
        row-key="id"
        :data="rows"
        :columns="columns"
        :loading="loading"
        table-layout="auto"
        stripe
        bordered
      >
        <template #key_id="{ row }">
          <div class="key-id-cell">
            <span class="td-mono">{{ row.key_id }}</span>
            <t-link theme="primary" @click="copyText(row.key_id, 'Key ID 已复制')" title="复制 Key ID">
              <i class="mdi mdi-content-copy"></i>
            </t-link>
          </div>
        </template>
        <template #channel="{ row }">
          <span class="td-chip td-chip-info">{{ channelLabel(row.channel) }}</span>
        </template>
        <template #node_ref="{ row }">
          <span class="td-mono">{{ row.node_ref || '-' }}</span>
        </template>
        <template #status="{ row }">
          <t-switch
            :value="Number(row.status) === 1"
            :loading="statusLoading[row.id]"
            @change="(val) => toggleStatus(row, val)"
          />
        </template>
        <template #last_used_at="{ row }">{{ fmtTime(row.last_used_at) }}</template>
        <template #created_at="{ row }">{{ fmtTime(row.created_at) }}</template>
        <template #operate="{ row }">
          <div class="td-row-actions">
            <t-button theme="default" variant="outline" size="small" @click="openEdit(row)" title="编辑名称">
              <i class="mdi mdi-pencil"></i>
            </t-button>
            <t-button theme="warning" variant="outline" size="small" @click="rotate(row)" title="轮换 secret">
              <i class="mdi mdi-key-change"></i>
            </t-button>
            <t-button theme="danger" variant="outline" size="small" @click="remove(row)" title="删除">
              <i class="mdi mdi-delete"></i>
            </t-button>
          </div>
        </template>
      </t-table>
    </div>

    <t-dialog
      v-model:visible="createVisible"
      header="创建 API 密钥"
      :on-confirm="submitCreate"
      width="560px"
      :confirm-btn="{ loading: saving }"
    >
      <div class="td-form">
        <div class="td-form-row">
          <label>备注名 <span class="td-text-danger">*</span></label>
          <t-input v-model="createForm.name" placeholder="如 魔方虚拟主机对接" />
        </div>
        <div class="td-form-row">
          <label>渠道 <span class="td-text-danger">*</span></label>
          <t-select v-model="createForm.channel" @change="onChannelChange">
            <t-option value="host" label="host（虚拟主机）" />
            <t-option value="docker" label="docker（Docker 账户）" />
          </t-select>
        </div>
        <div class="td-form-row">
          <label>绑定节点 <span class="td-text-danger">*</span></label>
          <t-select
            v-model="createForm.node_ref"
            placeholder="请选择绑定节点"
            :loading="nodeLoading"
            filterable
          >
            <t-option
              v-for="opt in nodeOptions"
              :key="opt.value"
              :value="opt.value"
              :label="opt.label"
            />
          </t-select>
          <div class="td-form-hint">
            {{ createForm.channel === 'host'
              ? 'host 渠道绑定宝塔编号 MN_bt.btdh'
              : 'docker 渠道绑定 MN_docker_node.id' }}
          </div>
        </div>
        <div class="td-form-note">
          创建后节点由密钥绑定决定，请求中无需也不能传递旧版 mn_bh / mn_key 字段。
        </div>
      </div>
    </t-dialog>

    <t-dialog
      v-model:visible="editVisible"
      header="编辑 API 密钥"
      :on-confirm="submitEdit"
      width="480px"
      :confirm-btn="{ loading: saving }"
    >
      <div class="td-form">
        <div class="td-form-row">
          <label>Key ID</label>
          <t-input :value="editForm.key_id" readonly />
        </div>
        <div class="td-form-row">
          <label>备注名</label>
          <t-input v-model="editForm.name" placeholder="请输入备注名" />
        </div>
      </div>
    </t-dialog>

    <t-dialog v-model:visible="secretVisible" :header="secretTitle" width="640px" :footer="false">
      <div class="td-form">
        <div class="td-form-note secret-warning">
          <b>请立即保存:</b> secret 仅显示这一次，关闭弹窗后无法再次查看，只能重新轮换。
        </div>
        <div class="td-form-row">
          <label>Key ID</label>
          <div class="secret-row">
            <t-input :value="secretData.key_id" readonly />
            <t-button theme="default" variant="outline" @click="copyText(secretData.key_id, 'Key ID 已复制')">
              <i class="mdi mdi-content-copy"></i> 复制
            </t-button>
          </div>
        </div>
        <div class="td-form-row">
          <label>secret</label>
          <div class="secret-row">
            <t-input :value="secretData.secret" readonly />
            <t-button theme="primary" @click="copyText(secretData.secret, 'secret 已复制')">
              <i class="mdi mdi-content-copy"></i> 复制
            </t-button>
          </div>
        </div>
        <div class="td-form-actions">
          <t-button theme="primary" @click="secretVisible = false">我已保存</t-button>
        </div>
      </div>
    </t-dialog>
  </div>
</template>

<script setup>
import { computed, reactive, ref, onMounted } from 'vue'
import { MessagePlugin, DialogPlugin } from 'tdesign-vue-next'
import {
  listOpenKeys, createOpenKey, updateOpenKey, rotateOpenKey, deleteOpenKey,
} from '@/admin/api/openKey'
import { listBaota } from '@/admin/api/baota'
import { listDockerNode } from '@/admin/api/docker'

const loading = ref(false)
const saving = ref(false)
const rows = ref([])
const statusLoading = reactive({})

const createVisible = ref(false)
const editVisible = ref(false)
const secretVisible = ref(false)
const secretTitle = ref('密钥已生成')
const secretData = reactive({ key_id: '', secret: '' })
const nodeLoading = ref(false)
const hostNodes = ref([])
const dockerNodes = ref([])

const createForm = reactive({ name: '', channel: 'host', node_ref: '' })
const editForm = reactive({ id: null, key_id: '', name: '' })

const columns = [
  { colKey: 'id', title: 'ID', width: 70 },
  { colKey: 'name', title: '备注名', width: 180, ellipsis: true },
  { colKey: 'key_id', title: 'Key ID', width: 230 },
  { colKey: 'channel', title: '渠道', width: 100 },
  { colKey: 'node_ref', title: '绑定节点', width: 140, ellipsis: true },
  { colKey: 'status', title: '启用', width: 90 },
  { colKey: 'last_used_at', title: '最近使用', width: 160 },
  { colKey: 'created_at', title: '创建时间', width: 160 },
  { colKey: 'operate', title: '操作', width: 150, fixed: 'right' },
]

const nodeOptions = computed(() => {
  if (createForm.channel === 'host') {
    return hostNodes.value.map((b) => ({
      value: String(b.btdh || ''),
      label: `${b.btdh || ''}${b.btip ? ` (${b.btip})` : ''}`,
    })).filter((o) => o.value)
  }
  return dockerNodes.value.map((n) => ({
    value: String(n.id),
    label: `${n.name || n.node_name || `节点 #${n.id}`} (#${n.id})`,
  }))
})

function channelLabel(channel) {
  if (channel === 'host') return '主机 host'
  if (channel === 'docker') return 'Docker'
  return channel || '-'
}

function fmtTime(v) {
  if (!v) return '-'
  const d = new Date(v)
  if (isNaN(d.getTime())) return String(v)
  return d.toLocaleString('zh-CN', { hour12: false })
}

async function copyText(val, okMsg) {
  if (!val) {
    MessagePlugin.warning('没有可复制的内容')
    return
  }
  try {
    await navigator.clipboard.writeText(val)
    MessagePlugin.success(okMsg || '已复制')
  } catch (_) {
    const ta = document.createElement('textarea')
    ta.value = val
    ta.style.position = 'fixed'
    ta.style.left = '-9999px'
    document.body.appendChild(ta)
    ta.select()
    try {
      document.execCommand('copy')
      MessagePlugin.success(okMsg || '已复制')
    } catch (_) {
      MessagePlugin.error('复制失败,请手动复制')
    }
    document.body.removeChild(ta)
  }
}

async function load() {
  loading.value = true
  const r = await listOpenKeys()
  loading.value = false
  if (r.ok && r.data) {
    rows.value = r.data.rows || []
  } else {
    rows.value = []
    if (!r.ok) MessagePlugin.error(r.message || '加载失败')
  }
}

async function loadNodes() {
  nodeLoading.value = true
  const [h, d] = await Promise.all([
    listBaota({ page: 1, limit: 200 }),
    listDockerNode(),
  ])
  nodeLoading.value = false
  if (h.ok && h.data) hostNodes.value = h.data.rows || []
  if (d.ok && d.data) dockerNodes.value = d.data.data || []
  if (!h.ok && !d.ok) MessagePlugin.error(h.message || d.message || '节点列表加载失败')
}

function openCreate() {
  createForm.name = ''
  createForm.channel = 'host'
  createForm.node_ref = ''
  createVisible.value = true
  loadNodes()
}

function onChannelChange() {
  createForm.node_ref = ''
}

async function submitCreate() {
  if (!createForm.name.trim()) {
    MessagePlugin.warning('请输入备注名')
    return
  }
  if (!createForm.channel) {
    MessagePlugin.warning('请选择渠道')
    return
  }
  if (!createForm.node_ref) {
    MessagePlugin.warning('请选择绑定节点')
    return
  }
  saving.value = true
  const r = await createOpenKey({
    name: createForm.name.trim(),
    channel: createForm.channel,
    node_ref: String(createForm.node_ref),
  })
  saving.value = false
  if (!r.ok) {
    MessagePlugin.error(r.message || '创建失败')
    return
  }
  createVisible.value = false
  secretTitle.value = '密钥创建成功'
  secretData.key_id = r.data?.key_id || ''
  secretData.secret = r.data?.secret || ''
  secretVisible.value = true
  MessagePlugin.success('创建成功,请立即保存 secret')
  load()
}

function openEdit(row) {
  editForm.id = row.id
  editForm.key_id = row.key_id || ''
  editForm.name = row.name || ''
  editVisible.value = true
}

async function submitEdit() {
  if (!editForm.name.trim()) {
    MessagePlugin.warning('请输入备注名')
    return
  }
  saving.value = true
  const r = await updateOpenKey(editForm.id, { name: editForm.name.trim() })
  saving.value = false
  if (r.ok) {
    MessagePlugin.success('保存成功')
    editVisible.value = false
    load()
  } else {
    MessagePlugin.error(r.message || '保存失败')
  }
}

async function toggleStatus(row, enabled) {
  statusLoading[row.id] = true
  const r = await updateOpenKey(row.id, { status: enabled ? 1 : 0 })
  statusLoading[row.id] = false
  if (r.ok) {
    row.status = enabled ? 1 : 0
    MessagePlugin.success(enabled ? '已启用' : '已禁用')
  } else {
    MessagePlugin.error(r.message || '操作失败')
    load()
  }
}

function rotate(row) {
  const dlg = DialogPlugin.confirm({
    header: '轮换 secret',
    body: `确定轮换密钥「${row.name || row.key_id}」吗？旧 secret 将立即失效，对接端需要同步更新。`,
    theme: 'warning',
    onConfirm: async () => {
      const r = await rotateOpenKey(row.id)
      dlg.destroy()
      if (!r.ok) {
        MessagePlugin.error(r.message || '轮换失败')
        return
      }
      secretTitle.value = '密钥已轮换'
      secretData.key_id = r.data?.key_id || row.key_id || ''
      secretData.secret = r.data?.secret || ''
      secretVisible.value = true
      MessagePlugin.success('轮换成功,请立即保存新 secret')
      load()
    },
  })
}

function remove(row) {
  const dlg = DialogPlugin.confirm({
    header: '删除密钥',
    body: `确定删除密钥「${row.name || row.key_id}」吗？删除后使用该密钥的对接请求会立即失败。`,
    theme: 'danger',
    onConfirm: async () => {
      const r = await deleteOpenKey(row.id)
      dlg.destroy()
      if (r.ok) {
        MessagePlugin.success('删除成功')
        load()
      } else {
        MessagePlugin.error(r.message || '删除失败')
      }
    },
  })
}

onMounted(load)
</script>

<style scoped>
.td-mono {
  font-family: Consolas, Monaco, monospace;
  font-size: 12px;
  word-break: break-all;
}
.key-id-cell {
  display: flex;
  align-items: center;
  gap: 8px;
}
.secret-row {
  display: flex;
  gap: 8px;
  align-items: center;
}
.secret-row :deep(.t-input) {
  flex: 1;
  min-width: 0;
}
.secret-warning {
  color: var(--td-warning);
}
</style>
