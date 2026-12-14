<?php

namespace MNBT\Modules\User\Http;

use MNBT\Http\Request;
use MNBT\Modules\User\NodeContext;

/**
 * 用户端站点访问统计（R7：原 user/api/site_stats.php）
 *
 * 数据由节点上的 mnbt_connector 插件提供；阶段 1 原样透传返回载荷（含 _site）。
 */
final class SiteStatsController
{
	/** GET /v1/user/site/stats?act=overview|trend|ip_rank|... */
	public function index(array $params, array $ctx): bool
	{
		$request = $ctx['request'] ?? Request::current();
		$site = NodeContext::site();
		if ($site === '') {
			$this->raw(['code' => '未关联站点']);
			return true;
		}
		$act = (string)$request->input('act', '');
		$range = (string)$request->input('range', 'today');
		$page = (int)$request->input('page', 1);
		$pageSize = min((int)$request->input('page_size', 10), 200);

		$map = [
			'overview' => ['get_site_overview', false],
			'trend' => ['get_site_trend', false],
			'ip_rank' => ['get_site_ip_rank', true],
			'uri_rank' => ['get_site_uri_rank', true],
			'errors' => ['get_site_error_logs', true],
			'spider' => ['get_site_spider_analysis', true],
			'client' => ['get_site_client_stats', true],
			'method' => ['get_site_method_stats', true],
			'recent' => ['get_site_recent_logs', true],
		];
		if (!isset($map[$act])) {
			$this->raw(['code' => '未知操作']);
			return true;
		}
		[$action, $paged] = $map[$act];
		$payload = ['site' => $site];
		if ($act !== 'recent') {
			$payload['range'] = $range;
		}
		if ($paged) {
			$payload['page'] = $page;
			$payload['page_size'] = $pageSize;
		}

		$result = NodeContext::api()->pluginRequest('mnbt_connector', $action, $payload);
		if (empty($result)) {
			$this->raw(['code' => '请求插件失败，请检查节点状态']);
			return true;
		}
		$result['_site'] = $site;
		$this->raw($result);
		return true;
	}

	private function raw(array $payload): void
	{
		if (!headers_sent()) {
			header('Content-Type: application/json; charset=UTF-8');
		}
		echo json_encode($payload, JSON_UNESCAPED_UNICODE);
	}
}
