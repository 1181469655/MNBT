import { apiRequest } from '@/shared/api/http'

/** 一键部署程序列表 */
export function listDeployPrograms() {
  return apiRequest('get', '/apps', {}, { silent: true })
}
/** 部署前获取安装表单 */
export function fetchDeployForm(id) {
  return apiRequest('get', '/apps/deploy/form', { id }, { silent: true })
}
/** 部署程序 (id=程序ID) */
export function deployProgram(id) {
  return apiRequest('post', '/apps/deploy', { id })
}
