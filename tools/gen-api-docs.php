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
$problems = ApiDocRenderer::checkDocs($outDir, $routes, $counts);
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
