<?php
/**
 * 路由清单与契约基线生成器（R17/P2-0）
 *
 * 用法（需 PHP >= 8.2）：
 *   php tools/route-inventory.php           输出统计摘要（核心路由按 scope 计数 + 插件注册计数）
 *   php tools/route-inventory.php --write   写入基线文件：
 *     tests/contract/routes-core-baseline.json
 *     tests/contract/plugin-routes-baseline.json
 *
 * 说明：
 *   - 核心路由来自 Router::routes(null)（唯一事实来源），导出时去掉 handler 闭包。
 *   - 插件路由来自静态扫描 app_plugins/**\/*.php 中的 mnbt_register_route()/mnbt_register_ajax()，
 *     不启动插件引擎（不依赖数据库与运行环境）。
 *   - qmzl_domain 等拼接路径保留表达式原文（path_literal=false）。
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

/**
 * 核心路由清单（去掉 handler 等运行时对象，只保留可序列化元数据）。
 *
 * @return array<int, array<string, mixed>>
 */
function mnbt_contract_core_routes(): array
{
	$out = [];
	foreach (\MNBT\Http\Router::routes(null) as $entry) {
		$auth = $entry['auth'] ?? null;
		if ($auth !== null && !is_string($auth)) {
			$auth = 'callable';
		}
		$item = [
			'method' => (string)($entry['method'] ?? ''),
			'path' => (string)($entry['path'] ?? ''),
			'priority' => (int)($entry['priority'] ?? 10),
			'channel' => (string)($entry['channel'] ?? 'core'),
			'scope' => isset($entry['scope']) ? (string)$entry['scope'] : null,
			'plugin' => (string)($entry['plugin'] ?? ''),
			'auth' => $auth,
			'csrf_exempt' => (bool)($entry['csrf_exempt'] ?? false),
			'params' => array_values(array_map('strval', (array)($entry['params'] ?? []))),
		];
		// 后续阶段扩展的元数据字段若存在则原样保留
		if (array_key_exists('summary', $entry)) {
			$item['summary'] = $entry['summary'];
		}
		if (array_key_exists('response', $entry)) {
			$item['response'] = $entry['response'];
		}
		$out[] = $item;
	}
	return $out;
}

/**
 * 按 scope 统计核心路由数量（无 scope 归入 none），键按字母序。
 *
 * @param array<int, array<string, mixed>> $routes
 * @return array<string, int>
 */
function mnbt_contract_scope_counts(array $routes): array
{
	$counts = [];
	foreach ($routes as $route) {
		$scope = $route['scope'] ?? null;
		$key = ($scope === null || $scope === '') ? 'none' : (string)$scope;
		$counts[$key] = ($counts[$key] ?? 0) + 1;
	}
	ksort($counts, SORT_STRING);
	return $counts;
}

/**
 * @param array<string, mixed> $data
 */
function mnbt_contract_write_json(string $path, array $data): void
{
	$dir = dirname($path);
	if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
		fwrite(STDERR, "无法创建目录：{$dir}\n");
		exit(1);
	}
	$json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	if ($json === false) {
		fwrite(STDERR, 'JSON 编码失败：' . json_last_error_msg() . "\n");
		exit(1);
	}
	if (file_put_contents($path, $json . "\n") === false) {
		fwrite(STDERR, "写入失败：{$path}\n");
		exit(1);
	}
}

/**
 * 收集 app_plugins 下的 PHP 文件（排除 vendor/runtime），相对路径正斜杠并按字母序排序。
 *
 * @return array<int, string>
 */
function mnbt_contract_plugin_files(string $root): array
{
	$base = $root . '/app_plugins';
	if (!is_dir($base)) {
		return [];
	}
	$files = [];
	$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS));
	foreach ($it as $file) {
		/** @var SplFileInfo $file */
		if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') {
			continue;
		}
		$pathname = str_replace('\\', '/', $file->getPathname());
		$rootPrefix = str_replace('\\', '/', $root) . '/';
		if (strncmp($pathname, $rootPrefix, strlen($rootPrefix)) !== 0) {
			continue;
		}
		$rel = substr($pathname, strlen($rootPrefix));
		if (strpos('/' . $rel, '/vendor/') !== false || strpos('/' . $rel, '/runtime/') !== false) {
			continue;
		}
		$files[] = $rel;
	}
	sort($files, SORT_STRING);
	return $files;
}

