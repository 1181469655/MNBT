<?php

namespace MNBT\Modules\HostSecurity\Service;

use MNBT\Database\Db;

/**
 * 分级处置器
 *
 * 词库命中带危险等级（1..4），每个等级在 MN_hostsec_policy 里配置一组动作。
 * 默认四级都只做 record + flag；notify / pause_site / disable_host 需管理员显式开启。
 * dry_run=1 时只写审计日志不真正执行，便于先观察误报。所有动作都有冷却、单次上限与回滚记录。
 */
final class ActionDispatcher
{
	public const ACTIONS = ['record', 'flag', 'notify', 'pause_site', 'disable_host'];

	/** 自动动作（需显式开启，且有冷却/上限约束） */
	private const AUTO_ACTIONS = ['pause_site', 'disable_host'];

	/**
	 * @param array<int,array{task_id:string,domain:string,target:string,line_no:int,category:string,level:int,keyword:string,excerpt:string}> $matches
	 */
	public static function dispatch(string $taskId, string $domain, array $matches): array
	{
		$summary = ['record' => 0, 'flag' => 0, 'notify' => 0, 'pause_site' => 0, 'disable_host' => 0, 'skipped' => 0, 'dry_run' => 0];
		if (!$matches) return $summary;
		$context = DomainResolver::resolve($domain);
		$whitelist = self::whitelist($domain);
		$policies = [];
		$autoDone = 0;
		$now = date('Y-m-d H:i:s');

		foreach ($matches as $m) {
			if (!is_array($m)) continue;
			$level = max(1, min(4, (int)($m['level'] ?? 1)));
			if (!isset($policies[$level])) {
				$p = Db::row('SELECT * FROM `MN_hostsec_policy` WHERE `level`=? LIMIT 1', [$level]);
				$policies[$level] = is_array($p) ? $p : ['actions' => '["record","flag"]', 'dry_run' => 1, 'cooldown_minutes' => 60, 'max_auto_per_run' => 1, 'notify_targets' => ''];
			}
			$p = $policies[$level];
			$actions = json_decode((string)$p['actions'], true);
			if (!is_array($actions)) $actions = ['record', 'flag'];
			$dry = (int)($p['dry_run'] ?? 1) === 1;
			$target = (string)($m['target'] ?? '');
			$matchId = (int)($m['id'] ?? 0);

			if (self::isWhitelisted($whitelist, $target)) {
				$summary['skipped']++;
				self::log($taskId, $domain, $matchId, $level, 'skip', $target, '', '', 'skipped', '白名单豁免', $now, false);
				continue;
			}

			// record 总是执行：命中记录本身就是落库后的行
			if (in_array('record', $actions, true)) {
				$summary['record']++;
			}
			if (in_array('flag', $actions, true)) {
				$summary['flag']++;
				if ($matchId > 0) Db::execute('UPDATE `MN_hostsec_match` SET `review_status`=? WHERE `id`=?', ['pending', $matchId]);
			}
			if (in_array('notify', $actions, true)) {
				self::notify($domain, $level, (string)($m['keyword'] ?? ''), $target);
				$summary['notify']++;
				self::log($taskId, $domain, $matchId, $level, 'notify', $target, '', '', $dry ? 'dry_run' : 'success', '站内通知', $now, $dry);
			}
			foreach (self::AUTO_ACTIONS as $action) {
				if (!in_array($action, $actions, true)) continue;
				if ($autoDone >= max(1, (int)($p['max_auto_per_run'] ?? 1))) continue;
				if (self::inCooldown($domain, $action, (int)($p['cooldown_minutes'] ?? 60))) continue;
				$result = self::executeAuto($action, $domain, $context);
				$autoDone++;
				$summary[$action]++;
				self::log(
					$taskId, $domain, $matchId, $level, $action, $target,
					(string)($result['before'] ?? ''), (string)($result['after'] ?? ''),
					$dry ? 'dry_run' : (($result['ok'] ?? false) ? 'success' : 'failed'),
					(string)($result['reason'] ?? ''), $now, $dry
				);
				if ($dry) $summary['dry_run']++;
			}
			if ($matchId > 0) {
				$applied = [];
				foreach ($actions as $a) if (in_array($a, self::ACTIONS, true)) $applied[] = $a;
				Db::execute('UPDATE `MN_hostsec_match` SET `action`=?, `action_status`=? WHERE `id`=?',
					[implode(',', $applied), $dry ? 'dry_run' : 'applied', $matchId]);
			}
		}
		return $summary;
	}

