<?php
/**
 * MNBT 结构门禁脚本（R3 / P2-6）：S1~S24 可检查子集
 *
 * 用法（需 PHP >= 8.2）：
 *   php tools/check-structure.php --update-baseline   # 首次生成/收敛基线（需人工审阅 diff 后提交）
 *   php tools/check-structure.php                     # 门禁检查，违规退出码 1
 *
 * 门禁哲学：存量违规按基线快照"只减不增"，新增违规零容忍。
 * 基线文件：tools/structure-baseline.json（入库，PR 不得随意放宽）。
 * S13/S15/S17/S18（P4-0）：Legacy 行数只减不增；根 update_manifest.json / 可选 deleted.txt
 * 删除清单校验（格式/保护路径/仓库残留/基线已删除登记，--update-baseline 前同样校验）；
 * 命名规范与 src/Legacy 仅限 A1/A2/A9 适配目录、旧兼容壳只减不增（见 lib/StructureRules.php）。
 * S21~S24（P2-6）：旧响应助手/旧 gn 参数/字符串码值清零、核心路由元数据与 API 文档 100% 覆盖、
 * 幂等与开放通道关键文件及全新安装 schema 同步、A1 入口冻结边界。
 */

if (PHP_SAPI !== 'cli') {
	exit("仅限 CLI 运行\n");
}

require_once __DIR__ . '/lib/DeletionManifest.php';
require_once __DIR__ . '/lib/StructureRules.php';

const ROOT = __DIR__ . '/..';
const BASELINE = __DIR__ . '/structure-baseline.json';
const EXCLUDE_DIR_PATTERNS = '#/(vendor|mail\\vendor|node_modules|docs|runtime|filecx|\\.git|\\.screenshots|imsetes)/#';
const PINYIN_PATTERN = '#(^|[/\\\\])(sy|wjxz|idcdl|fn|cx|zj|dd|gg|sqlgl|webgl|cjgl|yhgl|glyh|list|add|set|test|tmp)[0-9A-Za-z]*\\.php$#i';
const DEPRECATED_PATTERN = '#\\b(utf8_encode|utf8_decode|strftime|gmstrftime)\\s*\\(#';

$kernelDirs = ['src/Kernel', 'src/Http', 'src/Database', 'src/Security', 'src/Support'];

/** 收集项目 PHP 文件（排除 vendor/文档/运行时） */
function phpFiles(): array
{
	$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(ROOT, FilesystemIterator::SKIP_DOTS));
	$out = [];
	foreach ($it as $f) {
		/** @var SplFileInfo $f */
		if ($f->getExtension() !== 'php') {
			continue;
		}
		$rel = str_replace('\\', '/', substr($f->getPathname(), strlen(ROOT) + 1));
		if (preg_match(EXCLUDE_DIR_PATTERNS, '/' . $rel)) {
			continue;
		}
		$out[] = $rel;
	}
	sort($out);
	return $out;
}

function lineCount(string $rel): int
{
	return count(file(ROOT . '/' . $rel) ?: []);
}

/** 返回命中行号列表（跳过注释行，避免文档说明误报） */
function matchingLines(string $rel, string $pattern): array
{
	$hits = [];
	foreach (file(ROOT . '/' . $rel) ?: [] as $i => $line) {
		$t = ltrim($line);
		if ($t === '' || $t[0] === '*' || $t[0] === '#' || str_starts_with($t, '//')) {
			continue;
		}
		if (preg_match($pattern, $line)) {
			$hits[] = $i + 1;
		}
	}
	return $hits;
}

function grepCount(string $rel, string $pattern): int
{
	return count(matchingLines($rel, $pattern));
}

