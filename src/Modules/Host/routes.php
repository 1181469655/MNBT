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

\MNBT\Http\Router::add('GET', '/v1/admin/hosts', [$mnbtHostController, 'index'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '主机列表', 'tags' => ['admin', 'hosts'], 'errors' => [1000, 2000]]);
\MNBT\Http\Router::add('POST', '/v1/admin/hosts', [$mnbtHostProvisionController, 'store'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '开通主机', 'tags' => ['admin', 'hosts'], 'errors' => [1000, 1100, 2000, 3000, 3100, 4000, 5000, 5100], 'idempotent' => true]);
\MNBT\Http\Router::add('PUT', '/v1/admin/hosts/{id}', [$mnbtHostConfigController, 'update'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '修改主机', 'tags' => ['admin', 'hosts'], 'errors' => [1000, 1100, 3000, 4000, 5000, 5100], 'idempotent' => true]);
\MNBT\Http\Router::add('DELETE', '/v1/admin/hosts/{id}', [$mnbtHostController, 'destroy'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '删除主机', 'tags' => ['admin', 'hosts'], 'errors' => [1000, 1100, 3000, 5000, 5100], 'idempotent' => true]);
\MNBT\Http\Router::add('DELETE', '/v1/admin/hosts', [$mnbtHostController, 'destroyBatch'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '批量删除主机', 'tags' => ['admin', 'hosts'], 'errors' => [1000, 1100], 'idempotent' => true]);
