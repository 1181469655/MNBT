<?php
/**
 * 关键链路回归用例脚手架（R11 / P1-9）
 *
 * 三条链路：支付回调基址（pay）、开通（provision）、密钥迁移（secret）。
 * 设计原则：能用纯函数断言的先离线跑；需要 HTTP / 数据库的用例在环境缺失时
 * 明确输出 SKIP 而不是假通过，CI 里配好环境变量即可变成硬断言。
 *
 * 用法（PHP >= 8.2）：
 *   php tools/test-flows.php                 # 跑全部用例
 *   php tools/test-flows.php --list          # 只列用例
 *   php tools/test-flows.php --only=secret   # 只跑某条链路
 *   php tools/test-flows.php --base=http://127.0.0.1:8080
 *
 * 环境变量：
 *   MNBT_BASE_URL          站点根地址（默认 http://127.0.0.1:8080）
 *   MNBT_DB_HOST/PORT/USER/PASS/NAME   数据库（缺省时数据库快照类断言记为 SKIP）
 *   MNBT_API_KEY           系统 API 密钥（$conf['api']），配了才做 gn=cfif 正例
 *   MNBT_DOCKER_NODE_ID / MNBT_DOCKER_NODE_KEYE    Docker 节点编号与 md5(ktmy.qmk)
 *   MNBT_PAY_NOTIFY_URL    可选：真实支付回调地址，配了就探测部署是否错位
 *
 * 退出码：0=全部通过（含 SKIP）；1=存在失败。
 */

declare(strict_types=1);

$root = dirname(__DIR__);

// ---- 参数与选项 ----
$options = ['list' => false, 'only' => '', 'base' => getenv('MNBT_BASE_URL') ?: 'http://127.0.0.1:8080'];
foreach (array_slice($argv, 1) as $arg) {
	if ($arg === '--list') {
		$options['list'] = true;
	} elseif (str_starts_with($arg, '--only=')) {
		$options['only'] = substr($arg, 7);
	} elseif (str_starts_with($arg, '--base=')) {
		$options['base'] = rtrim(substr($arg, 7), '/');
	}
}

$cases = [
	'pay' => '支付回调基址：单入口与公开通道可用，回调基址不落在子目录',
	'provision' => '开通链路：api/docker.php 鉴权与响应形状',
	'secret' => '密钥迁移：enc1: 密文往返、幂等、旧密钥/损坏密文判定',
];

if ($options['list']) {
	foreach ($cases as $name => $desc) {
		fwrite(STDOUT, sprintf("%-10s %s\n", $name, $desc));
	}
	exit(0);
}

// ---- 断言与用例框架 ----
$state = ['pass' => 0, 'fail' => 0, 'skip' => 0, 'failures' => []];

function flow_assert(string $name, bool $ok, string $detail = ''): void
{
	if ($ok) {
		$GLOBALS['state']['pass']++;
		return;
	}
	$GLOBALS['state']['fail']++;
	$GLOBALS['state']['failures'][] = $detail === '' ? $name : $name . '（' . $detail . '）';
}

function flow_skip(string $name, string $reason): void
{
	$GLOBALS['state']['skip']++;
	fwrite(STDOUT, "  SKIP " . $name . '：' . $reason . "\n");
}

/**
 * 发一个 HTTP 请求。
 *
 * @return array{status:int,headers:array<string,string>,body:string,error:string}
 */
function flow_http(string $method, string $url, array $form = [], array $headers = []): array
{
	$ch = curl_init();
	$lines = [];
	$headerLines = $headers;
	curl_setopt_array($ch, [
		CURLOPT_URL => $url,
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_FOLLOWLOCATION => false,
		CURLOPT_TIMEOUT => 15,
		CURLOPT_CONNECTTIMEOUT => 5,
		CURLOPT_CUSTOMREQUEST => strtoupper($method),
		CURLOPT_HEADERFUNCTION => function ($ch, $line) use (&$headerLines) {
			$trim = trim($line);
			if ($trim !== '' && strpos($trim, ':') !== false) {
				[$k, $v] = explode(':', $trim, 2);
				$headerLines[strtolower(trim($k))] = trim($v);
			}
			return strlen($line);
		},
	]);
	if ($form && strtoupper($method) !== 'GET') {
		curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($form));
	}
	$body = curl_exec($ch);
	$error = $body === false ? (string)curl_error($ch) : '';
	$status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
	curl_close($ch);
	return ['status' => $status, 'headers' => $headerLines, 'body' => is_string($body) ? $body : '', 'error' => $error];
}

