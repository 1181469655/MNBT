<?php
/**
 * 契约用例评估辅助函数（PRD §10.4 / P2-0）
 *
 * 由 tools/run-contracts.php 引入；提供环境变量/占位符替换、摘录、JSON 路径解析、静态检查与字段断言。
 */

declare(strict_types=1);

function contract_env(string $name): string
{
	$value = getenv($name);
	return $value === false ? '' : trim((string)$value);
}

/** 递归替换 ${ENV_NAME} 占位符，并收集缺失的环境变量 */
function contract_substitute($value, array &$missing): mixed
{
	if (is_array($value)) {
		$out = [];
		foreach ($value as $k => $v) {
			$out[$k] = contract_substitute($v, $missing);
		}
		return $out;
	}
	if (!is_string($value)) {
		return $value;
	}
	$replaced = preg_replace_callback('/\$\{([A-Za-z_][A-Za-z0-9_]*)\}/', static function (array $m) use (&$missing): string {
		$val = contract_env($m[1]);
		if ($val === '') {
			$missing[$m[1]] = true;
		}
		return $val;
	}, $value);
	return is_string($replaced) ? $replaced : $value;
}

function contract_excerpt(string $text, int $max = 80): string
{
	$oneLine = str_replace(["\r", "\n"], ' ', $text);
	if (strlen($oneLine) <= $max) {
		return $oneLine;
	}
	return substr($oneLine, 0, $max) . '…';
}

/**
 * 解析 JSON 路径（点号分隔，支持数组下标）。
 *
 * @param mixed $data
 * @return array{found:bool, value:mixed}
 */
function contract_json_resolve($data, string $path): array
{
	if ($path === '') {
		return ['found' => true, 'value' => $data];
	}
	$current = $data;
	foreach (explode('.', $path) as $segment) {
		if (!is_array($current)) {
			return ['found' => false, 'value' => null];
		}
		if (array_key_exists($segment, $current)) {
			$current = $current[$segment];
			continue;
		}
		if (ctype_digit($segment) && array_key_exists((int)$segment, $current)) {
			$current = $current[(int)$segment];
			continue;
		}
		return ['found' => false, 'value' => null];
	}
	return ['found' => true, 'value' => $current];
}

/**
 * 评估静态检查项，返回错误列表（空数组 = 通过）。
 *
 * @param array<int, mixed> $checks
 * @return array<int, string>
 */
function contract_eval_static_checks(array $checks, string $root): array
{
	$errors = [];
	foreach ($checks as $idx => $check) {
		if (!is_array($check)) {
			$errors[] = "static_checks[{$idx}] 不是对象";
			continue;
		}
		$rel = (string)($check['file'] ?? '');
		if ($rel === '') {
			$errors[] = "static_checks[{$idx}] 缺少 file";
			continue;
		}
		$rel = ltrim(str_replace('\\', '/', $rel), '/');
		$abs = $root . '/' . $rel;
		$requireExists = array_key_exists('exists', $check) ? (bool)$check['exists'] : true;
		if (!is_file($abs)) {
			if ($requireExists) {
				$errors[] = "文件不存在：{$rel}";
			}
			continue;
		}
		if (!$requireExists) {
			$errors[] = "文件不应存在：{$rel}";
			continue;
		}
		$content = file_get_contents($abs);
		if ($content === false) {
			$errors[] = "无法读取：{$rel}";
			continue;
		}

		foreach ((array)($check['contains'] ?? []) as $needle) {
			if (!is_string($needle) || $needle === '') {
				continue;
			}
			if (strpos($content, $needle) === false) {
				$errors[] = "{$rel} 缺少片段：" . contract_excerpt($needle);
			}
		}
		foreach ((array)($check['not_contains'] ?? []) as $needle) {
			if (!is_string($needle) || $needle === '') {
				continue;
			}
			if (strpos($content, $needle) !== false) {
				$errors[] = "{$rel} 不应包含：" . contract_excerpt($needle);
			}
		}
		foreach ((array)($check['regex'] ?? []) as $pattern) {
			if (!is_string($pattern) || $pattern === '') {
				continue;
			}
			$matched = @preg_match($pattern, $content);
			if ($matched !== 1) {
				$errors[] = "{$rel} 未匹配正则：{$pattern}";
			}
		}

		if (isset($check['json_checks'])) {
			$decoded = json_decode($content, true);
			if (!is_array($decoded)) {
				$errors[] = "{$rel} 不是合法 JSON";
				continue;
			}
			foreach ((array)$check['json_checks'] as $jidx => $jcheck) {
				if (!is_array($jcheck)) {
					$errors[] = "{$rel} json_checks[{$jidx}] 不是对象";
					continue;
				}
				$path = (string)($jcheck['path'] ?? '');
				$resolved = contract_json_resolve($decoded, $path);
				if (!$resolved['found']) {
					$errors[] = "{$rel} JSON 路径不存在：{$path}";
					continue;
				}
				$value = $resolved['value'];
				if (isset($jcheck['where']) && is_array($jcheck['where'])) {
					if (!is_array($value)) {
						$errors[] = "{$rel} JSON 路径 {$path} 不是数组，无法按 where 过滤";
						continue;
					}
					$filtered = [];
					foreach ($value as $row) {
						if (!is_array($row)) {
							continue;
						}
						$ok = true;
						foreach ($jcheck['where'] as $wk => $wv) {
							if (!array_key_exists($wk, $row) || $row[$wk] !== $wv) {
								$ok = false;
								break;
							}
						}
						if ($ok) {
							$filtered[] = $row;
						}
					}
					$value = $filtered;
				}
				if (array_key_exists('equals', $jcheck)) {
					if ($value !== $jcheck['equals']) {
						$errors[] = "{$rel} JSON {$path} 期望为 " . json_encode($jcheck['equals'], JSON_UNESCAPED_UNICODE)
							. '，实际为 ' . json_encode($value, JSON_UNESCAPED_UNICODE);
					}
				}
				if (array_key_exists('min', $jcheck) || array_key_exists('max', $jcheck)) {
					$numeric = null;
					if (is_array($value)) {
						$numeric = count($value);
					} elseif (is_int($value) || is_float($value)) {
						$numeric = $value;
					} elseif (is_string($value) && is_numeric($value)) {
						$numeric = $value + 0;
					}
					if ($numeric === null) {
						$errors[] = "{$rel} JSON {$path} 不是可比较的数值/数组";
					} else {
						if (array_key_exists('min', $jcheck) && $numeric < $jcheck['min']) {
							$errors[] = "{$rel} JSON {$path} 小于下限 {$jcheck['min']}（实际 {$numeric}）";
						}
						if (array_key_exists('max', $jcheck) && $numeric > $jcheck['max']) {
							$errors[] = "{$rel} JSON {$path} 超过上限 {$jcheck['max']}（实际 {$numeric}）";
						}
					}
				}
			}
		}
	}
	return $errors;
}

