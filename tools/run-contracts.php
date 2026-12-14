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
require_once __DIR__ . '/lib/ContractEvaluator.php';
require_once __DIR__ . '/lib/ContractHttp.php';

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
