import { apiRequest } from '@/shared/api/http'

/** 系统修复 */
export function repair(xx, xe) {
  return apiRequest('post', '/repair', { xx, xe })
}
