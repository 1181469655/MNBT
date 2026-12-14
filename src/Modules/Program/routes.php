<?php
/**
 * 一键部署程序模块路由（原 admin/api/cx.php）
 */
if (!defined('IN_CRONLITE')) {
	exit('Access Denied');
}

$mnbtProgramController = new \MNBT\Modules\Program\Http\ProgramController();
$mnbtProgramPackageController = new \MNBT\Modules\Program\Http\ProgramPackageController();
$mnbtProgramImportController = new \MNBT\Modules\Program\Http\ProgramImportController();
$mnbtProgramImageController = new \MNBT\Modules\Program\Http\ProgramImageController();

// 固定段优先于 {id}，避免 export / import 被当成程序 id
\MNBT\Http\Router::add('POST', '/v1/admin/programs/export', [$mnbtProgramPackageController, 'export'], ['scope' => 'admin', 'auth' => 'admin', 'priority' => 5, 'summary' => '打包导出选中程序', 'tags' => ['admin', 'programs'], 'errors' => [1000, 1100, 3000], 'idempotent' => true]);
\MNBT\Http\Router::add('POST', '/v1/admin/programs/import', [$mnbtProgramImportController, 'import'], ['scope' => 'admin', 'auth' => 'admin', 'priority' => 5, 'summary' => '分片上传并导入程序包', 'tags' => ['admin', 'programs'], 'errors' => [1000, 1100, 2000, 2100, 5000], 'idempotent' => true]);

\MNBT\Http\Router::add('GET', '/v1/admin/programs', [$mnbtProgramController, 'index'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '程序列表', 'tags' => ['admin', 'programs'], 'errors' => [1000]]);
\MNBT\Http\Router::add('POST', '/v1/admin/programs', [$mnbtProgramPackageController, 'store'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '新增程序（源码包与截图）', 'tags' => ['admin', 'programs'], 'errors' => [1000, 1100, 2000, 5000], 'idempotent' => true]);
\MNBT\Http\Router::add('PUT', '/v1/admin/programs/{id}', [$mnbtProgramController, 'update'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '修改程序', 'tags' => ['admin', 'programs'], 'errors' => [1000, 1100, 2000, 3000, 4000, 5000], 'idempotent' => true]);
\MNBT\Http\Router::add('DELETE', '/v1/admin/programs/{id}', [$mnbtProgramController, 'destroy'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '删除程序及其程序包目录', 'tags' => ['admin', 'programs'], 'errors' => [1000, 1100, 5000], 'idempotent' => true]);
\MNBT\Http\Router::add('DELETE', '/v1/admin/programs', [$mnbtProgramController, 'destroyBatch'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '批量删除程序', 'tags' => ['admin', 'programs'], 'errors' => [1000, 1100], 'idempotent' => true]);

// 程序截图公开只读输出（实体在 runtime/upload，需经路由受控读取）
\MNBT\Http\Router::add('GET', '/v1/public/program-images/{dir}/{file}', [$mnbtProgramImageController, 'show'], ['scope' => 'public', 'auth' => 'none', 'priority' => 5, 'response' => 'file', 'summary' => '读取程序截图（公开只读）', 'tags' => ['public', 'programs'], 'errors' => [3000], 'idempotent' => true, 'csrf_exempt' => true]);
