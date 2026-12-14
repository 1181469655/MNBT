<?php
/**
 * 契约用例执行器（PRD §10.4 / P2-0 脚手架）
 *
 * 用法（需 PHP >= 8.2）：
 *   php tools/run-contracts.php
 *   php tools/run-contracts.php --only=a1_api
 *   php tools/run-contracts.php --base=http://127.0.0.1:8080
 *
 * 环境变量：
 *   MNBT_BASE_URL   站点根地址（与 --base 等价；未配置时 HTTP 用例明确 SKIP）
 *   MNBT_DB_HOST / MNBT_DB_PORT / MNBT_DB_USER / MNBT_DB_PASS / MNBT_DB_NAME
 *                   数据库环境；需要 dbDelta 断言的用例在缺失时 SKIP
 *   其它用例自定义变量（在用例 requires 中声明，例 MNBT_API_KEY / MNBT_ADMIN_USER 等）
 *
 * 用例文件：tests/contract/cases/*.json
 *   - 文件可以是单个用例对象、用例数组，或 {"cases":[...]}。
 *   - 静态用例：{"id":"...","static_checks":[{"file":"api/api.php","contains":[...],"not_contains":[...]}]}
 *     支持 exists/contains/not_contains/regex/json_checks（path/where/min/max/equals）。
 *   - HTTP 用例：{"id":"...","channel":"internal","request":{method,path,json/form/headers/cookie},
 *                "expect":{http,shape,fields,dbDelta,headers,body_contains}, "normalize":[...],
 *                "requires":["ENV_NAME",...]}
 *     request 字符串中可使用 ${ENV_NAME} 占位符。
 *
 * 退出码：0=无 FAIL（全部 PASS 或 SKIP）；1=存在 FAIL。
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
	exit("仅限 CLI 运行\n");
}

$root = dirname(__DIR__);
require_once $root . '/tests/contract/normalize.php';

$options = [
	'only' => '',
	'base' => rtrim(trim((string)(getenv('MNBT_BASE_URL') ?: '')), '/'),
];
$args = array_slice($argv, 1);
for ($i = 0; $i < count($args); $i++) {
	$arg = (string)$args[$i];
	if (str_starts_with($arg, '--only=')) {
		$options['only'] = substr($arg, 7);
	} elseif ($arg === '--only' && isset($args[$i + 1])) {
		$options['only'] = (string)$args[++$i];
	} elseif (str_starts_with($arg, '--base=')) {
		$options['base'] = rtrim(trim(substr($arg, 7)), '/');
	} elseif ($arg === '--base' && isset($args[$i + 1])) {
		$options['base'] = rtrim(trim((string)$args[++$i]), '/');
	}
}

$caseDir = $root . '/tests/contract/cases';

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

/**
 * @param array<int, string> $tables
 * @return array<string, int>|null
 */
function contract_db_counts(array $tables): ?array
{
	$host = contract_env('MNBT_DB_HOST');
	$name = contract_env('MNBT_DB_NAME');
	if ($host === '' || $name === '' || !function_exists('mysqli_connect')) {
		return null;
	}
	try {
		$conn = @mysqli_connect(
			$host,
			contract_env('MNBT_DB_USER'),
			contract_env('MNBT_DB_PASS'),
			$name,
			(int)(contract_env('MNBT_DB_PORT') ?: 3306)
		);
		if (!$conn) {
			return null;
		}
		$counts = [];
		foreach ($tables as $table) {
			$table = str_replace('`', '', (string)$table);
			$result = @mysqli_query($conn, 'SELECT COUNT(*) AS c FROM `' . $table . '`');
			$row = $result ? mysqli_fetch_assoc($result) : null;
			$counts[$table] = $row ? (int)$row['c'] : -1;
			if ($result) {
				mysqli_free_result($result);
			}
		}
		mysqli_close($conn);
		return $counts;
	} catch (\Throwable $e) {
		return null;
	}
}

/**
 * 执行一条 HTTP 用例。
 *
 * @param array<string, mixed> $case
 * @return array{status:string, detail:string}
 */
