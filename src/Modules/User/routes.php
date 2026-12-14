<?php
/**
 * 用户端模块路由（原 user/ajax.php 分发）
 */
if (!defined('IN_CRONLITE')) {
	exit('Access Denied');
}

$mnbtUserSessionController = new \MNBT\Modules\User\Http\SessionController();

// 登录/注销不要求登录态（注销本身要能清掉过期 Cookie）
\MNBT\Http\Router::add('POST', '/v1/user/session', [$mnbtUserSessionController, 'login'], ['scope' => 'user', 'auth' => 'none']);
\MNBT\Http\Router::add('DELETE', '/v1/user/session', [$mnbtUserSessionController, 'logout'], ['scope' => 'user', 'auth' => 'none']);
