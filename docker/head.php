<?php
/**
 * Docker 控制器公共引导
 * 引入 MNBT 核心环境 + Docker API 封装 + Docker 独立认证
 *
 * 业务辅助（节点/套餐/反向代理实例、容器归属查找）统一在
 * \MNBT\Modules\Docker\Console\ConsoleContext，页面与 /v1/docker 路由共用同一份实现。
 */
if (!defined('IN_CRONLITE')) {
	define('IN_CRONLITE', true);
}
include dirname(__DIR__) . '/src/Kernel/Common.php';
include_once ROOT . 'src/Support/BtDocker.php';
include_once ROOT . 'src/Support/BtProxy.php';
include_once ROOT . 'src/Security/DockerMember.php';

/**
 * 根据 Docker 用户所属节点构造 bt_docker 实例
 * @param array $dockerUser MN_docker_user 行
 * @return array [bt_docker|null, MN_docker_node行|null]
 */
function docker_user_node($dockerUser)
{
	return (new \MNBT\Modules\Docker\Console\ConsoleContext())->userNode($dockerUser);
}

/**
 * 根据 Docker 用户所属节点构造 bt_proxy 实例
 */
function docker_user_proxy($dockerUser)
{
	return (new \MNBT\Modules\Docker\Console\ConsoleContext())->proxy($dockerUser);
}

/**
 * 获取 Docker 用户套餐
 */
function docker_user_plan($dockerUser)
{
	return (new \MNBT\Modules\Docker\Console\ConsoleContext())->plan($dockerUser);
}

/**
 * 在容器列表中找到属于自己的那一个容器
 */
function docker_find_my_container($dockerUser, $containers)
{
	return (new \MNBT\Modules\Docker\Console\ConsoleContext())->findContainer($dockerUser, $containers);
}

/**
 * 在已安装应用列表中找到属于自己的那一个应用
 * @return array|null|false 找到返回应用数组；节点返回成功但无匹配返回 null；节点请求失败返回 false
 */
function docker_find_my_installed_app($dockerUser, $apps)
{
	return (new \MNBT\Modules\Docker\Console\ConsoleContext())->findInstalledApp($dockerUser, $apps);
}