/** S4：解析 require/include 目标表达式为仓库相对路径（支持 ROOT/SYSTEM_ROOT/__DIR__/dirname 与相对路径） */
function s4ResolveTarget(string $rel, string $expr): string
{
	$fileDir = str_replace('\\', '/', dirname($rel));
	$up = static function (string $dir, int $levels): string {
		$dir = str_replace('\\', '/', dirname($dir, max(1, $levels)));
		return ($dir === '.' || $dir === '/' || $dir === '\\') ? '' : $dir;
	};
	$expr = trim($expr);
	$expr = preg_replace_callback('#dirname\s*\(\s*__DIR__\s*(?:,\s*(\d+)\s*)?\)#', static function ($m) use ($fileDir, $up) {
		return "'" . $up($fileDir, (int)($m[1] ?? 1)) . "'";
	}, $expr);
	$expr = preg_replace('#dirname\s*\(\s*__FILE__\s*\)#', "'" . $fileDir . "'", $expr);
	$expr = str_replace(['__DIR__', '__FILE__'], ["'$fileDir'", "'$rel'"], $expr);
	$expr = preg_replace('#\bSYSTEM_ROOT\b#', "'__MPHX__/'", $expr);
	$expr = preg_replace('#\bROOT\b#', "'__ROOT__/'", $expr);
	// 仅提取字符串字面量拼接结果，忽略拼接符与变量（变量 include 不误报）
	preg_match_all('/[\'"]([^\'"]*)[\'"]/', $expr, $lm);
	$expr = implode('', $lm[1]);
	$expr = str_replace(['__ROOT__/', '__MPHX__/'], ['', 'MPHX/'], $expr);
	$expr = str_replace('\\', '/', trim($expr));
	if (!preg_match('#^(?:src/|MPHX/|templates/|plugins/|admin/|user/|docker/)#', $expr)
		&& (str_starts_with($expr, '../') || str_starts_with($expr, './'))
	) {
		$expr = $fileDir . '/' . $expr;
	}
	$isAbs = str_starts_with($expr, '/');
	$segments = [];
	foreach (explode('/', $expr) as $seg) {
		if ($seg === '' || $seg === '.') continue;
		if ($seg === '..') {
			if ($segments !== [] && end($segments) !== '..') array_pop($segments);
			elseif (!$isAbs) $segments[] = '..';
			continue;
		}
		$segments[] = $seg;
	}
	return ltrim(implode('/', $segments), '/');
}

/**
 * S4 扫描 src/Modules 下所有 PHP 文件中的 require/include：
 * 禁止引用旧页面目录 admin/、user/、docker/，禁止从 src/Modules/<Own>/ 跨模块引用 src/Modules/<Other>/。
 * 跳过注释行与变量 include；SYSTEM_ROOT 内核函数库、MPHX/ 内核桥接与 src/Modules/routes.php 聚合入口不误报。
 */
function s4ModuleViolations(): array
{
	$violations = [];
	foreach (phpFiles() as $rel) {
		if (!str_starts_with($rel, 'src/Modules/')) continue;
		$own = preg_match('#^src/Modules/([^/]+)/#', $rel, $m) ? $m[1] : '';
		foreach (file(ROOT . '/' . $rel) ?: [] as $i => $line) {
			$t = ltrim($line);
			if ($t === '' || $t[0] === '*' || $t[0] === '#' || str_starts_with($t, '//')) continue;
			if (!preg_match_all('#\b(require|include)(_once)?\b\s*(\(?)([^;]*)#', $line, $matches, PREG_SET_ORDER)) continue;
			foreach ($matches as $hit) {
				$target = trim($hit[4]);
				if ($hit[3] === '(' && str_ends_with($target, ')')) $target = rtrim(substr($target, 0, -1), " \t");
				if ($target === '') continue;
				$resolved = s4ResolveTarget($rel, $target);
				$reasons = [];
				if (preg_match('#[\'"](?:\.\./|/)*(?:admin|user|docker)/#', $target)
					|| preg_match('#^(?:admin|user|docker)/#', $resolved)
				) {
					$reasons[] = '旧页面目录';
				}
				if ($own !== '' && preg_match('#^src/Modules/([^/]+)/#', $resolved, $tm) && $tm[1] !== $own) {
					$reasons[] = '跨模块引用 ' . $tm[1];
				}
				if ($reasons === []) continue;
				$violations[] = 'S4 src/Modules 跨目录 require: ' . $rel . ':' . ($i + 1) . '（' . implode('、', $reasons) . '）';
			}
		}
	}
	return $violations;
}

