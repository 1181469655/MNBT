<?php
/**
 * 页面回归基础契约（PRD 阶段 3 / P3-0）
 *
 * 纯 PHP 静态断言 + 主题引擎离线加载，不依赖数据库 / HTTP 服务。
 * 只覆盖阶段 3 搬迁后仍须持久存在的基础契约（A4 主题契约、规范仪表盘入口），
 * 旧别名页 / 旧 tdesign 视图在 P3-2、P3-3 删除后本脚本仍需通过。
 *
 * 用法（PHP >= 8.2）：php tools/test-pages.php
 * 退出码：0=全部通过；1=存在失败。
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
	exit("仅限 CLI 运行\n");
}

$root = dirname(__DIR__);
$state = ['pass' => 0, 'fail' => 0, 'failures' => []];

function page_assert(string $name, bool $ok, string $detail = ''): void
{
	if ($ok) {
		$GLOBALS['state']['pass']++;
		return;
	}
	$GLOBALS['state']['fail']++;
	$GLOBALS['state']['failures'][] = $detail === '' ? $name : $name . '（' . $detail . '）';
}

function page_read(string $rel): string
{
	$path = $GLOBALS['root'] . '/' . $rel;
	return is_file($path) ? (string)file_get_contents($path) : '';
}

echo "== 规范仪表盘入口 ==\n";
$requiredFiles = [
	'admin/index.php',
	'user/index.php',
	'templates/tdesign/admin/index.php',
	'templates/tdesign/user/index.php',
	'templates/tdesign/admin/_spa_boot.php',
	'templates/tdesign/user/_spa_boot.php',
	'templates/tdesign/theme.json',
	'templates/tdesign/theme.php',
	'src/Support/Theme.php',
	'src/Support/Plugin.php',
];
foreach ($requiredFiles as $rel) {
	page_assert("入口存在: $rel", is_file($root . '/' . $rel));
}

$adminEntry = page_read('admin/index.php');
page_assert('admin/index.php 引入公共启动', str_contains($adminEntry, 'src/Kernel/Common.php'));
page_assert('admin/index.php 后台登录校验', str_contains($adminEntry, 'mnbt_admin_require_login()'));
page_assert('admin/index.php 渲染 index 视图', str_contains($adminEntry, "mnbt_admin_render('index')"));

$userEntry = page_read('user/index.php');
page_assert('user/index.php 引入公共启动', str_contains($userEntry, 'src/Kernel/Common.php'));
page_assert('user/index.php 用户登录校验', str_contains($userEntry, 'mnbt_user_require_login()'));
page_assert('user/index.php 渲染 index 视图', str_contains($userEntry, "mnbt_render('index')"));

$adminTpl = page_read('templates/tdesign/admin/index.php');
page_assert('admin 仪表盘模板 boot entry', str_contains($adminTpl, "\$td_entry = 'dashboard';"));
page_assert('admin 仪表盘模板 boot hash', str_contains($adminTpl, '#/dashboard'));
page_assert('admin 仪表盘模板注入 sy', str_contains($adminTpl, "\$td_inject['sy'] = \$sy;"));
page_assert('admin 仪表盘模板走 _spa_boot', str_contains($adminTpl, '_spa_boot.php'));

$userTpl = page_read('templates/tdesign/user/index.php');
page_assert('user 仪表盘模板 boot entry', str_contains($userTpl, "\$td_entry = 'dashboard';"));
page_assert('user 仪表盘模板 boot hash', str_contains($userTpl, '#/dashboard'));
page_assert('user 仪表盘模板走 _spa_boot', str_contains($userTpl, '_spa_boot.php'));

foreach (['admin', 'user'] as $scope) {
	$boot = page_read("templates/tdesign/$scope/_spa_boot.php");
	page_assert("$scope _spa_boot 输出 TD_BOOT", str_contains($boot, 'window.__TD_BOOT__'));
	page_assert("$scope _spa_boot 应用 spa.boot 过滤", str_contains($boot, "mnbt_apply_filters('spa.boot', \$boot)"));
	page_assert("$scope _spa_boot 引入 SPA 启动脚本", str_contains($boot, 'templates/tdesign/assets/td-boot.js'));
}

echo "== A4 主题渲染与覆盖机制 ==\n";
$themeSrc = page_read('src/Support/Theme.php');
$pluginSrc = page_read('src/Support/Plugin.php');
$themeNeedles = [
	'function mnbt_render(' => 'mnbt_render 定义',
	'function mnbt_admin_render(' => 'mnbt_admin_render 定义',
	'function mnbt_theme_resolve(' => '主题视图解析定义',
	'function mnbt_theme_include(' => 'partial 渲染定义',
	"render.' . \$scope . '.' . \$view" => 'render.{scope}.{view} 覆盖 filter',
];
foreach ($themeNeedles as $needle => $label) {
	page_assert("src/Support/Theme.php: $label", str_contains($themeSrc, $needle));
}
$pluginNeedles = [
	'function mnbt_register_page_override(' => '页面覆盖注册',
	'function mnbt_register_partial_override(' => 'partial 覆盖注册',
	'function mnbt_add_filter(' => 'filter 注册',
	'function mnbt_apply_filters(' => 'filter 执行',
];
foreach ($pluginNeedles as $needle => $label) {
	page_assert("src/Support/Plugin.php: $label", str_contains($pluginSrc, $needle));
}

// 离线加载主题/插件引擎：不依赖数据库/HTTP，验证契约函数可调用与覆盖短路语义
if (!defined('IN_CRONLITE')) {
	define('IN_CRONLITE', true);
}
if (!defined('ROOT')) {
	define('ROOT', $root . '/');
}
require_once $root . '/src/Support/Theme.php';
require_once $root . '/src/Support/Plugin.php';

$functions = [
	'mnbt_render',
	'mnbt_admin_render',
	'mnbt_theme_resolve',
	'mnbt_theme_include',
	'mnbt_register_page_override',
	'mnbt_register_partial_override',
	'mnbt_apply_filters',
];
foreach ($functions as $fn) {
	page_assert("函数已定义: $fn", function_exists($fn));
}

$resolvedUser = mnbt_theme_resolve('index', 'user');
$resolvedAdmin = mnbt_theme_resolve('index', 'admin');
page_assert(
	'用户仪表盘解析到 tdesign 模板',
	is_string($resolvedUser) && str_ends_with(str_replace('\\', '/', $resolvedUser), 'templates/tdesign/user/index.php'),
	(string)$resolvedUser
);
page_assert(
	'后台仪表盘解析到 tdesign 模板',
	is_string($resolvedAdmin) && str_ends_with(str_replace('\\', '/', $resolvedAdmin), 'templates/tdesign/admin/index.php'),
	(string)$resolvedAdmin
);

mnbt_add_filter('p3.test.filter', static function ($value) {
	return $value . ':ok';
}, 10);
page_assert('mnbt_apply_filters 串联执行', mnbt_apply_filters('p3.test.filter', 'p3') === 'p3:ok');

mnbt_register_page_override('user', 'index', static function ($vars) {
	return ['before' => '<!--b-->', 'after' => '<!--a-->'];
}, 5);
mnbt_register_page_override('user', 'index', static function ($vars) {
	return 'later-should-not-run';
}, 20);
$override = _mnbt_theme_first_override('render.user.index', []);
page_assert('页面覆盖 filter 已注册', is_array($override) && ($override['before'] ?? '') === '<!--b-->');
$GLOBALS['mnbt_plugin_filters']['render.user.index'] = [];

echo "== 迁移路径静态不变量（不依赖旧页面文件） ==\n";

/**
 * 扫描文件非注释行中的 require/include 语句，返回命中旧页面文件名的行号。
 * 旧别名页 / 旧 tdesign 视图在 P3-2、P3-3 删除后仍应保持为空。
 */
