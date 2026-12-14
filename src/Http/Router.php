<?php

namespace MNBT\Http;

/**
 * 路由表与核心分发（R5/S8）
 *
 * 路由表是唯一事实来源：插件路由（mnbt_register_route）与核心路由（Router::add）
 * 都登记在这里，按 priority 升序匹配；执行语义由各自的通道决定。
 *  - channel=plugin：沿用插件引擎的 HTML/鉴权/CSRF 行为（由 mnbt_plugin_dispatch_route 执行）
 *  - channel=core：统一 JSON 包络，异常也输出 JSON（由 Router::dispatch 执行）
 */
final class Router
{
	/** 核心路由可声明的响应类型；未知值按 json 处理 */
	private const RESPONSE_TYPES = ['json', 'html', 'text', 'stream', 'file'];

	/** @var array<int, array<int, array<string,mixed>>> priority => routes */
	private static array $routes = [];

	/** @var callable|null */
	private static $authResolver = null;

	/**
	 * 注册核心路由。
	 *
	 * 元数据（文档生成与后续幂等键任务消费）：
	 *  - summary?: string 摘要，默认 ''
	 *  - response?: string 响应类型 json|html|text|stream|file，默认 json，未知值按 json
	 *  - tags?: array 标签，默认 []
	 *  - errors?: array 可能返回的错误码列表，默认 []
	 *  - idempotent?: bool 是否支持幂等键，默认 false
	 *
	 * @param array{priority?:int,channel?:string,scope?:string,auth?:mixed,csrf_exempt?:bool,plugin?:string,summary?:string,response?:string,tags?:array,errors?:array,idempotent?:bool} $options
	 */
	public static function add(string $method, string $path, callable $handler, array $options = []): bool
	{
		return self::register($method, $path, $handler, [
			'priority' => (int)($options['priority'] ?? 10),
			'channel' => (string)($options['channel'] ?? 'core'),
			'scope' => isset($options['scope']) ? (string)$options['scope'] : null,
			'auth' => $options['auth'] ?? null,
			'csrf_exempt' => (bool)($options['csrf_exempt'] ?? false),
			'plugin' => (string)($options['plugin'] ?? ''),
			'summary' => (string)($options['summary'] ?? ''),
			'response' => self::normalizeResponse($options['response'] ?? 'json'),
			'tags' => self::normalizeList($options['tags'] ?? []),
			'errors' => self::normalizeList($options['errors'] ?? []),
			'idempotent' => (bool)($options['idempotent'] ?? false),
		]);
	}

	/**
	 * 注册插件路由（供 mnbt_register_route 委托，保持 A9 契约不变）。
	 *
	 * 插件路由的 response 固定为 plugin（沿用插件旧执行语义，由 mnbt_plugin_dispatch_route 执行），
	 * 其余元数据取默认值。
	 *
	 * @param mixed $auth null/'none'/'admin'/'user'/callable
	 */
	public static function registerPluginRoute(string $method, string $path, callable $handler, int $priority, string $plugin, $auth = null, bool $csrfExempt = false): bool
	{
		return self::register($method, $path, $handler, [
			'priority' => $priority,
			'channel' => 'plugin',
			'scope' => null,
			'auth' => $auth,
			'csrf_exempt' => $csrfExempt,
			'plugin' => $plugin,
			'summary' => '',
			'response' => 'plugin',
			'tags' => [],
			'errors' => [],
			'idempotent' => false,
		]);
	}

	/**
	 * 按注册顺序返回路由（priority 升序）。
	 *
	 * @return array<int, array<string,mixed>>
	 */
	public static function routes(?string $channel = null): array
	{
		$buckets = self::$routes;
		ksort($buckets, SORT_NUMERIC);
		$out = [];
		foreach ($buckets as $list) {
			foreach ($list as $entry) {
				if ($channel !== null && $entry['channel'] !== $channel) {
					continue;
				}
				$out[] = $entry;
			}
		}
		return $out;
	}

	/**
	 * 匹配单条路由（自检与文档生成用）。
	 *
	 * @return array{route:array<string,mixed>,params:array<string,string>}|null
	 */
	public static function match(string $method, string $path, ?string $channel = 'core'): ?array
	{
		$method = strtoupper($method);
		$path = self::normalizePath($path);
		foreach (self::routes($channel) as $entry) {
			if ($entry['method'] !== '*' && $entry['method'] !== $method) {
				continue;
			}
			if (!preg_match($entry['regex'], $path, $matches)) {
				continue;
			}
			array_shift($matches);
			$params = [];
			foreach ($entry['params'] as $i => $name) {
				$params[$name] = $matches[$i] ?? '';
			}
			return ['route' => $entry, 'params' => $params];
		}
		return null;
	}

