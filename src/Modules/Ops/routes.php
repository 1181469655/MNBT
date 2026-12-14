<?php
/**
 * 运维模块路由（原 admin/api/log.php、admin/api/repair.php）
 */
if (!defined('IN_CRONLITE')) {
	exit('Access Denied');
}

$mnbtLogController = new \MNBT\Modules\Ops\Http\LogController();
$mnbtRepairController = new \MNBT\Modules\Ops\Http\RepairController();

\MNBT\Http\Router::add('GET', '/v1/admin/logs', [$mnbtLogController, 'index'], ['scope' => 'admin', 'auth' => 'admin']);
\MNBT\Http\Router::add('DELETE', '/v1/admin/logs/all', [$mnbtLogController, 'clear'], ['scope' => 'admin', 'auth' => 'admin', 'priority' => 5]);
\MNBT\Http\Router::add('DELETE', '/v1/admin/logs/{id}', [$mnbtLogController, 'destroy'], ['scope' => 'admin', 'auth' => 'admin']);
\MNBT\Http\Router::add('DELETE', '/v1/admin/logs', [$mnbtLogController, 'destroyBatch'], ['scope' => 'admin', 'auth' => 'admin']);

\MNBT\Http\Router::add('POST', '/v1/admin/repair', [$mnbtRepairController, 'run'], ['scope' => 'admin', 'auth' => 'admin']);