/** 相对路径 app_plugins/{slug}/... 提取插件 slug */
function mnbt_contract_plugin_slug(string $rel): string
{
	if (preg_match('#^app_plugins/([^/]+)/#', $rel, $m)) {
		return $m[1];
	}
	if (preg_match('#^app_plugins/([^/]+)$#', $rel, $m)) {
		return $m[1];
	}
	return '';
}

/** @param array<int, array{id:?int,text:string,line:int}> $tokens */
function mnbt_contract_is_ignored_token(array $tok): bool
{
	return $tok['id'] === T_WHITESPACE || $tok['id'] === T_COMMENT || $tok['id'] === T_DOC_COMMENT;
}

/**
 * 原始参数文本：拼接 token 文本（含空白/注释）后折叠空白，确保跨行调用与源码一致。
 *
 * @param array<int, array{id:?int,text:string,line:int}> $toks
 */
function mnbt_contract_arg_raw(array $toks): string
{
	$text = '';
	foreach ($toks as $tok) {
		$text .= $tok['text'];
	}
	$text = trim($text);
	$collapsed = preg_replace('/\s+/', ' ', $text);
	return is_string($collapsed) ? $collapsed : $text;
}

/**
 * 参数是否为闭包/箭头函数（闭包体不写入基线，避免体积膨胀）。
 *
 * @param array<int, array{id:?int,text:string,line:int}> $toks
 */
function mnbt_contract_arg_is_closure(array $toks): bool
{
	$sig = [];
	foreach ($toks as $tok) {
		if (mnbt_contract_is_ignored_token($tok)) {
			continue;
		}
		$sig[] = $tok;
		if (count($sig) >= 3) {
			break;
		}
	}
	if ($sig === []) {
		return false;
	}
	$firstId = $sig[0]['id'];
	if ($firstId === T_FUNCTION) {
		return true;
	}
	if (defined('T_FN') && $firstId === T_FN) {
		return true;
	}
	if ($firstId === T_STATIC && isset($sig[1])) {
		if ($sig[1]['id'] === T_FUNCTION) {
			return true;
		}
		if (defined('T_FN') && $sig[1]['id'] === T_FN) {
			return true;
		}
	}
	return false;
}

/** 单引号字符串解码（PHP 单引号只识别 \\ 与 \' 两种转义） */
function mnbt_contract_decode_single_quoted(string $inner): string
{
	$out = '';
	$len = strlen($inner);
	for ($i = 0; $i < $len; $i++) {
		$ch = $inner[$i];
		if ($ch === '\\' && $i + 1 < $len && ($inner[$i + 1] === '\\' || $inner[$i + 1] === "'")) {
			$out .= $inner[$i + 1];
			$i++;
			continue;
		}
		$out .= $ch;
	}
	return $out;
}

/**
 * 解析参数中的标量字面量。
 *
 * @param array<int, array{id:?int,text:string,line:int}> $toks
 * @return array{kind:string,value:mixed} kind = literal | expr
 */
function mnbt_contract_arg_scalar(array $toks): array
{
	$sig = [];
	foreach ($toks as $tok) {
		if (mnbt_contract_is_ignored_token($tok)) {
			continue;
		}
		$sig[] = $tok;
	}
	if (count($sig) === 1) {
		$tok = $sig[0];
		if ($tok['id'] === T_CONSTANT_ENCAPSED_STRING) {
			$text = $tok['text'];
			$quote = $text[0] ?? '';
			$inner = substr($text, 1, -1);
			if ($quote === "'") {
				return ['kind' => 'literal', 'value' => mnbt_contract_decode_single_quoted($inner)];
			}
			return ['kind' => 'literal', 'value' => stripcslashes($inner)];
		}
		if ($tok['id'] === T_LNUMBER) {
			return ['kind' => 'literal', 'value' => (int)$tok['text']];
		}
		if ($tok['id'] === T_STRING) {
			$lower = strtolower($tok['text']);
			if ($lower === 'null') {
				return ['kind' => 'literal', 'value' => null];
			}
			if ($lower === 'true') {
				return ['kind' => 'literal', 'value' => true];
			}
			if ($lower === 'false') {
				return ['kind' => 'literal', 'value' => false];
			}
		}
	}
	return ['kind' => 'expr', 'value' => mnbt_contract_arg_raw($toks)];
}

