<template>
  <div class="td-page td-form-page td-form-page--wide">
    <div class="td-page-head">
      <div>
        <h3 class="td-page-title"><i class="mdi mdi-server-plus"></i>添加宝塔</h3>
        <p class="td-page-subtitle">对接宝塔面板以管理主机</p>
      </div>
      <t-button theme="default" variant="outline" @click="$router.push('/baota')">
        <i class="mdi mdi-arrow-left"></i> 返回列表
      </t-button>
    </div>

    <div class="td-set-card">
      <div class="td-set-card-bd">
        <t-loading :loading="loading" text="提交中…" size="small">
          <div class="td-form">
            <div class="td-form-grid">
              <div class="td-form-row">
                <label>宝塔 IP <span class="td-text-danger">*</span></label>
                <t-input v-model="form.ip" placeholder="如 192.168.1.1" @input="onIpInput" />
              </div>

              <div class="td-form-row">
                <label>宝塔端口 <span class="td-text-danger">*</span></label>
                <t-input v-model="form.dk" placeholder="默认 8888" />
              </div>
            </div>

            <div class="td-form-row">
              <label>宝塔密钥 <span class="td-text-danger">*</span></label>
              <t-textarea
                v-model="form.key"
                :autosize="{ minRows: 2, maxRows: 4 }"
                placeholder="宝塔面板 API 密钥"
              />
            </div>

            <div class="td-form-grid td-form-grid--3">
              <div class="td-form-row">
                <label>FTP 地址</label>
                <t-input v-model="form.ftpdz" placeholder="FTP 连接地址" />
              </div>

              <div class="td-form-row">
                <label>宝塔编号 <span class="td-text-danger">*</span></label>
                <t-input v-model="form.bh" placeholder="必填,可中文或点击随机生成">
                  <template #suffix>
                    <t-link theme="primary" @click="genBh"><i class="mdi mdi-shuffle-variant"></i></t-link>
                  </template>
                </t-input>
                <div class="td-form-hint">用于标识宝塔与 PHP 版本管理等功能,不可与其他宝塔重复</div>
              </div>

              <div class="td-form-row">
                <label>操作系统</label>
                <t-select v-model="form.btos">
                  <t-option :value="1" label="Linux" />
                  <t-option :value="2" label="Windows" />
                </t-select>
              </div>
            </div>

            <div class="td-form-row">
              <label>建站目录</label>
              <t-input
                v-model="form.wwwroot"
                placeholder="留空使用默认: Linux /www/wwwroot, Windows D:/wwwroot"
              />
              <div class="td-form-hint">该节点新开站点创建在此目录下；留空回退系统默认目录</div>
            </div>

            <div class="td-form-row">
              <label>域名解析说明</label>
              <t-textarea v-model="form.urlla" :autosize="{ minRows: 2, maxRows: 4 }" />
            </div>

            <div class="td-form-grid">
              <div class="td-form-switch">
                <div class="td-form-switch-txt">
                  <strong>安全访问 HTTPS</strong>
                  <span>开启后通过 HTTPS 访问宝塔</span>
                </div>
                <t-switch v-model="form.xieyi" />
              </div>

              <div class="td-form-switch">
                <div class="td-form-switch-txt">
                  <strong>宝塔接口开关</strong>
                  <span>关闭后无法调用宝塔</span>
                </div>
                <t-switch v-model="form.kg" />
              </div>
            </div>

            <div class="td-form-note">
              <b>提示:</b> 必须安装至少一个 PHP;推荐宝塔 7.9.0+。
            </div>

            <div v-if="connectState" class="td-form-connect">
              <span class="td-chip" :class="connectState.ok ? 'td-chip-success' : 'td-chip-danger'">
                <i class="mdi" :class="connectState.ok ? 'mdi-check-circle' : 'mdi-alert-circle'"></i>
                {{ connectState.text }}
              </span>
            </div>

            <div class="td-form-actions">
              <t-button theme="primary" :loading="loading" @click="submit">
                <i class="mdi mdi-content-save"></i> 提交
              </t-button>
              <t-button theme="default" variant="outline" @click="$router.push('/baota')">取消</t-button>
              <t-button theme="default" variant="outline" @click="resetForm">
                <i class="mdi mdi-refresh"></i> 重置
              </t-button>
              <t-button theme="default" variant="outline" :loading="checkLoading" @click="checkConnect">
                <i class="mdi mdi-lan-connect"></i> 连接检测
              </t-button>
              <t-button theme="default" variant="outline" :loading="phpLoading" @click="checkPhp">
                <i class="mdi mdi-language-php"></i> PHP版本检测
              </t-button>
            </div>
          </div>
        </t-loading>
      </div>
    </div>

    <t-dialog v-model:visible="phpVisible" header="宝塔已安装 PHP 版本" width="520px">
      <div class="td-php-probe">
        <p class="td-php-probe-tip">
          <i class="mdi mdi-information"></i> 共检测到 {{ phpVersions.length }} 个已安装 PHP 版本
        </p>
        <div class="td-php-probe-list">
          <span v-for="v in phpVersions" :key="v.version" class="td-chip td-chip-info">
            <i class="mdi mdi-language-php"></i> {{ v.name }} ({{ v.version }})
          </span>
        </div>
      </div>
      <template #footer>
        <t-button theme="default" variant="outline" @click="phpVisible = false">关闭</t-button>
      </template>
    </t-dialog>
  </div>
