<?php
/**
 * 管理端登录态模块路由（原 admin/api/login.php）
 */
if (!defined('IN_CRONLITE')) {
	exit('Access Denied');
}

$mnbtSessionController = new \MNBT\Modules\Auth\Http\SessionController();
$mnbtSsoController = new \MNBT\Modules\Auth\Http\SsoController();

// 免登录端点：鉴权由登录流程自身完成（验证码 + 失败限流）
\MNBT\Http\Router::add('POST', '/v1/admin/session', [$mnbtSessionController, 'login'], ['scope' => 'admin', 'auth' => 'none']);
\MNBT\Http\Router::add('DELETE', '/v1/admin/session', [$mnbtSessionController, 'logout'], ['scope' => 'admin', 'auth' => 'none']);

// 一键登录（原 user/idcdl.php）：旧入口可被外链直接 GET，故不做 CSRF
\MNBT\Http\Router::add('GET', '/v1/user/sso/login', [$mnbtSsoController, 'login'], ['scope' => 'user', 'auth' => 'none', 'csrf_exempt' => true]);
\MNBT\Http\Router::add('POST', '/v1/user/sso/login', [$mnbtSsoController, 'login'], ['scope' => 'user', 'auth' => 'none', 'csrf_exempt' => true]);
\MNBT\Http\Router::add('GET', '/v1/user/sso/logout', [$mnbtSsoController, 'logout'], ['scope' => 'user', 'auth' => 'none', 'csrf_exempt' => true]);
