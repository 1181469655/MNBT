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
\MNBT\Http\Router::add('POST', '/v1/admin/bt-nodes/check', [$mnbtBtNodeController, 'check'], ['scope' => 'admin', 'auth' => 'admin', 'priority' => 5, 'summary' => '宝塔连接检测（支持未保存表单）', 'tags' => ['admin', 'bt-nodes'], 'errors' => [1000, 1100, 3000, 4000, 5100], 'idempotent' => true]);
\MNBT\Http\Router::add('POST', '/v1/admin/bt-nodes/php-versions/probe', [$mnbtBtPhpController, 'probe'], ['scope' => 'admin', 'auth' => 'admin', 'priority' => 5, 'summary' => '检测宝塔已安装 PHP 版本（支持未保存表单）', 'tags' => ['admin', 'bt-nodes'], 'errors' => [1000, 1100, 3000, 4000, 5100], 'idempotent' => true]);
\MNBT\Http\Router::add('GET', '/v1/admin/bt-nodes/php-versions', [$mnbtBtPhpController, 'index'], ['scope' => 'admin', 'auth' => 'admin', 'priority' => 5, 'summary' => '节点已装 PHP 版本与默认版本', 'tags' => ['admin', 'bt-nodes'], 'errors' => [1000, 2000, 3000, 5100]]);
\MNBT\Http\Router::add('POST', '/v1/admin/bt-nodes/php-versions', [$mnbtBtPhpController, 'save'], ['scope' => 'admin', 'auth' => 'admin', 'priority' => 5, 'summary' => '设置节点默认 PHP 版本', 'tags' => ['admin', 'bt-nodes'], 'errors' => [1000, 1100, 2000, 5000], 'idempotent' => true]);
\MNBT\Http\Router::add('POST', '/v1/admin/bt-nodes/php-versions/auto-detect', [$mnbtBtPhpController, 'autoDetect'], ['scope' => 'admin', 'auth' => 'admin', 'priority' => 5, 'summary' => '自动检测节点默认 PHP 版本', 'tags' => ['admin', 'bt-nodes'], 'errors' => [1000, 1100, 2000, 5100], 'idempotent' => true]);

\MNBT\Http\Router::add('GET', '/v1/admin/bt-nodes', [$mnbtBtNodeController, 'index'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '宝塔节点列表', 'tags' => ['admin', 'bt-nodes'], 'errors' => [1000]]);
\MNBT\Http\Router::add('POST', '/v1/admin/bt-nodes', [$mnbtBtNodeController, 'store'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '添加宝塔节点', 'tags' => ['admin', 'bt-nodes'], 'errors' => [1000, 1100, 2000, 3100, 5000], 'idempotent' => true]);
\MNBT\Http\Router::add('GET', '/v1/admin/bt-nodes/{id}', [$mnbtBtNodeController, 'show'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '宝塔节点详情', 'tags' => ['admin', 'bt-nodes'], 'errors' => [1000]]);
\MNBT\Http\Router::add('PUT', '/v1/admin/bt-nodes/{id}', [$mnbtBtNodeController, 'update'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '修改宝塔节点', 'tags' => ['admin', 'bt-nodes'], 'errors' => [1000, 1100, 5000], 'idempotent' => true]);
\MNBT\Http\Router::add('DELETE', '/v1/admin/bt-nodes/{id}', [$mnbtBtNodeController, 'destroy'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '删除宝塔节点', 'tags' => ['admin', 'bt-nodes'], 'errors' => [1000, 1100, 5000], 'idempotent' => true]);
\MNBT\Http\Router::add('GET', '/v1/admin/bt-nodes/{id}/status', [$mnbtBtNodeController, 'status'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '宝塔节点连通性自检', 'tags' => ['admin', 'bt-nodes'], 'errors' => [1000, 3000, 4000, 5100]]);
