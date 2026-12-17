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
  </div>
</template>

<script setup>
import { reactive, ref } from 'vue'
import { MessagePlugin } from 'tdesign-vue-next'
import { setApi } from '@/admin/api/settings'

const boot = window.__TD_BOOT__ || {}
const conf = boot.conf || {}
const loading = ref(false)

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
</style>