/** 采集当前全仓统计 */
function collectStats(): array
{
	$stats = [
		'files' => [],
		'global_count' => 0,
		'daddslashes_count' => 0,
		'gn_action_count' => 0,
		'concat_sql_count' => 0,
		'pinyin_files' => [],
		'large_files' => [],   // >500 行
		'big_files' => [],     // 300 < 行数 <= 500
		'physical_api_files' => [],
		'legacy_files' => [],
		'legacy_lines' => 0,
		'compat_files' => [],
		'view_violations' => [],
		'installer_db_refs' => 0,
		'legacy_response_count' => 0,
	];
	foreach (phpFiles() as $rel) {
		$lines = lineCount($rel);
		$stats['files'][$rel] = $lines;

		if (preg_match(PINYIN_PATTERN, $rel) && str_starts_with($rel, 'src/') === false) {
			$stats['pinyin_files'][] = $rel;
		}
		if ($lines > 500) {
			$stats['large_files'][] = $rel;
		} elseif ($lines > 300 && str_starts_with($rel, 'src/') === false) {
			$stats['big_files'][] = $rel;
		}
		if (preg_match('#^(admin/api|user/api|api)/[^/]+\\.php$#', $rel)) {
			$stats['physical_api_files'][] = $rel;
		}
		if (str_starts_with($rel, 'src/Legacy/')) {
			$stats['legacy_files'][] = $rel;
			$stats['legacy_lines'] += $lines;
		}
		if (str_starts_with($rel, 'install/')) {
			$stats['installer_db_refs'] += grepCount($rel, '#\\bclass\\s+DB\\b|new\\s+PDO\\b|new\\s+mysqli\\b|mysqli_connect\\s*\\(#i');
		}
		$stats['global_count'] += grepCount($rel, '#global\\s+\\$#');
		$stats['daddslashes_count'] += grepCount($rel, '#daddslashes\\s*\\(#');
		$stats['gn_action_count'] += grepCount($rel, '#\\$_GET\\[[\'"]gn[\'"]\\]|\\$egn\\b#');
		$stats['concat_sql_count'] += grepCount($rel, '#["\'](SELECT|INSERT|UPDATE|DELETE)[^"\']*\\$[A-Za-z_]#i');
		if (str_starts_with($rel, 'src/Modules/')) {
			$stats['legacy_response_count'] += grepCount($rel, '#\b(?:json_exit_success|json_exit_error|json_exit|mnbt_json_encode)\s*\(|exit\s*\(\s*json_encode\s*\(#');
		}
	}
	// 视图目录：SQL 与 $DB 直查（排除 HTML <select> 等标签误报）
	foreach ($stats['files'] as $rel => $lines) {
		if (preg_match('#(^|/)(views|Views)/[^/]+\\.php$#', $rel)) {
			$n = grepCount($rel, '#(?<![<\\w-])(SELECT|INSERT|UPDATE|DELETE)\\s|\\$DB->#i');
			if ($n > 0) {
				$stats['view_violations'][$rel] = $n;
			}
		}
	}
	// S18：枚举当前仍存在的旧兼容壳/遗留文件（只减不增）
	$stats['compat_files'] = StructureRules::compatFiles(ROOT);
	sort($stats['pinyin_files']);
	sort($stats['large_files']);
	sort($stats['big_files']);
	sort($stats['physical_api_files']);
	sort($stats['legacy_files']);
	ksort($stats['view_violations']);
	return $stats;
}

$failures = [];
$warnings = [];
$updateBaseline = in_array('--update-baseline', $argv, true);
$stats = collectStats();

// ---- S15 发布删除清单：格式/安全/仓库残留/基线已删除文件登记（正常检查与 --update-baseline 共用）----
$prevBaseline = is_file(BASELINE) ? json_decode((string)file_get_contents(BASELINE), true) : null;
$prevBaselineFiles = is_array($prevBaseline) && is_array($prevBaseline['baseline_files'] ?? null) ? $prevBaseline['baseline_files'] : null;
$s15Failures = DeletionManifest::check(ROOT, $prevBaselineFiles, array_keys($stats['files']));
$failures = array_merge($failures, $s15Failures);

// ---- S1 内核层不得反向依赖 ----
foreach (phpFiles() as $rel) {
	if (in_array(dirname($rel), $kernelDirs, true) || dirname(dirname($rel)) === 'src/Kernel') {
		$hits = grepCount($rel, '#(require|include)(_once)?\\s*\\(?\\s*[^;]*(Modules|plugins|templates|MPHX|admin/|user/)#');
		if ($hits > 0) {
			$failures[] = "S1 内核层反向依赖: $rel ($hits 处)";
		}
	}
}

