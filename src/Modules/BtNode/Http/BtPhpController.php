<?php

namespace MNBT\Modules\BtNode\Http;

use MNBT\Http\ErrorCode;
use MNBT\Http\Request;
use MNBT\Http\Response;

/**
 * 节点 PHP 版本管理（R7：原 admin/api/bt.php 的 list_node_php / auto_detect_node_php / set_node_php）
 *
 * 系统底层能力，独立于插件；响应统一为 MNBT\Http\Response 包络。
 */
final class BtPhpController
{
	/** GET /v1/admin/bt-nodes/php-versions?btdh=xxx 已装版本与默认版本 */
	public function index(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$btdh = trim((string)$request->input('btdh', ''));
		if ($btdh === '') {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '请指定节点');
		}

		require_once dirname(__DIR__, 4) . '/src/Support/BtPhp.php';
		$result = mnbt_node_php_list($btdh);
		if (!$result['ok']) {
			$code = ($result['msg'] ?? '') === '节点不存在' ? ErrorCode::NOT_FOUND : ErrorCode::UPSTREAM_ERROR;
			return Response::fail($code, (string)$result['msg'], ['raw' => $result['raw'] ?? null]);
		}
		return Response::ok([
			'versions' => $result['versions'],
			'latest' => $result['latest'],
			'current_default' => mnbt_node_get_php($btdh),
		]);
	}

	/** POST /v1/admin/bt-nodes/php-versions/auto-detect 自动检测默认版本 */
	public function autoDetect(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$btdh = trim((string)$request->input('btdh', ''));
		if ($btdh === '') {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '请指定节点');
		}

		require_once dirname(__DIR__, 4) . '/src/Support/BtPhp.php';
		$result = mnbt_node_auto_detect_php($btdh);
		if (!$result['ok']) {
			return Response::fail(ErrorCode::UPSTREAM_ERROR, (string)$result['msg']);
		}
		return Response::ok(['version' => $result['version']], (string)$result['msg']);
	}

	/** POST /v1/admin/bt-nodes/php-versions 设置默认版本 */
	public function save(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$btdh = trim((string)$request->input('btdh', ''));
		$version = trim((string)$request->input('version', ''));
		if ($btdh === '' || $version === '') {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '参数不完整');
		}

		require_once dirname(__DIR__, 4) . '/src/Support/BtPhp.php';
		if (!mnbt_node_set_php($btdh, $version)) {
			return Response::fail(ErrorCode::SERVER_ERROR, '保存失败');
		}
		return Response::ok(null, '已设置节点 ' . htmlspecialchars($btdh) . ' 的默认 PHP 版本为 ' . $version);
	}
}