/**
 * 提取回调参数表示：闭包标注为 closure，字符串字面量取函数/方法名，其它保留表达式原文。
 *
 * @param array<int, array{id:?int,text:string,line:int}>|null $toks
 */
function mnbt_contract_callback_repr(?array $toks): ?string
{
	if ($toks === null) {
		return null;
	}
	if (mnbt_contract_arg_is_closure($toks)) {
		return 'closure';
	}
	$parsed = mnbt_contract_arg_scalar($toks);
	if ($parsed['kind'] === 'literal' && is_string($parsed['value'])) {
		return $parsed['value'];
	}
	return (string)$parsed['value'];
}

/**
 * 扫描单个插件文件的 mnbt_register_route / mnbt_register_ajax 调用。
 *
 * @return array{route: array<int, array<string, mixed>>, ajax: array<int, array<string, mixed>>}
 */
function mnbt_contract_scan_file(string $root, string $rel): array
{
	$source = file_get_contents($root . '/' . $rel);
	if ($source === false) {
		return ['route' => [], 'ajax' => []];
	}
	$raw = token_get_all($source);
	$tokens = [];
	foreach ($raw as $tok) {
		if (is_array($tok)) {
			$tokens[] = ['id' => $tok[0], 'text' => $tok[1], 'line' => isset($tok[2]) ? (int)$tok[2] : 0];
		} else {
			$tokens[] = ['id' => null, 'text' => (string)$tok, 'line' => 0];
		}
	}

	$plugin = mnbt_contract_plugin_slug($rel);
	$routeOut = [];
	$ajaxOut = [];
	$count = count($tokens);

	for ($i = 0; $i < $count; $i++) {
		$tok = $tokens[$i];
		if ($tok['id'] !== T_STRING) {
			continue;
		}
		$name = strtolower($tok['text']);
		if ($name !== 'mnbt_register_route' && $name !== 'mnbt_register_ajax') {
			continue;
		}

		// 跳过函数定义与对象/静态方法调用
		$prev = $i - 1;
		while ($prev >= 0 && mnbt_contract_is_ignored_token($tokens[$prev])) {
			$prev--;
		}
		if ($prev >= 0) {
			$prevTok = $tokens[$prev];
			if ($prevTok['id'] === T_FUNCTION
				|| $prevTok['id'] === T_OBJECT_OPERATOR
				|| (defined('T_NULLSAFE_OBJECT_OPERATOR') && $prevTok['id'] === T_NULLSAFE_OBJECT_OPERATOR)
				|| $prevTok['id'] === T_DOUBLE_COLON
			) {
				continue;
			}
		}

		$open = $i + 1;
		while ($open < $count && mnbt_contract_is_ignored_token($tokens[$open])) {
			$open++;
		}
		if ($open >= $count) {
			continue;
		}
		$openTok = $tokens[$open];
		if ($openTok['id'] !== null || $openTok['text'] !== '(') {
			continue;
		}

		// 括号配对 + 顶层逗号切分（同时跟踪 []/{}，避免闭包体/数组内的逗号误切）
		$depth = 1;
		$argGroups = [];
		$current = [];
		for ($j = $open + 1; $j < $count; $j++) {
			$t = $tokens[$j];
			$isChar = $t['id'] === null;
			$text = $t['text'];
			if ($isChar && ($text === '(' || $text === '[' || $text === '{')) {
				$depth++;
			} elseif ($isChar && ($text === ')' || $text === ']' || $text === '}')) {
				$depth--;
				if ($depth === 0) {
					if ($current !== []) {
						$argGroups[] = $current;
					}
					$i = $j; // 跳过整个调用
					break;
				}
			}
			if ($isChar && $text === ',' && $depth === 1) {
				$argGroups[] = $current;
				$current = [];
				continue;
			}
			$current[] = $t;
		}
		if ($depth !== 0) {
			continue; // 未闭合，跳过
		}

		// 去掉空参数（尾逗号）
		$argGroups = array_values(array_filter($argGroups, static function (array $g): bool {
			foreach ($g as $t) {
				if (!mnbt_contract_is_ignored_token($t)) {
					return true;
				}
			}
			return false;
		}));

		$rawArgs = [];
		foreach ($argGroups as $g) {
			$rawArgs[] = mnbt_contract_arg_is_closure($g) ? '<closure>' : mnbt_contract_arg_raw($g);
		}
		$line = $tok['line'] > 0 ? (int)$tok['line'] : 0;

		if ($name === 'mnbt_register_route') {
			$methodParsed = mnbt_contract_arg_scalar($argGroups[0] ?? []);
			$pathParsed = mnbt_contract_arg_scalar($argGroups[1] ?? []);
			$pathLiteral = ($argGroups[1] ?? null) !== null && $pathParsed['kind'] === 'literal' && is_string($pathParsed['value']);
			$priority = array_key_exists(3, $argGroups) ? mnbt_contract_arg_scalar($argGroups[3])['value'] : null;
			$auth = array_key_exists(4, $argGroups) ? mnbt_contract_arg_scalar($argGroups[4])['value'] : null;
			if (array_key_exists(5, $argGroups)) {
				$csrfParsed = mnbt_contract_arg_scalar($argGroups[5]);
				$csrf = $csrfParsed['value'];
				if ($csrfParsed['kind'] === 'expr') {
					$csrf = (string)$csrf;
				}
			} else {
				$csrf = false;
			}
			$routeOut[] = [
				'plugin' => $plugin,
				'file' => $rel,
				'line' => $line,
				'method' => $methodParsed['value'],
				'path' => $pathParsed['value'],
				'path_literal' => $pathLiteral,
				'callback' => mnbt_contract_callback_repr($argGroups[2] ?? null),
				'priority' => $priority,
				'auth' => $auth,
				'csrf_exempt' => $csrf,
				'args' => $rawArgs,
			];
		} else {
			$sideParsed = mnbt_contract_arg_scalar($argGroups[0] ?? []);
			$gnParsed = mnbt_contract_arg_scalar($argGroups[1] ?? []);
			$gnLiteral = ($argGroups[1] ?? null) !== null && $gnParsed['kind'] === 'literal' && is_string($gnParsed['value']);
			$auth = array_key_exists(3, $argGroups) ? mnbt_contract_arg_scalar($argGroups[3])['value'] : null;
			$ajaxOut[] = [
				'plugin' => $plugin,
				'file' => $rel,
				'line' => $line,
				'side' => $sideParsed['value'],
				'gn' => $gnParsed['value'],
				'gn_literal' => $gnLiteral,
				'callback' => mnbt_contract_callback_repr($argGroups[2] ?? null),
				'auth' => $auth,
				'args' => $rawArgs,
			];
		}
	}

	return ['route' => $routeOut, 'ajax' => $ajaxOut];
}

