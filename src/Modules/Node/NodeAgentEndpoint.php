<?php

namespace MNBT\Modules\Node;

use MNBT\Database\Db;

/**
 * 节点代理协议处理（R7：原 api/node.php 的全部逻辑）
 *
 * 入口 api/node.php 只做 include + 调用本类，协议与响应形状保持不变：
 * 节点用 mn_* 字段签名调用 act=heartbeat / pull_task / report_result / get_config。
 */
final class NodeAgentEndpoint
{
	/** 处理一次节点请求，内部直接输出并终止 */
	public function handle(array $query, string $body): void
	{
		$act = (string)($query['act'] ?? '');
		$payload = json_decode($body, true);
		if (!is_array($payload)) {
			$payload = [];
		}
		$conf = (array)($GLOBALS['conf'] ?? []);

		[$ok, $node, $authMsg] = mnbt_node_authenticate(Db::instance(), $conf, $body);
		if (!$ok) {
			mnbt_node_exit(false, $authMsg);
		}

		if ($act === 'heartbeat') {
			mnbt_node_upsert_heartbeat(Db::instance(), $node, $payload);
			mnbt_node_exit(true, 'heartbeat ok', ['server_time' => date('Y-m-d H:i:s')]);
		}

		if ($act === 'pull_task') {
			mnbt_node_exit(true, 'pull task ok', ['task' => mnbt_node_pull_task(Db::instance(), $node['node_id'])]);
		}

		if ($act === 'report_result') {
			[$saved, $msg] = mnbt_node_report_result(Db::instance(), $node['node_id'], $payload);
			mnbt_node_exit($saved, $msg);
		}

		if ($act === 'get_config') {
			mnbt_node_exit(true, 'config ok', ['forbidden_scan' => $this->scanConfig($conf)]);
		}

		mnbt_node_exit(false, 'unknown action');
	}

	/** 节点侧需要的违禁词扫描配置（与后台设置同一数据源） */
	private function scanConfig(array $conf): array
	{
		return [
			'enabled' => ($conf['wjsckg'] ?? 'false') === 'true',
			'content' => $conf['wjsccnr'] ?? '',
			'scan_changed_only' => ($conf['wjsckgqbfx'] ?? 'true') === 'true',
			'scan_dir' => $conf['wjscml'] ?? '/www/wwwroot',
			'skip_dirs' => $conf['wjstqml'] ?? '.git,node_modules,vendor,runtime,cache,logs',
			'skip_exts' => $conf['wjstqhz'] ?? '.jpg,.png,.gif,.webp,.mp4,.zip,.rar,.7z,.pdf,.woff,.ttf',
			'max_file_size' => (int)($conf['wjscdzmax'] ?? 5242880),
			'max_matches' => (int)($conf['wjscdhmax'] ?? 1000),
			'full_scan_enabled' => ($conf['wjscqzcskg'] ?? 'true') === 'true',
			'full_scan_cron' => $conf['wjscqzcs'] ?? '0 3 * * *',
		];
	}
}