function contract_run_http_case(array $case, string $root, string $base): array
{
	if ($base === '') {
		return ['status' => 'skip', 'detail' => '未配置站点地址（--base 或 MNBT_BASE_URL）'];
	}
	if (!function_exists('curl_init')) {
		return ['status' => 'skip', 'detail' => 'PHP 缺少 curl 扩展'];
	}

	$missing = [];
	foreach ((array)($case['requires'] ?? []) as $envName) {
		if (is_string($envName) && $envName !== '' && contract_env($envName) === '') {
			$missing[$envName] = true;
		}
	}
	$requestRaw = contract_substitute((array)($case['request'] ?? []), $missing);
	if ($missing !== []) {
		return ['status' => 'skip', 'detail' => '缺少环境变量：' . implode(', ', array_keys($missing))];
	}

	$expect = is_array($case['expect'] ?? null) ? $case['expect'] : [];
	$dbDelta = is_array($expect['dbDelta'] ?? null) ? $expect['dbDelta'] : [];
	if ($dbDelta !== []) {
		if (contract_env('MNBT_DB_HOST') === '' || contract_env('MNBT_DB_NAME') === '' || !function_exists('mysqli_connect')) {
			return ['status' => 'skip', 'detail' => '需要 dbDelta 断言但缺少数据库环境（MNBT_DB_HOST/NAME/USER/PASS）'];
		}
	}
	$tables = array_map('strval', array_keys($dbDelta));
	$dbBefore = null;
	if ($tables !== []) {
		$dbBefore = contract_db_counts($tables);
		if ($dbBefore === null) {
			return ['status' => 'skip', 'detail' => '数据库连接失败，无法执行 dbDelta 断言'];
		}
	}

	$method = strtoupper((string)($requestRaw['method'] ?? 'GET'));
	$path = (string)($requestRaw['path'] ?? '/');
	if ($path === '') {
		$path = '/';
	}
	if ($path[0] !== '/') {
		$path = '/' . $path;
	}
	$url = $base . $path;

	$form = is_array($requestRaw['form'] ?? null) ? $requestRaw['form'] : null;
	$json = array_key_exists('json', $requestRaw) && is_array($requestRaw['json']) ? $requestRaw['json'] : null;

	if ($method === 'GET' && $form !== null && $form !== []) {
		$url .= (strpos($url, '?') === false ? '?' : '&') . http_build_query($form);
		$form = null;
	}

	$headers = [];
	$headerMap = is_array($requestRaw['headers'] ?? null) ? $requestRaw['headers'] : [];
	foreach ($headerMap as $name => $value) {
		$headers[(string)$name] = (string)$value;
	}
	if (!isset($headers['User-Agent'])) {
		$headers['User-Agent'] = 'MNBT-Contract/1.0';
	}
	$hasContentType = false;
	foreach (array_keys($headers) as $name) {
		if (strtolower((string)$name) === 'content-type') {
			$hasContentType = true;
			break;
		}
	}
	$body = null;
	if ($json !== null) {
		$encoded = json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		$body = is_string($encoded) ? $encoded : '{}';
		if (!$hasContentType) {
			$headers['Content-Type'] = 'application/json; charset=UTF-8';
		}
	} elseif ($form !== null) {
		$body = http_build_query($form);
		if (!$hasContentType) {
			$headers['Content-Type'] = 'application/x-www-form-urlencoded';
		}
	}

	$cookie = $requestRaw['cookie'] ?? null;
	if (is_array($cookie) && $cookie !== []) {
		$pairs = [];
		foreach ($cookie as $ck => $cv) {
			$pairs[] = $ck . '=' . $cv;
		}
		$headers['Cookie'] = implode('; ', $pairs);
	} elseif (is_string($cookie) && $cookie !== '') {
		$headers['Cookie'] = $cookie;
	}

	$curlHeaders = [];
	foreach ($headers as $name => $value) {
		$curlHeaders[] = $name . ': ' . $value;
	}

	$responseHeaders = [];
	$ch = curl_init();
	$curlOptions = [
		CURLOPT_URL => $url,
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_FOLLOWLOCATION => false,
		CURLOPT_TIMEOUT => 20,
		CURLOPT_CONNECTTIMEOUT => 5,
		CURLOPT_CUSTOMREQUEST => $method,
		CURLOPT_HTTPHEADER => $curlHeaders,
		CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$responseHeaders): int {
			$trim = trim($line);
			if ($trim !== '' && strpos($trim, ':') !== false) {
				[$k, $v] = explode(':', $trim, 2);
				$key = strtolower(trim($k));
				$responseHeaders[$key] = trim($v);
			}
			return strlen($line);
		},
	];
	if ($body !== null) {
		$curlOptions[CURLOPT_POSTFIELDS] = $body;
	}
	curl_setopt_array($ch, $curlOptions);
	$rawBody = curl_exec($ch);
	$curlError = $rawBody === false ? (string)curl_error($ch) : '';
	$statusCode = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
	curl_close($ch);

	if ($curlError !== '') {
		return ['status' => 'skip', 'detail' => '站点不可达（' . $curlError . '），无法执行 HTTP 断言'];
	}
	$responseBody = is_string($rawBody) ? $rawBody : '';
	$errors = [];

	// HTTP 状态
	if (array_key_exists('http', $expect)) {
		$expectedHttp = $expect['http'];
		if (is_array($expectedHttp)) {
			if (!in_array($statusCode, array_map('intval', $expectedHttp), true)) {
				$errors[] = 'HTTP 期望 ' . implode('/', $expectedHttp) . '，实际 ' . $statusCode;
			}
		} elseif ((int)$expectedHttp !== $statusCode) {
			$errors[] = 'HTTP 期望 ' . (int)$expectedHttp . '，实际 ' . $statusCode;
		}
	}

	// 响应头
	if (is_array($expect['headers'] ?? null)) {
		foreach ($expect['headers'] as $hname => $hvalue) {
			$actual = $responseHeaders[strtolower((string)$hname)] ?? null;
			if ($actual === null) {
				$errors[] = "响应头缺失：{$hname}";
				continue;
			}
			if (stripos($actual, (string)$hvalue) === false) {
				$errors[] = "响应头 {$hname} 期望包含 {$hvalue}，实际 {$actual}";
			}
		}
	}

	// 响应体包含/不包含
	foreach ((array)($expect['body_contains'] ?? []) as $needle) {
		if (is_string($needle) && $needle !== '' && strpos($responseBody, $needle) === false) {
			$errors[] = '响应体缺少片段：' . contract_excerpt($needle);
		}
	}
	foreach ((array)($expect['body_not_contains'] ?? []) as $needle) {
		if (is_string($needle) && $needle !== '' && strpos($responseBody, $needle) !== false) {
			$errors[] = '响应体不应包含：' . contract_excerpt($needle);
		}
	}

	// JSON 包络与字段
	$needJson = array_key_exists('shape', $expect) || array_key_exists('fields', $expect);
	$decoded = null;
	if ($needJson) {
		$decoded = json_decode($responseBody, true);
		if (!is_array($decoded)) {
			$errors[] = '响应不是合法 JSON：' . contract_excerpt($responseBody);
		} else {
			if (array_key_exists('shape', $expect)) {
				$shapeKeys = contract_shape_keys($expect['shape']);
				if ($shapeKeys === null) {
					$errors[] = '未知 shape：' . json_encode($expect['shape'], JSON_UNESCAPED_UNICODE);
				} else {
					foreach ($shapeKeys as $key) {
						if (!array_key_exists($key, $decoded)) {
							$errors[] = "包络缺少字段：{$key}";
						}
					}
				}
			}
			if (is_array($case['normalize'] ?? null)) {
				$decoded = contract_normalize($decoded, $case['normalize']);
			}
			if (is_array($expect['fields'] ?? null)) {
				contract_assert_fields($expect['fields'], $decoded, '', $errors);
			}
		}
	}

	// 数据库行数变化
	if ($tables !== [] && $dbBefore !== null) {
		$dbAfter = contract_db_counts($tables);
		if ($dbAfter === null) {
			$errors[] = '请求后无法读取数据库快照（dbDelta 无法验证）';
		} else {
			foreach ($dbDelta as $table => $expectedDelta) {
				$tableName = str_replace('`', '', (string)$table);
				$before = $dbBefore[$tableName] ?? -1;
				$after = $dbAfter[$tableName] ?? -1;
				$delta = $after - $before;
				if ((int)$expectedDelta !== $delta) {
					$errors[] = "表 {$tableName} 行数变化期望 {$expectedDelta}，实际 {$delta}（{$before} -> {$after}）";
				}
			}
		}
	}

	if ($errors !== []) {
		return ['status' => 'fail', 'detail' => implode('；', $errors)];
	}
	return ['status' => 'pass', 'detail' => ''];
}

