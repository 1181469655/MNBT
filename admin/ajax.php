<?php
/**
 * 管理端 AJAX 入口（A 类兼容入口）
 *
 * 系统级 AJAX 已全部迁入 /v1 模块路由；这里只转发插件注册的 ajax 处理器，
 * 分发与鉴权在 src/Modules/Plugin/PluginAjax.php（与 /v1/admin/ajax 同一实现）。
 */
require_once("../src/Kernel/Common.php");
\MNBT\Modules\Plugin\PluginAjax::dispatch('admin', (string)($_POST['gn'] ?? ''), true);
