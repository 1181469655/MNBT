<?php
/**
 * 核心路由元数据与插件路由审计（R14/P2-3）
 *
 * 用法（需 PHP >= 8.2）：
 *   php tools/audit-routes.php                   输出文本审计报告（默认）
 *   php tools/audit-routes.php --format=text     同上
 *   php tools/audit-routes.php --format=json     输出 JSON 审计报告
 *
 * 退出码：0=通过（允许存在 warning），1=存在错误项，2=参数错误。
 *
 * 审计项：
 *   1. 核心路由元数据完整性（summary/response/tags/errors/idempotent）与写路由幂等声明
 *   2. 核心路由 method+path 重复（插件路由按 A9 允许跨插件同路径，不参与本项）
 *   3. 路径命名（PRD §4.10：/v1/{scope}/{resource}，kebab-case，参数 {name}）
 *   4. scope 与 auth 组合（admin/user/docker/public/open/ext）
 *   5. 核心路由不得出现 ?gn=（路由路径与 routes.php 源码）
 *   6. src/Modules 不得残留旧响应写法（json_exit/mnbt_json_encode/exit(json_encode/字符串码值），
 *      白名单：A1/A9 冻结文件 Docker/Open/**、Plugin/PluginAjax.php
 *   7. 插件路由基线（tests/contract/plugin-routes-baseline.json）：计数 110/71、规范哈希不变、路径前缀白名单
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
require_once $root . '/tools/lib/RouteAuditCore.php';
require_once $root . '/tools/lib/RouteAuditPlugin.php';

$format = 'text';
for ($i = 1; $i < count($argv); $i++) {
	$arg = (string)$argv[$i];
	if ($arg === '--help' || $arg === '-h') {
		fwrite(STDOUT, "用法：php tools/audit-routes.php [--format=text|json]\n");
		exit(0);
	}
	if (str_starts_with($arg, '--format=')) {
		$format = substr($arg, 9);
	} elseif ($arg === '--format' && isset($argv[$i + 1])) {
		$format = (string)$argv[++$i];
	} else {
		fwrite(STDERR, "未知参数：{$arg}\n");
		exit(2);
	}
}
if ($format !== 'text' && $format !== 'json') {
	fwrite(STDERR, "不支持的输出格式：{$format}（可选 text|json）\n");
	exit(2);
}

$coreResult = RouteAuditCore::audit($root);
$pluginResult = RouteAuditPlugin::audit($root);
$errors = array_merge($coreResult['errors'], $pluginResult['errors']);
$warnings = $coreResult['warnings'];
$ok = $errors === [];
$report = [
	'generated_by' => 'tools/audit-routes.php',
	'ok' => $ok,
	'core' => $coreResult['core'],
	'plugin' => $pluginResult['plugin'],
	'errors' => $errors,
	'warnings' => $warnings,
	'stats' => ['errors' => count($errors), 'warnings' => count($warnings)],
];

if ($format === 'json') {
	echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
	exit($ok ? 0 : 1);
}

$core = $report['core'];
$plugin = $report['plugin'];
$scopeParts = [];
foreach ($core['by_scope'] as $scopeName => $scopeCount) {
	$scopeParts[] = $scopeName . '=' . $scopeCount;
}
$responseParts = [];
foreach ($core['by_response'] as $responseName => $responseCount) {
	$responseParts[] = $responseName . '=' . $responseCount;
}
echo "核心路由审计\n";
echo '  路由总数：' . $core['total'] . '（' . implode(' / ', $scopeParts) . "）\n";
echo '  响应类型：' . implode(' / ', $responseParts) . "\n";
echo '  幂等写路由：' . $core['idempotent'] . " 条\n";
echo '  非 JSON 路由：' . count($core['non_json']) . " 条\n";
foreach ($core['non_json'] as $item) {
	echo '    - ' . $item['method'] . ' ' . $item['path'] . ' => ' . $item['response'] . "\n";
}
echo '  警告：' . count($warnings) . " 条\n";
foreach ($warnings as $item) {
	echo '    [WARN][' . $item['check'] . '] ' . $item['message'] . "\n";
}
echo '  错误：' . count($errors) . " 条\n";
foreach ($errors as $item) {
	echo '    [FAIL][' . $item['check'] . '] ' . $item['message'] . "\n";
}
echo "插件路由基线\n";
echo '  register_route=' . $plugin['register_route'] . ' register_ajax=' . $plugin['register_ajax']
	. ' counts=' . ($plugin['counts_ok'] ? 'OK' : 'FAIL')
	. ' hash=' . ($plugin['hash_ok'] ? 'OK' : 'FAIL')
	. ' allowlist=' . ($plugin['allowlist_ok'] ? 'OK' : 'FAIL') . "\n";
foreach ($plugin['by_plugin'] as $slug => $stats) {
	echo '    - ' . $slug . ': register_route=' . $stats['register_route'] . ' register_ajax=' . $stats['register_ajax'] . "\n";
}
echo '结果：' . ($ok ? 'PASS' : 'FAIL') . '（错误 ' . count($errors) . '，警告 ' . count($warnings) . "）\n";
exit($ok ? 0 : 1);
