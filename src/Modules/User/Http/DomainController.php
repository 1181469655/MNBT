<?php

namespace MNBT\Modules\User\Http;

use MNBT\Http\Response;
use MNBT\Modules\User\NodeContext;

/**
 * 用户端站点域名（R7：原 user/api/domain.php 的 listurl / hqzmlls）
 *
 * 响应统一为 MNBT\Http\Response 包络；解析列表为空时 data 为 false。
 * 绑定/解绑等写入动作在 MNBT\Modules\Domain（/v1/user/domains 与 /v1/user/domains/rename）。
 */
final class DomainController
{
	/** GET /v1/user/domains 已绑定域名（排除站点主域名） */
	public function index(array $params, array $ctx): Response
	{
		$host = NodeContext::host();
		$api = NodeContext::api();
		$data = $api->get_site_domains((string)($host['btid'] ?? ''));
		$result = [];
		foreach (($data['domains'] ?? []) as $row) {
			if (($row['name'] ?? '') !== (string)($host['sqldz'] ?? '')) {
				$result['domains'][] = ['name' => $row['name']];
			}
		}
		return Response::ok($result);
	}

	/** GET /v1/user/domains/resolve 运行目录不是 / 时，解析到本站点的子目录域名 */
	public function resolve(array $params, array $ctx): Response
	{
		$host = NodeContext::host();
		$api = NodeContext::api();
		$site = (string)($host['sqldz'] ?? '');
		$nodeId = (int)($host['btid'] ?? 0);

		$runPath = $api->yxmlrhq($nodeId, NodeContext::osPrefix() . $site) ?: [];
		$current = (string)($runPath['runPath']['runPath'] ?? '/');
		$domains = [];
		if ($current !== '/') {
			$binding = $api->urlzmlls($nodeId) ?: [];
			foreach (($binding['binding'] ?? []) as $row) {
				// 过滤掉 ../ 形态的上级目录绑定
				if (substr((string)($row['path'] ?? ''), 0, 3) !== '../') {
					$domains[] = $row['domain'];
				}
			}
		}
		if (!$domains) {
			return Response::ok(false);
		}
		return Response::ok($domains);
	}
}
