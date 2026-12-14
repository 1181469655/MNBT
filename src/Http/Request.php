<?php

namespace MNBT\Http;

/**
 * 请求对象（R5/R6）
 *
 * 统一承载方法、路径、查询参数、请求体与请求 ID，替代入口与控制器里散落的
 * $_SERVER / $_GET / $_POST 直接读取。路径解析规则与 mnbt_plugin_request_info()
 * 完全一致：支持 index.php?_r=/path 形态与子目录部署。
 */
final class Request
{
	private static ?self $current = null;

	private string $method;
	private string $path;
	private string $basePath;
	/** @var array<string,mixed> */
	private array $server;
	/** @var array<string,mixed> */
	private array $query;
	/** @var array<string,mixed> */
	private array $post;
	/** @var array<string,mixed> */
	private array $cookies;
	private ?string $rawBody;
	/** @var array<string,mixed>|null */
	private ?array $jsonBody = null;
	private ?string $requestId = null;

	/**
	 * @param array<string,mixed> $server
	 * @param array<string,mixed> $query
	 * @param array<string,mixed> $post
	 * @param array<string,mixed> $cookies
	 */
	public function __construct(array $server, array $query = [], array $post = [], array $cookies = [], ?string $rawBody = null)
	{
		$this->server = $server;
		$this->query = $query;
		$this->post = $post;
		$this->cookies = $cookies;
		$this->rawBody = $rawBody;
		$this->method = strtoupper((string)($server['REQUEST_METHOD'] ?? 'GET'));
		[$this->path, $this->basePath] = self::resolvePath($server, $query);
	}

	/** 当前请求（同一次请求内复用同一实例） */
	public static function current(): self
	{
		if (self::$current === null) {
			self::$current = new self($_SERVER, $_GET, $_POST, $_COOKIE);
		}
		return self::$current;
	}

	/**
	 * 在内部子请求期间临时切换 current 请求，结束后恢复原值。
	 * 仅用于进程内直接调用控制器（如插件桥接），不改变外部请求解析语义。
	 */
	public static function withCurrent(self $request, callable $callback): mixed
	{
		$previous = self::$current;
		self::$current = $request;
		try {
			return $callback();
		} finally {
			self::$current = $previous;
		}
	}

	public function method(): string
	{
		return $this->method;
	}

	/** 规范化后的请求路径，始终以 / 开头 */
	public function path(): string
	{
		return $this->path;
	}

	/** 站点根相对基址：根目录部署为空串，子目录部署为 /sub */
	public function basePath(): string
	{
		return $this->basePath;
	}

	/**
	 * 全部查询参数（原始数组，供幂等指纹等做规范化后参与比对）。
	 *
	 * @return array<string,mixed>
	 */
	public function query(): array
	{
		return $this->query;
	}

	public function header(string $name): ?string
	{
		$normalized = strtoupper(str_replace('-', '_', $name));
		$keys = ['HTTP_' . $normalized];
		// Content-Type / Content-Length 在 CGI 下不带 HTTP_ 前缀
		if ($normalized === 'CONTENT_TYPE' || $normalized === 'CONTENT_LENGTH') {
			$keys[] = $normalized;
		}
		foreach ($keys as $key) {
			$value = $this->server[$key] ?? null;
			if (is_string($value) && $value !== '') {
				return $value;
			}
		}
		return null;
	}

	public function cookie(string $name): ?string
	{
		$value = $this->cookies[$name] ?? null;
		return is_string($value) ? $value : null;
	}

	/** 读取入参：POST → JSON → 查询串 */
	public function input(string $key, mixed $default = null): mixed
	{
		if (array_key_exists($key, $this->post)) {
			return $this->post[$key];
		}
		$json = $this->json();
		if (array_key_exists($key, $json)) {
			return $json[$key];
		}
		return array_key_exists($key, $this->query) ? $this->query[$key] : $default;
	}

	/**
	 * JSON 请求体（非 JSON 请求返回空数组）。
	 *
	 * @return array<string,mixed>
	 */
	public function json(): array
	{
		if ($this->jsonBody !== null) {
			return $this->jsonBody;
		}
		$this->jsonBody = [];
		if (!$this->isJson()) {
			return $this->jsonBody;
		}
		$decoded = json_decode($this->rawBody(), true);
		if (is_array($decoded)) {
			$this->jsonBody = $decoded;
		}
		return $this->jsonBody;
	}

	public function rawBody(): string
	{
		if ($this->rawBody === null) {
			$body = @file_get_contents('php://input');
			$this->rawBody = is_string($body) ? $body : '';
		}
		return $this->rawBody;
	}

	public function isJson(): bool
	{
		$type = strtolower((string)$this->header('Content-Type'));
		return str_contains($type, 'application/json');
	}

	/** 调用方是否期望 JSON 响应（JSON 请求、Accept 或 AJAX） */
	public function wantsJson(): bool
	{
		if ($this->isJson()) {
			return true;
		}
		$accept = strtolower((string)$this->header('Accept'));
		if (str_contains($accept, 'application/json')) {
			return true;
		}
		return strtolower((string)$this->header('X-Requested-With')) === 'xmlhttprequest';
	}

	public function ip(): string
	{
		$ip = $this->server['REMOTE_ADDR'] ?? '';
		return is_string($ip) && $ip !== '' ? $ip : '127.0.0.1';
	}

	/** 请求 ID：优先透传 X-Request-Id，否则本请求生成，用于响应 meta 与日志关联 */
	public function requestId(): string
	{
		if ($this->requestId !== null) {
			return $this->requestId;
		}
		$incoming = (string)$this->header('X-Request-Id');
		if (preg_match('/^[A-Za-z0-9._-]{8,64}$/', $incoming)) {
			$this->requestId = $incoming;
			return $this->requestId;
		}
		try {
			$this->requestId = 'req_' . bin2hex(random_bytes(8));
		} catch (\Throwable $e) {
			$this->requestId = 'req_' . substr(hash('sha256', uniqid('', true)), 0, 16);
		}
		return $this->requestId;
	}

	/**
	 * 解析路径与基址。
	 *
	 * @param array<string,mixed> $server
	 * @param array<string,mixed> $query
	 * @return array{0:string,1:string}
	 */
	private static function resolvePath(array $server, array $query): array
	{
		$scriptName = isset($server['SCRIPT_NAME']) ? str_replace('\\', '/', (string)$server['SCRIPT_NAME']) : '';
		$basePath = rtrim(str_replace('\\', '/', dirname($scriptName)), '/');
		if ($basePath === '.' || $basePath === '/') {
			$basePath = '';
		}
		// 兼容无需 rewrite 的 index.php?_r=/path 形态
		if (isset($query['_r']) && is_string($query['_r']) && $query['_r'] !== '') {
			$path = $query['_r'];
		} else {
			$uri = isset($server['REQUEST_URI']) ? (string)$server['REQUEST_URI'] : '';
			$path = parse_url($uri, PHP_URL_PATH) ?: '';
			if ($basePath !== '' && strpos($path, $basePath) === 0) {
				$path = substr($path, strlen($basePath));
			}
		}
		if ($path === '' || $path === false) {
			$path = '/';
		}
		if ($path[0] !== '/') {
			$path = '/' . $path;
		}
		return [$path, $basePath];
	}
}
