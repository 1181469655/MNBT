<?php
/**
 * 运维模块路由（原 admin/api/log.php）
 */
if (!defined('IN_CRONLITE')) {
	exit('Access Denied');
}

$mnbtLogController = new \MNBT\Modules\Ops\Http\LogController();

\MNBT\Http\Router::add('GET', '/v1/admin/logs', [$mnbtLogController, 'index'], ['scope' => 'admin', 'auth' => 'admin']);
\MNBT\Http\Router::add('DELETE', '/v1/admin/logs/all', [$mnbtLogController, 'clear'], ['scope' => 'admin', 'auth' => 'admin', 'priority' => 5]);
\MNBT\Http\Router::add('DELETE', '/v1/admin/logs/{id}', [$mnbtLogController, 'destroy'], ['scope' => 'admin', 'auth' => 'admin']);
\MNBT\Http\Router::add('DELETE', '/v1/admin/logs', [$mnbtLogController, 'destroyBatch'], ['scope' => 'admin', 'auth' => 'admin']);
