<?php

namespace MNBT\Modules\Auth\Http;

use MNBT\Database\Db;
use MNBT\Http\ErrorCode;
use MNBT\Http\Request;
use MNBT\Http\Response;
use MNBT\Http\ScopeGateway;

/**
 * 用户端一键登录（R7：原 user/idcdl.php）
 *
 * 旧入口是可外链直接 GET 的登录入口，因此路由同时接受 GET/POST 且不做 CSRF，
 * 但保留与主登录同一套失败限流、危险字符校验与 session 计算口径。
 * 主要响应仍是跳转/HTML 提示（后台与商店插件以表单方式打开，路由 response=html），
 * 原先以 `{"code":"文本"}` 输出的失败分支改为统一 JSON 包络（R13/P2-2）。
 */
final class SsoController
{
	/** GET|POST /v1/user/sso/login 一键登录 */
	public function login(array $params, array $ctx): Response|bool
	{
		$request = $ctx['request'] ?? Request::current();
		$conf = (array)($GLOBALS['conf'] ?? []);
		if (($conf['yzme'] ?? '') === 'true') {
			return $this->locate('后台已经开启控制面板验证码登陆无法进行一键登录！', ScopeGateway::siteUrl() . 'user/login.php');
		}
		$user = trim((string)$request->input('username', ''));
		$pass = (string)$request->input('password', '');
		if ($user === '' || $pass === '') {
			// 旧入口在缺参时不输出任何内容
			return true;
		}
		$ip = mnbt_client_ip();
		if (mnbt_throttle_exceeded('login_idcdl', $ip, 10, 600)) {
			return Response::fail(ErrorCode::BUSINESS_REJECTED, '失败次数过多，请 10 分钟后再试！');
		}
		// 危险字符：双引号、单引号、逗号、斜杠、反斜杠（与旧入口一致）
		$dangerous = '"' . "'" . ',/\\';
		if ($user !== '' && strpbrk($user, $dangerous) !== false) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '账号不能包含危险字符！');
		}
		$host = Db::row('SELECT * FROM MN_zj WHERE user=? limit 1', [$user]);
		$storedPass = is_array($host) ? (string)mnbt_secret_decrypt($host['pass'] ?? '') : '';
		if (!is_array($host) || !hash_equals((string)$host['user'], $user) || !hash_equals($storedPass, $pass)) {
			mnbt_throttle_hit('login_idcdl', $ip, 600);
			echo '用户名或密码错误！';
			return true;
		}
		mnbt_throttle_clear('login_idcdl', $ip);
		// session 用库里的值算，与 src/Security/Member.php 的校验口径完全一致
		$session = md5($host['user'] . $storedPass . (string)($GLOBALS['password_hash'] ?? ''));
		$token = authcode($user . "\t" . $session, 'ENCODE', SYS_KEY);
		mnbt_rotate_login_session();
		mnbt_set_auth_cookie('user_token', $token, time() + 604800);
		header('Location: ' . ScopeGateway::siteUrl() . 'user/index.php');
		exit;
	}

	/** GET /v1/user/sso/logout 退出登录（只有显式退出才清 cookie） */
	public function logout(array $params, array $ctx): bool
	{
		mnbt_set_auth_cookie('user_token', '', time() - 604800);
		header('Location: ' . ScopeGateway::siteUrl() . 'user/login.php');
		exit;
	}

	/** 旧入口的提示 + 跳转脚本 */
	private function locate(string $message, string $url): bool
	{
		if (!headers_sent()) {
			header('Content-Type: text/html; charset=UTF-8');
		}
		echo "<script language='javascript'>alert('" . addslashes($message) . "');window.location.href='" . $url . "';</script>";
		return true;
	}
}
