<?php
/**
 * 文件下载模块路由（原 admin/wjxz.php）
 */
if (!defined('IN_CRONLITE')) {
	exit('Access Denied');
}

$mnbtDownloadController = new \MNBT\Modules\Files\Http\DownloadController();

\MNBT\Http\Router::add('GET', '/v1/admin/files/download/program', [$mnbtDownloadController, 'program'], ['scope' => 'admin', 'auth' => 'admin', 'response' => 'file', 'summary' => '下载一键部署程序包', 'tags' => ['admin', 'files'], 'errors' => [1000]]);
\MNBT\Http\Router::add('GET', '/v1/admin/files/download/export', [$mnbtDownloadController, 'export'], ['scope' => 'admin', 'auth' => 'admin', 'response' => 'file', 'summary' => '下载文件导出包', 'tags' => ['admin', 'files'], 'errors' => [1000]]);
\MNBT\Http\Router::add('GET', '/v1/admin/files/download/addon', [$mnbtDownloadController, 'addon'], ['scope' => 'admin', 'auth' => 'admin', 'response' => 'file', 'summary' => '下载魔方对接插件包', 'tags' => ['admin', 'files'], 'errors' => [1000]]);