// ---- S4 模块不得跨目录 require（不得引用旧页面目录，也不得跨模块引用）----
foreach (s4ModuleViolations() as $violation) {
	$failures[] = $violation;
}

// ---- S5 src/ 新代码禁止 global / daddslashes / 拼接 SQL ----
foreach (phpFiles() as $rel) {
	if (str_starts_with($rel, 'src/') && !str_starts_with($rel, 'src/Legacy/')) {
		if (grepCount($rel, '#global\\s+\\$#')) {
			$failures[] = "S5 src/ 禁止 global: $rel";
		}
		if (grepCount($rel, '#daddslashes\\s*\\(#')) {
			$failures[] = "S5 src/ 禁止 daddslashes: $rel";
		}
	}
}

// ---- S17 命名规范：src/ 白名单、全仓禁用 _new/_old/_bak 后缀、禁用拼音/泛名目录 ----
$failures = array_merge($failures, StructureRules::namingViolations(phpFiles()));

// ---- S18 无新增兼容层：src/Legacy 仅允许 A1/A2/A9 适配目录（兼容壳文件由 compat_files 基线只减不增）----
$failures = array_merge($failures, StructureRules::legacyLayoutViolations(phpFiles()));

// ---- S11/S12 Legacy 隔离 ----
foreach (phpFiles() as $rel) {
	if (str_starts_with($rel, 'src/Legacy/')) {
		if (grepCount($rel, '#(SELECT|INSERT|UPDATE|DELETE)\\s#i')) {
			$failures[] = "S11 Legacy 禁止写 SQL: $rel";
		}
		if (grepCount($rel, '#(require|include)(_once)?\\s*\\(?\\s*[^;]*(/v1|Modules)#')) {
			$failures[] = "S12 Legacy 只允许依赖内核: $rel";
		}
	} elseif (str_starts_with($rel, 'src/')) {
		if (grepCount($rel, '#(require|include)(_once)?\\s*\\(?\\s*[^;]*Legacy#')) {
			$failures[] = "S12 非 Legacy 代码不得引用 Legacy: $rel";
		}
	}
}

// ---- S20 弃用点扫描（全仓，排除 vendor）----
foreach (phpFiles() as $rel) {
	if (grepCount($rel, DEPRECATED_PATTERN)) {
		$failures[] = "S20 8.2 弃用函数: $rel";
	}
}

/** 是否命中冻结白名单（目录以 / 结尾表示前缀匹配） */
$isFrozen = static function (string $rel, array $list): bool {
	foreach ($list as $allowed) {
		if (str_ends_with($allowed, '/')) {
			if (str_starts_with($rel, $allowed)) {
				return true;
			}
		} elseif ($rel === $allowed) {
			return true;
		}
	}
	return false;
};

// ---- S21 src/Modules 禁止旧响应助手（仅 A1/A9 冻结文件白名单）----
$legacyHelperPattern = '#\b(?:json_exit_success|json_exit_error|json_exit|mnbt_json_encode)\s*\(|exit\s*\(\s*json_encode\s*\(#';
$legacyHelperAllowlist = ['src/Modules/Docker/Open/', 'src/Modules/Plugin/PluginAjax.php'];
foreach (phpFiles() as $rel) {
	if (!str_starts_with($rel, 'src/Modules/') || $isFrozen($rel, $legacyHelperAllowlist)) {
		continue;
	}
	$hits = matchingLines($rel, $legacyHelperPattern);
	if ($hits !== []) {
		$failures[] = 'S21 src/Modules 残留旧响应助手: ' . $rel . ':' . implode(',', array_slice($hits, 0, 5));
	}
}

