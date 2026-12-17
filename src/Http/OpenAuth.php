<?php

namespace MNBT\Http;

use MNBT\Database\Db;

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
 *  - 环境变量 MNBT_OPEN_KEYS：JSON 对象 {"{key}":"{secret}",...} 或结构化条目
 *  - 配置 $config['open_keys']：PHP 数组 [key => secret] 或 [key => ['secret'=>..., 'channel'=>..., 'node_ref'=>...]]
 *  - 数据库表 MN_open_key（secret_cipher 通过 mnbt_secret_encrypt 加密存储）
 * 未配置任何有效密钥时一律拒绝（fail-closed）。
 *
 * 业务接口通过 credential() 取得 key 绑定的 channel / node_ref；failure()/verify() 语义不变。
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
		return self::authenticate($request)['failure'];
	}

	/** 布尔判定（供 ScopeGateway::check('open') 复用） */
	public static function verify(Request $request): bool
	{
		return self::failure($request) === null;
	}

	/**
	 * 鉴权并返回密钥绑定上下文；鉴权失败返回 null。
	 *
	 * @return array{key_id:string,channel:string,node_ref:string,permissions:array<int,mixed>,source:string}|null
	 */
	public static function credential(Request $request): ?array
	{
		return self::authenticate($request)['credential'];
	}

	/**
	 * @return array{failure:?array{code:int,message:string},credential:?array{key_id:string,channel:string,node_ref:string,permissions:array<int,mixed>,source:string}}
	 */
	private static function authenticate(Request $request): array
	{
		$keyId = trim((string)$request->header(self::HEADER_KEY));
		$timestampRaw = trim((string)$request->header(self::HEADER_TIMESTAMP));
		$signature = strtolower(trim((string)$request->header(self::HEADER_SIGNATURE)));
		if ($keyId === '' || $timestampRaw === '' || $signature === '') {
			return ['failure' => [
				'code' => ErrorCode::UNAUTHENTICATED,
				'message' => '缺少开放 API 签名认证信息',
			], 'credential' => null];
		}

		$keys = self::keys();
		if ($keys === []) {
			return ['failure' => [
				'code' => ErrorCode::FORBIDDEN,
				'message' => '开放 API 未配置接入密钥',
			], 'credential' => null];
		}

		if (!preg_match('/^\d{9,12}$/', $timestampRaw)) {
			return ['failure' => [
				'code' => ErrorCode::FORBIDDEN,
				'message' => '请求时间戳格式错误',
			], 'credential' => null];
		}
		if (abs(time() - (int)$timestampRaw) > self::TIMESTAMP_WINDOW) {
			return ['failure' => [
				'code' => ErrorCode::FORBIDDEN,
				'message' => '请求时间戳已过期或超前',
			], 'credential' => null];
		}

		if (!isset($keys[$keyId])) {
			return ['failure' => [
				'code' => ErrorCode::FORBIDDEN,
				'message' => '开放 API 密钥无效',
			], 'credential' => null];
		}
		$entry = $keys[$keyId];
		if (($entry['status'] ?? 1) !== 1) {
			return ['failure' => [
				'code' => ErrorCode::FORBIDDEN,
				'message' => '开放 API 密钥已禁用',
			], 'credential' => null];
		}
		$secret = $entry['secret'] ?? '';
		if (!is_string($secret) || $secret === '') {
			return ['failure' => [
				'code' => ErrorCode::FORBIDDEN,
				'message' => '开放 API 密钥配置无效',
			], 'credential' => null];
		}

		$signatureString = $request->method() . "\n" . $request->path() . "\n" . $timestampRaw . "\n" . $request->rawBody();
		$expected = hash_hmac('sha256', $signatureString, $secret);
		if (!hash_equals($expected, $signature)) {
			return ['failure' => [
				'code' => ErrorCode::FORBIDDEN,
				'message' => '签名验证失败',
			], 'credential' => null];
		}

		if (($entry['source'] ?? '') === 'db') {
			try {
				Db::execute('UPDATE `MN_open_key` SET `last_used_at`=? WHERE `key_id`=? LIMIT 1', [date('Y-m-d H:i:s'), $keyId]);
			} catch (\Throwable $e) {
				// 审计字段写入失败不影响鉴权结果
			}
		}

		return ['failure' => null, 'credential' => [
			'key_id' => $keyId,
			'channel' => (string)($entry['channel'] ?? ''),
			'node_ref' => (string)($entry['node_ref'] ?? ''),
			'permissions' => (array)($entry['permissions'] ?? []),
			'source' => (string)($entry['source'] ?? ''),
		]];
	}

	/**
	 * 读取密钥表：环境变量优先，其次 $config['open_keys']，再合并数据库密钥（同 key_id 以前者为准）。
	 *
	 * @return array<string, array{secret:string,channel:string,node_ref:string,permissions:array<int,mixed>,status:int,source:string}>
	 */
	private static function keys(): array
	{
		$keys = [];
		$env = getenv(self::ENV_KEYS);
		if (is_string($env) && trim($env) !== '') {
			$decoded = json_decode($env, true);
			if (is_array($decoded)) {
				$keys = self::sanitize($decoded, 'env');
			}
		}
		if ($keys === []) {
			$config = $GLOBALS['config'] ?? null;
			if (is_array($config) && isset($config['open_keys']) && is_array($config['open_keys'])) {
				$keys = self::sanitize($config['open_keys'], 'config');
			}
		}
		foreach (self::databaseKeys() as $keyId => $entry) {
			if (!isset($keys[$keyId])) {
				$keys[$keyId] = $entry;
			}
		}
		return $keys;
	}

	/**
	 * @return array<string, array{secret:string,channel:string,node_ref:string,permissions:array<int,mixed>,status:int,source:string}>
	 */
	private static function databaseKeys(): array
	{
		try {
			if (!class_exists(Db::class)) {
				return [];
			}
			$rows = Db::all('SELECT `key_id`,`secret_cipher`,`channel`,`node_ref`,`status` FROM `MN_open_key`');
		} catch (\Throwable $e) {
			return [];
		}
		$out = [];
		foreach ($rows as $row) {
			$keyId = trim((string)($row['key_id'] ?? ''));
			if ($keyId === '') {
				continue;
			}
			$cipher = (string)($row['secret_cipher'] ?? '');
			$secret = $cipher === '' ? '' : (function_exists('mnbt_secret_decrypt') ? mnbt_secret_decrypt($cipher) : '');
			if (!is_string($secret) || $secret === '') {
				continue;
			}
			$out[$keyId] = [
				'secret' => $secret,
				'channel' => strtolower(trim((string)($row['channel'] ?? ''))),
				'node_ref' => trim((string)($row['node_ref'] ?? '')),
				'permissions' => [],
				'status' => ((int)($row['status'] ?? 1)) === 1 ? 1 : 0,
				'source' => 'db',
			];
		}
		return $out;
	}

	/**
	 * 归一化配置条目：字符串视为旧式无绑定 key，数组视为结构化绑定 key。
	 *
	 * @param array<mixed, mixed> $keys
	 * @return array<string, array{secret:string,channel:string,node_ref:string,permissions:array<int,mixed>,status:int,source:string}>
	 */
	private static function sanitize(array $keys, string $source): array
	{
		$out = [];
		foreach ($keys as $keyId => $entry) {
			if (!is_string($keyId) || $keyId === '') {
				continue;
			}
			if (is_string($entry)) {
				if ($entry === '') {
					continue;
				}
				$out[$keyId] = [
					'secret' => $entry,
					'channel' => '',
					'node_ref' => '',
					'permissions' => [],
					'status' => 1,
					'source' => $source,
				];
				continue;
			}
			if (!is_array($entry)) {
				continue;
			}
			$secret = $entry['secret'] ?? '';
			if (!is_string($secret) || $secret === '') {
				continue;
			}
			$statusRaw = $entry['status'] ?? 1;
			$enabled = !($statusRaw === 0 || $statusRaw === '0' || $statusRaw === false || $statusRaw === 'false' || $statusRaw === 'disabled');
			$nodeRef = $entry['node_ref'] ?? ($entry['node'] ?? '');
			$out[$keyId] = [
				'secret' => $secret,
				'channel' => strtolower(trim((string)($entry['channel'] ?? ''))),
				'node_ref' => is_int($nodeRef) || is_string($nodeRef) ? trim((string)$nodeRef) : '',
				'permissions' => is_array($entry['permissions'] ?? null) ? array_values($entry['permissions']) : [],
				'status' => $enabled ? 1 : 0,
				'source' => $source,
			];
		}
		return $out;
	}
}
