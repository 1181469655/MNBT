<?php
/**
 * 节点模块路由（原 admin/api/node.php）
 *
 * 节点是 MN_node 运维代理（区别于 BtNode 的 MN_bt 面板）；固定段一律 priority=5，
 * 避免 stats / scans / logs 等被 {id} 通配吞掉。
 */
if (!defined('IN_CRONLITE')) {
	exit('Access Denied');
}

require_once dirname(__DIR__, 3) . '/MPHX/node.function.php';

$mnbtNodeController = new \MNBT\Modules\Node\Http\NodeController();
$mnbtNodeScanController = new \MNBT\Modules\Node\Http\NodeScanController();
$mnbtNodeScanConfigController = new \MNBT\Modules\Node\Http\NodeScanConfigController();
$mnbtNodeLogController = new \MNBT\Modules\Node\Http\NodeLogController();

// 统计与扫描配置
\MNBT\Http\Router::add('GET', '/v1/admin/nodes/stats', [$mnbtNodeScanConfigController, 'stats'], ['scope' => 'admin', 'auth' => 'admin', 'priority' => 5]);
\MNBT\Http\Router::add('GET', '/v1/admin/nodes/keywords', [$mnbtNodeScanConfigController, 'keywords'], ['scope' => 'admin', 'auth' => 'admin', 'priority' => 5]);
\MNBT\Http\Router::add('PUT', '/v1/admin/nodes/scan-config', [$mnbtNodeScanConfigController, 'saveScanConfig'], ['scope' => 'admin', 'auth' => 'admin', 'priority' => 5]);

// 任务与扫描记录
\MNBT\Http\Router::add('GET', '/v1/admin/nodes/tasks', [$mnbtNodeScanController, 'tasks'], ['scope' => 'admin', 'auth' => 'admin', 'priority' => 5]);
\MNBT\Http\Router::add('GET', '/v1/admin/nodes/scans', [$mnbtNodeScanController, 'scans'], ['scope' => 'admin', 'auth' => 'admin', 'priority' => 5]);
\MNBT\Http\Router::add('DELETE', '/v1/admin/nodes/scans', [$mnbtNodeScanController, 'clearOld'], ['scope' => 'admin', 'auth' => 'admin', 'priority' => 5]);
\MNBT\Http\Router::add('GET', '/v1/admin/nodes/scan-matches', [$mnbtNodeScanController, 'matches'], ['scope' => 'admin', 'auth' => 'admin', 'priority' => 5]);

// 节点日志
\MNBT\Http\Router::add('GET', '/v1/admin/nodes/logs', [$mnbtNodeLogController, 'logs'], ['scope' => 'admin', 'auth' => 'admin', 'priority' => 5]);
\MNBT\Http\Router::add('GET', '/v1/admin/nodes/logs/content', [$mnbtNodeLogController, 'logContent'], ['scope' => 'admin', 'auth' => 'admin', 'priority' => 5]);
\MNBT\Http\Router::add('DELETE', '/v1/admin/nodes/logs', [$mnbtNodeLogController, 'logClear'], ['scope' => 'admin', 'auth' => 'admin', 'priority' => 5]);
\MNBT\Http\Router::add('GET', '/v1/admin/nodes/log-level', [$mnbtNodeLogController, 'logLevel'], ['scope' => 'admin', 'auth' => 'admin', 'priority' => 5]);
\MNBT\Http\Router::add('PUT', '/v1/admin/nodes/log-level', [$mnbtNodeLogController, 'setLogLevel'], ['scope' => 'admin', 'auth' => 'admin', 'priority' => 5]);
\MNBT\Http\Router::add('GET', '/v1/admin/nodes/log-stats', [$mnbtNodeLogController, 'logStats'], ['scope' => 'admin', 'auth' => 'admin', 'priority' => 5]);
\MNBT\Http\Router::add('POST', '/v1/admin/nodes/site-stats/reset', [$mnbtNodeLogController, 'resetSiteStats'], ['scope' => 'admin', 'auth' => 'admin', 'priority' => 5]);

// 节点基础操作
\MNBT\Http\Router::add('GET', '/v1/admin/nodes', [$mnbtNodeController, 'index'], ['scope' => 'admin', 'auth' => 'admin']);
\MNBT\Http\Router::add('POST', '/v1/admin/nodes', [$mnbtNodeController, 'store'], ['scope' => 'admin', 'auth' => 'admin']);
\MNBT\Http\Router::add('DELETE', '/v1/admin/nodes/{id}', [$mnbtNodeController, 'destroy'], ['scope' => 'admin', 'auth' => 'admin']);
\MNBT\Http\Router::add('POST', '/v1/admin/nodes/{id}/status', [$mnbtNodeController, 'status'], ['scope' => 'admin', 'auth' => 'admin']);
\MNBT\Http\Router::add('GET', '/v1/admin/nodes/{id}/config', [$mnbtNodeController, 'config'], ['scope' => 'admin', 'auth' => 'admin']);
\MNBT\Http\Router::add('POST', '/v1/admin/nodes/{id}/ping', [$mnbtNodeController, 'ping'], ['scope' => 'admin', 'auth' => 'admin']);
\MNBT\Http\Router::add('POST', '/v1/admin/nodes/{id}/scan', [$mnbtNodeScanController, 'forbiddenScan'], ['scope' => 'admin', 'auth' => 'admin']);
