<?php
/**
 * 系统设置模块路由（原 admin/api/setting.php）
 */
if (!defined('IN_CRONLITE')) {
	exit('Access Denied');
}

$mnbtSettingsController = new \MNBT\Modules\Settings\Http\SettingsController();

$mnbtSettingsRoutes = [
	['POST', '/v1/admin/settings/site', 'saveSite', '保存网站设置', [1000, 1100, 5000]],
	['POST', '/v1/admin/settings/api', 'saveApi', '保存 API 设置', [1000, 1100, 5000]],
	['POST', '/v1/admin/settings/panel', 'savePanel', '保存控制面板设置', [1000, 1100, 2000, 5000]],
	['GET', '/v1/admin/settings/panel-tls', 'panelTls', '读取出站 TLS 开关', [1000]],
	['POST', '/v1/admin/settings/payment-methods', 'savePayMethods', '保存付款方式', [1000, 1100, 2000, 4000]],
	['POST', '/v1/admin/settings/admin-account', 'saveAdmin', '修改管理账号', [1000, 1100, 2000, 4000, 5000]],
	['POST', '/v1/admin/settings/mail', 'saveMail', '保存邮箱设置', [1000, 1100, 5000]],
	['POST', '/v1/admin/settings/monitor', 'saveMonitor', '保存监控设置', [1000, 1100, 5000]],
	['POST', '/v1/admin/settings/theme', 'saveTheme', '切换主题', [1000, 1100, 2000, 4000]],
];

foreach ($mnbtSettingsRoutes as [$method, $path, $action, $summary, $errors]) {
	\MNBT\Http\Router::add($method, $path, [$mnbtSettingsController, $action], [
		'scope' => 'admin',
		'auth' => 'admin',
		'summary' => $summary,
		'tags' => ['admin', 'settings'],
		'errors' => $errors,
		'idempotent' => $method !== 'GET',
	]);
}