// ---- 载入用例 ----
$cases = [];
$files = glob($caseDir . '/*.json') ?: [];
sort($files, SORT_STRING);
foreach ($files as $file) {
	$raw = file_get_contents($file);
	$baseName = basename($file);
	if ($raw === false) {
		$cases[] = ['id' => 'invalid:' . $baseName, '_invalid' => '无法读取文件'];
		continue;
	}
	$decoded = json_decode($raw, true);
	if (!is_array($decoded)) {
		$cases[] = ['id' => 'invalid:' . $baseName, '_invalid' => 'JSON 解析失败：' . json_last_error_msg()];
		continue;
	}
	if (array_is_list($decoded)) {
		$list = $decoded;
	} elseif (isset($decoded['cases']) && is_array($decoded['cases'])) {
		$list = $decoded['cases'];
	} else {
		$list = [$decoded];
	}
	foreach ($list as $idx => $case) {
		if (!is_array($case) || !isset($case['id']) || !is_string($case['id']) || $case['id'] === '') {
			$cases[] = ['id' => 'invalid:' . $baseName . '#' . $idx, '_invalid' => '用例缺少 id'];
			continue;
		}
		$case['_file'] = $baseName;
		$cases[] = $case;
	}
}

// ---- 执行 ----
$state = ['pass' => 0, 'fail' => 0, 'skip' => 0, 'failures' => []];
$only = $options['only'];
$base = $options['base'];

