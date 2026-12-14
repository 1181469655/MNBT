<?php
/**
 * 运维模块路由（原 admin/api/log.php、admin/api/repair.php）
 */
if (!defined('IN_CRONLITE')) {
	exit('Access Denied');
}

$mnbtLogController = new \MNBT\Modules\Ops\Http\LogController();
$mnbtRepairController = new \MNBT\Modules\Ops\Http\RepairController();

\MNBT\Http\Router::add('GET', '/v1/admin/logs', [$mnbtLogController, 'index'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '操作日志列表', 'tags' => ['admin', 'logs'], 'errors' => [1000, 2000]]);
\MNBT\Http\Router::add('DELETE', '/v1/admin/logs/all', [$mnbtLogController, 'clear'], ['scope' => 'admin', 'auth' => 'admin', 'priority' => 5, 'summary' => '清空操作日志', 'tags' => ['admin', 'logs'], 'errors' => [1000, 1100, 4000], 'idempotent' => true]);
\MNBT\Http\Router::add('DELETE', '/v1/admin/logs/{id}', [$mnbtLogController, 'destroy'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '删除单条操作日志', 'tags' => ['admin', 'logs'], 'errors' => [1000, 1100, 4000], 'idempotent' => true]);
\MNBT\Http\Router::add('DELETE', '/v1/admin/logs', [$mnbtLogController, 'destroyBatch'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '批量删除操作日志', 'tags' => ['admin', 'logs'], 'errors' => [1000, 1100], 'idempotent' => true]);

\MNBT\Http\Router::add('POST', '/v1/admin/repair', [$mnbtRepairController, 'run'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '执行系统修复', 'tags' => ['admin', 'ops'], 'errors' => [1000, 1100], 'idempotent' => true]);
