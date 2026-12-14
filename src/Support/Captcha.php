<?php

namespace MNBT\Support;

use MNBT\Http\Request;

/**
 * 行为验证码公开端点（P1-3：由根目录 captcha.php 迁入 /v1/public/captcha）
 *
 * 响应保持 fastknife 官方组件协议（error / repCode / repData / repMsg / success）。
 * 该协议由第三方前端组件消费，不能改成业务包络，属于必须保留原形状的兼容契约。
 * 取码与校验按 IP 限频；插件验证码接管时内置端点退位。
 */
final class Captcha
{
	/**
	 * 处理一次验证码请求。
	 *
	 * @return array{error:bool,repCode:string,repData:mixed,repMsg:?string,success:bool}
	 */
	public static function handle(Request $request): array
	{
		$action = (string)$request->input('action', '');
		$type = (string)$request->input('captchaType', 'blockPuzzle');
		if (!in_array($type, ['blockPuzzle', 'clickWord'], true)) {
			$type = 'blockPuzzle';
		}

		// 插件验证码接管时，内置端点退位（防止插件模式下内置取码/校验流程仍可探测）
		if (function_exists('mnbt_captcha_provider') && mnbt_captcha_provider()) {
			return self::fail('验证码已由插件接管');
		}

		if ($action === 'get') {
			$ip = mnbt_client_ip();
			// 取码限频：正常用户几十次/分钟用不完，防脚本批量取码
			if (mnbt_throttle_exceeded('captcha_get', $ip, 30, 60)) {
				return self::fail('请求过于频繁，请稍后再试');
			}
			mnbt_throttle_hit('captcha_get', $ip, 60);
			try {
				return self::ok(mnbt_captcha_service($type)->get());
			} catch (\Throwable $e) {
				error_log('[MNBT captcha] get: ' . $e->getMessage());
				return self::fail('获取验证码失败，请重试');
			}
		}

		if ($action === 'check') {
			$ip = mnbt_client_ip();
			if (mnbt_throttle_exceeded('captcha_check', $ip, 60, 60)) {
				return self::fail('请求过于频繁，请稍后再试');
			}
			mnbt_throttle_hit('captcha_check', $ip, 60);
			$token = (string)$request->input('token', '');
			$pointJson = (string)$request->input('pointJson', '');
			if ($token === '' || $pointJson === '') {
				return self::fail('参数错误');
			}
			try {
				$verification = mnbt_captcha_service($type)->check($token, $pointJson);
				return self::ok(['captchaVerification' => $verification]);
			} catch (\Throwable $e) {
				error_log('[MNBT captcha] check: ' . $e->getMessage());
				return self::fail('验证失败，请重试');
			}
		}

		return self::fail('未知操作');
	}

	private static function ok($data): array
	{
		return [
			'error' => false,
			'repCode' => '0000',
			'repData' => $data,
			'repMsg' => null,
			'success' => true,
		];
	}

	private static function fail(string $message): array
	{
		return [
			'error' => true,
			'repCode' => '6111',
			'repData' => null,
			'repMsg' => $message,
			'success' => false,
		];
	}
}
