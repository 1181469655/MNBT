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
			mnbt_node_exit(true, 'config ok', ['hostsec' => ['enabled' => true]]);
		}

		// 词库按版本下发，节点本地缓存；避免每个任务重复传全量词表
		if ($act === 'get_words') {
			$words = \MNBT\Modules\HostSecurity\Service\WordService::exportForNode();
			mnbt_node_exit(true, 'words ok', $words);
		}

		mnbt_node_exit(false, 'unknown action');
	}
}
