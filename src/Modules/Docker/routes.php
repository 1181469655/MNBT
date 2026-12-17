<?php
/**
 * Docker 模块路由（原 admin/api/docker.php 与 docker/ajax.php）
 */
if (!defined('IN_CRONLITE')) {
	exit('Access Denied');
}

// docker scope 鉴权：ScopeGateway::check('docker') 依赖 docker_auth_current()
require_once dirname(__DIR__, 3) . '/src/Security/DockerMember.php';

$mnbtDockerNodeController = new \MNBT\Modules\Docker\Http\DockerNodeController();
$mnbtDockerUserController = new \MNBT\Modules\Docker\Http\DockerUserController();
$mnbtDockerPlanController = new \MNBT\Modules\Docker\Http\DockerPlanController();
$mnbtDockerConsoleSession = new \MNBT\Modules\Docker\Http\ConsoleSessionController();
$mnbtDockerContainer = new \MNBT\Modules\Docker\Http\ConsoleContainerController();
$mnbtDockerApp = new \MNBT\Modules\Docker\Http\ConsoleAppController();
$mnbtDockerResource = new \MNBT\Modules\Docker\Http\ConsoleResourceController();
$mnbtDockerProxy = new \MNBT\Modules\Docker\Http\ConsoleProxyController();
$mnbtOpenDocker = new \MNBT\Modules\Docker\Http\OpenDockerController();

// 控制台会话（原 docker/ajax.php 的 login/logout）
\MNBT\Http\Router::add('POST', '/v1/docker/session', [$mnbtDockerConsoleSession, 'store'], ['scope' => 'docker', 'auth' => 'none', 'summary' => 'Docker 控制台登录', 'tags' => ['docker', 'auth'], 'errors' => [1000, 1100, 2000], 'idempotent' => true]);
\MNBT\Http\Router::add('DELETE', '/v1/docker/session', [$mnbtDockerConsoleSession, 'destroy'], ['scope' => 'docker', 'auth' => 'docker', 'summary' => 'Docker 控制台登出', 'tags' => ['docker', 'auth'], 'errors' => [1000, 1100], 'idempotent' => true]);

// 我的容器（原 my_container / container_* / container_ports）
\MNBT\Http\Router::add('GET', '/v1/docker/container', [$mnbtDockerContainer, 'show'], ['scope' => 'docker', 'auth' => 'docker', 'summary' => '我的容器信息（容器/用户/套餐/节点）', 'tags' => ['docker', 'console'], 'errors' => [1000, 3000, 5100]]);
\MNBT\Http\Router::add('POST', '/v1/docker/container/start', [$mnbtDockerContainer, 'start'], ['scope' => 'docker', 'auth' => 'docker', 'summary' => '启动我的容器', 'tags' => ['docker', 'console'], 'errors' => [1000, 1100, 3000, 4000, 5100], 'idempotent' => true]);
\MNBT\Http\Router::add('POST', '/v1/docker/container/stop', [$mnbtDockerContainer, 'stop'], ['scope' => 'docker', 'auth' => 'docker', 'summary' => '停止我的容器', 'tags' => ['docker', 'console'], 'errors' => [1000, 1100, 3000, 4000, 5100], 'idempotent' => true]);
\MNBT\Http\Router::add('POST', '/v1/docker/container/restart', [$mnbtDockerContainer, 'restart'], ['scope' => 'docker', 'auth' => 'docker', 'summary' => '重启我的容器', 'tags' => ['docker', 'console'], 'errors' => [1000, 1100, 3000, 4000, 5100], 'idempotent' => true]);
\MNBT\Http\Router::add('GET', '/v1/docker/container/ports', [$mnbtDockerContainer, 'ports'], ['scope' => 'docker', 'auth' => 'docker', 'summary' => '我的容器端口列表', 'tags' => ['docker', 'console'], 'errors' => [1000, 3000]]);
\MNBT\Http\Router::add('DELETE', '/v1/docker/container', [$mnbtDockerContainer, 'destroy'], ['scope' => 'docker', 'auth' => 'docker', 'summary' => '删除我的容器（卸载应用）', 'tags' => ['docker', 'console'], 'errors' => [1000, 1100, 3000, 4000, 5100], 'idempotent' => true]);

