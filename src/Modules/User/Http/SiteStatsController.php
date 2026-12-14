<?php

namespace MNBT\Modules\User\Http;

use MNBT\Http\ErrorCode;
use MNBT\Http\Request;
use MNBT\Http\Response;
use MNBT\Modules\User\NodeContext;

/**
 * 用户端站点访问统计（R7：原 user/api/site_stats.php）
 *
 * 数据由节点上的 mnbt_connector 插件提供；响应统一为 MNBT\Http\Response 包络，
 * 插件载荷原样放入 data（含 _site）。
 */
final class SiteStatsController
{
	/** GET /v1/user/site/stats?act=overview|trend|ip_rank|... */
	public function index(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$site = NodeContext::site();
		if ($site === '') {
			return Response::fail(ErrorCode::BUSINESS_REJECTED, '未关联站点');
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
			return Response::fail(ErrorCode::VALIDATION_FAILED, '未知操作');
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
			return Response::fail(ErrorCode::UPSTREAM_ERROR, '请求插件失败，请检查节点状态');
		}
		$result['_site'] = $site;
		return Response::ok($result);
	}
}
