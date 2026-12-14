<?php

namespace MNBT\Http;

/**
 * 开放 API（/v1/open）密钥签名鉴权（R15 / Q8 / Q9）
 *
 * 协议（服务端与对接方约定）：
 *  - 请求头 X-MNBT-Key       密钥标识（对应密钥表里的 key）
 *  - 请求头 X-MNBT-Timestamp Unix 秒，允许与服务器时间偏差 ±300 秒
 *  - 请求头 X-MNBT-Signature 十六进制小写 HMAC-SHA256：
 *      hash_hmac('sha256', "$method\n$path\n$timestamp\n$rawBody", $secret)
 *    其中 $method 为大写方法，$path 为规范化请求路径（不含查询串），$rawBody 为原始请求体
 *
 * 密钥来源（禁止硬编码）：
 *  - 环境变量 MNBT_OPEN_KEYS：JSON 对象 {"{key}":"{secret}",...}
 *  - 配置 $config['open_keys']：PHP 数组 [key => secret]
 * 两者都未配置任何有效密钥时一律拒绝（fail-closed）。
 *
 * 失败返回统一错误码：缺少认证头 → 1000（401）；密钥/时间戳/签名/配置失败 → 1100（403）。
 * 本类只做判定，不输出响应；由 ScopeGateway::authorize() 统一输出包络。
 */
final class OpenAuth
{
	public const HEADER_KEY = 'X-MNBT-Key';
	public const HEADER_TIMESTAMP = 'X-MNBT-Timestamp';
	public const HEADER_SIGNATURE = 'X-MNBT-Signature';

	/** 时间戳允许偏差（秒） */
	public const TIMESTAMP_WINDOW = 300;

	private const ENV_KEYS = 'MNBT_OPEN_KEYS';

	/**
	 * 判定当前请求是否通过 open 通道鉴权。
	 *
	 * @return array{code:int,message:string}|null 通过返回 null，失败返回错误码与文案
	 */
	public static function failure(Request $request): ?array
	{
		$keyId = trim((string)$request->header(self::HEADER_KEY));
		$timestampRaw = trim((string)$request->header(self::HEADER_TIMESTAMP));
		$signature = strtolower(trim((string)$request->header(self::HEADER_SIGNATURE)));
		if ($keyId === '' || $timestampRaw === '' || $signature === '') {
			return [
				'code' => ErrorCode::UNAUTHENTICATED,
				'message' => '缺少开放 API 签名认证信息',
			];
		}

		$keys = self::keys();
		if ($keys === []) {
			return [
				'code' => ErrorCode::FORBIDDEN,
				'message' => '开放 API 未配置接入密钥',
			];
		}

		if (!preg_match('/^\d{9,12}$/', $timestampRaw)) {
			return [
				'code' => ErrorCode::FORBIDDEN,
				'message' => '请求时间戳格式错误',
			];
		}
		if (abs(time() - (int)$timestampRaw) > self::TIMESTAMP_WINDOW) {
			return [
				'code' => ErrorCode::FORBIDDEN,
				'message' => '请求时间戳已过期或超前',
			];
		}

		if (!isset($keys[$keyId])) {
			return [
				'code' => ErrorCode::FORBIDDEN,
				'message' => '开放 API 密钥无效',
			];
		}
		$secret = $keys[$keyId];
		if (!is_string($secret) || $secret === '') {
			return [
				'code' => ErrorCode::FORBIDDEN,
				'message' => '开放 API 密钥配置无效',
			];
		}

		$signatureString = $request->method() . "\n" . $request->path() . "\n" . $timestampRaw . "\n" . $request->rawBody();
		$expected = hash_hmac('sha256', $signatureString, $secret);
		if (!hash_equals($expected, $signature)) {
			return [
				'code' => ErrorCode::FORBIDDEN,
				'message' => '签名验证失败',
			];
		}
		return null;
	}

	/** 布尔判定（供 ScopeGateway::check('open') 复用） */
	public static function verify(Request $request): bool
	{
		return self::failure($request) === null;
	}

	/**
	 * 读取密钥表：环境变量优先，其次 $config['open_keys']。
	 *
	 * @return array<string, mixed> key => secret
	 */
	private static function keys(): array
	{
		$env = getenv(self::ENV_KEYS);
		if (is_string($env) && trim($env) !== '') {
			$decoded = json_decode($env, true);
			if (is_array($decoded)) {
				return self::sanitize($decoded);
			}
		}
		$config = $GLOBALS['config'] ?? null;
		if (is_array($config) && isset($config['open_keys']) && is_array($config['open_keys'])) {
			return self::sanitize($config['open_keys']);
		}
		return [];
	}

	/**
	 * 过滤非法条目：key 必须为非空字符串，secret 必须为非空字符串。
	 *
	 * @param array<mixed, mixed> $keys
	 * @return array<string, string>
	 */
	private static function sanitize(array $keys): array
	{
		$out = [];
		foreach ($keys as $keyId => $secret) {
			if (!is_string($keyId) || $keyId === '') {
				continue;
			}
			if (!is_string($secret) || $secret === '') {
				continue;
			}
			$out[$keyId] = $secret;
		}
		return $out;
	}
}