/** 数据库快照（未配置数据库时返回 null，调用方记 SKIP） */
function flow_db_snapshot(array $tables): ?array
{
	$host = getenv('MNBT_DB_HOST') ?: '';
	$name = getenv('MNBT_DB_NAME') ?: '';
	if ($host === '' || $name === '' || !extension_loaded('pdo_mysql')) {
		return null;
	}
	try {
		$port = (int)(getenv('MNBT_DB_PORT') ?: 3306);
		$conn = new \PDO(
			'mysql:host=' . $host . ';port=' . $port . ';dbname=' . $name . ';charset=utf8',
			getenv('MNBT_DB_USER') ?: '',
			getenv('MNBT_DB_PASS') ?: '',
			[
				\PDO::ATTR_ERRMODE => \PDO::ERRMODE_SILENT,
				\PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
			]
		);
		$snapshot = [];
		foreach ($tables as $table) {
			$safeTable = str_replace('`', '', (string)$table);
			$stmt = $conn->query('SELECT COUNT(*) AS c FROM `' . $safeTable . '`');
			$row = $stmt ? $stmt->fetch(\PDO::FETCH_ASSOC) : false;
			if ($stmt instanceof \PDOStatement) {
				$stmt->closeCursor();
			}
			$snapshot[$table] = is_array($row) ? (int)$row['c'] : -1;
		}
		$conn = null;
		return $snapshot;
	} catch (\Throwable $e) {
		return null;
	}
}

function flow_json(string $body): ?array
{
	$decoded = json_decode($body, true);
	return is_array($decoded) ? $decoded : null;
}

// ---- 用例 1：支付回调基址 ----
function case_pay(string $base): void
{
	if (!function_exists('curl_init')) {
		flow_skip('pay', '缺少 curl 扩展');
		return;
	}
	$root = flow_http('GET', $base . '/');
	if ($root['error'] !== '') {
		flow_skip('pay', '站点不可达（' . $root['error'] . '），先启动本地站点或用 --base 指定地址');
		return;
	}
	flow_assert('站点根可访问', $root['status'] > 0, 'HTTP ' . $root['status']);
	// 回调基址依赖 R21 的基址计算：根路径不能落到 /admin、/user 子目录
	flow_assert('站点根重定向不落在后台子目录', !preg_match('#/(admin|user)/#i', (string)($root['headers']['location'] ?? '')));

	$captcha = flow_http('GET', $base . '/index.php?_r=/v1/public/captcha&action=get');
	flow_assert('公开通道可访问（单入口生效）', $captcha['status'] === 200, 'HTTP ' . $captcha['status']);
	flow_assert(
		'公开通道返回 JSON',
		strpos((string)($captcha['headers']['content-type'] ?? ''), 'application/json') !== false,
		(string)($captcha['headers']['content-type'] ?? '')
	);

	// 可选：真实回调地址探测（用于发现部署路径错位导致的 404/500）
	$notify = getenv('MNBT_PAY_NOTIFY_URL') ?: '';
	if ($notify === '') {
		flow_skip('支付回调地址连通', '未设置 MNBT_PAY_NOTIFY_URL');
		return;
	}
	$probe = flow_http('POST', $notify, ['trade_no' => '__probe__']);
	flow_assert('支付回调地址未被 404', $probe['status'] !== 404 && $probe['status'] !== 0, 'HTTP ' . $probe['status']);
	flow_assert(
		'支付回调未落到单入口（回调地址不能带 index.php?_r=）',
		strpos($notify, '/index.php') === false
	);
}