// ---- 执行 ----
$write = in_array('--write', array_slice($argv, 1), true);

$coreRoutes = mnbt_contract_core_routes();
$scopeCounts = mnbt_contract_scope_counts($coreRoutes);

$pluginRoutes = [];
$pluginAjax = [];
foreach (mnbt_contract_plugin_files($root) as $rel) {
	$scanned = mnbt_contract_scan_file($root, $rel);
	foreach ($scanned['route'] as $row) {
		$pluginRoutes[] = $row;
	}
	foreach ($scanned['ajax'] as $row) {
		$pluginAjax[] = $row;
	}
}

$coreBaseline = [
	'generated_by' => 'tools/route-inventory.php',
	'version' => 1,
	'count' => count($coreRoutes),
	'counts_by_scope' => $scopeCounts,
	'routes' => $coreRoutes,
];

$pluginBaseline = [
	'generated_by' => 'tools/route-inventory.php',
	'count' => [
		'register_route' => count($pluginRoutes),
		'register_ajax' => count($pluginAjax),
	],
	'register_route' => $pluginRoutes,
	'register_ajax' => $pluginAjax,
];

if ($write) {
	$corePath = $root . '/tests/contract/routes-core-baseline.json';
	$pluginPath = $root . '/tests/contract/plugin-routes-baseline.json';
	mnbt_contract_write_json($corePath, $coreBaseline);
	mnbt_contract_write_json($pluginPath, $pluginBaseline);
	fwrite(STDOUT, "已写入 {$corePath}\n");
	fwrite(STDOUT, "已写入 {$pluginPath}\n");
}

fwrite(STDOUT, '核心路由：' . count($coreRoutes) . " 条\n");
foreach ($scopeCounts as $scope => $num) {
	fwrite(STDOUT, sprintf("  %-8s %d\n", $scope, $num));
}
fwrite(STDOUT, sprintf(
	"插件路由：register_route=%d register_ajax=%d\n",
	count($pluginRoutes),
	count($pluginAjax)
));