// ---- S22 内部模块禁止旧 gn 入口/参数与旧字符串码值响应 ----
$gnPattern = '#\?gn=|\$_GET\s*\[\s*[\'"]gn[\'"]\s*\]#';
$stringCodePattern = '#[\'"]code[\'"]\s*(?:=>|:)\s*[\'"]#';
$stringCodeAllowlist = ['src/Modules/Plugin/PluginAjax.php'];
foreach (phpFiles() as $rel) {
	if (!str_starts_with($rel, 'src/Modules/')) {
		continue;
	}
	$gnHits = matchingLines($rel, $gnPattern);
	if ($gnHits !== []) {
		$failures[] = 'S22 内部模块残留旧 gn 入口/参数: ' . $rel . ':' . implode(',', array_slice($gnHits, 0, 5));
	}
	if (!$isFrozen($rel, $stringCodeAllowlist)) {
		$codeHits = matchingLines($rel, $stringCodePattern);
		if ($codeHits !== []) {
			$failures[] = 'S22 内部模块残留旧字符串码值响应: ' . $rel . ':' . implode(',', array_slice($codeHits, 0, 5));
		}
	}
}

// ---- S23 核心路由元数据合规与 API 文档 100% 覆盖（复用 RouteAuditCore / ApiDocRenderer）----
$realRoot = realpath(ROOT) ?: ROOT;
if (!is_file($realRoot . '/mail/vendor/autoload.php')) {
	$failures[] = 'S23 缺少 mail/vendor/autoload.php，无法加载核心路由';
} else {
	if (!defined('IN_CRONLITE')) {
		define('IN_CRONLITE', true);
	}
	require_once $realRoot . '/mail/vendor/autoload.php';
	require_once $realRoot . '/src/Http/routes.php';
	require_once $realRoot . '/src/Modules/routes.php';
	require_once $realRoot . '/tools/lib/RouteAuditCore.php';
	require_once $realRoot . '/tools/lib/ApiDocRenderer.php';
	require_once $realRoot . '/tools/lib/ApiDocOverview.php';
	$audit = RouteAuditCore::audit($realRoot);
	foreach ($audit['errors'] as $item) {
		$failures[] = 'S23 路由审计失败 [' . $item['check'] . ']: ' . $item['message'];
	}
	$normalized = ApiDocRenderer::normalize(\MNBT\Http\Router::routes(null));
	foreach ($normalized['errors'] as $message) {
		$failures[] = 'S23 路由元数据不完整: ' . $message;
	}
	if ($normalized['routes'] === []) {
		$failures[] = 'S23 未加载到任何核心路由';
	}
	$docProblems = ApiDocRenderer::checkDocs($realRoot . '/docs/api/generated', $normalized['routes'], $normalized['counts']);
	foreach ($docProblems as $problem) {
		$failures[] = 'S23 ' . $problem;
	}
}

// ---- S24 幂等/开放通道关键文件、全新安装 schema 同步与 A1 边界 ----
$requiredFiles = [
	'src/Http/Idempotency.php',
	'src/Http/OpenAuth.php',
	'database/migrations/v190_idempotency_keys.sql',
	'database/schema.sql',
	'install/repair_tables.sql',
	'src/Installer/SchemaStep.php',
];
foreach ($requiredFiles as $rel) {
	if (!is_file(ROOT . '/' . $rel)) {
		$failures[] = "S24 缺少关键文件: $rel";
	}
}
$idemTable = '`MN_idempotency_keys`';
$schemaNeedles = [
	'database/migrations/v190_idempotency_keys.sql' => 'CREATE TABLE IF NOT EXISTS ' . $idemTable,
	'install/repair_tables.sql' => 'CREATE TABLE IF NOT EXISTS ' . $idemTable,
	'database/schema.sql' => 'CREATE TABLE ' . $idemTable,
	'src/Installer/SchemaStep.php' => "'MN_idempotency_keys'",
];
foreach ($schemaNeedles as $rel => $needle) {
	if (is_file(ROOT . '/' . $rel) && !str_contains((string)file_get_contents(ROOT . '/' . $rel), $needle)) {
		$failures[] = "S24 $rel 未包含 $needle";
	}
}
if (is_file(ROOT . '/api/api.php')) {
	$a1Source = (string)file_get_contents(ROOT . '/api/api.php');
	foreach (['MNBT\\Http\\Response', 'ErrorCode', '/v1/'] as $needle) {
		if (str_contains($a1Source, $needle)) {
			$failures[] = "S24 A1 入口 api/api.php 不得引用 $needle";
		}
	}
}

