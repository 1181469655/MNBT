<?php
require_once("../MPHX/common.php");
@header('Content-Type: text/html; charset=UTF-8');
mnbt_csrf_validate_request();
$egn=$_POST['gn'];
	if($islogin==1 || $egn=='login') {
} else json_exit('请登陆');
if (function_exists('mnbt_plugin_dispatch_ajax') && mnbt_plugin_dispatch_ajax('admin', $egn)) {
	return;
}
// 系统级 AJAX 已全部迁入 /v1 模块路由（src/Modules/*/routes.php），此处仅保留兜底
json_exit('系统指令不存在！');
?>
