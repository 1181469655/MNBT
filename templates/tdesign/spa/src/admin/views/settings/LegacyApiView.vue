<template>
  <div class="td-page td-form-page">
    <div class="td-page-head">
      <div>
        <h3 class="td-page-title"><i class="mdi mdi-history"></i>旧版API</h3>
        <p class="td-page-subtitle">旧版 api/api.php（1.81 契约）外部调用密钥与开关</p>
      </div>
      <t-button theme="default" variant="outline" @click="$router.push('/settings/api')">
        <i class="mdi mdi-key-chain"></i> 前往 API 密钥
      </t-button>
    </div>

    <div class="td-set-card">
      <div class="td-set-card-bd">
        <t-loading :loading="loading" text="保存中…" size="small">
          <div class="td-form">
            <div class="td-form-note">
              <b>注意:</b> 旧版接口保留 <code>mn_bh / mn_key / mn_keye</code> 鉴权，仅用于既有对接模块（如魔方
              <code>mnbthost</code>、SWAPIDC 等）。新对接请使用
              <router-link to="/settings/api">API 密钥</router-link> 页面创建 <code>/v1/open</code> 签名密钥。
            </div>

            <div class="td-form-row">
              <label>API 密钥</label>
              <div class="api-key-row">
                <t-input v-model="form.api" placeholder="API密钥(推荐随机生成)" clearable>
                  <template #prefix-icon><i class="mdi mdi-key"></i></template>
                </t-input>
                <t-button theme="default" variant="outline" @click="genApiKey">
                  <i class="mdi mdi-shuffle-variant"></i> 随机生成
                </t-button>
              </div>
              <div class="td-form-hint">用于监控 URL 与旧版外部系统对接,请妥善保管</div>
            </div>

            <div class="td-form-switch">
              <div class="td-form-switch-txt">
                <strong>API 接口开关</strong>
                <span>关闭后外部系统将无法调用旧版接口</span>
              </div>
              <t-switch v-model="form.apiqk" />
            </div>

            <div class="td-form-note">
              <b>建站目录:</b> 已迁移到「节点与宝塔 → 宝塔列表」中按节点单独设置；节点留空时使用系统默认目录
              （Linux <code>/www/wwwroot</code>，Windows <code>D:/wwwroot</code>）。API 密钥修改后,监控 URL 与旧版对接均需同步更新。
            </div>

            <div class="td-form-actions">
              <t-button theme="primary" :loading="loading" @click="save">
                <i class="mdi mdi-content-save-outline"></i> 保存修改
              </t-button>
            </div>
          </div>
        </t-loading>
      </div>
    </div>

    <div class="td-set-card">
      <div class="td-set-card-hd">
        <div class="td-set-icon" style="background: #e8f3ff; color: #0052d9">
          <i class="mdi mdi-key-variant"></i>
        </div>
        <div>
          <h4>节点调用密钥</h4>
          <p>旧版接口按节点鉴权使用；新版 /v1/open 不需要此值</p>
        </div>
      </div>
      <div class="td-set-card-bd">
        <div class="td-form">
          <div class="td-form-note">
            旧版 <code>api/api.php</code> 用 <code>mn_bh</code>（节点编号）+ <code>mn_keye</code>（下方调用密钥）鉴权；
            新对接请使用「<router-link to="/settings/api">API 密钥</router-link>」创建 <code>/v1/open</code> 签名密钥，无需节点调用密钥。
          </div>
          <div class="td-form-row">
            <label>宝塔节点</label>
            <t-select
              v-model="selectedNodeId"
              placeholder="选择节点后查看调用密钥"
              :loading="nodeLoading"
              filterable
              clearable
            >
              <t-option
                v-for="n in nodes"
                :key="n.id"
                :value="n.id"
                :label="`${n.btdh || ''}${n.btip ? '（' + n.btip + '）' : ''}`"
              />
            </t-select>
          </div>
          <div v-if="selectedNode" class="td-form-row">
            <label>调用密钥</label>
            <div class="api-key-row">
              <span class="call-key-value">
                <template v-if="Number(selectedNode.sec_unreadable) === 1">密钥不可用</template>
                <template v-else>{{ showCallKey ? (selectedNode.dymy || '-') : '********' }}</template>
              </span>
              <t-link
                v-if="Number(selectedNode.sec_unreadable) !== 1"
                theme="primary"
                @click="showCallKey = !showCallKey"
              >
                <i class="mdi" :class="showCallKey ? 'mdi-eye-off' : 'mdi-eye'"></i>
              </t-link>
              <t-button
                theme="default"
                variant="outline"
                size="small"
                :disabled="!selectedNode.dymy"
                @click="copyCallKey"
              >
                <i class="mdi mdi-content-copy"></i> 复制
              </t-button>
            </div>
            <div v-if="Number(selectedNode.sec_unreadable) === 1" class="td-form-hint td-key-warn">
              该节点的 ktmy/qmk 密文无法用当前 config.php 的加密密钥解开，调用密钥不可用；请恢复原加密密钥，或在宝塔列表重新录入该节点密钥。
            </div>
            <div v-else class="td-form-hint">
              旧版外部系统以节点编号 <code>{{ selectedNode.btdh }}</code> 为用户名、此值为密码（<code>mn_keye</code>）。
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { MessagePlugin } from 'tdesign-vue-next'
import { setApi } from '@/admin/api/settings'
import { listBaota } from '@/admin/api/baota'

