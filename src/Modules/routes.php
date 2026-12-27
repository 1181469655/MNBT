<?php
/**
 * 模块路由聚合入口
 *
 * 单一入口在核心路由之后 include 本文件；新增模块只在此追加一行，
 * 模块内部只依赖内核，不反向被内核引用（S1/S4）。
 */
if (!defined('IN_CRONLITE')) {
	exit('Access Denied');
}

require_once __DIR__ . '/Auth/routes.php';
require_once __DIR__ . '/BtNode/routes.php';
require_once __DIR__ . '/Dashboard/routes.php';
require_once __DIR__ . '/Docker/routes.php';
require_once __DIR__ . '/Domain/routes.php';
require_once __DIR__ . '/Files/routes.php';
require_once __DIR__ . '/Host/routes.php';
require_once __DIR__ . '/HostSecurity/routes.php';
require_once __DIR__ . '/Node/routes.php';
require_once __DIR__ . '/Ops/routes.php';
require_once __DIR__ . '/OpenKey/routes.php';
require_once __DIR__ . '/Order/routes.php';
require_once __DIR__ . '/Plugin/routes.php';
require_once __DIR__ . '/Program/routes.php';
require_once __DIR__ . '/Settings/routes.php';
require_once __DIR__ . '/Updater/routes.php';
require_once __DIR__ . '/User/routes.php';
