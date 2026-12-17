<?php
/**
 * 开放密钥管理模块路由（后台 /v1/admin/open-keys/*，K1-K5）
 */
if (!defined('IN_CRONLITE')) {
	exit('Access Denied');
}

$mnbtOpenKeyController = new \MNBT\Modules\OpenKey\Http\OpenKeyController();

\MNBT\Http\Router::add('GET', '/v1/admin/open-keys', [$mnbtOpenKeyController, 'index'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '开放密钥列表', 'tags' => ['admin', 'open-keys'], 'errors' => [1000, 1100, 5000]]);
\MNBT\Http\Router::add('POST', '/v1/admin/open-keys', [$mnbtOpenKeyController, 'store'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '创建开放密钥', 'tags' => ['admin', 'open-keys'], 'errors' => [1000, 1100, 2000, 3000, 5000], 'idempotent' => true]);
\MNBT\Http\Router::add('PUT', '/v1/admin/open-keys/{id}', [$mnbtOpenKeyController, 'update'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '编辑开放密钥', 'tags' => ['admin', 'open-keys'], 'errors' => [1000, 1100, 2000, 3000, 5000], 'idempotent' => true]);
\MNBT\Http\Router::add('POST', '/v1/admin/open-keys/{id}/rotate', [$mnbtOpenKeyController, 'rotate'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '轮换开放密钥', 'tags' => ['admin', 'open-keys'], 'errors' => [1000, 1100, 2000, 3000, 5000], 'idempotent' => true]);
\MNBT\Http\Router::add('DELETE', '/v1/admin/open-keys/{id}', [$mnbtOpenKeyController, 'destroy'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '删除开放密钥', 'tags' => ['admin', 'open-keys'], 'errors' => [1000, 1100, 2000, 3000, 5000], 'idempotent' => true]);
