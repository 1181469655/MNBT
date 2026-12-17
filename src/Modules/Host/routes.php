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
$mnbtOpenHost = new \MNBT\Modules\Host\Http\OpenHostController();

\MNBT\Http\Router::add('GET', '/v1/admin/hosts', [$mnbtHostController, 'index'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '主机列表', 'tags' => ['admin', 'hosts'], 'errors' => [1000, 2000]]);
\MNBT\Http\Router::add('POST', '/v1/admin/hosts', [$mnbtHostProvisionController, 'store'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '开通主机', 'tags' => ['admin', 'hosts'], 'errors' => [1000, 1100, 2000, 3000, 3100, 4000, 5000, 5100], 'idempotent' => true]);
\MNBT\Http\Router::add('PUT', '/v1/admin/hosts/{id}', [$mnbtHostConfigController, 'update'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '修改主机', 'tags' => ['admin', 'hosts'], 'errors' => [1000, 1100, 3000, 4000, 5000, 5100], 'idempotent' => true]);
\MNBT\Http\Router::add('DELETE', '/v1/admin/hosts/{id}', [$mnbtHostController, 'destroy'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '删除主机', 'tags' => ['admin', 'hosts'], 'errors' => [1000, 1100, 3000, 5000, 5100], 'idempotent' => true]);
\MNBT\Http\Router::add('DELETE', '/v1/admin/hosts', [$mnbtHostController, 'destroyBatch'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '批量删除主机', 'tags' => ['admin', 'hosts'], 'errors' => [1000, 1100], 'idempotent' => true]);

// 开放 API（/v1/open/hosts/*，H1-H11）：密钥绑定主机节点，GET 只读，其余写操作幂等
\MNBT\Http\Router::add('POST', '/v1/open/hosts/verify', [$mnbtOpenHost, 'verify'], ['scope' => 'open', 'auth' => 'open', 'summary' => '主机连接验证', 'tags' => ['open', 'hosts'], 'errors' => [1000, 1100, 2000], 'idempotent' => true]);
\MNBT\Http\Router::add('POST', '/v1/open/hosts', [$mnbtOpenHost, 'store'], ['scope' => 'open', 'auth' => 'open', 'summary' => '开通主机', 'tags' => ['open', 'hosts'], 'errors' => [1000, 1100, 2000, 3100, 5000, 5100], 'idempotent' => true]);
\MNBT\Http\Router::add('GET', '/v1/open/hosts/{username}', [$mnbtOpenHost, 'show'], ['scope' => 'open', 'auth' => 'open', 'summary' => '查询主机状态与配额', 'tags' => ['open', 'hosts'], 'errors' => [1000, 1100, 2000, 3000]]);
\MNBT\Http\Router::add('POST', '/v1/open/hosts/{username}/suspend', [$mnbtOpenHost, 'suspend'], ['scope' => 'open', 'auth' => 'open', 'summary' => '暂停主机', 'tags' => ['open', 'hosts'], 'errors' => [1000, 1100, 2000, 3000, 5000, 5100], 'idempotent' => true]);
\MNBT\Http\Router::add('POST', '/v1/open/hosts/{username}/unsuspend', [$mnbtOpenHost, 'unsuspend'], ['scope' => 'open', 'auth' => 'open', 'summary' => '恢复主机', 'tags' => ['open', 'hosts'], 'errors' => [1000, 1100, 2000, 3000, 5000, 5100], 'idempotent' => true]);
\MNBT\Http\Router::add('DELETE', '/v1/open/hosts/{username}', [$mnbtOpenHost, 'destroy'], ['scope' => 'open', 'auth' => 'open', 'summary' => '删除主机', 'tags' => ['open', 'hosts'], 'errors' => [1000, 1100, 2000, 3000, 5000, 5100], 'idempotent' => true]);
\MNBT\Http\Router::add('POST', '/v1/open/hosts/{username}/renew', [$mnbtOpenHost, 'renew'], ['scope' => 'open', 'auth' => 'open', 'summary' => '续费主机', 'tags' => ['open', 'hosts'], 'errors' => [1000, 1100, 2000, 3000, 5000], 'idempotent' => true]);
\MNBT\Http\Router::add('PUT', '/v1/open/hosts/{username}/quota', [$mnbtOpenHost, 'quota'], ['scope' => 'open', 'auth' => 'open', 'summary' => '修改主机配额', 'tags' => ['open', 'hosts'], 'errors' => [1000, 1100, 2000, 3000, 5000], 'idempotent' => true]);
\MNBT\Http\Router::add('POST', '/v1/open/hosts/{username}/password', [$mnbtOpenHost, 'resetPassword'], ['scope' => 'open', 'auth' => 'open', 'summary' => '重置主机密码', 'tags' => ['open', 'hosts'], 'errors' => [1000, 1100, 2000, 3000, 5000], 'idempotent' => true]);
\MNBT\Http\Router::add('POST', '/v1/open/hosts/{username}/start', [$mnbtOpenHost, 'start'], ['scope' => 'open', 'auth' => 'open', 'summary' => '启动主机站点', 'tags' => ['open', 'hosts'], 'errors' => [1000, 1100, 2000, 3000, 5000, 5100], 'idempotent' => true]);
\MNBT\Http\Router::add('POST', '/v1/open/hosts/{username}/stop', [$mnbtOpenHost, 'stop'], ['scope' => 'open', 'auth' => 'open', 'summary' => '停止主机站点', 'tags' => ['open', 'hosts'], 'errors' => [1000, 1100, 2000, 3000, 5000, 5100], 'idempotent' => true]);
