<?php

namespace MNBT\Modules\Node\Http;

use MNBT\Database\Db;
use MNBT\Http\Request;
use MNBT\Modules\Node\NodeRepository;

/**
 * 节点扫描配置与总览（R7：原 admin/api/node.php 的 nodestats / get_global_keywords / savescancfg）
 *
 * 阶段 1 保留旧响应形状 {success,code,msg,...}。
 */
final class NodeScanConfigController
{
	/** GET /v1/admin/nodes/stats 节点与扫描总览 */
	public function stats(array $params, array $ctx): bool
	{
		NodeRepository::boot();
		$nodes = Db::all('SELECT * FROM `MN_node`');
		$online = 0;
		foreach ($nodes as $node) {
			if (mnbt_node_effective_status($node) === 'online') {
				$online++;
			}
		}
		$this->json([
			'success' => true,
			'code' => 1,
			'msg' => 'ok',
			'data' => [
				'total_nodes' => count($nodes),
				'online' => $online,
				'offline' => count($nodes) - $online,
				'today_matches' => (int)(Db::column('SELECT SUM(matches_count) FROM `MN_forbidden_scan` WHERE DATE(created_at)=?', [date('Y-m-d')]) ?: 0),
				'pending_tasks' => (int)Db::column("SELECT COUNT(*) FROM `MN_node_task` WHERE `status`='pending'"),
			],
		]);
		return true;
	}

	/** GET /v1/admin/nodes/keywords 全局违禁词（按行返回） */
	public function keywords(array $params, array $ctx): bool
	{
		$keywords = NodeRepository::keywordsFromConfig($GLOBALS['conf']['wjsccnr'] ?? '');
		$this->json(['success' => true, 'code' => 1, 'msg' => 'ok', 'data' => implode("\n", $keywords)]);
		return true;
	}

	/** PUT /v1/admin/nodes/scan-config 保存违禁词扫描设置（由关变开时给在线节点补一次全量扫描） */
	public function saveScanConfig(array $params, array $ctx): bool
	{
		NodeRepository::boot();
		$request = $ctx['request'] ?? Request::current();
		$enabled = (string)$request->input('skg', 'false') === 'true' ? 'true' : 'false';
		$content = (string)$request->input('snr', '');
		$global = (string)$request->input('sgbfx', 'true') === 'true' ? 'true' : 'false';
		$root = trim((string)$request->input('sml', '/www/wwwroot'));
		$excludeDir = trim((string)$request->input('stqml', '.git,node_modules,vendor,runtime,cache,logs'));
		$excludeExt = trim((string)$request->input('stqhz', '.jpg,.png,.gif,.webp,.mp4,.zip,.rar,.7z,.pdf,.woff,.ttf'));
		$maxFileSize = max(1, (int)$request->input('sdzmax', 5)) * 1024 * 1024;
		$maxMatches = max(1, (int)$request->input('sdhmax', 1000));
		$cronEnabled = (string)$request->input('sqzcskg', 'true') === 'true' ? 'true' : 'false';
		$cron = trim((string)$request->input('sqzcs', '0 3 * * *'));

		$wasDisabled = (($GLOBALS['conf']['wjscckg'] ?? 'false') !== 'true');

		NodeRepository::log('违禁词扫描设置', '对违禁词扫描设置进行了修改');

		$ok = Db::execute(
			'UPDATE `MN_config` SET `wjsckg` = ?, `wjsccnr` = ?, `wjsckgqbfx` = ?, `wjscml` = ?, `wjstqml` = ?,'
				. ' `wjstqhz` = ?, `wjscdzmax` = ?, `wjscdhmax` = ?, `wjscqzcskg` = ?, `wjscqzcs` = ? WHERE `id` = 1',
			[$enabled, $content, $global, $root, $excludeDir, $excludeExt, $maxFileSize, $maxMatches, $cronEnabled, $cron]
		);
		if (!$ok) {
			NodeRepository::finish(false, '数据库操作失败请联系开发人员判断错误');
		}

		if ($wasDisabled && $enabled === 'true') {
			$keywords = NodeRepository::keywordsFromConfig($content);
			if ($keywords) {
				$triggered = 0;
				foreach (Db::all("SELECT * FROM `MN_node` WHERE `enabled`='true'") as $node) {
					try {
						mnbt_node_create_task(Db::instance(), (string)$node['node_id'], 'forbidden_scan', [
							'site' => '',
							'root' => $root,
							'keywords' => $keywords,
							'max_file_size' => $maxFileSize,
							'max_matches' => $maxMatches,
							'scan_changed_only' => false,
							'scan_mode' => 'full',
							'auto_trigger' => true,
							'trigger_reason' => '扫描开关已开启',
						]);
						$triggered++;
					} catch (\Throwable $e) {
						// 单个节点下发失败不影响整体保存
					}
				}
				if ($triggered > 0) {
					NodeRepository::finish(true, '修改成功，已向 ' . $triggered . ' 个节点下发全量扫描任务');
				}
			}
		}
		NodeRepository::finish(true, '修改成功');
		return true;
	}

	private function json(array $payload): void
	{
		if (!headers_sent()) {
			header('Content-Type: application/json; charset=UTF-8');
		}
		echo json_encode($payload, JSON_UNESCAPED_UNICODE);
	}
}
