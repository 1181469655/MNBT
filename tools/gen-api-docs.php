<?php
/**
 * API 文档生成器（R17/P2-5）
 *
 * 用法（需 PHP >= 8.2）：
 *   php tools/gen-api-docs.php            生成 docs/api/generated/overview.md 与 routes.md
 *   php tools/gen-api-docs.php --check    只检查不写文件：文档与路由表一致且 100% 覆盖
 *   php tools/gen-api-docs.php --stdout   输出到标准输出（不写文件）
 *
 * 退出码：0=成功/一致，1=元数据不完整或文档不一致/缺失，2=参数错误。
 *
 * 输入：定义 IN_CRONLITE 后加载 autoload、src/Http/routes.php 与 src/Modules/routes.php，
 * 读取 \MNBT\Http\Router::routes(null)（核心路由唯一事实来源，不含 A9 插件路由）。
 * 输出确定性排序（scope → path → method），无时间戳，可重复生成无 diff。
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
	exit("仅限 CLI 运行\n");
}

$root = dirname(__DIR__);
if (!defined('IN_CRONLITE')) {
	define('IN_CRONLITE', true);
}

require_once $root . '/mail/vendor/autoload.php';
require_once $root . '/src/Http/routes.php';
require_once $root . '/src/Modules/routes.php';
require_once $root . '/tools/lib/ApiDocRenderer.php';
require_once $root . '/tools/lib/ApiDocOverview.php';

$mode = 'write';
foreach (array_slice($argv, 1) as $arg) {
	if ($arg === '--check') {
		$mode = 'check';
	} elseif ($arg === '--stdout') {
		$mode = 'stdout';
	} elseif ($arg === '--help' || $arg === '-h') {
		fwrite(STDOUT, "用法：php tools/gen-api-docs.php [--check|--stdout]\n");
		exit(0);
	} else {
		fwrite(STDERR, "未知参数：{$arg}\n");
		exit(2);
	}
}

$normalized = ApiDocRenderer::normalize(\MNBT\Http\Router::routes(null));
if ($normalized['errors'] !== []) {
	fwrite(STDERR, "路由元数据不完整，无法生成 API 文档：\n");
	foreach ($normalized['errors'] as $message) {
		fwrite(STDERR, '  - ' . $message . "\n");
	}
	exit(1);
}

$routes = $normalized['routes'];
$counts = $normalized['counts'];
$files = [
	'overview.md' => ApiDocOverview::render($routes, $counts),
	'routes.md' => ApiDocRenderer::renderRoutes($routes, $counts),
];
$outDir = $root . '/docs/api/generated';

if ($mode === 'stdout') {
	foreach ($files as $name => $content) {
		fwrite(STDOUT, '<!-- ===== docs/api/generated/' . $name . ' ===== -->' . "\n");
		fwrite(STDOUT, $content);
	}
	exit(0);
}

if ($mode === 'write') {
	if (!is_dir($outDir) && !mkdir($outDir, 0755, true) && !is_dir($outDir)) {
		fwrite(STDERR, "无法创建目录：{$outDir}\n");
		exit(1);
	}
	foreach ($files as $name => $content) {
		$target = $outDir . '/' . $name;
		if (file_put_contents($target, $content) === false) {
			fwrite(STDERR, "写入失败：{$target}\n");
			exit(1);
		}
		fwrite(STDOUT, '已生成 ' . $target . "\n");
	}
	fwrite(STDOUT, sprintf("共 %d 条核心路由（%s）\n", count($routes), ApiDocRenderer::formatScopeCounts($counts)));
	exit(0);
}

// --check：核对文档与路由表一致、100% 覆盖且无多余/过期路由（不写文件）
$expectedKeys = [];
foreach ($routes as $route) {
	$expectedKeys[] = $route['method'] . ' ' . $route['path'];
}
$problems = [];
$routesFile = $outDir . '/routes.md';
$documentedKeys = null;
if (!is_file($routesFile)) {
	$problems[] = '缺少生成文档：docs/api/generated/routes.md';
} else {
	$documentedKeys = ApiDocRenderer::parseRouteKeys((string)file_get_contents($routesFile));
	$missing = array_values(array_diff($expectedKeys, $documentedKeys));
	$extra = array_values(array_diff(array_unique($documentedKeys), $expectedKeys));
	if ($missing !== []) {
		$problems[] = '文档缺少 ' . count($missing) . ' 条路由：' . implode(', ', array_slice($missing, 0, 20)) . (count($missing) > 20 ? ' …' : '');
	}
	if ($extra !== []) {
		$problems[] = '文档包含 ' . count($extra) . ' 条多余/过期路由：' . implode(', ', array_slice($extra, 0, 20)) . (count($extra) > 20 ? ' …' : '');
	}
}
foreach ($files as $name => $content) {
	$target = $outDir . '/' . $name;
	if (!is_file($target)) {
		if ($name !== 'routes.md') {
			$problems[] = '缺少生成文档：docs/api/generated/' . $name;
		}
		continue;
	}
	// 统一 LF 后比对，避免 Windows autocrlf 检出为 CRLF 时误报
	$onDisk = str_replace("\r\n", "\n", (string)file_get_contents($target));
	if ($onDisk !== str_replace("\r\n", "\n", $content)) {
		$problems[] = 'docs/api/generated/' . $name . ' 与当前路由表不一致（请运行 php tools/gen-api-docs.php 重新生成）';
	}
}
if ($problems !== []) {
	foreach ($problems as $problem) {
		fwrite(STDERR, 'FAIL: ' . $problem . "\n");
	}
	exit(1);
}
fwrite(STDOUT, sprintf(
	"API 文档检查通过：%d 条核心路由 100%% 覆盖且与路由表一致（%s）\n",
	count($routes),
	ApiDocRenderer::formatScopeCounts($counts)
));
exit(0);
