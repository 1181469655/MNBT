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
	/** @var array<int, array<int, array<string,mixed>>> priority => routes */
	private static array $routes = [];

	/** @var callable|null */
	private static $authResolver = null;

	/**
	 * 注册核心路由。
	 *
	 * @param array{priority?:int,channel?:string,scope?:string,auth?:mixed,csrf_exempt?:bool,plugin?:string} $options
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
		]);
	}

	/**
	 * 注册插件路由（供 mnbt_register_route 委托，保持 A9 契约不变）。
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
			try {
				$result = call_user_func($entry['handler'], $params, $ctx);
			} catch (\Throwable $e) {
				error_log('[MNBT router] ' . $request->method() . ' ' . $request->path() . ': ' . $e->getMessage());
				Response::fail(ErrorCode::SERVER_ERROR)->send();
				return true;
			}
			if ($result instanceof Response) {
				$result->send();
				return true;
			}
			if (is_array($result)) {
				Response::ok($result)->send();
				return true;
			}
			if (is_string($result) && $result !== '') {
				if (!headers_sent()) {
					header('Content-Type: text/html; charset=UTF-8');
				}
				echo $result;
				return true;
			}
			if ($result === false) {
				continue;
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

	private static function validateCsrf(bool $exempt): void
	{
		if ($exempt) {
			return;
		}
		if (function_exists('mnbt_csrf_validate_request')) {
			mnbt_csrf_validate_request();
		}
	}

	/**
	 * @param array{priority:int,channel:string,scope:?string,auth:mixed,csrf_exempt:bool,plugin:string} $options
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
		];
		return true;
	}

	private static function normalizePath(string $path): string
	{
		if ($path === '' || $path[0] !== '/') {
			return '/' . $path;
		}
		return $path;
	}
}
