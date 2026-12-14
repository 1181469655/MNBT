<?php
/**
 * 用户端模块路由（原 user/ajax.php 分发）
 */
if (!defined('IN_CRONLITE')) {
	exit('Access Denied');
}

$mnbtUserSessionController = new \MNBT\Modules\User\Http\SessionController();
$mnbtUserDomainController = new \MNBT\Modules\User\Http\DomainController();
$mnbtUserCacheController = new \MNBT\Modules\User\Http\CacheController();
$mnbtUserSiteStatsController = new \MNBT\Modules\User\Http\SiteStatsController();

// 登录/注销不要求登录态（注销本身要能清掉过期 Cookie）
\MNBT\Http\Router::add('POST', '/v1/user/session', [$mnbtUserSessionController, 'login'], ['scope' => 'user', 'auth' => 'none']);
\MNBT\Http\Router::add('DELETE', '/v1/user/session', [$mnbtUserSessionController, 'logout'], ['scope' => 'user', 'auth' => 'none']);

// 域名与站点统计
\MNBT\Http\Router::add('GET', '/v1/user/domains', [$mnbtUserDomainController, 'index'], ['scope' => 'user', 'auth' => 'user']);
\MNBT\Http\Router::add('GET', '/v1/user/domains/resolve', [$mnbtUserDomainController, 'resolve'], ['scope' => 'user', 'auth' => 'user']);
\MNBT\Http\Router::add('GET', '/v1/user/site/stats', [$mnbtUserSiteStatsController, 'index'], ['scope' => 'user', 'auth' => 'user']);

// 静态缓存规则
\MNBT\Http\Router::add('PUT', '/v1/user/site/cache', [$mnbtUserCacheController, 'save'], ['scope' => 'user', 'auth' => 'user']);
\MNBT\Http\Router::add('DELETE', '/v1/user/site/cache', [$mnbtUserCacheController, 'destroy'], ['scope' => 'user', 'auth' => 'user']);