// 应用商店（原 app_list / app_detail / app_dependence / app_create）
\MNBT\Http\Router::add('GET', '/v1/docker/apps', [$mnbtDockerApp, 'index'], ['scope' => 'docker', 'auth' => 'docker', 'summary' => '应用商店列表', 'tags' => ['docker', 'console'], 'errors' => [1000, 3000]]);
\MNBT\Http\Router::add('POST', '/v1/docker/apps', [$mnbtDockerApp, 'store'], ['scope' => 'docker', 'auth' => 'docker', 'summary' => '创建应用（开通容器）', 'tags' => ['docker', 'console'], 'errors' => [1000, 1100, 2000, 3000, 3100, 4000, 5100], 'idempotent' => true]);
\MNBT\Http\Router::add('GET', '/v1/docker/apps/{appname}', [$mnbtDockerApp, 'show'], ['scope' => 'docker', 'auth' => 'docker', 'summary' => '单个应用详情', 'tags' => ['docker', 'console'], 'errors' => [1000, 2000, 3000]]);
\MNBT\Http\Router::add('GET', '/v1/docker/apps/{appname}/dependence', [$mnbtDockerApp, 'dependence'], ['scope' => 'docker', 'auth' => 'docker', 'summary' => '应用依赖列表', 'tags' => ['docker', 'console'], 'errors' => [1000, 3000]]);

// 只读资源（原 image_list / volume_list / compose_list）
\MNBT\Http\Router::add('GET', '/v1/docker/images', [$mnbtDockerResource, 'images'], ['scope' => 'docker', 'auth' => 'docker', 'summary' => '镜像列表', 'tags' => ['docker', 'console'], 'errors' => [1000, 3000]]);
\MNBT\Http\Router::add('GET', '/v1/docker/volumes', [$mnbtDockerResource, 'volumes'], ['scope' => 'docker', 'auth' => 'docker', 'summary' => '存储卷列表', 'tags' => ['docker', 'console'], 'errors' => [1000, 3000]]);
\MNBT\Http\Router::add('GET', '/v1/docker/compose', [$mnbtDockerResource, 'compose'], ['scope' => 'docker', 'auth' => 'docker', 'summary' => 'Compose 模板与项目', 'tags' => ['docker', 'console'], 'errors' => [1000, 3000]]);

// 反向代理（原 proxy_list / proxy_create / proxy_delete）
\MNBT\Http\Router::add('GET', '/v1/docker/proxies', [$mnbtDockerProxy, 'index'], ['scope' => 'docker', 'auth' => 'docker', 'summary' => '反向代理列表', 'tags' => ['docker', 'console'], 'errors' => [1000, 5100]]);
\MNBT\Http\Router::add('POST', '/v1/docker/proxies', [$mnbtDockerProxy, 'store'], ['scope' => 'docker', 'auth' => 'docker', 'summary' => '创建反向代理', 'tags' => ['docker', 'console'], 'errors' => [1000, 1100, 2000, 4000, 5100], 'idempotent' => true]);
\MNBT\Http\Router::add('DELETE', '/v1/docker/proxies/{id}', [$mnbtDockerProxy, 'destroy'], ['scope' => 'docker', 'auth' => 'docker', 'summary' => '删除反向代理', 'tags' => ['docker', 'console'], 'errors' => [1000, 1100, 2000, 5100], 'idempotent' => true]);

