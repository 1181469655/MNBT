<?php
/**
 * 插件路由静态扫描函数（R17/P2-0）
 *
 * 由 tools/route-inventory.php 引入；依赖 tools/lib/RouteInventoryTokens.php 的辅助函数。
 */

declare(strict_types=1);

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
