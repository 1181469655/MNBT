<?php
/**
 * Docker 模块路由（原 admin/api/docker.php 与 docker/ajax.php）
 */
if (!defined('IN_CRONLITE')) {
	exit('Access Denied');
}

// docker scope 鉴权：ScopeGateway::check('docker') 依赖 docker_auth_current()
require_once dirname(__DIR__, 3) . '/MPHX/docker.member.php';

$mnbtDockerNodeController = new \MNBT\Modules\Docker\Http\DockerNodeController();
$mnbtDockerUserController = new \MNBT\Modules\Docker\Http\DockerUserController();
$mnbtDockerPlanController = new \MNBT\Modules\Docker\Http\DockerPlanController();
$mnbtDockerConsoleSession = new \MNBT\Modules\Docker\Http\ConsoleSessionController();
$mnbtDockerContainer = new \MNBT\Modules\Docker\Http\ConsoleContainerController();
$mnbtDockerApp = new \MNBT\Modules\Docker\Http\ConsoleAppController();
$mnbtDockerResource = new \MNBT\Modules\Docker\Http\ConsoleResourceController();
$mnbtDockerProxy = new \MNBT\Modules\Docker\Http\ConsoleProxyController();

// 控制台会话（原 docker/ajax.php 的 login/logout）
\MNBT\Http\Router::add('POST', '/v1/docker/session', [$mnbtDockerConsoleSession, 'store'], ['scope' => 'docker', 'auth' => 'none']);
\MNBT\Http\Router::add('DELETE', '/v1/docker/session', [$mnbtDockerConsoleSession, 'destroy'], ['scope' => 'docker', 'auth' => 'docker']);

// 我的容器（原 my_container / container_* / container_ports）
\MNBT\Http\Router::add('GET', '/v1/docker/container', [$mnbtDockerContainer, 'show'], ['scope' => 'docker', 'auth' => 'docker']);
\MNBT\Http\Router::add('POST', '/v1/docker/container/start', [$mnbtDockerContainer, 'start'], ['scope' => 'docker', 'auth' => 'docker']);
\MNBT\Http\Router::add('POST', '/v1/docker/container/stop', [$mnbtDockerContainer, 'stop'], ['scope' => 'docker', 'auth' => 'docker']);
\MNBT\Http\Router::add('POST', '/v1/docker/container/restart', [$mnbtDockerContainer, 'restart'], ['scope' => 'docker', 'auth' => 'docker']);
\MNBT\Http\Router::add('GET', '/v1/docker/container/ports', [$mnbtDockerContainer, 'ports'], ['scope' => 'docker', 'auth' => 'docker']);
\MNBT\Http\Router::add('DELETE', '/v1/docker/container', [$mnbtDockerContainer, 'destroy'], ['scope' => 'docker', 'auth' => 'docker']);

// 应用商店（原 app_list / app_detail / app_dependence / app_create）
\MNBT\Http\Router::add('GET', '/v1/docker/apps', [$mnbtDockerApp, 'index'], ['scope' => 'docker', 'auth' => 'docker']);
\MNBT\Http\Router::add('POST', '/v1/docker/apps', [$mnbtDockerApp, 'store'], ['scope' => 'docker', 'auth' => 'docker']);
\MNBT\Http\Router::add('GET', '/v1/docker/apps/{appname}', [$mnbtDockerApp, 'show'], ['scope' => 'docker', 'auth' => 'docker']);
\MNBT\Http\Router::add('GET', '/v1/docker/apps/{appname}/dependence', [$mnbtDockerApp, 'dependence'], ['scope' => 'docker', 'auth' => 'docker']);

// 只读资源（原 image_list / volume_list / compose_list）
\MNBT\Http\Router::add('GET', '/v1/docker/images', [$mnbtDockerResource, 'images'], ['scope' => 'docker', 'auth' => 'docker']);
\MNBT\Http\Router::add('GET', '/v1/docker/volumes', [$mnbtDockerResource, 'volumes'], ['scope' => 'docker', 'auth' => 'docker']);
\MNBT\Http\Router::add('GET', '/v1/docker/compose', [$mnbtDockerResource, 'compose'], ['scope' => 'docker', 'auth' => 'docker']);

// 反向代理（原 proxy_list / proxy_create / proxy_delete）
\MNBT\Http\Router::add('GET', '/v1/docker/proxies', [$mnbtDockerProxy, 'index'], ['scope' => 'docker', 'auth' => 'docker']);
\MNBT\Http\Router::add('POST', '/v1/docker/proxies', [$mnbtDockerProxy, 'store'], ['scope' => 'docker', 'auth' => 'docker']);
\MNBT\Http\Router::add('DELETE', '/v1/docker/proxies/{id}', [$mnbtDockerProxy, 'destroy'], ['scope' => 'docker', 'auth' => 'docker']);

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