// 开放 API（/v1/open/docker/*，D1-D13）：密钥绑定节点，D3/D10 只读，其余写操作幂等
\MNBT\Http\Router::add('POST', '/v1/open/docker/accounts/verify', [$mnbtOpenDocker, 'verify'], ['scope' => 'open', 'auth' => 'open', 'summary' => 'Docker 连接验证', 'tags' => ['open', 'docker'], 'errors' => [1000, 1100, 2000], 'idempotent' => true]);
\MNBT\Http\Router::add('POST', '/v1/open/docker/accounts', [$mnbtOpenDocker, 'store'], ['scope' => 'open', 'auth' => 'open', 'summary' => '开通 Docker 账户', 'tags' => ['open', 'docker'], 'errors' => [1000, 1100, 2000, 3000, 3100, 5000], 'idempotent' => true]);
\MNBT\Http\Router::add('GET', '/v1/open/docker/accounts/{username}', [$mnbtOpenDocker, 'show'], ['scope' => 'open', 'auth' => 'open', 'summary' => '查询 Docker 账户与容器状态', 'tags' => ['open', 'docker'], 'errors' => [1000, 1100, 2000, 3000, 5100]]);
\MNBT\Http\Router::add('POST', '/v1/open/docker/accounts/{username}/suspend', [$mnbtOpenDocker, 'suspend'], ['scope' => 'open', 'auth' => 'open', 'summary' => '暂停 Docker 账户', 'tags' => ['open', 'docker'], 'errors' => [1000, 1100, 2000, 3000, 5000, 5100], 'idempotent' => true]);
\MNBT\Http\Router::add('POST', '/v1/open/docker/accounts/{username}/unsuspend', [$mnbtOpenDocker, 'unsuspend'], ['scope' => 'open', 'auth' => 'open', 'summary' => '恢复 Docker 账户', 'tags' => ['open', 'docker'], 'errors' => [1000, 1100, 2000, 3000, 4000, 5000, 5100], 'idempotent' => true]);
\MNBT\Http\Router::add('DELETE', '/v1/open/docker/accounts/{username}', [$mnbtOpenDocker, 'destroy'], ['scope' => 'open', 'auth' => 'open', 'summary' => '删除 Docker 账户', 'tags' => ['open', 'docker'], 'errors' => [1000, 1100, 2000, 3000, 5000, 5100], 'idempotent' => true]);
\MNBT\Http\Router::add('POST', '/v1/open/docker/accounts/{username}/renew', [$mnbtOpenDocker, 'renew'], ['scope' => 'open', 'auth' => 'open', 'summary' => '续费 Docker 账户', 'tags' => ['open', 'docker'], 'errors' => [1000, 1100, 2000, 3000, 5000], 'idempotent' => true]);
\MNBT\Http\Router::add('PUT', '/v1/open/docker/accounts/{username}/plan', [$mnbtOpenDocker, 'changePlan'], ['scope' => 'open', 'auth' => 'open', 'summary' => '变更 Docker 账户套餐', 'tags' => ['open', 'docker'], 'errors' => [1000, 1100, 2000, 3000, 5000], 'idempotent' => true]);
\MNBT\Http\Router::add('POST', '/v1/open/docker/accounts/{username}/password', [$mnbtOpenDocker, 'resetPassword'], ['scope' => 'open', 'auth' => 'open', 'summary' => '重置 Docker 账户密码', 'tags' => ['open', 'docker'], 'errors' => [1000, 1100, 2000, 3000, 5000], 'idempotent' => true]);
\MNBT\Http\Router::add('GET', '/v1/open/docker/accounts/{username}/usage', [$mnbtOpenDocker, 'usage'], ['scope' => 'open', 'auth' => 'open', 'summary' => '查询 Docker 账户磁盘用量', 'tags' => ['open', 'docker'], 'errors' => [1000, 1100, 2000, 3000, 5100]]);
\MNBT\Http\Router::add('POST', '/v1/open/docker/accounts/{username}/container/start', [$mnbtOpenDocker, 'containerStart'], ['scope' => 'open', 'auth' => 'open', 'summary' => '启动 Docker 账户容器', 'tags' => ['open', 'docker'], 'errors' => [1000, 1100, 2000, 3000, 4000, 5000, 5100], 'idempotent' => true]);
\MNBT\Http\Router::add('POST', '/v1/open/docker/accounts/{username}/container/stop', [$mnbtOpenDocker, 'containerStop'], ['scope' => 'open', 'auth' => 'open', 'summary' => '停止 Docker 账户容器', 'tags' => ['open', 'docker'], 'errors' => [1000, 1100, 2000, 3000, 4000, 5000, 5100], 'idempotent' => true]);
\MNBT\Http\Router::add('POST', '/v1/open/docker/accounts/{username}/container/restart', [$mnbtOpenDocker, 'containerRestart'], ['scope' => 'open', 'auth' => 'open', 'summary' => '重启 Docker 账户容器', 'tags' => ['open', 'docker'], 'errors' => [1000, 1100, 2000, 3000, 4000, 5000, 5100], 'idempotent' => true]);

