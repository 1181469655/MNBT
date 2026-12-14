<?php
/**
 * 核心路由注册（R5）
 *
 * 由单一入口 index.php 在 bootstrap 之后 include；只声明路由与鉴权要求，
 * 业务逻辑放在对应模块或支持类里。插件路由不在此登记（走 mnbt_register_route）。
 */
if (!defined('IN_CRONLITE')) {
	exit('Access Denied');
}

// 验证码：公开端点，无登录态，按 IP 限频；协议由第三方组件消费，保持原形状
// 注：response 为 json 仅表示沿用 Router 的字符串/数组不包络语义，该端点不走统一包络
$mnbtCaptchaRoute = static function (array $params, array $ctx): bool {
	$request = $ctx['request'] ?? \MNBT\Http\Request::current();
	$payload = \MNBT\Support\Captcha::handle($request);
	if (!headers_sent()) {
		header('Content-Type: application/json; charset=UTF-8');
	}
	echo json_encode($payload, JSON_UNESCAPED_UNICODE);
	return true;
};

\MNBT\Http\Router::add('GET', '/v1/public/captcha', $mnbtCaptchaRoute, [
	'scope' => 'public',
	'csrf_exempt' => true,
	'priority' => 5,
	'summary' => '行为验证码（第三方组件协议，保持原形状）',
	'tags' => ['public', 'captcha'],
]);
\MNBT\Http\Router::add('POST', '/v1/public/captcha', $mnbtCaptchaRoute, [
	'scope' => 'public',
	'csrf_exempt' => true,
	'priority' => 5,
	'summary' => '行为验证码（第三方组件协议，保持原形状）',
	'tags' => ['public', 'captcha'],
]);

// 开放 API（/v1/open，Q8/Q9）：密钥签名鉴权由 ScopeGateway → OpenAuth 统一执行
\MNBT\Http\Router::add('GET', '/v1/open/ping', static function (array $params, array $ctx): \MNBT\Http\Response {
	return \MNBT\Http\Response::ok(['service' => 'mnbt', 'pong' => true], 'ok');
}, [
	'scope' => 'open',
	'auth' => 'open',
	'summary' => '开放 API 连通性探测',
	'tags' => ['open'],
	'errors' => [1000, 1100],
]);
