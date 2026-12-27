<?php

namespace MNBT\Modules\HostSecurity\Http;

use MNBT\Database\Db;
use MNBT\Http\ErrorCode;
use MNBT\Http\Request;
use MNBT\Http\Response;
use MNBT\Modules\HostSecurity\Service\ActionDispatcher;

/** 主机安全：分级处置策略、白名单、处置审计 */
final class PolicyController
{
	/** GET /v1/admin/host-security/policies */
	public function index(array $params, array $ctx): Response
	{
		$rows = Db::all('SELECT * FROM `MN_hostsec_policy` ORDER BY `level` ASC');
		return Response::ok(['rows' => $rows, 'actions' => ActionDispatcher::ACTIONS]);
	}

	/** PUT /v1/admin/host-security/policies/{level} */
	public function update(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$level = max(1, min(4, (int)($params['level'] ?? 0)));
		$actionsRaw = $request->input('actions', null);
		$actions = [];
		if (is_array($actionsRaw)) {
			$actions = array_values(array_intersect($actionsRaw, ActionDispatcher::ACTIONS));
		} elseif (is_string($actionsRaw)) {
			$decoded = json_decode($actionsRaw, true);
			if (is_array($decoded)) $actions = array_values(array_intersect($decoded, ActionDispatcher::ACTIONS));
			else $actions = array_values(array_filter(array_map('trim', explode(',', $actionsRaw))));
		}
		if (!in_array('record', $actions, true)) array_unshift($actions, 'record');
		$dry = (string)$request->input('dry_run', 'true') === 'true' ? 1 : 0;
		$cooldown = max(0, min(1440, (int)$request->input('cooldown_minutes', 60)));
		$maxAuto = max(1, min(20, (int)$request->input('max_auto_per_run', 1)));
		$notify = mb_substr((string)$request->input('notify_targets', ''), 0, 500);
		$ok = Db::execute(
			'UPDATE `MN_hostsec_policy` SET `actions`=?, `dry_run`=?, `cooldown_minutes`=?, `max_auto_per_run`=?, `notify_targets`=?, `updated_at`=? WHERE `level`=?',
			[json_encode($actions, JSON_UNESCAPED_UNICODE), $dry, $cooldown, $maxAuto, $notify, date('Y-m-d H:i:s'), $level]
		);
		return $ok ? Response::ok(['level' => $level, 'actions' => $actions], '策略已保存')
			: Response::fail(ErrorCode::SERVER_ERROR, '保存失败');
	}

	/** GET /v1/admin/host-security/whitelist */
	public function whitelist(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$limit = max(1, min(100, (int)$request->input('limit', 20)));
		$page = max(1, (int)$request->input('page', 1));
		$total = (int)Db::column('SELECT COUNT(*) FROM `MN_hostsec_whitelist`');
		$rows = Db::all('SELECT * FROM `MN_hostsec_whitelist` ORDER BY `id` DESC LIMIT '
			. (($page - 1) * $limit) . ',' . $limit);
		return Response::ok(['total' => $total, 'rows' => $rows]);
	}

	public function whitelistStore(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$domain = mb_substr(strtolower(trim((string)$request->input('domain', ''))), 0, 250);
		$path = mb_substr(trim((string)$request->input('path_pattern', '')), 0, 500);
		if ($domain === '') return Response::fail(ErrorCode::VALIDATION_FAILED, '请填写域名（* 表示全部）');
		if (Db::row('SELECT id FROM `MN_hostsec_whitelist` WHERE `domain`=? AND `path_pattern`=? LIMIT 1', [$domain, $path])) {
			return Response::fail(ErrorCode::CONFLICT, '白名单规则已存在');
		}
		Db::execute('INSERT INTO `MN_hostsec_whitelist` (`domain`,`path_pattern`,`note`,`created_at`) VALUES (?,?,?,?)',
			[$domain, $path, mb_substr((string)$request->input('note', ''), 0, 255), date('Y-m-d H:i:s')]);
		return Response::ok(null, '已添加');
	}

	public function whitelistDestroy(array $params, array $ctx): Response
	{
		$id = (int)($params['id'] ?? 0);
		return Db::execute('DELETE FROM `MN_hostsec_whitelist` WHERE `id`=?', [$id])
			? Response::ok(null, '已删除') : Response::fail(ErrorCode::SERVER_ERROR, '删除失败');
	}

	/** GET /v1/admin/host-security/action-logs 处置审计 */
	public function logs(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$limit = max(1, min(100, (int)$request->input('limit', 20)));
		$page = max(1, (int)$request->input('page', 1));
		$where = 'WHERE 1';
		$bind = [];
		$domain = trim((string)$request->input('domain', ''));
		if ($domain !== '') { $where .= ' AND `domain` LIKE ?'; $bind[] = '%' . $domain . '%'; }
		$total = (int)Db::column('SELECT COUNT(*) FROM `MN_hostsec_action_log` ' . $where, $bind);
		$rows = Db::all('SELECT * FROM `MN_hostsec_action_log` ' . $where . ' ORDER BY `id` DESC LIMIT '
			. (($page - 1) * $limit) . ',' . $limit, $bind);
		return Response::ok(['total' => $total, 'rows' => $rows]);
	}

	/** POST /v1/admin/host-security/action-logs/{id}/rollback 回滚一条已执行的处置 */
	public function rollback(array $params, array $ctx): Response
	{
		$id = (int)($params['id'] ?? 0);
		return ActionDispatcher::rollback($id)
			? Response::ok(null, '已回滚') : Response::fail(ErrorCode::BUSINESS_REJECTED, '该记录不可回滚或回滚失败');
	}

	/** POST /v1/admin/host-security/matches/{id}/review 人工复核状态 */
	public function review(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$id = (int)($params['id'] ?? 0);
		$status = (string)$request->input('review_status', '');
		if (!in_array($status, ['pending', 'ignored', 'resolved'], true)) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '状态无效');
		}
		return Db::execute('UPDATE `MN_hostsec_match` SET `review_status`=? WHERE `id`=?', [$status, $id])
			? Response::ok(null, '已更新') : Response::fail(ErrorCode::SERVER_ERROR, '更新失败');
	}
}
