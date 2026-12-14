<?php

namespace MNBT\Modules\Node\Http;

use MNBT\Http\Request;
use MNBT\Modules\Node\NodeRepository;

/**
 * 节点日志与站点统计（R7：原 admin/api/node.php 的 nodeloglist / nodelogcontent /
 * nodelogclear / nodeloglevel / nodelogstats / reset_sitestats）
 *
 * 全部动作都把请求转发给节点上的 mnbt_connector 插件，响应形状保持 {success,code,msg,...}。
 */
final class NodeLogController
{
	/** GET /v1/admin/nodes/logs?node_id=xxx 日志文件列表 */
	public function logs(array $params, array $ctx): bool
	{
		$request = $ctx['request'] ?? Request::current();
		$api = $this->api((string)$request->input('node_id', ''));
		try {
			$result = $api->pluginRequest('mnbt_connector', 'get_log_list', []);
			if (!is_array($result) || !($result['status'] ?? false)) {
				NodeRepository::finish(false, '获取日志列表失败：' . ($result['msg'] ?? '未知错误'));
			}
			NodeRepository::finish(true, '获取成功', [
				'data' => $result['data'] ?? [],
				'total_count' => $result['total_count'] ?? 0,
			]);
		} catch (\Throwable $e) {
			NodeRepository::finish(false, '连接节点失败：' . $e->getMessage());
		}
		return true;
	}

	/** GET /v1/admin/nodes/logs/content 日志内容（分页、关键字、级别） */
	public function logContent(array $params, array $ctx): bool
	{
		$request = $ctx['request'] ?? Request::current();
		$api = $this->api((string)$request->input('node_id', ''));
		try {
			$result = $api->pluginRequest('mnbt_connector', 'get_log_content', [
				'file' => trim((string)$request->input('log_file', '')),
				'offset' => max(0, (int)$request->input('offset', 0)),
				'limit' => max(1000, min(500000, (int)$request->input('limit', 50000))),
				'keyword' => trim((string)$request->input('keyword', '')),
				'level' => trim((string)$request->input('level', '')),
			]);
			if (!is_array($result) || !($result['status'] ?? false)) {
				NodeRepository::finish(false, '获取日志内容失败：' . ($result['msg'] ?? '未知错误'));
			}
			NodeRepository::finish(true, '获取成功', [
				'data' => $result['data'] ?? [],
				'total_lines' => $result['total_lines'] ?? 0,
				'file_size' => $result['file_size'] ?? 0,
				'current_offset' => $result['current_offset'] ?? 0,
				'has_more' => $result['has_more'] ?? false,
			]);
		} catch (\Throwable $e) {
			NodeRepository::finish(false, '连接节点失败：' . $e->getMessage());
		}
		return true;
	}

	/** DELETE /v1/admin/nodes/logs 清空日志文件 */
	public function logClear(array $params, array $ctx): bool
	{
		$request = $ctx['request'] ?? Request::current();
		$nodeId = (string)$request->input('node_id', '');
		$api = $this->api($nodeId);
		try {
			$result = $api->pluginRequest('mnbt_connector', 'clear_log', [
				'file' => trim((string)$request->input('log_file', '')),
			]);
			if (!is_array($result) || !($result['status'] ?? false)) {
				NodeRepository::finish(false, '清空日志失败：' . ($result['msg'] ?? '未知错误'));
			}
			NodeRepository::log('节点日志', '清空节点 ' . $nodeId . ' 日志');
			NodeRepository::finish(true, $result['msg'] ?? '清空成功');
		} catch (\Throwable $e) {
			NodeRepository::finish(false, '连接节点失败：' . $e->getMessage());
		}
		return true;
	}

	/** GET /v1/admin/nodes/log-level 读取当前日志级别 */
	public function logLevel(array $params, array $ctx): bool
	{
		$request = $ctx['request'] ?? Request::current();
		$api = $this->api((string)$request->input('node_id', ''));
		try {
			$result = $api->pluginRequest('mnbt_connector', 'get_log_level', []);
			if (!is_array($result) || !($result['status'] ?? false)) {
				NodeRepository::finish(false, '获取日志级别失败：' . ($result['msg'] ?? '未知错误'));
			}
			NodeRepository::finish(true, '获取成功', [
				'level' => $result['level'] ?? 'INFO',
				'available_levels' => $result['available_levels'] ?? [],
			]);
		} catch (\Throwable $e) {
			NodeRepository::finish(false, '连接节点失败：' . $e->getMessage());
		}
		return true;
	}

