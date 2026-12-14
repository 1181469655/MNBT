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

// 固定段优先于 {id}，避免 export / import 被当成程序 id
\MNBT\Http\Router::add('POST', '/v1/admin/programs/export', [$mnbtProgramPackageController, 'export'], ['scope' => 'admin', 'auth' => 'admin', 'priority' => 5]);
\MNBT\Http\Router::add('POST', '/v1/admin/programs/import', [$mnbtProgramImportController, 'import'], ['scope' => 'admin', 'auth' => 'admin', 'priority' => 5]);

\MNBT\Http\Router::add('GET', '/v1/admin/programs', [$mnbtProgramController, 'index'], ['scope' => 'admin', 'auth' => 'admin']);
\MNBT\Http\Router::add('POST', '/v1/admin/programs', [$mnbtProgramPackageController, 'store'], ['scope' => 'admin', 'auth' => 'admin']);
\MNBT\Http\Router::add('PUT', '/v1/admin/programs/{id}', [$mnbtProgramController, 'update'], ['scope' => 'admin', 'auth' => 'admin']);
\MNBT\Http\Router::add('DELETE', '/v1/admin/programs/{id}', [$mnbtProgramController, 'destroy'], ['scope' => 'admin', 'auth' => 'admin']);
\MNBT\Http\Router::add('DELETE', '/v1/admin/programs', [$mnbtProgramController, 'destroyBatch'], ['scope' => 'admin', 'auth' => 'admin']);
