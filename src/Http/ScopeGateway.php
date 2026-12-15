<?php

namespace MNBT\Http;

use MNBT\Security\CurrentUser;

/**
 * Scope 网关与基址注入（R21）
 *
 * 五类通道（admin / user / docker / open / mobile，另含 Q9 的 ext）只在这里判定一次：
 * 路由只声明 scope 或 auth 要求，不自己实现鉴权与基址计算。
 * 基址不再依赖 SCRIPT_NAME：以项目物理根与 DOCUMENT_ROOT 的关系为准，
 * 因此 index.php?_r=/v1/... 与子目录部署都能得到同一套绝对地址。
 */
final class ScopeGateway
{
	public const ADMIN = 'admin';
	public const USER = 'user';
	public const DOCKER = 'docker';
	public const OPEN = 'open';
	public const EXT = 'ext';
	public const MOBILE = 'mobile';
	public const PUBLIC_SCOPE = 'public';

	/** @var array<string, callable> open / mobile 等通道的鉴权实现，由各自入口适配层登记 */
	private static array $resolvers = [];

	/** open 通道是否已登记默认密钥签名解析器（OpenAuth） */
	private static bool $openDefaultRegistered = false;

	/** 登记通道鉴权实现（open 走密钥签名、mobile 走 Bearer 令牌，均在后续阶段接入） */
	public static function register(string $scope, callable $resolver): void
	{
		self::$resolvers[$scope] = $resolver;
	}

	/** open 通道默认解析器：密钥签名（OpenAuth），已显式 register('open', ...) 时尊重外部实现 */
	private static function ensureDefaultResolvers(): void
	{
		if (self::$openDefaultRegistered || isset(self::$resolvers[self::OPEN])) {
			return;
		}
		if (class_exists(OpenAuth::class)) {
			self::$resolvers[self::OPEN] = static fn (Request $request): bool => OpenAuth::verify($request);
			self::$openDefaultRegistered = true;
		}
	}

	/** 当前请求所属 scope */
	public static function current(): string
	{
		return self::fromPath(Request::current()->path());
	}

	/** 由路径推断 scope：/v1/{scope}/...、/app/v1、/admin|/user|/docker 均在此收敛 */
	public static function fromPath(string $path): string
	{
		$path = '/' . ltrim($path, '/');
		if ($path === '/app/v1' || str_starts_with($path, '/app/v1/')) {
			return self::MOBILE;
		}
		if (preg_match('#^/v1/([a-z]+)(?:/|$)#', $path, $m)) {
			return in_array($m[1], [self::ADMIN, self::USER, self::DOCKER, self::OPEN, self::EXT, self::PUBLIC_SCOPE], true)
				? $m[1]
				: self::PUBLIC_SCOPE;
		}
		if (preg_match('#^/(admin|user|docker)(?:/|$)#', $path, $m)) {
			if ($m[1] === 'admin') {
				return self::ADMIN;
			}
			return $m[1] === 'user' ? self::USER : self::DOCKER;
		}
		return self::PUBLIC_SCOPE;
	}

	/**
	 * 判定鉴权要求是否满足。
	 *
	 * @param mixed $auth null/'none'/'public'/'admin'/'user'/'docker'/'open'/'mobile'/callable
	 */
	public static function check($auth, ?Request $request = null): bool
	{
		if ($auth === null || $auth === '' || $auth === 'none' || $auth === self::PUBLIC_SCOPE) {
			return true;
		}
		if ($auth === self::ADMIN) {
			return CurrentUser::isAdmin();
		}
		if ($auth === self::USER) {
			return CurrentUser::isUser();
		}
		if ($auth === self::DOCKER) {
			return function_exists('docker_auth_current') && docker_auth_current() !== null;
		}
		self::ensureDefaultResolvers();
		if (is_string($auth) && isset(self::$resolvers[$auth])) {
			return (bool)call_user_func(self::$resolvers[$auth], $request ?? Request::current());
		}
		if (is_callable($auth)) {
			return (bool)call_user_func($auth, $request ?? Request::current());
		}
		return false;
	}

	/**
	 * 鉴权断言：失败即响应并终止请求。
	 *
	 * 新通道输出统一 JSON 包络；旧页面通道沿用插件引擎的失败行为（跳转/提示），
	 * 避免在阶段 1 改变既有页面体验。
	 */
	public static function authorize($auth, ?Request $request = null): void
	{
		$request = $request ?? Request::current();
		// open 通道：区分「缺少认证信息 1000」与「签名/权限失败 1100」，仍输出统一包络
		if ($auth === self::OPEN && class_exists(OpenAuth::class)) {
			self::ensureDefaultResolvers();
			if (self::$openDefaultRegistered) {
				$failure = OpenAuth::failure($request);
				if ($failure === null) {
					return;
				}
				Response::fail($failure['code'], $failure['message'])->send();
				exit;
			}
		}
		if (self::check($auth, $request)) {
			return;
		}
		$isApi = str_starts_with($request->path(), '/v1/') || $request->path() === '/v1';
		if ($isApi || $request->wantsJson()) {
			Response::fail(ErrorCode::UNAUTHENTICATED)->send();
			exit;
		}
		if (function_exists('mnbt_plugin_auth_fail')) {
			mnbt_plugin_auth_fail($auth);
		}
		Response::fail(ErrorCode::UNAUTHENTICATED)->send();
		exit;
	}

