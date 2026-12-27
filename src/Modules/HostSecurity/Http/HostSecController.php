<?php

namespace MNBT\Modules\HostSecurity\Http;

use MNBT\Database\Db;
use MNBT\Http\ErrorCode;
use MNBT\Http\Request;
use MNBT\Http\Response;
use MNBT\Modules\HostSecurity\Service\CheckService;
use MNBT\Modules\HostSecurity\Service\DomainResolver;
use MNBT\Modules\Node\NodeRepository;

/** 主机安全：域名维度违禁词检查 */
final class HostSecController
{
	/** GET /v1/admin/host-security/domains 可检查域名 */
	public function domains(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$rows = DomainResolver::listDomains(
			trim((string)$request->input('search', '')),
			max(1, min(500, (int)$request->input('limit', 200)))
		);
		return Response::ok(['rows' => $rows, 'total' => count($rows)]);
	}

	/** POST /v1/admin/host-security/checks 下发检查任务（支持 domains 数组批量） */
	public function check(array $params, array $ctx): Response
	{
		NodeRepository::boot();
		$request = $ctx['request'] ?? Request::current();
		$raw = $request->input('domains', $request->input('domain', ''));
		$domains = is_array($raw) ? $raw : [$raw];
		$domains = array_values(array_unique(array_filter(array_map(
			static fn($d) => DomainResolver::normalizeDomain((string)$d), $domains
		))));
		if (!$domains) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '请选择或填写域名');
		}
		if (count($domains) > 50) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '单次最多检查 50 个域名');
		}
		$options = [
			'max_file_size_mb' => (int)$request->input('max_file_size_mb', 5),
			'max_matches' => (int)$request->input('max_matches', 1000),
			'skip_dirs' => (string)$request->input('skip_dirs', '.git,node_modules,vendor,runtime,cache,logs'),
			'skip_exts' => (string)$request->input('skip_exts', '.jpg,.jpeg,.png,.gif,.webp,.mp4,.zip,.rar,.7z,.pdf,.woff,.ttf'),
			'scan_changed_only' => (string)$request->input('scan_changed_only', 'false') === 'true',
		];
		$ok = [];
		$fail = [];
		foreach ($domains as $domain) {
			$resolved = DomainResolver::resolve($domain);
			if ($resolved === null) {
				$fail[] = ['domain' => $domain, 'msg' => '域名未找到对应站点或节点'];
				continue;
			}
			if (($resolved['node_enabled'] ?? 'true') !== 'true') {
				$fail[] = ['domain' => $domain, 'msg' => '节点已停用'];
				continue;
			}
			try {
				$taskId = CheckService::createTask($domain, $resolved, $options);
				$ok[] = ['domain' => $domain, 'task_id' => $taskId];
			} catch (\Throwable $e) {
				$fail[] = ['domain' => $domain, 'msg' => $e->getMessage()];
			}
		}
		NodeRepository::log('主机安全', '下发域名违禁词检查 ' . count($ok) . ' 个');
		return Response::ok(['tasks' => $ok, 'failed' => $fail], '已下发 ' . count($ok) . ' 个检查任务'
			. ($fail ? '，' . count($fail) . ' 个失败' : ''));
	}

	/** GET /v1/admin/host-security/checks 检查记录 */
	public function checks(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$limit = max(1, min(100, (int)$request->input('limit', 10)));
		$page = max(1, (int)$request->input('page', 1));
		$where = 'WHERE 1';
		$bind = [];
		$domain = trim((string)$request->input('domain', ''));
		if ($domain !== '') {
			$where .= ' AND h.`domain` LIKE ?';
			$bind[] = '%' . $domain . '%';
		}
		$status = trim((string)$request->input('status', ''));
		if (in_array($status, ['pending', 'running', 'success', 'failed'], true)) {
			$where .= ' AND t.`status`=?';
			$bind[] = $status;
		}
		$level = (int)$request->input('level', 0);
		if ($level >= 1 && $level <= 4) {
			$where .= ' AND h.`max_level`>=?';
			$bind[] = $level;
		}
		$days = (int)$request->input('days', 0);
		if ($days > 0) {
			$where .= ' AND h.`created_at`>=?';
			$bind[] = date('Y-m-d H:i:s', strtotime('-' . $days . ' days'));
		}
		$base = 'FROM `MN_hostsec_check` h LEFT JOIN `MN_node_task` t ON t.`task_id`=h.`task_id` ' . $where;
		$total = (int)Db::column('SELECT COUNT(*) ' . $base, $bind);
		$rows = Db::all(
			'SELECT h.*, t.`status` AS task_status, t.`error` AS task_error ' . $base
				. ' ORDER BY h.`id` DESC LIMIT ' . (($page - 1) * $limit) . ',' . $limit,
			$bind
		);
		foreach ($rows as &$r) {
			if ($r['task_status'] && $r['status'] === 'pending') $r['status'] = $r['task_status'];
			$r['actions'] = json_decode((string)($r['action_summary'] ?? ''), true) ?: new \stdClass();
		}
		unset($r);
		return Response::ok(['total' => $total, 'rows' => $rows]);
	}

	/** GET /v1/admin/host-security/matches 命中明细 */
	public function matches(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$limit = max(1, min(100, (int)$request->input('limit', 10)));
		$page = max(1, (int)$request->input('page', 1));
		$where = 'WHERE 1';
		$bind = [];
		$taskId = trim((string)$request->input('task_id', ''));
		if ($taskId !== '') { $where .= ' AND `task_id`=?'; $bind[] = $taskId; }
		$domain = trim((string)$request->input('domain', ''));
		if ($domain !== '') { $where .= ' AND `domain` LIKE ?'; $bind[] = '%' . $domain . '%'; }
		$level = (int)$request->input('level', 0);
		if ($level >= 1 && $level <= 4) { $where .= ' AND `level`>=?'; $bind[] = $level; }
		$review = trim((string)$request->input('review_status', ''));
		if (in_array($review, ['pending', 'ignored', 'resolved'], true)) { $where .= ' AND `review_status`=?'; $bind[] = $review; }
		$total = (int)Db::column('SELECT COUNT(*) FROM `MN_hostsec_match` ' . $where, $bind);
		$rows = Db::all('SELECT * FROM `MN_hostsec_match` ' . $where . ' ORDER BY `id` DESC LIMIT '
			. (($page - 1) * $limit) . ',' . $limit, $bind);
		return Response::ok(['total' => $total, 'rows' => $rows]);
	}

	/** DELETE /v1/admin/host-security/checks?days=30 清理旧记录 */
	public function clearOld(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$days = max(1, min(365, (int)$request->input('days', 30)));
		$cutoff = date('Y-m-d H:i:s', strtotime('-' . $days . ' days'));
		$taskIds = Db::all('SELECT `task_id` FROM `MN_hostsec_check` WHERE `created_at`<?', [$cutoff]);
		$n = 0;
		foreach ($taskIds as $row) {
			$id = (string)($row['task_id'] ?? '');
			if ($id === '') continue;
			Db::execute('DELETE FROM `MN_hostsec_match` WHERE `task_id`=?', [$id]);
			Db::execute('DELETE FROM `MN_hostsec_check` WHERE `task_id`=?', [$id]);
			Db::execute("DELETE FROM `MN_node_task` WHERE `task_id`=? AND `action`='domain_scan'", [$id]);
			$n++;
		}
		return Response::ok(['deleted' => $n], '已清理 ' . $n . ' 条检查记录');
	}

	/** GET /v1/admin/host-security/stats 总览 */
	public function stats(array $params, array $ctx): Response
	{
		return Response::ok([
			'checks' => (int)Db::column('SELECT COUNT(*) FROM `MN_hostsec_check`'),
			'today_checks' => (int)Db::column('SELECT COUNT(*) FROM `MN_hostsec_check` WHERE DATE(`created_at`)=?', [date('Y-m-d')]),
			'matches' => (int)Db::column('SELECT COUNT(*) FROM `MN_hostsec_match`'),
			'today_matches' => (int)Db::column('SELECT COUNT(*) FROM `MN_hostsec_match` WHERE DATE(`created_at`)=?', [date('Y-m-d')]),
			'words' => (int)Db::column('SELECT COUNT(*) FROM `MN_hostsec_word` WHERE `enabled`=1'),
		]);
	}
}