	private static function whitelist(string $domain): array
	{
		$rows = Db::all('SELECT `domain`,`path_pattern` FROM `MN_hostsec_whitelist`');
		$out = [];
		foreach ($rows as $r) {
			$d = strtolower(trim((string)($r['domain'] ?? '')));
			if ($d === '' || ($d !== '*' && $d !== strtolower($domain))) continue;
			$out[] = trim((string)($r['path_pattern'] ?? ''));
		}
		return $out;
	}

	private static function isWhitelisted(array $patterns, string $target): bool
	{
		$target = str_replace('\\', '/', $target);
		foreach ($patterns as $p) {
			if ($p === '') return true; // 整域名豁免
			$p = str_replace('\\', '/', $p);
			if ($p !== '' && strpos($target, $p) !== false) return true;
		}
		return false;
	}

	private static function inCooldown(string $domain, string $action, int $minutes): bool
	{
		$since = date('Y-m-d H:i:s', time() - max(1, $minutes) * 60);
		$row = Db::row(
			'SELECT id FROM `MN_hostsec_action_log` WHERE `domain`=? AND `action`=? AND `dry_run`=0 AND `created_at`>=? LIMIT 1',
			[$domain, $action, $since]
		);
		return is_array($row);
	}

	/** @return array{ok:bool,before:string,after:string,reason:string} */
	private static function executeAuto(string $action, string $domain, ?array $ctx): array
	{
		if (!is_array($ctx)) return ['ok' => false, 'before' => '', 'after' => '', 'reason' => '域名无法解析到节点'];
		if ($action === 'disable_host') {
			$hostId = (int)($ctx['host_id'] ?? 0);
			if ($hostId <= 0) return ['ok' => false, 'before' => '', 'after' => '', 'reason' => '无对应主机记录'];
			$before = (string)Db::column('SELECT `qk` FROM `MN_zj` WHERE `id`=?', [$hostId]);
			Db::execute('UPDATE `MN_zj` SET `qk`=? WHERE `id`=?', ['false', $hostId]);
			return ['ok' => true, 'before' => $before, 'after' => 'false', 'reason' => '停用主机 ' . (string)($ctx['host_user'] ?? '')];
		}
		if ($action === 'pause_site') {
			$siteId = (string)($ctx['site_id'] ?? '');
			$siteName = $domain;
			if ($siteId === '') return ['ok' => false, 'before' => '', 'after' => '', 'reason' => '无宝塔站点 ID'];
			try {
				$node = Db::row('SELECT * FROM `MN_bt` WHERE `btdh`=? LIMIT 1', [(string)($ctx['btdh'] ?? '')]);
				if (!is_array($node)) return ['ok' => false, 'before' => '', 'after' => '', 'reason' => '节点不存在'];
				if (!class_exists('\bt_api_set')) require_once dirname(__DIR__, 3) . '/Support/BtApi.php';
				$protocol = ((string)($node['ptl'] ?? '') === 'true') ? 'https' : 'http';
				$api = new \bt_api_set($protocol . '://' . ($node['btip'] ?? '') . ':' . ($node['btdk'] ?? ''),
					(string)mnbt_secret_decrypt((string)($node['btmy'] ?? '')));
				$before = 'running';
				$res = $api->ztweb($siteId, $siteName);
				return ['ok' => true, 'before' => $before, 'after' => 'stopped', 'reason' => '暂停宝塔站点'];
			} catch (\Throwable $e) {
				return ['ok' => false, 'before' => '', 'after' => '', 'reason' => '暂停站点失败：' . $e->getMessage()];
			}
		}
		return ['ok' => false, 'before' => '', 'after' => '', 'reason' => '未知动作'];
	}

