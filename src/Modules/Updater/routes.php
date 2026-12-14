<?php
/**
 * 系统更新模块路由（原 admin/api/update_setting.php）
 */
if (!defined('IN_CRONLITE')) {
	exit('Access Denied');
}

// 版本号唯一数据源：$WEBQB 会被 mnbt_updater_check() 读取，必须在全局作用域加载
require_once dirname(__DIR__, 3) . '/src/Kernel/Version.php';

$mnbtUpdaterController = new \MNBT\Modules\Updater\Http\UpdaterController();
$mnbtUpdateRunnerController = new \MNBT\Modules\Updater\Http\UpdateRunnerController();

\MNBT\Http\Router::add('POST', '/v1/admin/update/config', [$mnbtUpdaterController, 'saveConfig'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '保存更新设置', 'tags' => ['admin', 'updater'], 'errors' => [1000, 1100, 2000, 4000], 'idempotent' => true]);
\MNBT\Http\Router::add('GET', '/v1/admin/update/check', [$mnbtUpdaterController, 'check'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '检查最新版本', 'tags' => ['admin', 'updater'], 'errors' => [1000]]);
\MNBT\Http\Router::add('GET', '/v1/admin/update/progress', [$mnbtUpdaterController, 'progress'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '读取更新进度', 'tags' => ['admin', 'updater'], 'errors' => [1000]]);
\MNBT\Http\Router::add('GET', '/v1/admin/update/summary', [$mnbtUpdaterController, 'version'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '仪表盘版本摘要', 'tags' => ['admin', 'updater'], 'errors' => [1000]]);
\MNBT\Http\Router::add('POST', '/v1/admin/update/run', [$mnbtUpdateRunnerController, 'run'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '执行在线更新', 'tags' => ['admin', 'updater'], 'errors' => [1000, 1100, 3100, 4000, 5000, 5100], 'idempotent' => true]);
