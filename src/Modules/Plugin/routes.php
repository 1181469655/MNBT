<?php
/**
 * 插件管理模块路由（原 admin/api/plugin.php）
 */
if (!defined('IN_CRONLITE')) {
	exit('Access Denied');
}

$mnbtPluginController = new \MNBT\Modules\Plugin\Http\PluginController();

\MNBT\Http\Router::add('GET', '/v1/admin/plugins', [$mnbtPluginController, 'index'], ['scope' => 'admin', 'auth' => 'admin']);
\MNBT\Http\Router::add('POST', '/v1/admin/plugins/{slug}/enable', [$mnbtPluginController, 'enable'], ['scope' => 'admin', 'auth' => 'admin']);
\MNBT\Http\Router::add('POST', '/v1/admin/plugins/{slug}/install', [$mnbtPluginController, 'install'], ['scope' => 'admin', 'auth' => 'admin']);
\MNBT\Http\Router::add('DELETE', '/v1/admin/plugins/{slug}', [$mnbtPluginController, 'uninstall'], ['scope' => 'admin', 'auth' => 'admin']);
