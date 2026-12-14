<?php

namespace MNBT\Modules\Docker\Http;

use MNBT\Database\Db;
use MNBT\Http\ErrorCode;
use MNBT\Http\Request;
use MNBT\Http\Response;
use MNBT\Modules\Docker\Console\ConsoleContext;

/**
 * Docker 控制台会话（R7：原 docker/ajax.php 的 gn=login/logout）
 *
 * 登录失败计数、人机验证二次校验、账号状态与到期判断全部照旧，
 * 响应统一为 MNBT\Http\Response 包络。
 */
final class ConsoleSessionController
{
	private ConsoleContext $context;

	public function __construct()
	{
		$this->context = new ConsoleContext();
	}

	/** POST /v1/docker/session 登录 */
	public function store(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$this->context->loadMember();
		$ip = mnbt_client_ip();
		// 登录防爆破：IP 维度 10 分钟窗口内最多 10 次失败
		if (mnbt_throttle_exceeded('login_docker', $ip, 10, 600)) {
			return Response::fail(ErrorCode::FORBIDDEN, '失败次数过多，请 10 分钟后再试');
		}
		// 行为验证码（强制，不受配置开关控制）：验证码插件接管时走插件校验，否则内置滑块二次校验
		$provider = mnbt_captcha_provider();
		if ($provider) {
			$captchaRs = mnbt_captcha_provider_verify($provider, (string)$request->input('captchaToken', ''));
		} else {
			$captchaRs = mnbt_captcha_verify((string)$request->input('captchaVerification', ''));
		}
		if ($captchaRs !== true) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, (string)$captchaRs);
		}
		$username = trim((string)$request->input('username', ''));
		$password = (string)$request->input('password', '');
		if ($username === '' || $password === '') {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '账号或密码不能为空');
		}
		$row = Db::row('SELECT * FROM MN_docker_user WHERE username=? limit 1', [$username]);
		if (!is_array($row) || !docker_auth_password_verify($password, (string)($row['password_hash'] ?? ''))) {
			mnbt_throttle_hit('login_docker', $ip, 600);
			return Response::fail(ErrorCode::UNAUTHENTICATED, '账号或密码错误');
		}
		$status = (string)($row['qk'] ?? 'active');
		if ($status === 'paused') {
			return Response::fail(ErrorCode::FORBIDDEN, '该账户已被暂停，请联系管理员');
		}
		if ($status === 'expired' || $status === 'pruned') {
			return Response::fail(ErrorCode::FORBIDDEN, '该账户已到期，请联系管理员续费');
		}
		if (($row['datae'] ?? '0000-00-00') !== '0000-00-00' && strtotime($this->context->now()) - strtotime((string)$row['datae']) > 0) {
			Db::execute("UPDATE MN_docker_user SET qk='expired', expired_at=? WHERE id=?", [$row['datae'], (int)$row['id']]);
			return Response::fail(ErrorCode::FORBIDDEN, '该账户已到期，请联系管理员续费');
		}
		docker_auth_login((int)$row['id'], (string)$row['password_hash']);
		mnbt_throttle_clear('login_docker', $ip);
		mnbt_log($username, 'Docker登录', 'Docker 控制台登录成功', '登录成功', Db::instance());
		return Response::ok(null, '登录成功');
	}

	/** DELETE /v1/docker/session 登出 */
	public function destroy(array $params, array $ctx): Response
	{
		$current = $this->context->user();
		mnbt_log((string)($current['username'] ?? '未知'), 'Docker登录', 'Docker 控制台登出', '登出', Db::instance());
		docker_auth_logout();
		return Response::ok(null, '已登出');
	}
}
