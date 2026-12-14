<?php
/**
 * 契约用例数据库计数与 HTTP 请求执行（PRD §10.4 / P2-0）
 *
 * 由 tools/run-contracts.php 引入；依赖 tools/lib/ContractEvaluator.php 与 tests/contract/normalize.php。
 */

declare(strict_types=1);

/**
 * @param array<int, string> $tables
 * @return array<string, int>|null
 */
function contract_db_counts(array $tables): ?array
{
	$host = contract_env('MNBT_DB_HOST');
	$name = contract_env('MNBT_DB_NAME');
	if ($host === '' || $name === '' || !extension_loaded('pdo_mysql')) {
		return null;
	}
	try {
		$port = (int)(contract_env('MNBT_DB_PORT') ?: 3306);
		$conn = new \PDO(
			'mysql:host=' . $host . ';port=' . $port . ';dbname=' . $name . ';charset=utf8',
			contract_env('MNBT_DB_USER'),
			contract_env('MNBT_DB_PASS'),
			[
				\PDO::ATTR_ERRMODE => \PDO::ERRMODE_SILENT,
				\PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
			]
		);
		$counts = [];
		foreach ($tables as $table) {
			$table = str_replace('`', '', (string)$table);
			$stmt = $conn->query('SELECT COUNT(*) AS c FROM `' . $table . '`');
			$row = $stmt ? $stmt->fetch(\PDO::FETCH_ASSOC) : false;
			if ($stmt instanceof \PDOStatement) {
				$stmt->closeCursor();
			}
			$counts[$table] = is_array($row) ? (int)$row['c'] : -1;
		}
		$conn = null;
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
		if (contract_env('MNBT_DB_HOST') === '' || contract_env('MNBT_DB_NAME') === '' || !extension_loaded('pdo_mysql')) {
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
