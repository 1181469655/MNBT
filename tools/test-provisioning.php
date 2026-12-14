<?php
/**
 * 支付与开通链路回归（PRD 阶段 3 / P3-4）
 *
 * 纯 PHP 离线用例：直接加载 FormBuilder / DeployStepResolver，不依赖数据库与外网。
 * gettj 的网络读取用本机临时 PHP 内置服务器验证，不访问外部地址。
 *
 * 用法（PHP >= 8.2）：php tools/test-provisioning.php
 * 退出码：0=全部通过；1=存在失败。
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
	exit("仅限 CLI 运行\n");
}

$root = dirname(__DIR__);
$state = ['pass' => 0, 'fail' => 0, 'failures' => []];

function prov_assert(string $name, bool $ok, string $detail = ''): void
{
	if ($ok) {
		$GLOBALS['state']['pass']++;
		return;
	}
	$GLOBALS['state']['fail']++;
	$GLOBALS['state']['failures'][] = $detail === '' ? $name : $name . '（' . $detail . '）';
}

if (!function_exists('mnbt_secret_decrypt')) {
	/** 离线解密桩：仅模拟 enc1: 前缀，避免依赖真实密钥环境 */
	function mnbt_secret_decrypt($stored)
	{
		if (!is_string($stored) || !str_starts_with($stored, 'enc1:')) {
			return $stored;
		}
		return 'plain:' . substr($stored, 5);
	}
}

require_once $root . '/mail/vendor/autoload.php';

use MNBT\Modules\Provisioning\Support\DeployStepResolver;
use MNBT\Modules\Provisioning\Support\FormBuilder;

echo "== FormBuilder 表单校验 ==\n";
$inp = json_encode([
	['blx' => 'title', 'cz' => 'title', 'bt' => '是', 'srlx' => '文本', 'cdxz' => '5'],
	['blx' => 'port', 'cz' => 'port', 'bt' => '否', 'srlx' => '数字', 'cdxz' => ''],
	['blx' => 'desc', 'cz' => 'desc', 'bt' => '否', 'srlx' => '文本', 'cdxz' => '4'],
], JSON_UNESCAPED_UNICODE);

$ok = FormBuilder::validate($inp, [
	'0' => ['title' => '站点'],
	'1' => ['port' => '8080'],
	'2' => ['desc' => '中文'],
]);
prov_assert('校验成功按 blx 收集', $ok === ['title' => '站点', 'port' => '8080', 'desc' => '中文'], var_export($ok, true));

$missing = FormBuilder::validate($inp, ['1' => ['port' => '8080']]);
prov_assert('必填缺失错误文案', $missing === ['code' => 0, 'msg' => '错误，表单未填写完整'], var_export($missing, true));

$notNumber = FormBuilder::validate($inp, ['0' => ['title' => '站点'], '1' => ['port' => 'abc']]);
prov_assert('数字字段类型错误文案', $notNumber === ['code' => 0, 'msg' => '错误，表单未按照要求填写！'], var_export($notNumber, true));

$tooLong = FormBuilder::validate($inp, ['0' => ['title' => '123456']]);
prov_assert('长度超限错误文案', $tooLong === ['code' => 0, 'msg' => '错误，表单内容长度已超过预设值5个字符！'], var_export($tooLong, true));

$tooLongCn = FormBuilder::validate($inp, ['0' => ['title' => '中文中文中文']]);
prov_assert('中文长度按字符计数', ($tooLongCn['code'] ?? null) === 0, var_export($tooLongCn, true));

$empty = FormBuilder::validate('not-json', 'bad-input');
prov_assert('非法表单配置按空表单处理', $empty === []);

echo "== FormBuilder 占位符替换 ==\n";
$yhc = ['sqluser' => 'dbu', 'sqlpass' => 'enc1:secret'];
$tpl = '[CN_HOST]:[cn_port]|[cn_user]|[cn_pass]|[cn_name]|[CN_DATE]|[sf_db]|[SF_DESC]';
$out = FormBuilder::replacePlaceholders($tpl, ['db' => 'mydb', 'desc' => '说明'], $yhc);
prov_assert(
	'系统占位符与 sf_ 占位符全部替换（大小写不敏感）',
	(bool)preg_match('/^localhost:3306\|dbu\|plain:secret\|dbu\|\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\|mydb\|说明$/', $out),
	$out
);
$noForm = FormBuilder::replacePlaceholders('[sf_db] [cn_user]', false, $yhc);
prov_assert('arr 为假时不替换 sf_ 占位符', $noForm === '[sf_db] dbu', $noForm);
$noPass = FormBuilder::replacePlaceholders('[cn_pass]', false, ['sqluser' => 'u']);
prov_assert('sqlpass 缺失替换为空串', $noPass === '', $noPass);