	/**
	 * 分发核心路由；返回 true 表示已处理（调用方应终止请求）。
	 */
	public static function dispatch(?Request $request = null): bool
	{
		$request = $request ?? Request::current();
		foreach (self::routes('core') as $entry) {
			if ($entry['method'] !== '*' && $entry['method'] !== $request->method()) {
				continue;
			}
			if (!preg_match($entry['regex'], $request->path(), $matches)) {
				continue;
			}
			array_shift($matches);
			$params = [];
			foreach ($entry['params'] as $i => $name) {
				$params[$name] = $matches[$i] ?? '';
			}
			self::authorize($entry['auth'], $request);
			self::validateCsrf($entry['csrf_exempt']);
			$ctx = [
				'path' => $request->path(),
				'method' => $request->method(),
				'base' => $request->basePath(),
				'route' => $entry['path'],
				'scope' => $entry['scope'],
				'request' => $request,
			];
			$responseType = (string)($entry['response'] ?? 'json');
			// 写操作幂等键（R13/P2-4）：仅对 json 且 idempotent=true 的写路由生效
			$idem = ['status' => Idempotency::STATUS_NONE];
			if ($responseType === 'json' && !empty($entry['idempotent']) && Idempotency::supportsMethod($request->method())) {
				$idemScope = $entry['scope'] !== null ? (string)$entry['scope'] : ScopeGateway::current();
				$idem = Idempotency::begin($idemScope, $request->method(), $request->path(), $request);
				if ($idem['status'] === Idempotency::STATUS_ERROR) {
					$idem['response']->send();
					return true;
				}
				if ($idem['status'] === Idempotency::STATUS_REPLAY) {
					return true;
				}
			}
			try {
				$result = call_user_func($entry['handler'], $params, $ctx);
			} catch (\Throwable $e) {
				error_log('[MNBT router] ' . $request->method() . ' ' . $request->path() . ': ' . $e->getMessage());
				if ($responseType === 'json') {
					Response::fail(ErrorCode::SERVER_ERROR)->send();
				} else {
					if (!headers_sent()) {
						http_response_code(500);
						header('Content-Type: text/plain; charset=UTF-8');
					}
					echo 'Internal Server Error';
				}
				return true;
			}
			if ($result instanceof Response) {
				self::storeIdempotency($idem, $result);
				$result->send();
				return true;
			}
			if ($result === false) {
				continue;
			}
			if ($responseType === 'json') {
				if (is_array($result)) {
					$response = Response::ok($result);
					self::storeIdempotency($idem, $response);
					$response->send();
					return true;
				}
				if (is_string($result) && $result !== '') {
					if (!headers_sent()) {
						header('Content-Type: text/html; charset=UTF-8');
					}
					echo $result;
					return true;
				}
				// null / true：回调已自行输出
				return true;
			}
			// 非 json 通道：不套统一 JSON 包络；file/stream 由 handler 自行输出头与内容
			if ($responseType === 'stream' || $responseType === 'file') {
				if (is_string($result) || is_int($result) || is_float($result)) {
					$out = (string)$result;
					if ($out !== '') {
						echo $out;
					}
					return true;
				}
				return true;
			}
			// html / text：按声明输出对应 Content-Type，内容原样输出不包络
			$contentType = $responseType === 'html' ? 'text/html; charset=UTF-8' : 'text/plain; charset=UTF-8';
			if (is_array($result)) {
				$out = json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
				$result = $out === false ? '' : $out;
			}
			if (is_string($result) || is_int($result) || is_float($result)) {
				if (!headers_sent()) {
					header('Content-Type: ' . $contentType);
				}
				$out = (string)$result;
				if ($out !== '') {
					echo $out;
				}
				return true;
			}
			// null / true：回调已自行输出
			return true;
		}
		return false;
	}

	/** 覆盖鉴权执行器（默认交给 ScopeGateway，缺失时回退插件引擎函数） */
	public static function setAuthResolver(callable $resolver): void
	{
		self::$authResolver = $resolver;
	}

	/**
	 * 首次执行完成后写入幂等记录（仅 STATUS_NEW 且最终为 Response 时；5xx 由 Idempotency 内部忽略）。
	 *
	 * @param array<string,mixed> $idem
	 */
	private static function storeIdempotency(array $idem, Response $response): void
	{
		if (($idem['status'] ?? '') !== Idempotency::STATUS_NEW) {
			return;
		}
		$context = $idem['context'] ?? null;
		if (is_array($context)) {
			Idempotency::store($context, $response);
		}
	}