const boot = window.__TD_BOOT__ || {}
const conf = boot.conf || {}
const loading = ref(false)

// 节点调用密钥只在这里按节点查看（v1/open 密钥签名鉴权不依赖它）
const nodeLoading = ref(false)
const nodes = ref([])
const selectedNodeId = ref(null)
const showCallKey = ref(false)
const selectedNode = computed(
  () => nodes.value.find((n) => String(n.id) === String(selectedNodeId.value)) || null
)

async function loadNodes() {
  nodeLoading.value = true
  const r = await listBaota({ page: 1, limit: 200 })
  nodeLoading.value = false
  if (r.ok && r.data) nodes.value = r.data.rows || []
  else if (!r.ok) MessagePlugin.error(r.message || '节点列表加载失败')
}

async function copyCallKey() {
  const val = selectedNode.value?.dymy || ''
  if (!val) {
    MessagePlugin.warning('调用密钥不可用')
    return
  }
  try {
    await navigator.clipboard.writeText(val)
    MessagePlugin.success('调用密钥已复制')
  } catch (e) {
    const ta = document.createElement('textarea')
    ta.value = val
    ta.style.position = 'fixed'
    ta.style.left = '-9999px'
    document.body.appendChild(ta)
    ta.select()
    document.execCommand('copy')
    document.body.removeChild(ta)
    MessagePlugin.success('调用密钥已复制')
  }
}

const form = reactive({
  api: conf.api || '',
  apiqk: conf.apiqk === 'true',
})

function genApiKey() {
  form.api = Math.random().toString(36).slice(2) + Date.now().toString(36)
  MessagePlugin.success('已生成新密钥,请记得保存')
}

async function save() {
  if (!form.api) {
    MessagePlugin.warning('请填写 API 密钥')
    return
  }
  loading.value = true
  const r = await setApi({
    apikey: form.api,
    apiqk: form.apiqk ? 'true' : 'false',
  })
  loading.value = false
  if (r.ok) {
    MessagePlugin.success('保存成功')
    // 同步内存中的 boot.conf,否则 SPA 内切页回来仍回显页面加载时的旧值
    const c = window.__TD_BOOT__?.conf || (window.__TD_BOOT__.conf = {})
    c.api = form.api
    c.apiqk = form.apiqk ? 'true' : 'false'
  }
}

onMounted(loadNodes)
</script>

<style scoped>
.api-key-row {
  display: flex;
  gap: 8px;
  align-items: center;
}
.api-key-row :deep(.t-input) {
  flex: 1;
  min-width: 0;
}
.call-key-value {
  flex: 1;
  min-width: 0;
  word-break: break-all;
  font-family: Consolas, Monaco, monospace;
  font-size: 12px;
}
.td-key-warn {
  color: var(--td-warning);
}
</style>
