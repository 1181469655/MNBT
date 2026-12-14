<?php
/**
 * 系统设置模块路由（原 admin/api/setting.php）
 */
if (!defined('IN_CRONLITE')) {
	exit('Access Denied');
}

$mnbtSettingsController = new \MNBT\Modules\Settings\Http\SettingsController();

$mnbtSettingsRoutes = [
	['POST', '/v1/admin/settings/site', 'saveSite'],
	['POST', '/v1/admin/settings/api', 'saveApi'],
	['POST', '/v1/admin/settings/panel', 'savePanel'],
	['GET', '/v1/admin/settings/panel-tls', 'panelTls'],
	['POST', '/v1/admin/settings/payment-methods', 'savePayMethods'],
	['POST', '/v1/admin/settings/admin-account', 'saveAdmin'],
	['POST', '/v1/admin/settings/mail', 'saveMail'],
	['POST', '/v1/admin/settings/monitor', 'saveMonitor'],
	['POST', '/v1/admin/settings/theme', 'saveTheme'],
];

foreach ($mnbtSettingsRoutes as [$method, $path, $action]) {
	\MNBT\Http\Router::add($method, $path, [$mnbtSettingsController, $action], ['scope' => 'admin', 'auth' => 'admin']);
}