	/** PUT /v1/admin/nodes/log-level 设置日志级别 */
	public function setLogLevel(array $params, array $ctx): bool
	{
		$request = $ctx['request'] ?? Request::current();
		$nodeId = (string)$request->input('node_id', '');
		$level = trim((string)$request->input('level', ''));
		if (!in_array($level, ['DEBUG', 'INFO', 'WARNING', 'ERROR'], true)) {
			NodeRepository::finish(false, '无效的日志级别');
		}
		$api = $this->api($nodeId);
		try {
			$result = $api->pluginRequest('mnbt_connector', 'set_log_level', ['level' => $level]);
			if (!is_array($result) || !($result['status'] ?? false)) {
				NodeRepository::finish(false, '设置日志级别失败：' . ($result['msg'] ?? '未知错误'));
			}
			NodeRepository::log('节点日志', '设置节点 ' . $nodeId . ' 日志级别为 ' . $level);
			NodeRepository::finish(true, $result['msg'] ?? '设置成功');
		} catch (\Throwable $e) {
			NodeRepository::finish(false, '连接节点失败：' . $e->getMessage());
		}
		return true;
	}

	/** GET /v1/admin/nodes/log-stats 节点日志统计 */
	public function logStats(array $params, array $ctx): bool
	{
		$request = $ctx['request'] ?? Request::current();
		$api = $this->api((string)$request->input('node_id', ''));
		try {
			$result = $api->pluginRequest('mnbt_connector', 'get_worker_log_stats', [
				'file' => trim((string)$request->input('log_file', '')),
			]);
			if (!is_array($result) || !($result['status'] ?? false)) {
				NodeRepository::finish(false, '获取日志统计失败：' . ($result['msg'] ?? '未知错误'));
			}
			NodeRepository::finish(true, '获取成功', ['data' => $result['data'] ?? []]);
		} catch (\Throwable $e) {
			NodeRepository::finish(false, '连接节点失败：' . $e->getMessage());
		}
		return true;
	}

	/** POST /v1/admin/nodes/site-stats/reset 重置站点统计 */
	public function resetSiteStats(array $params, array $ctx): bool
	{
		$request = $ctx['request'] ?? Request::current();
		$nodeId = (string)$request->input('node_id', '');
		$site = trim((string)$request->input('site', ''));
		if ($site === '') {
			NodeRepository::finish(false, '缺少站点名称');
		}
		$api = $this->api($nodeId);
		try {
			$result = $api->pluginRequest('mnbt_connector', 'reset_site_stats', ['site' => $site]);
			if (!is_array($result) || !($result['status'] ?? false)) {
				NodeRepository::finish(false, '重置失败：' . ($result['msg'] ?? '未知错误'));
			}
			NodeRepository::log('节点统计', '重置节点 ' . $nodeId . ' 站点 ' . $site . ' 统计数据');
			NodeRepository::finish(true, $result['msg'] ?? '重置成功', ['deleted' => $result['deleted'] ?? []]);
		} catch (\Throwable $e) {
			NodeRepository::finish(false, '连接节点失败：' . $e->getMessage());
		}
		return true;
	}

	/** 定位节点绑定的宝塔 API 客户端（缺失时直接按旧形状退出） */
	private function api(string $nodeId): object
	{
		if ($nodeId === '') {
			NodeRepository::finish(false, '缺少节点ID');
		}
		$node = NodeRepository::byNodeId($nodeId);
		if ($node === null) {
			NodeRepository::finish(false, '节点不存在');
		}
		$bt = NodeRepository::bt($node);
		if ($bt === null) {
			NodeRepository::finish(false, '节点未绑定宝塔面板');
		}
		require_once SYSTEM_ROOT . 'bt_api.php';
		return new \bt_api((string)($bt['panel'] ?? ''), (string)($bt['btkey'] ?? ''));
	}
}
