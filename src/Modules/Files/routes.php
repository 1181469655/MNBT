<?php
/**
 * 文件下载模块路由（原 admin/wjxz.php）
 */
if (!defined('IN_CRONLITE')) {
	exit('Access Denied');
}

$mnbtDownloadController = new \MNBT\Modules\Files\Http\DownloadController();

\MNBT\Http\Router::add('GET', '/v1/admin/files/download/program', [$mnbtDownloadController, 'program'], ['scope' => 'admin', 'auth' => 'admin', 'response' => 'file']);
\MNBT\Http\Router::add('GET', '/v1/admin/files/download/export', [$mnbtDownloadController, 'export'], ['scope' => 'admin', 'auth' => 'admin', 'response' => 'file']);
\MNBT\Http\Router::add('GET', '/v1/admin/files/download/addon', [$mnbtDownloadController, 'addon'], ['scope' => 'admin', 'auth' => 'admin', 'response' => 'file']);