/** 递归字段子集断言（expected 中出现的字段必须与 actual 匹配） */
function contract_assert_fields($expected, $actual, string $prefix, array &$errors): void
{
	if (is_array($expected)) {
		if (!is_array($actual)) {
			$errors[] = "字段 {$prefix} 类型不匹配（期望数组/对象）";
			return;
		}
		// 列表：逐项比对（actual 至少包含 expected 的元素）
		if (array_is_list($expected)) {
			foreach ($expected as $idx => $expItem) {
				if (!array_key_exists($idx, $actual)) {
					$errors[] = "字段 {$prefix}[{$idx}] 缺失";
					continue;
				}
				contract_assert_fields($expItem, $actual[$idx], $prefix . '[' . $idx . ']', $errors);
			}
			return;
		}
		foreach ($expected as $key => $expVal) {
			$keyStr = (string)$key;
			$path = $prefix === '' ? $keyStr : $prefix . '.' . $keyStr;
			// 支持 expected 里直接写点号路径（如 "data.id"）
			if (strpos($keyStr, '.') !== false && !array_key_exists($keyStr, $actual)) {
				$resolved = contract_json_resolve($actual, $keyStr);
				if (!$resolved['found']) {
					$errors[] = "字段 {$path} 缺失";
					continue;
				}
				contract_assert_fields($expVal, $resolved['value'], $path, $errors);
				continue;
			}
			if (!array_key_exists($key, $actual)) {
				$errors[] = "字段 {$path} 缺失";
				continue;
			}
			contract_assert_fields($expVal, $actual[$key], $path, $errors);
		}
		return;
	}
	if ($expected !== $actual) {
		$errors[] = "字段 {$prefix} 期望 " . json_encode($expected, JSON_UNESCAPED_UNICODE)
			. '，实际 ' . json_encode($actual, JSON_UNESCAPED_UNICODE);
	}
}

/** 包络 shape 需要的顶层键（成功包络固定 success/code/msg/data/meta） */
function contract_shape_keys($shape): ?array
{
	if (is_array($shape)) {
		return array_values(array_map('strval', $shape));
	}
	if (!is_string($shape) || $shape === '') {
		return null;
	}
	$map = [
		'success' => ['success', 'code', 'msg', 'data', 'meta'],
		'envelope' => ['success', 'code', 'msg', 'data', 'meta'],
		'error' => ['success', 'code', 'msg', 'data', 'meta'],
		'a1' => ['success', 'code', 'msg'],
		'a2' => ['success', 'code', 'msg', 'redirect', 'data', 'meta'],
		'legacy' => ['success', 'code', 'msg', 'redirect'],
	];
	return $map[$shape] ?? null;
}