// 节点
\MNBT\Http\Router::add('GET', '/v1/admin/docker/nodes', [$mnbtDockerNodeController, 'index'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => 'Docker 节点列表', 'tags' => ['admin', 'docker'], 'errors' => [1000]]);
\MNBT\Http\Router::add('POST', '/v1/admin/docker/nodes', [$mnbtDockerNodeController, 'store'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '添加 Docker 节点', 'tags' => ['admin', 'docker'], 'errors' => [1000, 1100, 2000, 5000], 'idempotent' => true]);
\MNBT\Http\Router::add('PUT', '/v1/admin/docker/nodes/{id}', [$mnbtDockerNodeController, 'update'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '编辑 Docker 节点', 'tags' => ['admin', 'docker'], 'errors' => [1000, 1100, 2000, 3000, 5000], 'idempotent' => true]);
\MNBT\Http\Router::add('DELETE', '/v1/admin/docker/nodes/{id}', [$mnbtDockerNodeController, 'destroy'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '删除 Docker 节点', 'tags' => ['admin', 'docker'], 'errors' => [1000, 1100, 4000, 5000], 'idempotent' => true]);
\MNBT\Http\Router::add('GET', '/v1/admin/docker/nodes/{id}/config', [$mnbtDockerNodeController, 'config'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '节点 Docker 配置与安装检测', 'tags' => ['admin', 'docker'], 'errors' => [1000, 3000, 5000]]);
\MNBT\Http\Router::add('GET', '/v1/admin/docker/nodes/{id}/containers', [$mnbtDockerNodeController, 'containers'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '节点容器列表', 'tags' => ['admin', 'docker'], 'errors' => [1000, 3000]]);

// 用户
\MNBT\Http\Router::add('GET', '/v1/admin/docker/users', [$mnbtDockerUserController, 'index'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => 'Docker 用户列表', 'tags' => ['admin', 'docker'], 'errors' => [1000]]);
\MNBT\Http\Router::add('POST', '/v1/admin/docker/users', [$mnbtDockerUserController, 'store'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '添加 Docker 用户', 'tags' => ['admin', 'docker'], 'errors' => [1000, 1100, 2000, 3000, 3100, 5000], 'idempotent' => true]);
\MNBT\Http\Router::add('PUT', '/v1/admin/docker/users/{id}', [$mnbtDockerUserController, 'update'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '编辑 Docker 用户', 'tags' => ['admin', 'docker'], 'errors' => [1000, 1100, 2000, 5000], 'idempotent' => true]);
\MNBT\Http\Router::add('DELETE', '/v1/admin/docker/users/{id}', [$mnbtDockerUserController, 'destroy'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '删除 Docker 用户', 'tags' => ['admin', 'docker'], 'errors' => [1000, 1100, 3000, 5000], 'idempotent' => true]);
\MNBT\Http\Router::add('POST', '/v1/admin/docker/users/{id}/password', [$mnbtDockerUserController, 'resetPassword'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '重置 Docker 用户密码', 'tags' => ['admin', 'docker'], 'errors' => [1000, 1100, 2000, 5000], 'idempotent' => true]);
\MNBT\Http\Router::add('POST', '/v1/admin/docker/users/{id}/pause', [$mnbtDockerUserController, 'pause'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '暂停 Docker 用户', 'tags' => ['admin', 'docker'], 'errors' => [1000, 1100, 5000], 'idempotent' => true]);
\MNBT\Http\Router::add('POST', '/v1/admin/docker/users/{id}/resume', [$mnbtDockerUserController, 'resume'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '恢复 Docker 用户', 'tags' => ['admin', 'docker'], 'errors' => [1000, 1100, 5000], 'idempotent' => true]);

// 套餐与选项
\MNBT\Http\Router::add('GET', '/v1/admin/docker/plans', [$mnbtDockerPlanController, 'index'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => 'Docker 套餐列表', 'tags' => ['admin', 'docker'], 'errors' => [1000]]);
\MNBT\Http\Router::add('POST', '/v1/admin/docker/plans', [$mnbtDockerPlanController, 'store'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '添加 Docker 套餐', 'tags' => ['admin', 'docker'], 'errors' => [1000, 1100, 2000, 5000], 'idempotent' => true]);
\MNBT\Http\Router::add('PUT', '/v1/admin/docker/plans/{id}', [$mnbtDockerPlanController, 'update'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '编辑 Docker 套餐', 'tags' => ['admin', 'docker'], 'errors' => [1000, 1100, 2000, 5000], 'idempotent' => true]);
\MNBT\Http\Router::add('DELETE', '/v1/admin/docker/plans/{id}', [$mnbtDockerPlanController, 'destroy'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '删除 Docker 套餐', 'tags' => ['admin', 'docker'], 'errors' => [1000, 1100, 4000, 5000], 'idempotent' => true]);
\MNBT\Http\Router::add('GET', '/v1/admin/docker/options', [$mnbtDockerPlanController, 'options'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => 'Docker 下拉数据（节点/套餐）', 'tags' => ['admin', 'docker'], 'errors' => [1000]]);
