<?php

namespace MNBT\Modules\Node\Http;

use MNBT\Database\Db;
use MNBT\Http\ErrorCode;
use MNBT\Http\Request;
use MNBT\Http\Response;
use MNBT\Modules\Node\NodeRepository;

/**
 * 节点扫描配置与总览（R7：原 admin/api/node.php 的 nodestats / get_global_keywords / savescancfg）
 *
 * 响应统一为 MNBT\Http\Response 包络。
 */
final class NodeScanConfigController
{
	/** GET /v1/admin/nodes/stats 节点与扫描总览 */
	public function stats(array $params, array $ctx): Response
	{
		NodeRepository::boot();
		$nodes = Db::all('SELECT * FROM `MN_node`');
		$online = 0;
		foreach ($nodes as $node) {
			if (mnbt_node_effective_status($node) === 'online') {
				$online++;
			}
		}
		return Response::ok([
			'total_nodes' => count($nodes),
			'online' => $online,
			'offline' => count($nodes) - $online,
			'today_matches' => (int)(Db::column('SELECT SUM(matches_count) FROM `MN_forbidden_scan` WHERE DATE(created_at)=?', [date('Y-m-d')]) ?: 0),
			'pending_tasks' => (int)Db::column("SELECT COUNT(*) FROM `MN_node_task` WHERE `status`='pending'"),
		]);
	}

	/** GET /v1/admin/nodes/keywords 全局违禁词（按行返回） */
	public function keywords(array $params, array $ctx): Response
	{
		$keywords = NodeRepository::keywordsFromConfig($GLOBALS['conf']['wjsccnr'] ?? '');
		return Response::ok(implode("\n", $keywords));
	}

	/** PUT /v1/admin/nodes/scan-config 保存违禁词扫描设置（由关变开时给在线节点补一次全量扫描） */
	public function saveScanConfig(array $params, array $ctx): Response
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
			return Response::fail(ErrorCode::SERVER_ERROR, '数据库操作失败请联系开发人员判断错误');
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
					return Response::ok(null, '修改成功，已向 ' . $triggered . ' 个节点下发全量扫描任务');
				}
			}
		}
		return Response::ok(null, '修改成功');
	}
}
