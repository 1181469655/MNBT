<?php
/**
 * Docker 管理模块路由（原 admin/api/docker.php）
 */
if (!defined('IN_CRONLITE')) {
	exit('Access Denied');
}

$mnbtDockerNodeController = new \MNBT\Modules\Docker\Http\DockerNodeController();
$mnbtDockerUserController = new \MNBT\Modules\Docker\Http\DockerUserController();
$mnbtDockerPlanController = new \MNBT\Modules\Docker\Http\DockerPlanController();

// 节点
\MNBT\Http\Router::add('GET', '/v1/admin/docker/nodes', [$mnbtDockerNodeController, 'index'], ['scope' => 'admin', 'auth' => 'admin']);
\MNBT\Http\Router::add('POST', '/v1/admin/docker/nodes', [$mnbtDockerNodeController, 'store'], ['scope' => 'admin', 'auth' => 'admin']);
\MNBT\Http\Router::add('PUT', '/v1/admin/docker/nodes/{id}', [$mnbtDockerNodeController, 'update'], ['scope' => 'admin', 'auth' => 'admin']);
\MNBT\Http\Router::add('DELETE', '/v1/admin/docker/nodes/{id}', [$mnbtDockerNodeController, 'destroy'], ['scope' => 'admin', 'auth' => 'admin']);
\MNBT\Http\Router::add('GET', '/v1/admin/docker/nodes/{id}/config', [$mnbtDockerNodeController, 'config'], ['scope' => 'admin', 'auth' => 'admin']);
\MNBT\Http\Router::add('GET', '/v1/admin/docker/nodes/{id}/containers', [$mnbtDockerNodeController, 'containers'], ['scope' => 'admin', 'auth' => 'admin']);

// 用户
\MNBT\Http\Router::add('GET', '/v1/admin/docker/users', [$mnbtDockerUserController, 'index'], ['scope' => 'admin', 'auth' => 'admin']);
\MNBT\Http\Router::add('POST', '/v1/admin/docker/users', [$mnbtDockerUserController, 'store'], ['scope' => 'admin', 'auth' => 'admin']);
\MNBT\Http\Router::add('PUT', '/v1/admin/docker/users/{id}', [$mnbtDockerUserController, 'update'], ['scope' => 'admin', 'auth' => 'admin']);
\MNBT\Http\Router::add('DELETE', '/v1/admin/docker/users/{id}', [$mnbtDockerUserController, 'destroy'], ['scope' => 'admin', 'auth' => 'admin']);
\MNBT\Http\Router::add('POST', '/v1/admin/docker/users/{id}/password', [$mnbtDockerUserController, 'resetPassword'], ['scope' => 'admin', 'auth' => 'admin']);
\MNBT\Http\Router::add('POST', '/v1/admin/docker/users/{id}/pause', [$mnbtDockerUserController, 'pause'], ['scope' => 'admin', 'auth' => 'admin']);
\MNBT\Http\Router::add('POST', '/v1/admin/docker/users/{id}/resume', [$mnbtDockerUserController, 'resume'], ['scope' => 'admin', 'auth' => 'admin']);

// 套餐与选项
\MNBT\Http\Router::add('GET', '/v1/admin/docker/plans', [$mnbtDockerPlanController, 'index'], ['scope' => 'admin', 'auth' => 'admin']);
\MNBT\Http\Router::add('POST', '/v1/admin/docker/plans', [$mnbtDockerPlanController, 'store'], ['scope' => 'admin', 'auth' => 'admin']);
\MNBT\Http\Router::add('PUT', '/v1/admin/docker/plans/{id}', [$mnbtDockerPlanController, 'update'], ['scope' => 'admin', 'auth' => 'admin']);
\MNBT\Http\Router::add('DELETE', '/v1/admin/docker/plans/{id}', [$mnbtDockerPlanController, 'destroy'], ['scope' => 'admin', 'auth' => 'admin']);
\MNBT\Http\Router::add('GET', '/v1/admin/docker/options', [$mnbtDockerPlanController, 'options'], ['scope' => 'admin', 'auth' => 'admin']);