function page_legacy_require_hits(string $rel): array
{
	$pattern = '#\b(?:require|include)(?:_once)?\b[^;]*(?:/|\x27|")(?:sy|wjxz|idcdl|fn|cx|zj|dd|gg|sqlgl|webgl|cjgl|yhgl|glyh|list|add|set)\.php#i';
	$hits = [];
	foreach (file($GLOBALS['root'] . '/' . $rel) ?: [] as $i => $line) {
		$t = ltrim($line);
		if ($t === '' || $t[0] === '*' || $t[0] === '#' || str_starts_with($t, '//')) {
			continue;
		}
		if (preg_match($pattern, $line)) {
			$hits[] = $i + 1;
		}
	}
	return $hits;
}

$canonicalChain = [
	'admin/index.php',
	'user/index.php',
	'templates/tdesign/admin/index.php',
	'templates/tdesign/user/index.php',
	'templates/tdesign/admin/_spa_boot.php',
	'templates/tdesign/user/_spa_boot.php',
];
foreach ($canonicalChain as $rel) {
	if (!is_file($root . '/' . $rel)) {
		continue; // 存在性已在上方断言，这里只验证内容不变量
	}
	$hits = page_legacy_require_hits($rel);
	page_assert(
		"规范渲染链不依赖旧页面: $rel",
		$hits === [],
		$hits === [] ? '' : '第 ' . implode(',', $hits) . ' 行'
	);
}

page_assert('主题契约默认主题为 tdesign', defined('MNBT_THEME_DEFAULT') && MNBT_THEME_DEFAULT === 'tdesign');
page_assert('主题根目录指向 templates/', defined('MNBT_THEME_ROOT') && is_dir(MNBT_THEME_ROOT));

echo "\n";
foreach ($state['failures'] as $failure) {
	echo "FAIL: $failure\n";
}
echo sprintf("页面回归契约: %d 通过, %d 失败\n", $state['pass'], $state['fail']);
exit($state['fail'] > 0 ? 1 : 0);