</template>

<script setup>
import { ref, reactive } from 'vue'
import { useRouter } from 'vue-router'
import { MessagePlugin } from 'tdesign-vue-next'
import { addBaota, probeBaotaConnect, probeBaotaPhpVersions } from '@/admin/api/baota'

const router = useRouter()
const loading = ref(false)
const checkLoading = ref(false)
const phpLoading = ref(false)
const connectState = ref(null)
const phpVisible = ref(false)
const phpVersions = ref([])

const form = reactive({
  ip: '',
  dk: '8888',
  key: '',
  ftpdz: '',
  urlla: '',
  bh: '',
  btos: 1,
  wwwroot: '',
  xieyi: false,
  kg: true,
})

function rand(len) {
  let s = ''
  const chars = 'abcdefghijklmnopqrstuvwxyz0123456789'
  for (let i = 0; i < len; i++) s += chars[Math.floor(Math.random() * chars.length)]
  return s
}
function genBh() {
  form.bh = 'mn' + rand(6) + 'f'
}

function onIpInput() {
  if (form.ip) {
    if (!form.urlla || form.urlla.startsWith('请将域名A记录到 ')) {
      form.urlla = `请将域名A记录到 ${form.ip}`
    }
    if (!form.ftpdz) {
      form.ftpdz = form.ip
    }
  }
}

function probePayload() {
  return {
    ip: form.ip.trim(),
    dk: form.dk.trim(),
    key: form.key.trim(),
    xieyi: form.xieyi ? 'true' : 'false',
  }
}

function checkRequired() {
  if (!form.ip.trim() || !form.dk.trim() || !form.key.trim()) {
    MessagePlugin.warning('请先填写宝塔 IP、端口与密钥')
    return false
  }
  return true
}

function resetForm() {
  Object.assign(form, {
    ip: '', dk: '8888', key: '', ftpdz: '', urlla: '', bh: '',
    btos: 1, wwwroot: '', xieyi: false, kg: true,
  })
  connectState.value = null
  phpVersions.value = []
  phpVisible.value = false
}

async function checkConnect() {
  if (!checkRequired()) return
  checkLoading.value = true
  connectState.value = null
  const r = await probeBaotaConnect(probePayload())
  checkLoading.value = false
  const text = r.ok ? (r.message || '通信正常') : (r.message || '通信失败')
  connectState.value = { ok: !!r.ok, text }
  if (r.ok) MessagePlugin.success(text)
  else MessagePlugin.warning(text)
}

async function checkPhp() {
  if (!checkRequired()) return
  phpLoading.value = true
  const r = await probeBaotaPhpVersions(probePayload())
  phpLoading.value = false
  if (!r.ok) {
    connectState.value = { ok: false, text: r.message || '检测失败' }
    MessagePlugin.warning(r.message || '检测失败')
    return
  }
  phpVersions.value = Array.isArray(r.data?.versions) ? r.data.versions : []
  phpVisible.value = true
}

async function submit() {
  if (!form.ip) { MessagePlugin.warning('请输入宝塔IP'); return }
  if (!form.dk) { MessagePlugin.warning('请输入宝塔端口'); return }
  if (!form.key) { MessagePlugin.warning('请输入宝塔密钥'); return }
  if (!form.bh.trim()) { MessagePlugin.warning('请填写宝塔编号,PHP 版本管理等功能依赖它定位宝塔'); return }
  loading.value = true
  const r = await addBaota({
    ip: form.ip,
    dk: form.dk,
    key: form.key,
    bh: form.bh.trim(),
    btos: form.btos,
    wwwroot: form.wwwroot,
    urlla: form.urlla,
    ftpdz: form.ftpdz,
    xieyi: form.xieyi ? 'true' : 'false',
    kg: form.kg ? 'true' : 'false',
  })
  loading.value = false
  if (r.ok) {
    MessagePlugin.success('添加成功')
    router.push('/baota')
  } else {
    MessagePlugin.error(r.message || '添加失败')
  }
}
</script>

<style scoped>
.td-form-connect {
  margin-top: 16px;
}
.td-form-connect .td-chip {
  padding: 4px 10px;
  font-size: 12px;
}
.td-php-probe-tip {
  margin: 0 0 14px;
  font-size: 13px;
  color: var(--td-text-color-secondary);
  display: flex;
  align-items: center;
  gap: 6px;
}
.td-php-probe-list {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
.td-php-probe-list .td-chip {
  padding: 4px 10px;
  font-size: 12px;
}
</style>
