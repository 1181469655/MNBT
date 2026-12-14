import { apiRequest } from '@/shared/api/http'

const S = { silent: true }
const BASE = '/programs'

/** 程序列表 */
export function listProgram(params) {
  return apiRequest('get', BASE, params, S)
}

/** 添加程序(含文件上传,传 FormData) */
export function addProgram(formData) {
  return apiRequest('post', BASE, formData)
}

/** 修改程序 */
export function updateProgram(data) {
  return apiRequest('put', `${BASE}/${encodeURIComponent(data.id)}`, data)
}

/** 删除程序 */
export function deleteProgram(id) {
  return apiRequest('delete', `${BASE}/${encodeURIComponent(id)}`, {})
}

/** 批量删除程序 */
export function deleteProgramBatch(idsz) {
  return apiRequest('delete', BASE, { idsz })
}

/** 导出程序 */
export function exportProgram(ids) {
  return apiRequest('post', `${BASE}/export`, { id: ids })
}

/** 导入程序(分片上传,传 FormData) */
export function importProgramFile(data) {
  return apiRequest('post', `${BASE}/import`, data, S)
}