	/** 是否版本化 API 路径（/v1 或 /v1/...），用于未命中时返回 JSON 404 而不是页面跳转 */
	public static function isApiPath(string $path): bool
	{
		return $path === '/v1' || str_starts_with($path, '/v1/');
	}

	private static function authorize($auth, Request $request): void
	{
		if ($auth === null || $auth === '' || $auth === 'none') {
			return;
		}
		if (self::$authResolver !== null) {
			call_user_func(self::$authResolver, $auth, $request);
			return;
		}
		if (class_exists(ScopeGateway::class)) {
			ScopeGateway::authorize($auth, $request);
			return;
		}
		if (function_exists('mnbt_plugin_auth_check')) {
			if (!mnbt_plugin_auth_check($auth)) {
				mnbt_plugin_auth_fail($auth);
			}
			return;
		}
		if (is_callable($auth) && !call_user_func($auth)) {
			throw new \RuntimeException('无访问权限');
		}
	}

	/**
	 * 核心路由 CSRF 校验：失败输出统一 JSON 包络（FORBIDDEN=1100 / HTTP 403）。
	 *
	 * 不做退出式调用 mnbt_csrf_validate_request()，避免 src/Kernel/Functions.php 的 mnbt_csrf_fail()
	 * 输出旧形状并 exit；插件通道仍由 mnbt_plugin_dispatch_route 走原函数，行为不变。
	 */
	private static function validateCsrf(bool $exempt): void
	{
		if ($exempt) {
			return;
		}
		if (function_exists('mnbt_csrf_enabled') && function_exists('mnbt_csrf_is_safe_method') && function_exists('mnbt_csrf_verify')) {
			if (!mnbt_csrf_enabled() || mnbt_csrf_is_safe_method() || mnbt_csrf_verify()) {
				return;
			}
			error_log(sprintf(
				'[MNBT CSRF] router reject path=%s method=%s ip=%s',
				$_SERVER['REQUEST_URI'] ?? '',
				$_SERVER['REQUEST_METHOD'] ?? '',
				$_SERVER['REMOTE_ADDR'] ?? ''
			));
			Response::fail(ErrorCode::FORBIDDEN, 'CSRF 验证失败，请刷新页面后重试')->send();
			exit;
		}
		if (function_exists('mnbt_csrf_validate_request')) {
			mnbt_csrf_validate_request();
		}
	}

	/**
	 * @param array{priority:int,channel:string,scope:?string,auth:mixed,csrf_exempt:bool,plugin:string,summary:string,response:string,tags:array,errors:array,idempotent:bool} $options
	 */
	private static function register(string $method, string $path, callable $handler, array $options): bool
	{
		$method = strtoupper(trim($method));
		if ($method === '') {
			$method = '*';
		}
		$path = self::normalizePath($path);
		$paramNames = [];
		$regex = preg_replace_callback('/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/', function ($m) use (&$paramNames) {
			$paramNames[] = $m[1];
			return '([^/]+)';
		}, $path);
		$regex = '#^' . $regex . '/?$#';
		$priority = (int)$options['priority'];
		self::$routes[$priority][] = [
			'method' => $method,
			'path' => $path,
			'regex' => $regex,
			'params' => $paramNames,
			'handler' => $handler,
			'priority' => $priority,
			'channel' => $options['channel'],
			'scope' => $options['scope'],
			'plugin' => $options['plugin'],
			'auth' => $options['auth'],
			'csrf_exempt' => $options['csrf_exempt'],
			'summary' => (string)($options['summary'] ?? ''),
			'response' => (string)($options['response'] ?? 'json'),
			'tags' => is_array($options['tags'] ?? null) ? array_values($options['tags']) : [],
			'errors' => is_array($options['errors'] ?? null) ? array_values($options['errors']) : [],
			'idempotent' => (bool)($options['idempotent'] ?? false),
		];
		return true;
	}

	/** 响应类型归一：未知值按 json（插件路由的 plugin 由 registerPluginRoute 显式写入，不经过此函数） */
	private static function normalizeResponse($response): string
	{
		if (!is_string($response)) {
			return 'json';
		}
		$response = strtolower(trim($response));
		return in_array($response, self::RESPONSE_TYPES, true) ? $response : 'json';
	}

	/** @return array<int,mixed> */
	private static function normalizeList($value): array
	{
		return is_array($value) ? array_values($value) : [];
	}

	private static function normalizePath(string $path): string
	{
		if ($path === '' || $path[0] !== '/') {
			return '/' . $path;
		}
		return $path;
	}
}
