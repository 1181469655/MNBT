import { apiRequest } from '@/shared/api/http'

// 站点统计 (act=overview/trend/ip_rank/uri_rank/errors, range=today/yesterday/7d/30d，与 mnbt_connector _date_range 对齐)
export function getSiteStats(act = 'overview', range = 'today', page = 1, page_size = 15) {
  return apiRequest('get', '/site/stats', { act, range, page, page_size }, { silent: true })
}
