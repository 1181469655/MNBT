<?php

namespace MNBT\Modules\HostSecurity\Service;

use MNBT\Database\Db;

/** 域名违禁词检查结果落库与分级处置编排 */
final class CheckService
{
	/** 下发检查任务；返回 task_id 或抛业务错误（由调用方转成 Response） */
	public static function createTask(string $domain, array $ctx, array $options = []): string
	{
		if (empty($ctx['node_id'])) throw new \RuntimeException('域名未关联在线节点');
		$words = self::wordPayload();
		if (!$words) throw new \RuntimeException('词库为空，请先导入或添加违禁词');
		$taskId = mnbt_node_create_task(Db::instance(), (string)$ctx['node_id'], 'domain_scan', [
			'domain' => $domain,
			'site' => $domain,
			'site_dir' => (string)($ctx['site_dir'] ?? ''),
			'keywords' => $words,
			'max_file_size' => max(1, min(50, (int)($options['max_file_size_mb'] ?? 5))) * 1024 * 1024,
			'max_matches' => max(1, min(5000, (int)($options['max_matches'] ?? 1000))),
			'skip_dirs' => (string)($options['skip_dirs'] ?? '.git,node_modules,vendor,runtime,cache,logs'),
			'skip_exts' => (string)($options['skip_exts'] ?? '.jpg,.jpeg,.png,.gif,.webp,.mp4,.zip,.rar,.7z,.pdf,.woff,.ttf'),
			'scan_changed_only' => !empty($options['scan_changed_only']),
			'scan_mode' => empty($options['scan_changed_only']) ? 'full' : 'incremental',
		]);
		Db::execute(
			'INSERT INTO `MN_hostsec_check` (`task_id`,`domain`,`node_id`,`site_dir`,`status`,`created_at`,`updated_at`) VALUES (?,?,?,?,?,?,?)',
			[$taskId, $domain, (string)$ctx['node_id'], (string)($ctx['site_dir'] ?? ''), 'pending', date('Y-m-d H:i:s'), date('Y-m-d H:i:s')]
		);
		return $taskId;
	}

	/** 传给节点的紧凑词表 */
	private static function wordPayload(): array
	{
		$rows = Db::all('SELECT `word_norm`,`category`,`level` FROM `MN_hostsec_word` WHERE `enabled`=1 ORDER BY `id` ASC');
		$out = [];
		foreach ($rows as $r) {
			$out[] = ['w' => (string)$r['word_norm'], 'c' => (string)$r['category'], 'l' => (int)$r['level']];
		}
		return $out;
	}

	/** 节点回传结果落库 + 分级处置 */
	public static function storeReport(string $nodeId, string $taskId, array $result): bool
	{
		$check = Db::row('SELECT * FROM `MN_hostsec_check` WHERE `task_id`=? LIMIT 1', [$taskId]);
		if (!is_array($check)) return false;
		$domain = (string)($check['domain'] ?? '');
		$summary = isset($result['summary']) && is_array($result['summary']) ? $result['summary'] : [];
		$matches = isset($result['matches']) && is_array($result['matches']) ? $result['matches'] : [];
		$now = date('Y-m-d H:i:s');
		$maxLevel = 0;
		$stored = [];
		foreach ($matches as $m) {
			if (!is_array($m)) continue;
			$level = max(1, min(4, (int)($m['level'] ?? 1)));
			$maxLevel = max($maxLevel, $level);
			$target = mb_substr((string)($m['path'] ?? $m['target'] ?? ''), 0, 1000);
			Db::execute(
				'INSERT INTO `MN_hostsec_match` (`task_id`,`domain`,`target`,`line_no`,`category`,`level`,`keyword`,`excerpt`,`created_at`) VALUES (?,?,?,?,?,?,?,?,?)',
				[$taskId, $domain, $target, max(0, (int)($m['line'] ?? 0)),
					mb_substr((string)($m['category'] ?? ''), 0, 64), $level,
					mb_substr((string)($m['keyword'] ?? ''), 0, 250),
					mb_substr((string)($m['excerpt'] ?? ''), 0, 2000), $now]
			);
			$stored[] = [
				'id' => (int)Db::column('SELECT LAST_INSERT_ID()'),
				'task_id' => $taskId, 'domain' => $domain, 'target' => $target,
				'line_no' => (int)($m['line'] ?? 0), 'category' => (string)($m['category'] ?? ''),
				'level' => $level, 'keyword' => (string)($m['keyword'] ?? ''), 'excerpt' => (string)($m['excerpt'] ?? ''),
			];
		}
		$actions = ActionDispatcher::dispatch($taskId, $domain, $stored);
		Db::execute(
			'UPDATE `MN_hostsec_check` SET `status`=?, `max_level`=?, `scanned_files`=?, `scanned_rows`=?, `matches_count`=?, `action_summary`=?, `summary`=?, `updated_at`=? WHERE `task_id`=?',
			[
				'success', $maxLevel,
				(int)($summary['scanned_files'] ?? 0), (int)($summary['scanned_rows'] ?? 0),
				(int)($summary['matches'] ?? count($stored)),
				json_encode($actions, JSON_UNESCAPED_UNICODE),
				json_encode($summary, JSON_UNESCAPED_UNICODE), $now, $taskId,
			]
		);
		return true;
	}

	public static function markFailed(string $taskId, string $error): void
	{
		Db::execute('UPDATE `MN_hostsec_check` SET `status`=?, `updated_at`=? WHERE `task_id`=?',
			['failed', date('Y-m-d H:i:s'), $taskId]);
		error_log('[MNBT hostsec] 检查失败 task=' . $taskId . ' ' . mb_substr($error, 0, 300));
	}
}
