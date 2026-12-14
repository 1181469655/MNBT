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
\MNBT\Http\Router::add('GET', '/v1/admin/nodes/stats', [$mnbtNodeScanConfigController, 'stats'], ['scope' => 'admin', 'auth' => 'admin', 'priority' => 5, 'summary' => '节点与扫描总览', 'tags' => ['admin', 'nodes'], 'errors' => [1000]]);
\MNBT\Http\Router::add('GET', '/v1/admin/nodes/keywords', [$mnbtNodeScanConfigController, 'keywords'], ['scope' => 'admin', 'auth' => 'admin', 'priority' => 5, 'summary' => '全局违禁词列表', 'tags' => ['admin', 'nodes'], 'errors' => [1000]]);
\MNBT\Http\Router::add('PUT', '/v1/admin/nodes/scan-config', [$mnbtNodeScanConfigController, 'saveScanConfig'], ['scope' => 'admin', 'auth' => 'admin', 'priority' => 5, 'summary' => '保存违禁词扫描设置', 'tags' => ['admin', 'nodes'], 'errors' => [1000, 1100, 5000], 'idempotent' => true]);

// 任务与扫描记录
\MNBT\Http\Router::add('GET', '/v1/admin/nodes/tasks', [$mnbtNodeScanController, 'tasks'], ['scope' => 'admin', 'auth' => 'admin', 'priority' => 5, 'summary' => '节点任务列表', 'tags' => ['admin', 'nodes'], 'errors' => [1000]]);
\MNBT\Http\Router::add('GET', '/v1/admin/nodes/scans', [$mnbtNodeScanController, 'scans'], ['scope' => 'admin', 'auth' => 'admin', 'priority' => 5, 'summary' => '违禁词扫描记录', 'tags' => ['admin', 'nodes'], 'errors' => [1000]]);
\MNBT\Http\Router::add('DELETE', '/v1/admin/nodes/scans', [$mnbtNodeScanController, 'clearOld'], ['scope' => 'admin', 'auth' => 'admin', 'priority' => 5, 'summary' => '清理历史扫描记录', 'tags' => ['admin', 'nodes'], 'errors' => [1000, 1100], 'idempotent' => true]);
\MNBT\Http\Router::add('GET', '/v1/admin/nodes/scan-matches', [$mnbtNodeScanController, 'matches'], ['scope' => 'admin', 'auth' => 'admin', 'priority' => 5, 'summary' => '扫描命中明细', 'tags' => ['admin', 'nodes'], 'errors' => [1000]]);

// 节点日志
\MNBT\Http\Router::add('GET', '/v1/admin/nodes/logs', [$mnbtNodeLogController, 'logs'], ['scope' => 'admin', 'auth' => 'admin', 'priority' => 5, 'summary' => '节点日志文件列表', 'tags' => ['admin', 'nodes'], 'errors' => [1000, 5100]]);
\MNBT\Http\Router::add('GET', '/v1/admin/nodes/logs/content', [$mnbtNodeLogController, 'logContent'], ['scope' => 'admin', 'auth' => 'admin', 'priority' => 5, 'summary' => '节点日志内容', 'tags' => ['admin', 'nodes'], 'errors' => [1000, 5100]]);
\MNBT\Http\Router::add('DELETE', '/v1/admin/nodes/logs', [$mnbtNodeLogController, 'logClear'], ['scope' => 'admin', 'auth' => 'admin', 'priority' => 5, 'summary' => '清空节点日志文件', 'tags' => ['admin', 'nodes'], 'errors' => [1000, 1100, 5100], 'idempotent' => true]);
\MNBT\Http\Router::add('GET', '/v1/admin/nodes/log-level', [$mnbtNodeLogController, 'logLevel'], ['scope' => 'admin', 'auth' => 'admin', 'priority' => 5, 'summary' => '读取节点日志级别', 'tags' => ['admin', 'nodes'], 'errors' => [1000, 5100]]);
\MNBT\Http\Router::add('PUT', '/v1/admin/nodes/log-level', [$mnbtNodeLogController, 'setLogLevel'], ['scope' => 'admin', 'auth' => 'admin', 'priority' => 5, 'summary' => '设置节点日志级别', 'tags' => ['admin', 'nodes'], 'errors' => [1000, 1100, 2000, 5100], 'idempotent' => true]);
\MNBT\Http\Router::add('GET', '/v1/admin/nodes/log-stats', [$mnbtNodeLogController, 'logStats'], ['scope' => 'admin', 'auth' => 'admin', 'priority' => 5, 'summary' => '节点日志统计', 'tags' => ['admin', 'nodes'], 'errors' => [1000, 5100]]);
\MNBT\Http\Router::add('POST', '/v1/admin/nodes/site-stats/reset', [$mnbtNodeLogController, 'resetSiteStats'], ['scope' => 'admin', 'auth' => 'admin', 'priority' => 5, 'summary' => '重置节点站点统计', 'tags' => ['admin', 'nodes'], 'errors' => [1000, 1100, 2000, 5100], 'idempotent' => true]);

// 节点基础操作
\MNBT\Http\Router::add('GET', '/v1/admin/nodes', [$mnbtNodeController, 'index'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '节点列表', 'tags' => ['admin', 'nodes'], 'errors' => [1000]]);
\MNBT\Http\Router::add('POST', '/v1/admin/nodes', [$mnbtNodeController, 'store'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '新增节点', 'tags' => ['admin', 'nodes'], 'errors' => [1000, 1100, 2000, 3000, 3100], 'idempotent' => true]);
\MNBT\Http\Router::add('DELETE', '/v1/admin/nodes/{id}', [$mnbtNodeController, 'destroy'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '删除节点', 'tags' => ['admin', 'nodes'], 'errors' => [1000, 1100, 3000, 5000], 'idempotent' => true]);
\MNBT\Http\Router::add('POST', '/v1/admin/nodes/{id}/status', [$mnbtNodeController, 'status'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '启用或停用节点', 'tags' => ['admin', 'nodes'], 'errors' => [1000, 1100, 3000, 4000], 'idempotent' => true]);
\MNBT\Http\Router::add('GET', '/v1/admin/nodes/{id}/config', [$mnbtNodeController, 'config'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '节点通信配置', 'tags' => ['admin', 'nodes'], 'errors' => [1000, 3000]]);
\MNBT\Http\Router::add('POST', '/v1/admin/nodes/{id}/ping', [$mnbtNodeController, 'ping'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '下发 Ping 任务', 'tags' => ['admin', 'nodes'], 'errors' => [1000, 1100, 3000, 4000], 'idempotent' => true]);
\MNBT\Http\Router::add('POST', '/v1/admin/nodes/{id}/scan', [$mnbtNodeScanController, 'forbiddenScan'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '下发违禁词扫描任务', 'tags' => ['admin', 'nodes'], 'errors' => [1000, 1100, 2000, 3000, 4000], 'idempotent' => true]);