	/** 站点根相对路径：根目录部署为空串，子目录部署为 /sub */
	public static function sitePath(): string
	{
		$base = self::computeBase($_SERVER, self::projectRoot());
		return $base['path'];
	}

	/** 站点根绝对地址，始终以 / 结尾 */
	public static function siteUrl(): string
	{
		$base = self::computeBase($_SERVER, self::projectRoot());
		return $base['url'];
	}

	public static function installUrl(): string
	{
		$base = self::computeBase($_SERVER, self::projectRoot());
		return $base['install_url'];
	}

	/**
	 * 通道基址：base_url() 返回站点根，base_url('admin') 返回内部 SPA 用的 _r 形态基址。
	 * SPA 默认走 index.php?_r=/v1/{scope}，无需 Web 服务器 rewrite。
	 */
	public static function baseUrl(string $scope = ''): string
	{
		$root = rtrim(self::siteUrl(), '/');
		$scope = strtolower(trim($scope));
		if ($scope === '') {
			return $root . '/';
		}
		return $root . '/index.php?_r=/v1/' . $scope;
	}

	/**
	 * 浏览器端同源基址（仅路径，不含 scheme/host/port）。
	 * 反向代理改写 Host 时可能丢弃外部端口，绝对基址会把浏览器请求打到别的端口/站点；
	 * 页面注入给前端的基址一律用这里的结果，由浏览器按当前 origin 解析。
	 */
	public static function basePathUrl(string $scope = ''): string
	{
		$root = self::sitePath();
		$scope = strtolower(trim($scope));
		if ($scope === '') {
			return $root . '/';
		}
		return $root . '/index.php?_r=/v1/' . $scope;
	}

	/**
	 * 计算基址：优先用 DOCUMENT_ROOT 与项目物理根推导，推导不出时回退到入口目录。
	 *
	 * @param array<string,mixed> $server
	 * @return array{path:string,url:string,web_root:string,install_url:string}
	 */
	public static function computeBase(array $server, string $projectRoot, ?string $documentRoot = null): array
	{
		$normalize = static function (string $path): string {
			$path = rtrim(str_replace('\\', '/', $path), '/');
			return $path === '.' ? '' : $path;
		};
		$resolve = static function (string $path) use ($normalize): string {
			if ($path === '') {
				return '';
			}
			$real = realpath($path);
			return $normalize($real !== false ? $real : $path);
		};

		$projectFs = $resolve($projectRoot);
		$docRoot = $documentRoot !== null
			? $normalize($documentRoot)
			: $resolve((string)($server['DOCUMENT_ROOT'] ?? ''));

		$webRoot = null;
		if ($docRoot !== '' && $projectFs !== '' && strpos($projectFs, $docRoot) === 0) {
			$webRoot = $normalize(substr($projectFs, strlen($docRoot)));
			$webRoot = $webRoot === '' ? '/' : $webRoot . '/';
		}
		if ($webRoot === null) {
			$scriptName = str_replace('\\', '/', (string)($server['SCRIPT_NAME'] ?? ''));
			$entryDir = $normalize(dirname($scriptName));
			$webRoot = $entryDir === '' ? '/' : $entryDir . '/';
		}

		$host = (string)($server['HTTP_HOST'] ?? '');
		if ($host === '') {
			$host = 'localhost';
		}
		$url = self::detectScheme($server) . $host . $webRoot;

		return [
			'path' => $webRoot === '/' ? '' : rtrim($webRoot, '/'),
			'url' => $url,
			'web_root' => $webRoot,
			'install_url' => rtrim($url, '/') . '/install',
		];
	}

	private static function projectRoot(): string
	{
		return defined('ROOT') ? (string)ROOT : dirname(__DIR__, 2);
	}

	/** @param array<string,mixed> $server */
	private static function detectScheme(array $server): string
	{
		$https = strtolower((string)($server['HTTPS'] ?? ''));
		if ($https !== '' && $https !== 'off' && $https !== '0') {
			return 'https://';
		}
		if ((int)($server['SERVER_PORT'] ?? 0) === 443) {
			return 'https://';
		}
		if (strtolower((string)($server['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https') {
			return 'https://';
		}
		return 'http://';
	}
}
