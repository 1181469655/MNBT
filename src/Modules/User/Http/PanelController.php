<?php

namespace MNBT\Modules\User\Http;

use MNBT\Database\Db;
use MNBT\Http\Request;
use MNBT\Modules\User\NodeContext;

/**
 * 用户端面板列表数据（R7：原 user/api/panel.php 的 monitor_list / monitor_log_list /
 * notice_list / backup_list）
 *
 * 阶段 1 保留旧响应形状：{qk:1, code:'获取成功', msg:{...}}。
 */
final class PanelController
{
	/** GET /v1/user/monitor/tasks 监控任务列表 */
	public function monitorTasks(array $params, array $ctx): bool
	{
		require_once SYSTEM_ROOT . 'monitor.function.php';
		monitor_ensure_tables(Db::instance());
		$user = $this->user();
		$tasks = Db::all('SELECT * FROM MN_monitor_task WHERE user=? ORDER BY id DESC', [$user]);
		$this->raw(['qk' => 1, 'code' => '获取成功', 'msg' => [
			'tasks' => $tasks,
			'task_count' => count($tasks),
			'max' => 5,
		]]);
		return true;
	}

	/** GET /v1/user/monitor/logs 监控日志（可按 task_id 过滤并分页） */
	public function monitorLogs(array $params, array $ctx): bool
	{
		$request = $ctx['request'] ?? Request::current();
		$taskId = (int)$request->input('id', 0);
		$pageSize = (int)$request->input('page_size', 20);
		if (!in_array($pageSize, [10, 15, 20, 25, 50, 100], true)) {
			$pageSize = 20;
		}
		$where = ' WHERE user=?';
		$bindings = [$this->user()];
		if ($taskId > 0) {
			$where .= ' AND task_id=?';
			$bindings[] = $taskId;
		}
		$total = (int)Db::column('SELECT count(*) FROM MN_monitor_log' . $where, $bindings);
		$totalPages = max(1, (int)ceil($total / $pageSize));
		$page = min(max(1, (int)$request->input('page', 1)), $totalPages);
		$logs = Db::all(
			'SELECT * FROM MN_monitor_log' . $where . ' ORDER BY id DESC LIMIT '
				. (($page - 1) * $pageSize) . ',' . $pageSize,
			$bindings
		);
		$this->raw(['qk' => 1, 'code' => '获取成功', 'msg' => [
			'logs' => $logs,
			'total' => $total,
			'page' => $page,
			'page_size' => $pageSize,
			'total_pages' => $totalPages,
			'task_id' => $taskId,
		]]);
		return true;
	}

	/** GET /v1/user/notices 通知列表（按类型/级别/已读/关键字过滤） */
	public function notices(array $params, array $ctx): bool
	{
		$request = $ctx['request'] ?? Request::current();
		$pageSize = (int)$request->input('page_size', 15);
		if (!in_array($pageSize, [10, 15, 25, 50, 100], true)) {
			$pageSize = 15;
		}
		$where = ' WHERE user=?';
		$bindings = [$this->user()];
		$type = trim((string)$request->input('type', ''));
		if ($type !== '') {
			$where .= ' AND type=?';
			$bindings[] = $type;
		}
		$level = trim((string)$request->input('level', ''));
		if ($level !== '') {
			$where .= ' AND level=?';
			$bindings[] = $level;
		}
		$read = trim((string)$request->input('read', ''));
		if ($read === 'true' || $read === 'false') {
			$where .= ' AND is_read=?';
			$bindings[] = $read;
		}
		$keyword = trim((string)$request->input('keyword', ''));
		if ($keyword !== '') {
			$where .= ' AND (title LIKE ? OR content LIKE ?)';
			$bindings[] = '%' . $keyword . '%';
			$bindings[] = '%' . $keyword . '%';
		}
		$total = (int)Db::column('SELECT count(*) FROM MN_notice_log' . $where, $bindings);
		$totalPages = max(1, (int)ceil($total / $pageSize));
		$page = min(max(1, (int)$request->input('page', 1)), $totalPages);
		$logs = Db::all(
			'SELECT * FROM MN_notice_log' . $where . ' ORDER BY id DESC LIMIT '
				. (($page - 1) * $pageSize) . ',' . $pageSize,
			$bindings
		);
		$this->raw(['qk' => 1, 'code' => '获取成功', 'msg' => [
			'logs' => $logs,
			'total' => $total,
			'page' => $page,
			'page_size' => $pageSize,
			'total_pages' => $totalPages,
		]]);
		return true;
	}

	/** GET /v1/user/site/database/backups 数据库备份列表 */
	public function backups(array $params, array $ctx): bool
	{
		$host = (array)(NodeContext::host() ?? []);
		$dbId = (string)($host['hxd'] ?? '');
		$data = NodeContext::api()->Databasebackuplist($dbId) ?: [];
		$count = 0;
		if (preg_match('/共(\d+)条/', (string)($data['page'] ?? ''), $matches)) {
			$count = (int)$matches[1];
		}
		$list = $data['data'] ?? [];
		$this->raw(['qk' => 1, 'code' => '获取成功', 'msg' => [
			'list' => is_array($list) ? $list : [],
			'count' => $count,
			'db_id' => $dbId,
			'user' => (string)($host['user'] ?? ''),
		]]);
		return true;
	}

	private function user(): string
	{
		return (string)(NodeContext::host()['user'] ?? '');
	}

	private function raw(array $payload): void
	{
		if (!headers_sent()) {
			header('Content-Type: application/json; charset=UTF-8');
		}
		echo json_encode($payload, JSON_UNESCAPED_UNICODE);
	}
}
