<?php
/**
 * MNBT 结构门禁脚本（R3）：S1~S20 可检查子集
 *
 * 用法（需 PHP >= 8.2）：
 *   php tools/check-structure.php --update-baseline   # 首次生成/收敛基线（需人工审阅 diff 后提交）
 *   php tools/check-structure.php                     # 门禁检查，违规退出码 1
 *
 * 门禁哲学：存量违规按基线快照"只减不增"，新增违规零容忍。
 * 基线文件：tools/structure-baseline.json（入库，PR 不得随意放宽）。
 */

if (PHP_SAPI !== 'cli') {
	exit("仅限 CLI 运行\n");
}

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

function grepCount(string $rel, string $pattern): int
{
	$n = 0;
	foreach (file(ROOT . '/' . $rel) ?: [] as $line) {
		$t = ltrim($line);
		if ($t === '' || $t[0] === '*' || $t[0] === '#' || str_starts_with($t, '//')) {
			continue; // 跳过注释行，避免文档说明误报
		}
		if (preg_match($pattern, $line)) {
			$n++;
		}
	}
	return $n;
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
		'view_violations' => [],
		'installer_db_refs' => 0,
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
			$stats['installer_db_refs'] += grepCount($rel, '#\\bclass\\s+DB\\b|new\\s+PDO|#i');
		}
		$stats['global_count'] += grepCount($rel, '#global\\s+\\$#');
		$stats['daddslashes_count'] += grepCount($rel, '#daddslashes\\s*\\(#');
		$stats['gn_action_count'] += grepCount($rel, '#\\$_GET\\[[\'"]gn[\'"]\\]|\\$egn\\b#');
		$stats['concat_sql_count'] += grepCount($rel, '#["\'](SELECT|INSERT|UPDATE|DELETE)[^"\']*\\$[A-Za-z_]#i');
	}
	// 视图目录：SQL 与 $DB 直查
	foreach ($stats['files'] as $rel => $lines) {
		if (preg_match('#(^|/)(views|Views)/[^/]+\\.php$#', $rel)) {
			$n = grepCount($rel, '#(SELECT|INSERT|UPDATE|DELETE)\\s|\\$DB->#i');
			if ($n > 0) {
				$stats['view_violations'][$rel] = $n;
			}
		}
	}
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

// ---- S1 内核层不得反向依赖 ----
foreach (phpFiles() as $rel) {
	if (in_array(dirname($rel), $kernelDirs, true) || dirname(dirname($rel)) === 'src/Kernel') {
		$hits = grepCount($rel, '#(require|include)(_once)?\\s*\\(?\\s*[^;]*(Modules|app_plugins|templates|MPHX|admin/|user/)#');
		if ($hits > 0) {
			$failures[] = "S1 内核层反向依赖: $rel ($hits 处)";
		}
	}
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

// ---- src/ 命名规范（S17）----
foreach (phpFiles() as $rel) {
	if (!str_starts_with($rel, 'src/')) {
		continue;
	}
	$base = basename($rel);
	if (!preg_match('#^([A-Z][A-Za-z0-9]*|routes|bootstrap)\\.php$#', $base)) {
		$failures[] = "S17 src/ 文件命名不规范: $rel";
	}
	if (preg_match('#(_new|_old|_bak)#i', $rel)) {
		$failures[] = "S17 禁止 _new/_old/_bak 后缀: $rel";
	}
}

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

// ---- 存量计数与基线对比：只减不增 ----
$comparisons = [
	'S3/S17 拼音/泛名文件' => ['pinyin_files'],
	'S2 物理接口文件' => ['physical_api_files'],
	'S7 >500 行文件' => ['large_files'],
	'S13 Legacy 文件' => ['legacy_files'],
	'global $ 计数' => ['global_count'],
	'daddslashes 计数' => ['daddslashes_count'],
	'?gn= action 计数' => ['gn_action_count'],
	'拼接 SQL 计数' => ['concat_sql_count'],
	'视图违规计数' => ['view_violations'],
	'S19 安装器自带 DB/PDO' => ['installer_db_refs'],
];

if ($updateBaseline) {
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
echo '结构门禁通过 (S1~S20 可检查子集, 共 ' . count($stats['files']) . " 个 PHP 文件)\n";
