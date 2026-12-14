<?php

namespace MNBT\Http;

use MNBT\Database\Db;

/**
 * 写操作幂等键（R13 / PRD §4.6.2）
 *
 * 仅对 response=json 且路由声明 idempotent=true 的写方法（POST/PUT/PATCH/DELETE）生效：
 *  - 键来源：请求头 X-Request-Id 优先，回退请求体/查询参数 request_id；
 *    长度 1~128、白名单 [A-Za-z0-9._:-]，非法返回 VALIDATION_FAILED(2000) 并终止；
 *    未携带键时照常执行（向后兼容）；
 *  - 以 (scope, method, path, request_id) 定位记录，请求指纹为
 *    sha256("METHOD\nPATH\n规范化查询串\n原始请求体")；
 *  - 首次命中执行 handler，最终返回 Response 且 HTTP 状态 <500 时落库（5xx 不缓存）；
 *  - 重放（同键同指纹）直接输出存储的状态码与响应 JSON，不再执行 handler；
 *  - 同键不同指纹返回 CONFLICT(3100)；
 *  - 数据库不可用/表不存在时 fail-open（error_log 后继续正常执行），不阻塞业务。
 */
final class Idempotency
{
	public const STATUS_NONE = 'none';
	public const STATUS_ERROR = 'error';
	public const STATUS_REPLAY = 'replay';
	public const STATUS_NEW = 'new';

	public const HEADER = 'X-Request-Id';
	public const PARAM = 'request_id';