echo "== DeployStepResolver 白名单与未知步骤 ==\n";
$known = ['xjwj', 'xjwjj', 'delwj', 'delwjj', 'setwj', 'drsql', 'gettj', 'cxname', 'setyxml', 'setwjt', 'setphp'];
foreach ($known as $name) {
	prov_assert("已知步骤支持: $name", DeployStepResolver::supports($name) && is_callable(DeployStepResolver::resolve($name)));
}

function provision_step_probe(...$args): string
{
	$GLOBALS['provision_probe_called'] = true;
	return 'unexpected';
}

foreach (['system', 'exec', 'phpinfo', 'strlen', 'provision_step_probe', ''] as $bad) {
	prov_assert(
		"未知步骤拒绝: $bad",
		!DeployStepResolver::supports($bad) && DeployStepResolver::resolve($bad) === null
	);
}
$threw = false;
try {
	DeployStepResolver::run('system', ['cmd' => 'echo hi'], [], '', []);
} catch (InvalidArgumentException $e) {
	$threw = true;
}
prov_assert('未知步骤 run 抛出可预期异常且不执行任意函数', $threw && empty($GLOBALS['provision_probe_called']));

echo "== DeployStepResolver 步骤参数组装 ==\n";
$site = ['sqldz' => 'site', 'sqluser' => 'dbu', 'sqlpass' => 'enc1:pw', 'btid' => '42'];
$os = '/wwwroot/';
$dirCases = [
	['/', 'a.txt', '/wwwroot/site/a.txt'],
	['sub/dir', 'b.txt', '/wwwroot/site/sub/dir/b.txt'],
	['/sub/dir/', 'c.txt', '/wwwroot/site/sub/dir/c.txt'],
	['sub/', 'd.txt', '/wwwroot/site/sub/d.txt'],
];
foreach (['xjwj', 'xjwjj', 'delwj', 'delwjj'] as $name) {
	foreach ($dirCases as [$ml, $fileName, $expect]) {
		$got = DeployStepResolver::run($name, ['ml' => $ml, 'name' => $fileName], $site, $os, []);
		prov_assert("$name 路径拼接: $ml/$fileName", $got === $expect, var_export($got, true));
	}
}

$drsql = DeployStepResolver::run('drsql', ['ml' => '/sql/', 'name' => 'a.sql'], $site, $os, []);
prov_assert('drsql 返回路径与数据库用户', $drsql === ['/wwwroot/site/sql/a.sql', 'dbu'], var_export($drsql, true));

$rename = DeployStepResolver::run('cxname', ['lj' => 'old/dir', 'jne' => 'a.txt', 'xne' => 'b.txt'], $site, $os, []);
prov_assert('cxname 重命名参数', $rename === ['/wwwroot/site', '/old/dir/', 'a.txt', 'b.txt'], var_export($rename, true));
$renameRoot = DeployStepResolver::run('cxname', ['lj' => '/', 'jne' => 'x', 'xne' => 'y'], $site, $os, []);
prov_assert('cxname 根目录保持 /', $renameRoot === ['/wwwroot/site', '/', 'x', 'y'], var_export($renameRoot, true));

$runDir = DeployStepResolver::run('setyxml', ['lj' => 'run'], $site, $os, []);
prov_assert('setyxml 只补前导斜杠', $runDir === ['42', '/run', '/wwwroot/site'], var_export($runDir, true));
$runDirSlash = DeployStepResolver::run('setyxml', ['lj' => 'run/'], $site, $os, []);
prov_assert('setyxml 保留结尾斜杠', $runDirSlash === ['42', '/run/', '/wwwroot/site'], var_export($runDirSlash, true));
$runDirRoot = DeployStepResolver::run('setyxml', ['lj' => '/'], $site, $os, []);
prov_assert('setyxml 根目录保持 /', $runDirRoot === ['42', '/', '/wwwroot/site'], var_export($runDirRoot, true));

$tmpDir = sys_get_temp_dir() . '/mnbt-prov-' . getmypid() . '-' . bin2hex(random_bytes(4));
mkdir($tmpDir, 0700, true);
$fileTpl = $tmpDir . '/file.tpl';
file_put_contents($fileTpl, "u=[cn_user]\np=[cn_pass]\nx=[sf_x]\n");
$setwj = DeployStepResolver::run(
	'setwj',
	['ml' => 'inc', 'name' => 'config.php', 'nr' => $fileTpl],
	$site,
	$os,
	['x' => '42']
);
prov_assert(
	'setwj 读取模板并替换占位符',
	$setwj === ["u=dbu\np=plain:pw\nx=42\n", '/wwwroot/site/inc/config.php'],
	var_export($setwj, true)
);

