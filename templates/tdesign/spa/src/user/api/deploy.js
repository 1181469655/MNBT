import { apiGn, apiRequest } from '@/shared/api/http'

/** 一键部署程序列表 (gn=deploy_list，仍走旧通道) */
export function listDeployPrograms() {
  return apiGn('deploy_list', {}, { silent: true })
}
/** 部署前获取安装表单 */
export function fetchDeployForm(id) {
  return apiRequest('get', '/apps/deploy/form', { id }, { silent: true })
}
/** 部署程序 (id=程序ID) */
export function deployProgram(id) {
  return apiRequest('post', '/apps/deploy', { id })
}