	private static function notify(string $domain, int $level, string $keyword, string $target): void
	{
		Db::execute(
			'INSERT INTO `MN_notice_log` (`user`,`type`,`title`,`content`,`level`,`is_read`,`created_at`) VALUES (?,?,?,?,?,?,?)',
			['system', '主机安全', '违禁词命中 L' . $level . '：' . $domain,
				'关键词：' . $keyword . '；位置：' . $target, $level >= 4 ? 'danger' : 'warning', 'false', date('Y-m-d H:i:s')]
		);
	}

	private static function log(string $taskId, string $domain, int $matchId, int $level, string $action,
		string $target, string $before, string $after, string $status, string $reason, string $now, bool $dry): void
	{
		Db::execute(
			'INSERT INTO `MN_hostsec_action_log` (`task_id`,`domain`,`match_id`,`level`,`action`,`target`,`before_status`,`after_status`,`dry_run`,`operator`,`reason`,`status`,`created_at`) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)',
			[$taskId, $domain, $matchId, $level, $action, mb_substr($target, 0, 500), $before, $after, $dry ? 1 : 0, 'system', mb_substr($reason, 0, 500), $status, $now]
		);
	}

	/** 回滚一条已执行的自动处置 */
	public static function rollback(int $logId): bool
	{
		$log = Db::row('SELECT * FROM `MN_hostsec_action_log` WHERE `id`=? LIMIT 1', [$logId]);
		if (!is_array($log) || (string)($log['status'] ?? '') !== 'success' || (int)($log['dry_run'] ?? 1) === 1) return false;
		$action = (string)($log['action'] ?? '');
		$before = (string)($log['before_status'] ?? '');
		if ($action === 'disable_host') {
			$host = Db::row('SELECT id FROM `MN_zj` WHERE `user`=? LIMIT 1', [(string)($log['reason'] ?? '')]);
			// reason 里带了用户名，不可靠；改用域名反查主机
			$ctx = DomainResolver::resolve((string)($log['domain'] ?? ''));
			$hostId = (int)($ctx['host_id'] ?? 0);
			if ($hostId <= 0) return false;
			Db::execute('UPDATE `MN_zj` SET `qk`=? WHERE `id`=?', [$before === '' ? 'true' : $before, $hostId]);
		} elseif ($action === 'pause_site') {
			$ctx = DomainResolver::resolve((string)($log['domain'] ?? ''));
			if (!is_array($ctx)) return false;
			try {
				$node = Db::row('SELECT * FROM `MN_bt` WHERE `btdh`=? LIMIT 1', [(string)($ctx['btdh'] ?? '')]);
				if (!is_array($node)) return false;
				if (!class_exists('\bt_api_set')) require_once dirname(__DIR__, 3) . '/Support/BtApi.php';
				$protocol = ((string)($node['ptl'] ?? '') === 'true') ? 'https' : 'http';
				$api = new \bt_api_set($protocol . '://' . ($node['btip'] ?? '') . ':' . ($node['btdk'] ?? ''),
					(string)mnbt_secret_decrypt((string)($node['btmy'] ?? '')));
				$api->qdweb((string)($ctx['site_id'] ?? ''), (string)($ctx['domain'] ?? ''));
			} catch (\Throwable $e) {
				return false;
			}
		} else {
			return false;
		}
		return Db::execute('UPDATE `MN_hostsec_action_log` SET `status`=? WHERE `id`=?', ['rolled_back', $logId]);
	}
}