$rewriteTpl = $tmpDir . '/rewrite.tpl';
file_put_contents($rewriteTpl, 'rewrite [cn_user] [sf_x]');
$setwjt = DeployStepResolver::run('setwjt', ['lj' => '/foo/bar', 'nr' => $rewriteTpl], $site, $os, ['x' => '42']);
prov_assert(
	'setwjt 替换伪静态并定位 rewrite 配置',
	$setwjt === ['rewrite dbu 42', '/www/server/panel/vhost/rewrite/site.conf'],
	var_export($setwjt, true)
);

$php = DeployStepResolver::run('setphp', ['php' => 'PHP-[sf_x]'], $site, $os, ['x' => '7.4']);
prov_assert('setphp 替换占位符并过滤非数字', $php === ['site', '74'], var_export($php, true));
$phpEmpty = DeployStepResolver::run('setphp', ['php' => 'none'], $site, $os, []);
prov_assert('setphp 无非数字时返回空数组', $phpEmpty === ['', ''], var_export($phpEmpty, true));
$phpEmptyForm = DeployStepResolver::run('setphp', ['php' => '[sf_x]'], $site, $os, ['x' => 'none']);
prov_assert('setphp 替换后为空返回空数组', $phpEmptyForm === ['', ''], var_export($phpEmptyForm, true));

echo "== DeployStepResolver gettj（本地临时服务器） ==\n";
function provision_free_port(): int
{
	$server = @stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
	if (!$server) {
		return 0;
	}
	$name = (string)stream_socket_get_name($server, false);
	fclose($server);
	$parts = explode(':', $name);
	return (int)end($parts);
}

function provision_stop_server($proc, array $pipes): void
{
	foreach ($pipes as $pipe) {
		if (is_resource($pipe)) {
			@fclose($pipe);
		}
	}
	if (is_resource($proc)) {
		@proc_terminate($proc);
		@proc_close($proc);
	}
}

$port = provision_free_port();
$proc = null;
$pipes = [];
$router = $tmpDir . '/router.php';
file_put_contents($router, "<?php\nheader('Content-Type: text/plain');\necho \$_SERVER['REQUEST_URI'] ?? '';\n");
if ($port > 0) {
	$descriptors = [
		0 => ['pipe', 'r'],
		1 => ['file', $tmpDir . '/server.out', 'a'],
		2 => ['file', $tmpDir . '/server.err', 'a'],
	];
	$proc = @proc_open([PHP_BINARY, '-S', '127.0.0.1:' . $port, $router], $descriptors, $pipes, $tmpDir);
	$ready = false;
	if (is_resource($proc)) {
		for ($i = 0; $i < 60; $i++) {
			$fp = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.1);
			if ($fp) {
				fclose($fp);
				$ready = true;
				break;
			}
			usleep(50000);
		}
	}
	if ($ready) {
		$body = DeployStepResolver::run(
			'gettj',
			['url' => '127.0.0.1:' . $port . '/echo', 'get' => 'a=[cn_user]&b=[sf_x]'],
			$site,
			$os,
			['x' => 'hello']
		);
		prov_assert('gettj 拼 http:// URL 并替换占位符', $body === '/echo?a=dbu&b=hello', var_export($body, true));
	} else {
		prov_assert('gettj 本地测试服务可启动', false, '无法启动本地 PHP 内置服务器');
	}
	provision_stop_server($proc, $pipes);
} else {
	prov_assert('gettj 本地测试端口可分配', false);
}

foreach (glob($tmpDir . '/*') ?: [] as $file) {
	@unlink($file);
}
@rmdir($tmpDir);

echo "== AppDeployController 迁移静态检查 ==\n";
$controllerPath = $root . '/src/Modules/User/Http/AppDeployController.php';
$controller = (string)file_get_contents($controllerPath);
prov_assert('AppDeployController 存在', is_file($controllerPath));
prov_assert('不再引用 user/fn.php', !str_contains($controller, 'user/fn.php'));
prov_assert('不再调用旧全局函数', !str_contains($controller, 'formcl(') && !str_contains($controller, 'tihs('));
prov_assert('接入 FormBuilder 与 DeployStepResolver',
	str_contains($controller, 'FormBuilder::validate(')
	&& str_contains($controller, 'FormBuilder::replacePlaceholders(')
	&& str_contains($controller, 'DeployStepResolver::resolve(')
);
prov_assert('旧文件 user/fn.php 已删除', !is_file($root . '/user/fn.php'));

echo "\n";
foreach ($state['failures'] as $failure) {
	echo "FAIL: $failure\n";
}
echo sprintf("开通链路回归: %d 通过, %d 失败\n", $state['pass'], $state['fail']);
exit($state['fail'] > 0 ? 1 : 0);