	private const TABLE = 'MN_idempotency_keys';
	private const DEFAULT_TTL = 86400;
	private const WRITE_METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];
	private const KEY_PATTERN = '/^[A-Za-z0-9._:\-]{1,128}$/';
	/** 过期清理概率分母（1/N 的请求顺带清理一次） */
	private const CLEANUP_PROBABILITY = 100;

	private const INSERT_SQL = 'INSERT INTO `MN_idempotency_keys` (`scope`,`method`,`path`,`path_hash`,`request_id`,`request_hash`,`status_code`,`response_json`,`created_at`,`expire_at`) VALUES (?,?,?,?,?,?,?,?,?,?)';

	/** 当前请求方法是否需要幂等处理 */
	public static function supportsMethod(string $method): bool
	{
		return in_array(strtoupper($method), self::WRITE_METHODS, true);
	}

	/**
	 * handler 执行前的幂等判定。
	 *
	 * @return array{status:string,response?:Response,context?:array<string,mixed>}
	 */
	public static function begin(?string $scope, string $method, string $path, Request $request): array
	{
		$key = self::requestKey($request);
		if ($key === '') {
			return ['status' => self::STATUS_NONE];
		}
		if (!preg_match(self::KEY_PATTERN, $key)) {
			return [
				'status' => self::STATUS_ERROR,
				'response' => Response::fail(
					ErrorCode::VALIDATION_FAILED,
					'request_id 非法：长度需为 1~128，且仅允许字母、数字与 . _ : -'
				),
			];
		}

		$method = strtoupper($method);
		$scope = (string)$scope;
		$fingerprint = self::fingerprint($method, $path, $request);
		$context = [
			'scope' => $scope,
			'method' => $method,
			'path' => $path,
			'path_hash' => hash('sha256', $path),
			'request_id' => $key,
			'request_hash' => $fingerprint,
		];

		$row = self::findRow($context);
		if (is_array($row) && (int)($row['expire_at'] ?? 0) <= time()) {
			self::deleteById((int)($row['id'] ?? 0));
			$row = null;
		}
		if (is_array($row)) {
			if (hash_equals((string)($row['request_hash'] ?? ''), $fingerprint)) {
				self::emitReplay((int)($row['status_code'] ?? 200), (string)($row['response_json'] ?? ''));
				return ['status' => self::STATUS_REPLAY];
			}
			return [
				'status' => self::STATUS_ERROR,
				'response' => Response::fail(ErrorCode::CONFLICT, '幂等键冲突：相同 request_id 的请求参数不一致'),
			];
		}

		// 低概率清理过期记录，避免表无限增长
		try {
			if (random_int(1, self::CLEANUP_PROBABILITY) === 1) {
				Db::execute('DELETE FROM `' . self::TABLE . '` WHERE `expire_at` < ?', [time()]);
			}
		} catch (\Throwable $e) {
			// 清理失败不影响业务
		}

		$context['expire_at'] = time() + self::ttl();
		return ['status' => self::STATUS_NEW, 'context' => $context];
	}

	/**
	 * 首次执行完成后落库（5xx 不缓存；失败按 fail-open 仅记录日志）。
	 *
	 * @param array<string,mixed> $context
	 */
	public static function store(array $context, Response $response): void
	{
		if ($context === [] || $response->status() >= 500) {
			return;
		}
		$row = [
			'scope' => (string)($context['scope'] ?? ''),
			'method' => (string)($context['method'] ?? ''),
			'path' => (string)($context['path'] ?? ''),
			'path_hash' => (string)($context['path_hash'] ?? ''),
			'request_id' => (string)($context['request_id'] ?? ''),
			'request_hash' => (string)($context['request_hash'] ?? ''),
			'status_code' => $response->status(),
			'response_json' => $response->toJson(),
			'created_at' => time(),
			'expire_at' => (int)($context['expire_at'] ?? (time() + self::ttl())),
		];
		if (self::insertRow($row)) {
			return;
		}
		// 未写入：可能是唯一键竞争（并发同键）或表不存在/连接异常
		try {
			$existing = self::findRow($row);
			if (is_array($existing)) {
				if ((int)($existing['expire_at'] ?? 0) <= time()) {
					self::deleteById((int)($existing['id'] ?? 0));
					if (self::insertRow($row)) {
						return;
					}
				} elseif (!hash_equals((string)($existing['request_hash'] ?? ''), $row['request_hash'])) {
					error_log('[MNBT idempotency] 并发写入冲突：' . $row['method'] . ' ' . $row['path'] . ' request_id=' . $row['request_id']);
					return;
				} else {
					return;
				}
			}
			error_log('[MNBT idempotency] 幂等记录写入失败（fail-open）：' . $row['method'] . ' ' . $row['path'] . ' request_id=' . $row['request_id'] . self::lastDbError());
		} catch (\Throwable $e) {
			error_log('[MNBT idempotency] 幂等记录不可用（fail-open）：' . $e->getMessage());
		}
	}

	/** 幂等键：请求头 X-Request-Id 优先，回退请求体/查询参数 request_id */
	private static function requestKey(Request $request): string
	{
		$header = $request->header(self::HEADER);
		if (is_string($header) && $header !== '') {
			return $header;
		}
		$param = $request->input(self::PARAM);
		if (is_string($param) || is_int($param)) {
			return (string)$param;
		}
		return '';
	}

	/** 请求指纹：方法 + 路径 + 规范化查询串 + 原始请求体 */
	private static function fingerprint(string $method, string $path, Request $request): string
	{
		$query = $request->query();
		unset($query['_r']); // 路由参数不属于业务入参，避免 rewrite 与 ?_r= 产生不同指纹
		self::ksortRecursive($query);
		$queryString = http_build_query($query, '', '&', PHP_QUERY_RFC3986);
		return hash('sha256', $method . "\n" . $path . "\n" . $queryString . "\n" . $request->rawBody());
	}

	/** @param array<mixed, mixed> $data */
	private static function ksortRecursive(array &$data): void
	{
		ksort($data, SORT_STRING);
		foreach ($data as &$value) {
			if (is_array($value)) {
				self::ksortRecursive($value);
			}
		}
		unset($value);
	}

	/**
	 * 按 (scope, method, path_hash, request_id) 查询记录；不可用时返回 null（fail-open）。
	 *
	 * @param array<string,mixed> $context
	 * @return array<string,mixed>|null
	 */
	private static function findRow(array $context): ?array
	{
		try {
			$row = Db::row(
				'SELECT `id`,`request_hash`,`status_code`,`response_json`,`expire_at` FROM `' . self::TABLE . '` WHERE `scope`=? AND `method`=? AND `path_hash`=? AND `request_id`=? LIMIT 1',
				[
					(string)($context['scope'] ?? ''),
					(string)($context['method'] ?? ''),
					(string)($context['path_hash'] ?? ''),
					(string)($context['request_id'] ?? ''),
				]
			);
			return is_array($row) ? $row : null;
		} catch (\Throwable $e) {
			error_log('[MNBT idempotency] 幂等记录不可用（fail-open）：' . $e->getMessage());
			return null;
		}
	}

	/** 写入一条幂等记录；不可用时记录日志并返回 false */
	private static function insertRow(array $row): bool
	{
		try {
			return Db::execute(self::INSERT_SQL, array_values($row));
		} catch (\Throwable $e) {
			error_log('[MNBT idempotency] 幂等记录不可用（fail-open）：' . $e->getMessage());
			return false;
		}
	}

	private static function deleteById(int $id): void
	{
		if ($id <= 0) {
			return;
		}
		try {
			Db::execute('DELETE FROM `' . self::TABLE . '` WHERE `id`=? LIMIT 1', [$id]);
		} catch (\Throwable $e) {
			// 忽略：过期记录清理失败不影响业务
		}
	}

	/** 回放已存储的状态码与完整响应 JSON（保持首次响应原样） */
	private static function emitReplay(int $status, string $json): void
	{
		if (!headers_sent()) {
			http_response_code($status > 0 ? $status : 200);
			header('Content-Type: application/json; charset=UTF-8');
		}
		echo $json;
	}

	/** 幂等记录 TTL：环境变量 MNBT_IDEMPOTENCY_TTL 或 $config['idempotency_ttl']，默认 86400 秒 */
	private static function ttl(): int
	{
		$raw = getenv('MNBT_IDEMPOTENCY_TTL');
		if (is_string($raw) && trim($raw) !== '' && ctype_digit(trim($raw))) {
			$ttl = (int)trim($raw);
			if ($ttl > 0) {
				return $ttl;
			}
		}
		$config = $GLOBALS['config'] ?? null;
		if (is_array($config) && isset($config['idempotency_ttl']) && is_numeric($config['idempotency_ttl'])) {
			$ttl = (int)$config['idempotency_ttl'];
			if ($ttl > 0) {
				return $ttl;
			}
		}
		return self::DEFAULT_TTL;
	}

	/** 读取底层 DB 的最近错误文本（仅用于日志），无错误返回空串 */
	private static function lastDbError(): string
	{
		try {
			$db = Db::instance();
			if (method_exists($db, 'error')) {
				$err = trim((string)$db->error());
				if ($err !== '' && $err !== '[0]') {
					return '（' . $err . '）';
				}
			}
		} catch (\Throwable $e) {
			// 忽略
		}
		return '';
	}
}