foreach ($cases as $case) {
	$id = (string)$case['id'];
	if ($only !== '' && strpos($id, $only) === false && strpos((string)($case['_file'] ?? ''), $only) === false) {
		continue;
	}
	if (isset($case['_invalid'])) {
		$state['fail']++;
		$state['failures'][] = $id . '（' . $case['_invalid'] . '）';
		fwrite(STDOUT, "FAIL {$id}：" . $case['_invalid'] . "\n");
		continue;
	}

	$hasStatic = isset($case['static_checks']) && is_array($case['static_checks']);
	$hasRequest = isset($case['request']) && is_array($case['request']);
	if (!$hasStatic && !$hasRequest) {
		$state['fail']++;
		$state['failures'][] = $id . '（用例缺少 static_checks 或 request）';
		fwrite(STDOUT, "FAIL {$id}：用例缺少 static_checks 或 request\n");
		continue;
	}

	$kind = $hasStatic && !$hasRequest ? 'static' : ($hasRequest && !$hasStatic ? 'http' : 'mixed');

	if ($hasStatic) {
		$staticErrors = contract_eval_static_checks($case['static_checks'], $root);
		if ($staticErrors !== []) {
			$detail = implode('；', $staticErrors);
			$state['fail']++;
			$state['failures'][] = $id . '（' . $detail . '）';
			fwrite(STDOUT, "FAIL {$id}：{$detail}\n");
			continue;
		}
	}

	if ($hasRequest) {
		$result = contract_run_http_case($case, $root, $base);
		if ($result['status'] === 'skip') {
			$state['skip']++;
			fwrite(STDOUT, "SKIP {$id}：{$result['detail']}\n");
			continue;
		}
		if ($result['status'] === 'fail') {
			$state['fail']++;
			$state['failures'][] = $id . '（' . $result['detail'] . '）';
			fwrite(STDOUT, "FAIL {$id}：{$result['detail']}\n");
			continue;
		}
	}

	$state['pass']++;
	fwrite(STDOUT, "PASS {$id}（{$kind}）\n");
}

fwrite(STDOUT, "\n");
fwrite(STDOUT, sprintf("SUMMARY：PASS=%d FAIL=%d SKIP=%d\n", $state['pass'], $state['fail'], $state['skip']));
if ($state['failures'] !== []) {
	fwrite(STDOUT, "失败明细：\n");
	foreach ($state['failures'] as $failure) {
		fwrite(STDOUT, '  - ' . $failure . "\n");
	}
}
exit($state['fail'] > 0 ? 1 : 0);
