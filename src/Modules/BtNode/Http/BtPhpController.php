<?php

namespace MNBT\Modules\BtNode\Http;

use MNBT\Http\Request;

/**
 * 节点 PHP 版本管理（R7：原 admin/api/bt.php 的 list_node_php / auto_detect_node_php / set_node_php）
 *
 * 系统底层能力，独立于插件；响应保持旧形状 {qk, msg, ...}。
 */
final class BtPhpController
{
	/** GET /v1/admin/bt-nodes/php-versions?btdh=xxx 已装版本与默认版本 */
	public function index(array $params, array $ctx): bool
	{
		$request = $ctx['request'] ?? Request::current();
		$btdh = trim((string)$request->input('btdh', ''));
		if ($btdh === '') {
			$this->json(['qk' => 0, 'msg' => '请指定节点']);
			return true;
		}

		require_once SYSTEM_ROOT . 'bt_php.function.php';
		$result = mnbt_node_php_list($btdh);
		if (!$result['ok']) {
			$this->json(['qk' => 0, 'msg' => $result['msg'], 'raw' => $result['raw'] ?? null]);
			return true;
		}
		$this->json([
			'qk' => 1,
			'versions' => $result['versions'],
			'latest' => $result['latest'],
			'current_default' => mnbt_node_get_php($btdh),
		]);
		return true;
	}

	/** POST /v1/admin/bt-nodes/php-versions/auto-detect 自动检测默认版本 */
	public function autoDetect(array $params, array $ctx): bool
	{
		$request = $ctx['request'] ?? Request::current();
		$btdh = trim((string)$request->input('btdh', ''));
		if ($btdh === '') {
			$this->json(['qk' => 0, 'msg' => '请指定节点']);
			return true;
		}

		require_once SYSTEM_ROOT . 'bt_php.function.php';
		$result = mnbt_node_auto_detect_php($btdh);
		if (!$result['ok']) {
			$this->json(['qk' => 0, 'msg' => $result['msg']]);
			return true;
		}
		$this->json(['qk' => 1, 'version' => $result['version'], 'msg' => $result['msg']]);
		return true;
	}

	/** POST /v1/admin/bt-nodes/php-versions 设置默认版本 */
	public function save(array $params, array $ctx): bool
	{
		$request = $ctx['request'] ?? Request::current();
		$btdh = trim((string)$request->input('btdh', ''));
		$version = trim((string)$request->input('version', ''));
		if ($btdh === '' || $version === '') {
			$this->json(['qk' => 0, 'msg' => '参数不完整']);
			return true;
		}

		require_once SYSTEM_ROOT . 'bt_php.function.php';
		if (!mnbt_node_set_php($btdh, $version)) {
			$this->json(['qk' => 0, 'msg' => '保存失败']);
			return true;
		}
		$this->json(['qk' => 1, 'msg' => '已设置节点 ' . htmlspecialchars($btdh) . ' 的默认 PHP 版本为 ' . $version]);
		return true;
	}

	private function json(array $payload): void
	{
		if (!headers_sent()) {
			header('Content-Type: application/json; charset=UTF-8');
		}
		echo json_encode($payload, JSON_UNESCAPED_UNICODE);
	}
}
