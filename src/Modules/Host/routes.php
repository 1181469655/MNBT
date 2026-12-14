<?php
/**
 * 主机模块路由（原 admin/api/zj.php）
 */
if (!defined('IN_CRONLITE')) {
	exit('Access Denied');
}

$mnbtHostController = new \MNBT\Modules\Host\Http\HostController();
$mnbtHostProvisionController = new \MNBT\Modules\Host\Http\HostProvisionController();
$mnbtHostConfigController = new \MNBT\Modules\Host\Http\HostConfigController();

\MNBT\Http\Router::add('GET', '/v1/admin/hosts', [$mnbtHostController, 'index'], ['scope' => 'admin', 'auth' => 'admin']);
\MNBT\Http\Router::add('POST', '/v1/admin/hosts', [$mnbtHostProvisionController, 'store'], ['scope' => 'admin', 'auth' => 'admin']);
\MNBT\Http\Router::add('PUT', '/v1/admin/hosts/{id}', [$mnbtHostConfigController, 'update'], ['scope' => 'admin', 'auth' => 'admin']);
\MNBT\Http\Router::add('DELETE', '/v1/admin/hosts/{id}', [$mnbtHostController, 'destroy'], ['scope' => 'admin', 'auth' => 'admin']);
\MNBT\Http\Router::add('DELETE', '/v1/admin/hosts', [$mnbtHostController, 'destroyBatch'], ['scope' => 'admin', 'auth' => 'admin']);
