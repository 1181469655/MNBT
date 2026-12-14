<?php
/**
 * 插件管理模块路由（原 admin/api/plugin.php）
 */
if (!defined('IN_CRONLITE')) {
	exit('Access Denied');
}

$mnbtPluginController = new \MNBT\Modules\Plugin\Http\PluginController();
$mnbtPluginAjaxController = new \MNBT\Modules\Plugin\Http\PluginAjaxController();

\MNBT\Http\Router::add('GET', '/v1/admin/plugins', [$mnbtPluginController, 'index'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '插件列表', 'tags' => ['admin', 'plugins'], 'errors' => [1000]]);
\MNBT\Http\Router::add('POST', '/v1/admin/plugins/{slug}/enable', [$mnbtPluginController, 'enable'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '启用或禁用插件', 'tags' => ['admin', 'plugins'], 'errors' => [1000, 1100, 4000], 'idempotent' => true]);
\MNBT\Http\Router::add('POST', '/v1/admin/plugins/{slug}/install', [$mnbtPluginController, 'install'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '安装插件', 'tags' => ['admin', 'plugins'], 'errors' => [1000, 1100, 4000], 'idempotent' => true]);
\MNBT\Http\Router::add('DELETE', '/v1/admin/plugins/{slug}', [$mnbtPluginController, 'uninstall'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '卸载插件', 'tags' => ['admin', 'plugins'], 'errors' => [1000, 1100, 4000], 'idempotent' => true]);

// 插件 AJAX 通道（A9 物理 admin/ajax.php、user/ajax.php 与之共用 PluginAjax 分发，SPA 已无旧 gn 调用）
\MNBT\Http\Router::add('POST', '/v1/admin/ajax', [$mnbtPluginAjaxController, 'admin'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '管理端插件 AJAX 分发', 'tags' => ['admin', 'plugins'], 'errors' => [1000, 1100], 'idempotent' => true]);
\MNBT\Http\Router::add('POST', '/v1/user/ajax', [$mnbtPluginAjaxController, 'user'], ['scope' => 'user', 'auth' => 'user', 'summary' => '用户端插件 AJAX 分发', 'tags' => ['user', 'plugins'], 'errors' => [1000, 1100], 'idempotent' => true]);
