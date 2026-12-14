<?php

namespace MNBT\Modules\User\Http;

use MNBT\Database\Db;
use MNBT\Http\ErrorCode;
use MNBT\Http\Request;
use MNBT\Http\Response;
use MNBT\Modules\User\NodeContext;

/**
 * 用户端登录 / 注销（R7：原 user/api/login.php）
 *
 * 响应统一为 MNBT\Http\Response 包络；会话 Cookie 与 src/Security/Member.php
 * 的校验口径完全一致。
 */
final class SessionController
{
	/** POST /v1/user/session 登录（含防爆破与人机验证） */
	public function login(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$user = trim((string)$request->input('user', ''));
		$pass = (string)$request->input('pass', '');
		if ($user === '' || $pass === '') {
			NodeContext::message('账号或密码不能为空！', ErrorCode::VALIDATION_FAILED);
		}
		if (strpbrk($user, "\"'/\\,") !== false) {
			NodeContext::message('账号不能包含危险字符！', ErrorCode::VALIDATION_FAILED);
		}

		$ip = mnbt_client_ip();
		$conf = (array)($GLOBALS['conf'] ?? []);
		if (($conf['yzme'] ?? 'false') !== 'false') {
			// 登录防爆破：IP 维度 10 分钟窗口内最多 10 次失败
			if (mnbt_throttle_exceeded('login_user', $ip, 10, 600)) {
				NodeContext::message('失败次数过多，请 10 分钟后再试！', ErrorCode::FORBIDDEN);
			}
			if (mnbt_captcha_provider()) {
				// 插件验证码接管：载荷固定为 captchaToken
				$result = mnbt_captcha_provider_verify(mnbt_captcha_provider(), (string)$request->input('captchaToken', ''));
			} else {
				// 内置行为验证码（官方组件协议）：二次校验后销毁，防重放
				$verification = (string)$request->input('captchaVerification', '');
				$result = $verification === '' ? '请先完成人机验证' : mnbt_captcha_verify($verification);
			}
			if ($result !== true) {
				NodeContext::message((string)$result, ErrorCode::VALIDATION_FAILED);
			}
		}

		$host = Db::row('SELECT * FROM MN_zj WHERE user=? limit 1', [$user]);
		$stored = is_array($host) ? mnbt_secret_decrypt((string)($host['pass'] ?? '')) : '';
		if (!is_array($host)
			|| !hash_equals((string)$host['user'], (string)$user)
			|| !hash_equals($stored, (string)$pass)
		) {
			mnbt_throttle_hit('login_user', $ip, 600);
			NodeContext::message('用户不存在或密码错误！', ErrorCode::UNAUTHENTICATED);
		}

		mnbt_throttle_clear('login_user', $ip);
		// session 用库里的值算，与 src/Security/Member.php 的校验口径完全一致
		$session = md5($host['user'] . $stored . (string)($GLOBALS['password_hash'] ?? ''));
		$token = authcode($user . "\t" . $session, 'ENCODE', SYS_KEY);
		mnbt_rotate_login_session();
		mnbt_set_auth_cookie('user_token', $token, time() + 604800);
		return Response::ok(null, '登陆成功');
	}

	/** DELETE /v1/user/session 注销（清 Cookie） */
	public function logout(array $params, array $ctx): Response
	{
		mnbt_set_auth_cookie('user_token', '', time() - 604800);
		return Response::ok(null, '您已成功注销本次登陆！');
	}
}
