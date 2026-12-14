<?php
/**
 * 插件管理模块路由（原 admin/api/plugin.php）
 */
if (!defined('IN_CRONLITE')) {
	exit('Access Denied');
}

$mnbtPluginController = new \MNBT\Modules\Plugin\Http\PluginController();
$mnbtPluginAjaxController = new \MNBT\Modules\Plugin\Http\PluginAjaxController();

\MNBT\Http\Router::add('GET', '/v1/admin/plugins', [$mnbtPluginController, 'index'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '插件列表']);
\MNBT\Http\Router::add('POST', '/v1/admin/plugins/{slug}/enable', [$mnbtPluginController, 'enable'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '启用或禁用插件']);
\MNBT\Http\Router::add('POST', '/v1/admin/plugins/{slug}/install', [$mnbtPluginController, 'install'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '安装插件']);
\MNBT\Http\Router::add('DELETE', '/v1/admin/plugins/{slug}', [$mnbtPluginController, 'uninstall'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '卸载插件']);

// 插件 AJAX 通道（SPA 的 postGn 默认打这里，物理 ajax.php 作为 A 类兼容入口保留）
\MNBT\Http\Router::add('POST', '/v1/admin/ajax', [$mnbtPluginAjaxController, 'admin'], ['scope' => 'admin', 'auth' => 'admin']);
\MNBT\Http\Router::add('POST', '/v1/user/ajax', [$mnbtPluginAjaxController, 'user'], ['scope' => 'user', 'auth' => 'user']);
