<?php

namespace MNBT\Modules\Auth\Http;

use MNBT\Database\Db;
use MNBT\Http\ErrorCode;
use MNBT\Http\Request;
use MNBT\Http\Response;

/**
 * 管理端登录态（R7：原 admin/api/login.php 迁入模块控制器）
 *
 * 登录是免登录端点，路由声明 auth=none；验证码与失败限流仍在本控制器内执行，
 * 因为它们与登录流程强绑定（开启验证码时才启用 IP 维度限流，与旧实现一致）。
 * 响应统一走 MNBT\Http\Response 包络（R13/P2-2）。
 */
final class SessionController
{
	/** POST /v1/admin/session 登录 */
	public function login(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$conf = $this->conf();
		$username = trim((string)$request->input('user', ''));
		$pass = (string)$request->input('pass', '');
		$captchaVerification = (string)$request->input('captchaVerification', '');
		$ip = mnbt_client_ip();

		if (($conf['yzm'] ?? '') === 'true') {
			// 登录防爆破：IP 维度 10 分钟窗口内最多 10 次失败
			if (mnbt_throttle_exceeded('login_admin', $ip, 10, 600)) {
				return Response::fail(ErrorCode::BUSINESS_REJECTED, '失败次数过多，请 10 分钟后再试');
			}
			if (mnbt_captcha_provider()) {
				// 插件验证码接管：载荷固定为 captchaToken
				$captchaRs = mnbt_captcha_provider_verify(mnbt_captcha_provider(), (string)$request->input('captchaToken', ''));
			} else {
				// 内置行为验证码（官方组件协议）：二次校验后销毁，防重放
				$captchaRs = $captchaVerification === ''
					? '请先完成人机验证'
					: mnbt_captcha_verify($captchaVerification);
			}
			if ($captchaRs !== true) {
				return Response::fail(ErrorCode::VALIDATION_FAILED, (string)$captchaRs);
			}
		}

		if (!hash_equals((string)($conf['user'] ?? ''), $username) || !mnbt_admin_password_verify($pass, (string)($conf['pwd'] ?? ''))) {
			mnbt_throttle_hit('login_admin', $ip, 600);
			return Response::fail(ErrorCode::BUSINESS_REJECTED, '用户名或密码错误');
		}

		mnbt_throttle_clear('login_admin', $ip);
		// 明文历史密码在首次登录成功后升级为 bcrypt 哈希；会话令牌按存储值换算，旧登录态失效一次
		if (!mnbt_admin_password_is_hash((string)($conf['pwd'] ?? ''))) {
			$hash = mnbt_admin_password_hash($pass);
			Db::execute('update `MN_config` set `pwd`=? where `id`=?', [$hash, $this->siteId()]);
			logjl($username, '安全加固', '管理员密码已升级为 bcrypt 哈希存储', '升级成功', Db::instance());
			$conf['pwd'] = $hash;
		}

		$session = md5($conf['user'] . $conf['pwd'] . (string)($GLOBALS['password_hash'] ?? ''));
		$token = authcode($username . "\t" . $session, 'ENCODE', SYS_KEY);
		mnbt_rotate_login_session();
		mnbt_set_auth_cookie('admin_token', $token, time() + 604800);
		return Response::ok(null, '登陆成功');
	}

	/** DELETE /v1/admin/session 注销 */
	public function logout(array $params, array $ctx): Response
	{
		mnbt_set_auth_cookie('admin_token', '', time() - 604800);
		return Response::ok(null, '您已成功注销本次登陆');
	}

	/** @return array<string,mixed> */
	private function conf(): array
	{
		$conf = $GLOBALS['conf'] ?? [];
		return is_array($conf) ? $conf : [];
	}

	private function siteId(): int
	{
		return (int)($GLOBALS['siteid'] ?? 0);
	}
}
