<?php

namespace MNBT\Modules\User\Http;

use MNBT\Modules\User\NodeContext;

/**
 * 用户端站点域名（R7：原 user/api/domain.php 的 listurl / hqzmlls）
 *
 * 阶段 1 保留旧响应形状：域名列表为 JSON 对象，解析列表为空时输出字面量 false。
 * 绑定/解绑等写入动作已迁至 domain_shop 插件，不在此处。
 */
final class DomainController
{
	/** GET /v1/user/domains 已绑定域名（排除站点主域名） */
	public function index(array $params, array $ctx): bool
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
		$this->raw($result);
		return true;
	}

	/** GET /v1/user/domains/resolve 运行目录不是 / 时，解析到本站点的子目录域名 */
	public function resolve(array $params, array $ctx): bool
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
			$this->rawText('false');
			return true;
		}
		$this->raw($domains);
		return true;
	}

	private function raw(array $payload): void
	{
		if (!headers_sent()) {
			header('Content-Type: application/json; charset=UTF-8');
		}
		echo json_encode($payload, JSON_UNESCAPED_UNICODE);
	}

	private function rawText(string $text): void
	{
		if (!headers_sent()) {
			header('Content-Type: text/html; charset=UTF-8');
		}
		echo $text;
	}
}
