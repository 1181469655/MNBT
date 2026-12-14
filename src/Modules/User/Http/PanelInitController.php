<?php

namespace MNBT\Modules\User\Http;

use MNBT\Http\Request;
use MNBT\Modules\User\NodeContext;

/**
 * 用户端面板初始化数据（R7：原 user/api/panel.php 的 set_init）
 *
 * 按 section 返回各功能页的初始数据；阶段 1 保留 {qk:1, code, msg:{...}} 形状与各
 * 宝塔接口的兼容性处理（不同版本返回结构不一致的地方逐段容错）。
 */
final class PanelInitController
{
	/** GET /v1/user/panel/init?section=php|mrwd|yxml|wjt|gzip|cache|mysqlcz|url|pass */
	public function init(array $params, array $ctx): bool
	{
		$request = $ctx['request'] ?? Request::current();
		$section = trim((string)$request->input('section', 'php'));
		$host = (array)(NodeContext::host() ?? []);
		$site = (string)($host['sqldz'] ?? '');
		$siteId = (string)($host['btid'] ?? '');
		require_once SYSTEM_ROOT . 'bt_api.php';
		$api = NodeContext::api();
		$apiSet = $this->apiSet();
		$msg = ['section' => $section];

		switch ($section) {
			case 'php':
				$list = $apiSet->btapi_listphp();
				if (is_array($list)) {
					unset($list[0], $list[1]);
					$list = array_values($list);
				} else {
					$list = [];
				}
				$current = $apiSet->btapi_phpnowz($site);
				$msg['php'] = $current['phpversion'] ?? '';
				$msg['list'] = $list;
				break;

			case 'mrwd':
				$msg['index'] = $this->defaultDocIndex($api->GetLogseb($siteId));
				break;

			case 'yxml':
				$runPath = $api->yxmlrhq($siteId, NodeContext::osPrefix() . $site) ?: [];
				$rp = $runPath['runPath'] ?? [];
				if (is_array($rp)) {
					$msg['current'] = $rp['runPath'] ?? $rp['path'] ?? '/';
					$dirs = $rp['dirs'] ?? $runPath['dirs'] ?? [];
				} else {
					$msg['current'] = is_string($rp) ? $rp : ($runPath['path'] ?? '/');
					$dirs = $runPath['dirs'] ?? $runPath['dir'] ?? [];
				}
				$msg['dirs'] = is_array($dirs) ? $dirs : [];
				$msg['runPath'] = $runPath['runPath'] ?? null;
				break;

			case 'wjt':
				$templates = $api->GetLogswr($site) ?: [];
				if (is_array($templates) && isset($templates['rewrite']) && is_array($templates['rewrite'])) {
					$templates = $templates['rewrite'];
				} elseif (is_array($templates) && isset($templates['list'])) {
					$templates = $templates['list'];
				} elseif (!is_array($templates)) {
					$templates = [];
				}
				$msg['templates'] = array_values($templates);
				break;

			case 'gzip':
				$gzip = $api->get_gzip_status($site) ?: [];
				// 兼容 data 包装
				if (isset($gzip['data']) && is_array($gzip['data'])) {
					$gzip = array_merge($gzip, $gzip['data']);
				}
				$msg['gzip'] = $gzip;
				break;

			case 'cache':
				$msg['list'] = $this->cacheRules($api->get_static_cache($site) ?: []);
				break;

			case 'xgpass':
				$msg['ftp_hint'] = '修改后控制面板登录密码同步为 FTP 密码';
				break;

			case 'mysqlcz':
				$access = $api->GetDatabaseAccess((string)($host['sqluser'] ?? '')) ?: [];
				$value = $access['msg'] ?? $access['dataAccess'] ?? $access['access'] ?? '127.0.0.1';
				$msg['access'] = is_array($value) ? ($value['dataAccess'] ?? '127.0.0.1') : $value;
				break;

			case 'url':
				$node = (array)(NodeContext::node() ?? []);
				$msg['btip'] = (string)($node['btip'] ?? '');
				$msg['als'] = (string)($node['als'] ?? 'false');
				break;

			default:
				$msg['ok'] = true;
				break;
		}

		$this->raw(['qk' => 1, 'code' => '获取成功', 'msg' => $msg]);
		return true;
	}

	/**
	 * 默认文档：宝塔返回可能是字符串、数字索引列表或带包装的关联数组。
	 */
	private function defaultDocIndex(mixed $result): string
	{
		$index = '';
		if (is_string($result) && $result !== '') {
			$index = $result;
		} elseif (is_array($result)) {
			$flat = isset($result[0]) && (is_string($result[0]) || is_numeric($result[0]));
			if ($flat) {
				foreach ($result as $item) {
					if (is_array($item)) {
						$flat = false;
						break;
					}
				}
				if ($flat) {
					$index = implode(',', $result);
				}
			}
			// 常见包装: Index / index / msg / data / result
			if ($index === '') {
				foreach (['Index', 'index', 'msg', 'data', 'result'] as $key) {
					if (!isset($result[$key])) {
						continue;
					}
					$value = $result[$key];
					if (is_string($value) && $value !== '' && strpos($value, '不能为空') === false) {
						$index = $value;
						break;
					}
					if (is_array($value) && isset($value[0]) && is_string($value[0])) {
						$index = implode(',', $value);
						break;
					}
				}
			}
		}
		if ($index === '' || strpos($index, '不能为空') !== false || strpos($index, '失败') !== false) {
			return 'index.php,index.html,index.htm,default.php,default.htm,default.html';
		}
		return $index;
	}

	/** 缓存规则：兼容 data/msg/list 包装，关联数组转 {suffix,time_out} 列表 */
	private function cacheRules(array $result): array
	{
		$list = $result['data'] ?? $result['msg'] ?? $result['list'] ?? $result;
		if (isset($list['status']) && isset($list['data'])) {
			$list = $list['data'];
		}
		if (!is_array($list)) {
			return [];
		}
		if ($list && array_keys($list) !== range(0, count($list) - 1)) {
			$rows = [];
			foreach ($list as $key => $value) {
				$rows[] = is_array($value)
					? array_merge(['suffix' => $value['suffix'] ?? $key], $value)
					: ['suffix' => $key, 'time_out' => $value];
			}
			return array_values($rows);
		}
		return array_values($list);
	}

	private function apiSet(): object
	{
		$node = (array)(NodeContext::node() ?? []);
		$protocol = (string)($node['ptl'] ?? '') === 'true' ? 'https' : 'http';
		return new \bt_api_set(
			$protocol . '://' . ($node['btip'] ?? '') . ':' . ($node['btdk'] ?? ''),
			(string)($node['btmy'] ?? '')
		);
	}

	private function raw(array $payload): void
	{
		if (!headers_sent()) {
			header('Content-Type: application/json; charset=UTF-8');
		}
		echo json_encode($payload, JSON_UNESCAPED_UNICODE);
	}
}