// ---- 用例 2：开通链路 ----
function case_provision(string $base): void
{
	if (!function_exists('curl_init')) {
		flow_skip('provision', '缺少 curl 扩展');
		return;
	}
	$url = $base . '/api/docker.php?gn=cfif';
	$snapshot = flow_db_snapshot(['MN_docker_node', 'MN_docker_user']);

	$missing = flow_http('POST', $url, []);
	if ($missing['error'] !== '') {
		flow_skip('provision', '站点不可达（' . $missing['error'] . '）');
		return;
	}
	$data = flow_json($missing['body']);
	flow_assert('入口返回 JSON', $data !== null, substr($missing['body'], 0, 120));
	flow_assert('缺参校验生效', ($data['code'] ?? 0) === 100, 'code=' . ($data['code'] ?? 'null'));

	$lowVersion = flow_http('POST', $url, [
		'mn_bh' => '1', 'mn_key' => 'x', 'mn_keye' => 'x', 'mn_vs' => '1', 'username' => 'probe',
	]);
	$lowData = flow_json($lowVersion['body']);
	flow_assert('低版本插件被拒绝', ($lowData['code'] ?? 0) === 300, 'code=' . ($lowData['code'] ?? 'null'));

	$badKey = flow_http('POST', $url, [
		'mn_bh' => '1', 'mn_key' => 'wrong-key', 'mn_keye' => 'x', 'mn_vs' => '15', 'username' => 'probe',
	]);
	$badData = flow_json($badKey['body']);
	flow_assert('错误系统密钥被拒绝', ($badData['code'] ?? 0) === 100, 'code=' . ($badData['code'] ?? 'null'));
	flow_assert('错误密钥不清空响应体', trim((string)($badData['msg'] ?? '')) !== '');

	$apiKey = getenv('MNBT_API_KEY') ?: '';
	$nodeId = getenv('MNBT_DOCKER_NODE_ID') ?: '';
	$nodeKeye = getenv('MNBT_DOCKER_NODE_KEYE') ?: '';
	if ($apiKey === '' || $nodeId === '' || $nodeKeye === '') {
		flow_skip('开通正例（cfif 200）', '未设置 MNBT_API_KEY / MNBT_DOCKER_NODE_ID / MNBT_DOCKER_NODE_KEYE');
	} else {
		$ok = flow_http('POST', $url, [
			'mn_bh' => $nodeId, 'mn_key' => $apiKey, 'mn_keye' => $nodeKeye, 'mn_vs' => '15', 'username' => 'probe',
		]);
		$okData = flow_json($ok['body']);
		flow_assert('连接验证通过', ($okData['code'] ?? 0) === 200, 'code=' . ($okData['code'] ?? 'null'));
	}

	if ($snapshot === null) {
		flow_skip('开通链路数据库快照', '未配置 MNBT_DB_*');
		return;
	}
	$after = flow_db_snapshot(['MN_docker_node', 'MN_docker_user']);
	flow_assert('拒绝类请求不写库', $after === $snapshot, json_encode(['before' => $snapshot, 'after' => $after], JSON_UNESCAPED_UNICODE));
}

// ---- 用例 3：密钥迁移 ----
function case_secret(string $root): void
{
	if (!defined('IN_CRONLITE')) {
		define('IN_CRONLITE', true);
	}
	if (!function_exists('openssl_encrypt')) {
		flow_skip('secret', '缺少 openssl 扩展（密文链路无法离线校验）');
		return;
	}
	require_once $root . '/src/Security/Secret.php';
	if (!function_exists('mnbt_secret_encrypt')) {
		flow_skip('secret', 'src/Security/Secret.php 未提供加解密函数');
		return;
	}
	// 固定测试密钥，避免写入 config.php
	$GLOBALS['mnbt_secret_key'] = str_repeat('a1', 32);
	$plain = 'p@ss-测试-0123456789';

	$cipher = mnbt_secret_encrypt($plain);
	flow_assert('密文带 enc1: 前缀', is_string($cipher) && strpos($cipher, 'enc1:') === 0, (string)$cipher);
	flow_assert('密文不是明文', $cipher !== $plain);
	flow_assert('解密可还原', mnbt_secret_decrypt($cipher) === $plain, (string)mnbt_secret_decrypt($cipher));
	flow_assert('加密幂等', mnbt_secret_encrypt($cipher) === $cipher);
	flow_assert('空值原样返回', mnbt_secret_encrypt('') === '' && mnbt_secret_decrypt('') === '');
	flow_assert('历史明文原样返回', mnbt_secret_decrypt('legacy-plain') === 'legacy-plain');
	flow_assert('同一明文两次密文不同（随机 nonce）', mnbt_secret_encrypt($plain) !== $cipher);
	flow_assert('正常密文不判为不可读', mnbt_secret_is_unreadable($cipher) === false);

	$tampered = substr($cipher, 0, -6) . 'AAAAAA';
	flow_assert('篡改密文判为不可读', mnbt_secret_is_unreadable($tampered) === true);
	$GLOBALS['mnbt_secret_key'] = str_repeat('b2', 32);
	flow_assert('换密钥后旧密文判为不可读', mnbt_secret_is_unreadable($cipher) === true);
	flow_assert('换密钥后解密返回空串', mnbt_secret_decrypt($cipher) === '');
}

// ---- 执行 ----
$selected = $options['only'] !== '' ? [$options['only']] : array_keys($cases);
foreach ($selected as $name) {
	if (!isset($cases[$name])) {
		fwrite(STDERR, '未知用例：' . $name . "\n");
		exit(1);
	}
	fwrite(STDOUT, '== ' . $name . '：' . $cases[$name] . "\n");
	if ($name === 'secret') {
		case_secret($root);
	} else {
		$base = $options['base'];
		$name === 'pay' ? case_pay($base) : case_provision($base);
	}
}

fwrite(STDOUT, sprintf("\n链路回归：%d 通过，%d 失败，%d 跳过\n", $state['pass'], $state['fail'], $state['skip']));
if ($state['failures']) {
	fwrite(STDOUT, "失败项：\n - " . implode("\n - ", $state['failures']) . "\n");
	exit(1);
}
exit(0);
