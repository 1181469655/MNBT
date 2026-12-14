<?php

namespace MNBT\Modules\User\Http;

use MNBT\Database\Db;
use MNBT\Http\ErrorCode;
use MNBT\Http\Request;
use MNBT\Http\Response;
use MNBT\Modules\User\NodeContext;

/**
 * 用户端监控任务与通知已读（R7：原 user/api/monitor.php 的 monitor_save / monitor_del /
 * monitor_toggle / notice_read）
 *
 * 列表类动作（monitor_list / monitor_log_list / notice_list）仍在 panel.php，随该文件迁移。
 * 响应统一为 MNBT\Http\Response 包络。
 */
final class MonitorController
{
	/** POST /v1/user/monitor/tasks 新增或修改监控任务 */
	public function save(array $params, array $ctx): Response
	{
		require_once dirname(__DIR__, 4) . '/src/Support/Monitor.php';
		monitor_ensure_tables(Db::instance());
		$request = $ctx['request'] ?? Request::current();
		$user = (string)(NodeContext::host()['user'] ?? '');
		$id = (int)$request->input('id', 0);
		$name = trim((string)$request->input('name', ''));
		$taskType = trim((string)$request->input('task_type', 'url'));
		if (!in_array($taskType, ['url', 'resource'], true)) {
			$taskType = 'url';
		}
		$url = trim((string)$request->input('url', ''));
		$resourceType = trim((string)$request->input('resource_type', ''));
		$resourceThreshold = max(1, min(100, (int)$request->input('resource_threshold', 80)));
		$method = monitor_normalize_method($request->input('method', 'GET'));
		$interval = monitor_normalize_interval($taskType, $request->input('interval_seconds', 60));
		$timeout = max(1, min(30, (int)$request->input('timeout_seconds', 10)));
		$statusRule = trim((string)$request->input('status_rule', 'eq'));
		$statusValue = trim((string)$request->input('status_value', '200'));
		$contentRule = trim((string)$request->input('content_rule', 'none'));
		$contentValue = trim((string)$request->input('content_value', ''));
		$failThreshold = max(1, (int)$request->input('fail_threshold', 1));
		$notifyEmail = (string)$request->input('notify_email', 'true') === 'true' ? 'true' : 'false';
		$enabled = (string)$request->input('enabled', 'true') === 'true' ? 'true' : 'false';

		if ($name === '') {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '任务名称不能为空');
		}
		if ($taskType === 'url' && $url === '') {
			return Response::fail(ErrorCode::VALIDATION_FAILED, 'URL不能为空');
		}
		if ($taskType === 'resource' && !in_array($resourceType, ['web', 'sql', 'traffic'], true)) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '请选择资源类型');
		}
		if ($taskType === 'url' && !monitor_is_safe_url($url)) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, 'URL格式错误或不允许访问内网地址');
		}
		if ($taskType === 'resource') {
			// 资源类任务不探测 URL，固定默认探测参数
			$url = '';
			$method = 'GET';
			$timeout = 10;
			$statusRule = 'eq';
			$statusValue = '200';
			$contentRule = 'none';
			$contentValue = '';
			$failThreshold = 1;
		}

		$now = date('Y-m-d H:i:s');
		$next = date('Y-m-d H:i:s', time() + (int)$interval);
		if ($id > 0) {
			if (!Db::row('SELECT id FROM MN_monitor_task WHERE id=? AND user=? limit 1', [$id, $user])) {
				return Response::fail(ErrorCode::NOT_FOUND, '任务不存在');
			}
			$ok = Db::execute(
				'UPDATE MN_monitor_task SET name=?,task_type=?,url=?,resource_type=?,resource_threshold=?,method=?,'
					. 'interval_seconds=?,timeout_seconds=?,status_rule=?,status_value=?,content_rule=?,content_value=?,'
					. 'fail_threshold=?,notify_email=?,enabled=?,next_run=?,updated_at=? WHERE id=? AND user=?',
				[
					$name, $taskType, $url, $resourceType, $resourceThreshold, $method, $interval, $timeout,
					$statusRule, $statusValue, $contentRule, $contentValue, $failThreshold, $notifyEmail,
					$enabled, $next, $now, $id, $user,
				]
			);
			return $ok
				? Response::ok(null, '保存成功')
				: Response::fail(ErrorCode::SERVER_ERROR, '保存失败');
		}

		if ((int)Db::column('SELECT count(*) FROM MN_monitor_task WHERE user=?', [$user]) >= 5) {
			return Response::fail(ErrorCode::BUSINESS_REJECTED, '每个用户最多只能添加5个监控任务');
		}
		$ok = Db::execute(
			'INSERT INTO MN_monitor_task (user,name,task_type,url,resource_type,resource_threshold,method,'
				. 'interval_seconds,timeout_seconds,status_rule,status_value,content_rule,content_value,'
				. 'fail_threshold,notify_email,enabled,next_run,created_at,updated_at)'
				. ' VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
			[
				$user, $name, $taskType, $url, $resourceType, $resourceThreshold, $method, $interval, $timeout,
				$statusRule, $statusValue, $contentRule, $contentValue, $failThreshold, $notifyEmail,
				$enabled, $next, $now, $now,
			]
		);
		return $ok
			? Response::ok(null, '添加成功')
			: Response::fail(ErrorCode::SERVER_ERROR, '添加失败');
	}

	/** DELETE /v1/user/monitor/tasks/{id} 删除任务及其日志 */
	public function destroy(array $params, array $ctx): Response
	{
		$id = (int)($params['id'] ?? 0);
		if ($id <= 0) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '参数错误');
		}
		$user = (string)(NodeContext::host()['user'] ?? '');
		$ok = Db::execute('DELETE FROM MN_monitor_task WHERE id=? AND user=?', [$id, $user]);
		Db::execute('DELETE FROM MN_monitor_log WHERE task_id=? AND user=?', [$id, $user]);
		return $ok
			? Response::ok(null, '删除成功')
			: Response::fail(ErrorCode::SERVER_ERROR, '删除失败');
	}

	/** POST /v1/user/monitor/tasks/{id}/toggle 切换任务开关 */
	public function toggle(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$id = (int)($params['id'] ?? 0);
		if ($id <= 0) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '参数错误');
		}
		$user = (string)(NodeContext::host()['user'] ?? '');
		$enabled = (string)$request->input('enabled', 'true') === 'true' ? 'true' : 'false';
		$ok = Db::execute(
			'UPDATE MN_monitor_task SET enabled=?,next_run=?,updated_at=? WHERE id=? AND user=?',
			[$enabled, date('Y-m-d H:i:s', time() + 60), date('Y-m-d H:i:s'), $id, $user]
		);
		return $ok
			? Response::ok(null, '修改成功')
			: Response::fail(ErrorCode::SERVER_ERROR, '修改失败');
	}

	/** POST /v1/user/notices/read 标记通知已读（id=0 表示全部已读） */
	public function readNotice(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$id = (int)$request->input('id', 0);
		$user = (string)(NodeContext::host()['user'] ?? '');
		$ok = $id > 0
			? Db::execute("UPDATE MN_notice_log SET is_read='true' WHERE id=? AND user=?", [$id, $user])
			: Db::execute("UPDATE MN_notice_log SET is_read='true' WHERE user=?", [$user]);
		return $ok
			? Response::ok(null, '操作成功')
			: Response::fail(ErrorCode::SERVER_ERROR, '操作失败');
	}
}
