<?php
/**
 * 仪表盘模块路由（原 admin/api/gg.php 的 system_info / gglist）
 */
if (!defined('IN_CRONLITE')) {
	exit('Access Denied');
}

$mnbtDashboardController = new \MNBT\Modules\Dashboard\Http\DashboardController();

\MNBT\Http\Router::add('GET', '/v1/admin/dashboard/system-info', [$mnbtDashboardController, 'systemInfo'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '系统运行信息', 'tags' => ['admin', 'dashboard'], 'errors' => [1000]]);
\MNBT\Http\Router::add('GET', '/v1/admin/dashboard/ads', [$mnbtDashboardController, 'ads'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '远端公告列表', 'tags' => ['admin', 'dashboard'], 'errors' => [1000]]);
