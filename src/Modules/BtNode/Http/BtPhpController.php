<?php

namespace MNBT\Modules\BtNode\Http;

use MNBT\Database\Db;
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
	/** POST /v1/admin/bt-nodes/php-versions/probe 检测已装 PHP 版本（支持未保存表单，不落库） */
	public function probe(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$target = $this->resolveTarget($request);
		if ($target['error'] !== '') {
			return Response::fail(ErrorCode::VALIDATION_FAILED, $target['error']);
		}

		require_once dirname(__DIR__, 4) . '/src/Support/BtApi.php';
		$protocol = $target['https'] ? 'https' : 'http';
		$api = new \bt_api($protocol . '://' . $target['ip'] . ':' . $target['dk'], (string)$target['key']);
		$ipHint = '请登录宝塔面板，进入 面板设置 → API接口，确认接口已开启并将本系统服务器IP加入白名单后重试';
		try {
			$result = $api->btapi_listphp();
			if (isset($result['status']) && ($result['status'] === false || $result['status'] === 0 || $result['status'] === '0')) {
				return Response::fail(ErrorCode::UPSTREAM_ERROR, (string)($result['msg'] ?? '面板返回错误') . '。' . $ipHint);
			}
			if (!is_array($result)) {
				return Response::fail(ErrorCode::UPSTREAM_ERROR, '无法获取 PHP 版本列表。' . $ipHint);
			}
			// 与 mnbt_node_php_list 保持一致：移除纯静态(0)和自定义/其他(1)
			unset($result[0], $result[1]);
			$versions = [];
			foreach ($result as $v) {
				if (!is_array($v)) continue;
				if (($v['status'] ?? false) && ($v['version'] ?? '') !== '00' && ($v['version'] ?? '') !== '0') {
					$versions[] = [
						'version' => (string)$v['version'],
						'name' => (string)($v['name'] ?? ('PHP-' . $v['version'])),
					];
				}
			}
			usort($versions, function ($a, $b) {
				return strcmp($b['version'], $a['version']);
			});
			if (!$versions) {
				return Response::fail(ErrorCode::UPSTREAM_ERROR, '该节点未安装任何 PHP 版本，请先在宝塔面板安装 PHP');
			}
			return Response::ok([
				'versions' => $versions,
				'latest' => $versions[0]['version'],
				'count' => count($versions),
			], '共检测到 ' . count($versions) . ' 个已安装 PHP 版本');
		} catch (\Throwable $e) {
			return Response::fail(ErrorCode::UPSTREAM_ERROR, '检测失败：' . $e->getMessage() . '。' . $ipHint);
		}
	}

	/** 按已存节点 ID 或表单参数解析目标，不写库 */
	private function resolveTarget(Request $request): array
	{
		$id = (int)$request->input('id', 0);
		if ($id > 0) {
			$cert = Db::row('SELECT * FROM MN_bt WHERE id=? limit 1', [$id]);
			if (!is_array($cert)) {
				return ['ip' => '', 'dk' => '', 'key' => '', 'https' => false, 'error' => '宝塔不存在'];
			}
			if (mnbt_secret_is_unreadable((string)($cert['btmy'] ?? ''))) {
				return ['ip' => '', 'dk' => '', 'key' => '', 'https' => false, 'error' => '宝塔接口密钥无法解密，请在宝塔列表重新录入该节点的接口密钥'];
			}
			return [
				'ip' => (string)($cert['btip'] ?? ''),
				'dk' => (string)($cert['btdk'] ?? ''),
				'key' => (string)$cert['btmy'],
				'https' => ($cert['ptl'] ?? '') === 'true',
				'error' => '',
			];
		}
		$ip = trim((string)$request->input('ip', ''));
		$dk = trim((string)$request->input('dk', ''));
		$key = trim((string)$request->input('key', ''));
		$xieyi = $request->input('xieyi', $request->input('ptl', ''));
		$https = $xieyi === true || $xieyi === 1 || $xieyi === '1' || $xieyi === 'true';
		$error = ($ip === '' || $dk === '' || $key === '') ? '请先填写宝塔 IP、端口与密钥' : '';
		return ['ip' => $ip, 'dk' => $dk, 'key' => $key, 'https' => $https, 'error' => $error];
	}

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
