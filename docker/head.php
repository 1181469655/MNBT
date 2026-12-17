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
