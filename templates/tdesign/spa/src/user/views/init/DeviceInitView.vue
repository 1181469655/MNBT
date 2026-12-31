<template>
  <div class="td-page">
    <div class="td-page-head">
      <div>
        <h3 class="td-page-title"><i class="mdi mdi-broom"></i>设备初始化</h3>
        <p class="td-page-subtitle">清除主机文件、数据库数据与站点设置</p>
      </div>
    </div>

    <div class="td-form-narrow">
      <div class="td-set-card">
        <div class="td-set-card-hd">
          <div class="td-set-icon"><i class="mdi mdi-folder-remove"></i></div>
          <div><h4>主机文件清除</h4></div>
        </div>
        <div class="td-set-card-bd">
          <t-button theme="primary" :loading="busy === 'files'" @click="confirmFiles">
            <i class="mdi mdi-delete-sweep"></i> 主机文件清除
          </t-button>
          <p class="td-page-subtitle">清除该主机用户文件目录下的所有文件与目录，包含 SSL 证书自动生成的 .well-known 等隐藏目录。</p>
        </div>
      </div>

      <div class="td-set-card">
        <div class="td-set-card-hd">
          <div class="td-set-icon"><i class="mdi mdi-database-remove"></i></div>
          <div><h4>数据库清除</h4></div>
        </div>
        <div class="td-set-card-bd">
          <t-button theme="primary" :loading="busy === 'database'" @click="confirmDatabase">
            <i class="mdi mdi-database-remove"></i> 数据库清除
          </t-button>
          <p class="td-page-subtitle">清除当前主机数据库中的所有表与数据，清空后无法恢复。</p>
        </div>
      </div>

      <div class="td-set-card">
        <div class="td-set-card-hd">
          <div class="td-set-icon"><i class="mdi mdi-restart"></i></div>
          <div><h4>全部初始化</h4></div>
        </div>
        <div class="td-set-card-bd">
          <t-button theme="primary" :loading="busy === 'all'" @click="confirmAll">
            <i class="mdi mdi-restart"></i> 全部初始化
          </t-button>
          <p class="td-page-subtitle">清除主机文件目录下的所有文件、数据库中的所有数据，并清除伪静态规则等站点设置。</p>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref } from 'vue'
import { MessagePlugin, DialogPlugin } from 'tdesign-vue-next'
import { clearHostFiles, clearDatabase, clearAll } from '@/user/api/init'

const busy = ref('')

function ask({ header, body, kind, action, successText }) {
  const dlg = DialogPlugin.confirm({
    header,
    body,
    theme: 'warning',
    confirmBtn: { content: '确定', theme: 'primary' },
    onConfirm: async () => {
      busy.value = kind
      try {
        const r = await action()
        dlg.destroy()
        if (r.ok) MessagePlugin.success(successText)
        else MessagePlugin.error(r.code || '操作失败')
      } catch (e) {
        dlg.destroy()
        MessagePlugin.error(e.message || '操作失败')
      } finally {
        busy.value = ''
      }
    },
    onClose: () => dlg.destroy(),
  })
}

function confirmFiles() {
  ask({
    header: '主机文件清除',
    body: '当前操作会清除该主机用户的文件目录下的所有文件，此操作不可恢复。',
    kind: 'files',
    action: clearHostFiles,
    successText: '主机文件清除成功',
  })
}

function confirmDatabase() {
  ask({
    header: '数据库清除',
    body: '当前操作会清除您数据库中的所有数据，此操作不可恢复。',
    kind: 'database',
    action: clearDatabase,
    successText: '数据库清除成功',
  })
}

function confirmAll() {
  ask({
    header: '全部初始化',
    body: '当前操作会清除您的所有文件和数据库信息，还会清除伪静态规则等设置，此操作不可恢复。',
    kind: 'all',
    action: clearAll,
    successText: '初始化完成',
  })
}
</script>