// ---- 存量计数与基线对比：只减不增 ----
$comparisons = [
	'S3/S17 拼音/泛名文件' => ['pinyin_files'],
	'S2 物理接口文件' => ['physical_api_files'],
	'S7 >500 行文件' => ['large_files'],
	'S13 Legacy 文件' => ['legacy_files'],
	'S13 Legacy 行数' => ['legacy_lines'],
	'S18 旧兼容/遗留文件' => ['compat_files'],
	'global $ 计数' => ['global_count'],
	'daddslashes 计数' => ['daddslashes_count'],
	'?gn= action 计数' => ['gn_action_count'],
	'拼接 SQL 计数' => ['concat_sql_count'],
	'视图违规计数' => ['view_violations'],
	'S19 安装器自带 DB/PDO' => ['installer_db_refs'],
	'S21 旧响应助手计数' => ['legacy_response_count'],
];

if ($updateBaseline) {
	if ($s15Failures !== []) {
		echo 'FAIL: ' . implode("\nFAIL: ", $s15Failures) . "\n";
		echo "S15 删除清单校验未通过，拒绝写入基线（请先修复清单）\n";
		exit(1);
	}
	$prev = is_file(BASELINE) ? json_decode(file_get_contents(BASELINE), true) : [];
	$baseline = ['updated_at' => date('Y-m-d'), 'stats' => []];
	foreach ($comparisons as $label => [$key]) {
		$baseline['stats'][$key] = $stats[$key];
	}
	$baseline['baseline_files'] = array_keys($stats['files']);
	file_put_contents(BASELINE, json_encode($baseline, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
	echo "基线已写入 " . basename(BASELINE) . "，请审阅 diff 后提交\n";
	exit(0);
}

$baseline = is_file(BASELINE) ? json_decode(file_get_contents(BASELINE), true) : null;
if (!$baseline || !isset($baseline['stats'])) {
	$failures[] = '缺少基线文件，请先运行 --update-baseline 生成并提交';
} else {
	foreach ($comparisons as $label => [$key]) {
		$old = $baseline['stats'][$key] ?? null;
		$cur = $stats[$key];
		if (is_array($old)) {
			$new = array_diff($cur, (array)$old);
			if ($new) {
				$failures[] = "$label 新增违规: " . implode(', ', array_slice($new, 0, 5));
			}
			if (array_diff((array)$old, $cur)) {
				$warnings[] = "$label 较基线减少，可运行 --update-baseline 收敛";
			}
		} elseif ($old !== null && $cur > $old) {
			$failures[] = "$label 增长: $old -> $cur";
		} elseif ($old !== null && $cur < $old) {
			$warnings[] = "$label 较基线减少 ($old -> $cur)，可运行 --update-baseline 收敛";
		}
	}
	// S7 新文件不得 >300 行（基线外大文件即新增）
	$baselineFiles = $baseline['baseline_files'] ?? null;
	if (is_array($baselineFiles)) {
		foreach ($stats['files'] as $rel => $lines) {
			if ($lines > 300 && !in_array($rel, $baselineFiles, true)) {
				$failures[] = "S7 新文件超过 300 行: $rel ($lines 行)";
			}
		}
		if (array_diff($baselineFiles, array_keys($stats['files']))) {
			$warnings[] = 'baseline_files 含已删除文件，可运行 --update-baseline 收敛';
		}
	}
}

// ---- S14 Web 直连防护（R22）：三个敏感目录各自带 deny 规则 + nginx 片段随包下发 ----
foreach (['src', 'database', 'runtime'] as $dir) {
	$ht = ROOT . '/' . $dir . '/.htaccess';
	if (!is_file($ht) || !preg_match('#(Require all denied|Deny from all)#', (string)file_get_contents($ht))) {
		$failures[] = "S14 缺少 $dir/.htaccess 直连防护（deny 规则）";
	}
}
if (!is_file(ROOT . '/install/nginx_deny.conf')) {
	$failures[] = 'S14 缺少 install/nginx_deny.conf（nginx 防护片段随包下发）';
}

// ---- 输出 ----
foreach ($warnings as $w) {
	echo "WARN: $w\n";
}
if ($failures) {
	foreach ($failures as $f) {
		echo "FAIL: $f\n";
	}
	echo '结构门禁未通过: ' . count($failures) . " 项违规\n";
	exit(1);
}
echo '结构门禁通过 (S1~S24 可检查子集, 共 ' . count($stats['files']) . " 个 PHP 文件)\n";
