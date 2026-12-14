<?php
/**
 * 核心路由元数据、命名、鉴权与旧响应残留审计实现（R14/P2-3）
 *
 * 由 tools/audit-routes.php 调用；不直接执行。
 */

declare(strict_types=1);

final class RouteAuditCore
{
	public const RESPONSE_TYPES = ['json', 'html', 'text', 'stream', 'file'];
	private const WRITE_METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];
	/** 纯查询且不可改造的存量 POST（行为验证码） */
	private const IDEMPOTENT_EXEMPT = ['POST /v1/public/captcha'];
	/** 登录/注销/SSO 等无需登录态的入口 */
	private const AUTH_NONE = [
		'POST /v1/admin/session',
		'DELETE /v1/admin/session',
		'POST /v1/user/session',
		'DELETE /v1/user/session',
		'GET /v1/user/sso/login',
		'POST /v1/user/sso/login',
		'GET /v1/user/sso/logout',
		'POST /v1/docker/session',
	];
	/** 旧响应写法扫描白名单（A1/A9 冻结文件） */
	private const LEGACY_ALLOWLIST = ['src/Modules/Docker/Open/', 'src/Modules/Plugin/PluginAjax.php'];

	/**
	 * 执行核心路由审计，返回统计与问题列表。
	 *
	 * @return array{core: array<string,mixed>, errors: array<int, array{check: string, message: string}>, warnings: array<int, array{check: string, message: string}>}
	 */
	public static function audit(string $root): array
	{
		$errors = [];
		$warnings = [];
		$routes = \MNBT\Http\Router::routes('core');
		$byScope = [];
		$byResponse = [];
		$nonJson = [];
		$idempotentCount = 0;
		$singularCount = 0;
		$seen = [];
		$pathPattern = '#^/v1/[a-z0-9-]+(?:/[a-z0-9-]+|/\{[A-Za-z_][A-Za-z0-9_]*\})*$#';

		foreach ($routes as $entry) {
			$method = strtoupper((string)($entry['method'] ?? ''));
			$path = (string)($entry['path'] ?? '');
			$label = $method . ' ' . $path;
			$scope = (string)($entry['scope'] ?? '');
			$auth = $entry['auth'] ?? null;
			$response = (string)($entry['response'] ?? '');
			$scopeKey = $scope === '' ? 'none' : $scope;
			$byScope[$scopeKey] = ($byScope[$scopeKey] ?? 0) + 1;
			$byResponse[$response] = ($byResponse[$response] ?? 0) + 1;
			if ($response !== 'json') {
				$nonJson[] = ['method' => $method, 'path' => $path, 'response' => $response];
			}
			if (!empty($entry['idempotent'])) {
				$idempotentCount++;
			}

			// 元数据完整性
			if (!is_string($entry['summary'] ?? null) || trim((string)$entry['summary']) === '') {
				$errors[] = ['check' => 'metadata', 'message' => $label . ' 缺少非空 summary'];
			}
			if (!in_array($response, self::RESPONSE_TYPES, true)) {
				$errors[] = ['check' => 'metadata', 'message' => $label . ' response 非合法类型：' . $response];
			}
			$tags = $entry['tags'] ?? null;
			if (!is_array($tags) || $tags === []) {
				$errors[] = ['check' => 'metadata', 'message' => $label . ' 缺少非空 tags'];
			} else {
				foreach ($tags as $tag) {
					if (!is_string($tag) || trim($tag) === '') {
						$errors[] = ['check' => 'metadata', 'message' => $label . ' tags 含非法元素'];
						break;
					}
				}
			}
			$errCodes = $entry['errors'] ?? null;
			if (!is_array($errCodes)) {
				$errors[] = ['check' => 'metadata', 'message' => $label . ' errors 必须为数组'];
			} else {
				foreach ($errCodes as $code) {
					if (!is_int($code)) {
						$errors[] = ['check' => 'metadata', 'message' => $label . ' errors 含非整数码值：' . (string)$code];
						break;
					}
				}
			}
			if (!is_bool($entry['idempotent'] ?? null)) {
				$errors[] = ['check' => 'metadata', 'message' => $label . ' idempotent 必须为布尔值'];
			} elseif (in_array($method, self::WRITE_METHODS, true) && empty($entry['idempotent']) && !in_array($label, self::IDEMPOTENT_EXEMPT, true)) {
				$errors[] = ['check' => 'idempotent', 'message' => $label . ' 写路由未声明 idempotent=true'];
			}

			// 重复注册（仅核心路由；插件路由按 A9 允许跨插件同路径）
			$key = $method . ' ' . $path;
			if (isset($seen[$key])) {
				$errors[] = ['check' => 'duplicate', 'message' => $label . ' 重复注册'];
			}
			$seen[$key] = true;

			// 路径命名与 scope 对应（PRD §4.10）
			if (!preg_match($pathPattern, $path)) {
				$errors[] = ['check' => 'path', 'message' => $label . ' 路径不符合 /v1/{scope}/{resource} kebab-case 规范'];
			}
			$segments = explode('/', ltrim($path, '/'));
			if (($segments[1] ?? '') !== $scope) {
				$errors[] = ['check' => 'scope', 'message' => $label . ' 路径首段与 scope（' . $scope . '）不一致'];
			}
			$resource = $segments[2] ?? '';
			if ($resource !== '' && $resource[0] !== '{' && !str_ends_with($resource, 's')) {
				$singularCount++;
			}

			// scope 与 auth 组合
			if (in_array($label, self::AUTH_NONE, true)) {
				if ($auth !== 'none') {
					$errors[] = ['check' => 'auth', 'message' => $label . ' 应为 auth=none'];
				}
			} elseif (in_array($scope, ['admin', 'user', 'docker'], true)) {
				if ($auth !== $scope) {
					$errors[] = ['check' => 'auth', 'message' => $label . ' 要求 auth=' . $scope];
				}
			} elseif ($scope === 'public') {
				if (!in_array($auth, [null, 'none', 'public'], true)) {
					$errors[] = ['check' => 'auth', 'message' => $label . ' public 路由鉴权声明异常'];
				}
			} elseif ($scope === 'open') {
				if (!in_array($auth, ['open', null, 'none'], true)) {
					$errors[] = ['check' => 'auth', 'message' => $label . ' open 路由鉴权声明异常'];
				}
			} elseif ($scope === 'ext') {
				if (!in_array($auth, ['ext', null, 'none'], true)) {
					$errors[] = ['check' => 'auth', 'message' => $label . ' ext 路由鉴权声明异常'];
				}
			} else {
				$errors[] = ['check' => 'scope', 'message' => $label . ' 未知 scope：' . ($scope === '' ? '(空)' : $scope)];
			}

			// 核心路由不得使用 ?gn=
			if (str_contains($path, '?gn=')) {
				$errors[] = ['check' => 'gn', 'message' => $label . ' 路径使用了 ?gn='];
			}
		}
		ksort($byScope, SORT_STRING);
		ksort($byResponse, SORT_STRING);
		if ($singularCount > 0) {
			$warnings[] = ['check' => 'path', 'message' => '存量路径提示：' . $singularCount . ' 条路由首资源段非复数（PRD §4.10 建议复数 kebab-case，新增路径请遵循）'];
		}

		// 核心路由源码不得出现 ?gn=
		$rootNorm = rtrim(str_replace('\\', '/', $root), '/');
		$routeFiles = glob($root . '/src/Modules/*/routes.php') ?: [];
		$routeFiles[] = $root . '/src/Http/routes.php';
		foreach ($routeFiles as $file) {
			$rel = ltrim(substr(str_replace('\\', '/', $file), strlen($rootNorm)), '/');
			foreach (file($file) ?: [] as $i => $line) {
				$trim = ltrim($line);
				if ($trim === '' || $trim[0] === '*' || $trim[0] === '#' || str_starts_with($trim, '//')) {
					continue;
				}
				if (str_contains($line, '?gn=')) {
					$errors[] = ['check' => 'gn', 'message' => $rel . ':' . ($i + 1) . ' 源码出现 ?gn='];
				}
			}
		}

		// src/Modules 旧响应写法扫描（A1/A9 白名单除外）
		$legacyPattern = '/json_exit\s*\(|mnbt_json_encode\s*\(|exit\s*\(\s*json_encode\s*\(|[\'"]code[\'"]\s*(?:=>|:)\s*[\'"]/';
		$modulesDir = $root . '/src/Modules';
		if (!is_dir($modulesDir)) {
			$errors[] = ['check' => 'legacy-response', 'message' => '缺少目录 src/Modules'];
		} else {
			$it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($modulesDir, \FilesystemIterator::SKIP_DOTS));
			foreach ($it as $file) {
				/** @var \SplFileInfo $file */
				if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') {
					continue;
				}
				$rel = ltrim(substr(str_replace('\\', '/', $file->getPathname()), strlen($rootNorm)), '/');
				if (self::legacyAllowlisted($rel)) {
					continue;
				}
				foreach (file($file->getPathname()) ?: [] as $i => $line) {
					$trim = ltrim($line);
					if ($trim === '' || $trim[0] === '*' || $trim[0] === '#' || str_starts_with($trim, '//')) {
						continue;
					}
					if (preg_match($legacyPattern, $line)) {
						$errors[] = ['check' => 'legacy-response', 'message' => $rel . ':' . ($i + 1) . ' 残留旧响应写法'];
					}
				}
			}
		}

		return [
			'core' => [
				'total' => count($routes),
				'by_scope' => $byScope,
				'by_response' => $byResponse,
				'idempotent' => $idempotentCount,
				'non_json' => $nonJson,
			],
			'errors' => $errors,
			'warnings' => $warnings,
		];
	}

	/**
	 * 是否命中旧响应写法扫描白名单。
	 */
	private static function legacyAllowlisted(string $rel): bool
	{
		foreach (self::LEGACY_ALLOWLIST as $allowed) {
			if (str_ends_with($allowed, '/')) {
				if (str_starts_with($rel, $allowed)) {
					return true;
				}
			} elseif ($rel === $allowed) {
				return true;
			}
		}
		return false;
	}
}
