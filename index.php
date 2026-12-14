<?php
/**
 * 唯一 Web 入口（R5）：bootstrap + dispatch
 *
 * 分发顺序：
 *   1) 核心 /v1 路由（src/Http/routes.php 注册）
 *   2) 插件通用路由（A9，保持原执行语义）
 *   3) 未命中的 /v1 请求返回统一 JSON 404
 *   4) 首页接管（插件可渲染自定义首页）
 *   5) 默认跳转用户面板
 */
include("./src/Kernel/Common.php");
require_once __DIR__ . '/src/Http/routes.php';
require_once __DIR__ . '/src/Modules/routes.php';

$mnbtRequest = \MNBT\Http\Request::current();
$mnbtPath = $mnbtRequest->path();

// 1) 核心路由：命中即输出（JSON 包络或视图）并终止
if (\MNBT\Http\Router::dispatch($mnbtRequest)) {
	exit;
}

// 2) 插件通用路由：保持 404 前先给插件接管机会
if (function_exists('mnbt_plugin_dispatch_route') && mnbt_plugin_dispatch_route()) {
	exit;
}

// 3) 版本化通道未命中统一返回 JSON 404，不再落到页面跳转
if (\MNBT\Http\Router::isApiPath($mnbtPath)) {
	\MNBT\Http\Response::fail(\MNBT\Http\ErrorCode::NOT_FOUND)->send();
	exit;
}

@header('Content-Type: text/html; charset=UTF-8');

// 4) 首页接管：请求路径为 / 时允许插件渲染自定义首页或重定向
if (function_exists('mnbt_plugin_dispatch_home') && mnbt_plugin_dispatch_home()) {
	exit;
}

// 5) 默认行为：跳转到用户面板
header("Location:user");
exit;
