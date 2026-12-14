<?php
/**
 * 管理端登录态模块路由（原 admin/api/login.php）
 */
if (!defined('IN_CRONLITE')) {
	exit('Access Denied');
}

$mnbtSessionController = new \MNBT\Modules\Auth\Http\SessionController();

// 免登录端点：鉴权由登录流程自身完成（验证码 + 失败限流）
\MNBT\Http\Router::add('POST', '/v1/admin/session', [$mnbtSessionController, 'login'], ['scope' => 'admin', 'auth' => 'none']);
\MNBT\Http\Router::add('DELETE', '/v1/admin/session', [$mnbtSessionController, 'logout'], ['scope' => 'admin', 'auth' => 'none']);
