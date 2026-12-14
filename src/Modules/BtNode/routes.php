<?php
/**
 * 宝塔节点模块路由（原 admin/api/bt.php）
 */
if (!defined('IN_CRONLITE')) {
	exit('Access Denied');
}

$mnbtBtNodeController = new \MNBT\Modules\BtNode\Http\BtNodeController();
$mnbtBtPhpController = new \MNBT\Modules\BtNode\Http\BtPhpController();

// 固定段路由优先于 {id} 通配，避免 php-versions 被当成节点 id
\MNBT\Http\Router::add('GET', '/v1/admin/bt-nodes/php-versions', [$mnbtBtPhpController, 'index'], ['scope' => 'admin', 'auth' => 'admin', 'priority' => 5]);
\MNBT\Http\Router::add('POST', '/v1/admin/bt-nodes/php-versions', [$mnbtBtPhpController, 'save'], ['scope' => 'admin', 'auth' => 'admin', 'priority' => 5]);
\MNBT\Http\Router::add('POST', '/v1/admin/bt-nodes/php-versions/auto-detect', [$mnbtBtPhpController, 'autoDetect'], ['scope' => 'admin', 'auth' => 'admin', 'priority' => 5]);

\MNBT\Http\Router::add('GET', '/v1/admin/bt-nodes', [$mnbtBtNodeController, 'index'], ['scope' => 'admin', 'auth' => 'admin']);
\MNBT\Http\Router::add('POST', '/v1/admin/bt-nodes', [$mnbtBtNodeController, 'store'], ['scope' => 'admin', 'auth' => 'admin']);
\MNBT\Http\Router::add('GET', '/v1/admin/bt-nodes/{id}', [$mnbtBtNodeController, 'show'], ['scope' => 'admin', 'auth' => 'admin']);
\MNBT\Http\Router::add('PUT', '/v1/admin/bt-nodes/{id}', [$mnbtBtNodeController, 'update'], ['scope' => 'admin', 'auth' => 'admin']);
\MNBT\Http\Router::add('DELETE', '/v1/admin/bt-nodes/{id}', [$mnbtBtNodeController, 'destroy'], ['scope' => 'admin', 'auth' => 'admin']);
\MNBT\Http\Router::add('GET', '/v1/admin/bt-nodes/{id}/status', [$mnbtBtNodeController, 'status'], ['scope' => 'admin', 'auth' => 'admin']);
