<?php
/**
 * 用户端 AJAX 入口（A 类兼容入口）
 *
 * 业务动作已迁入 /v1/user/*；这里只转发插件注册的 ajax 处理器，分发、登录校验与
 * 主机上下文预置在 src/Modules/Plugin/PluginAjax.php（与 /v1/user/ajax 同一实现）。
 */
require_once("../src/Kernel/Common.php");
\MNBT\Modules\Plugin\PluginAjax::dispatch('user', (string)($_POST['gn'] ?? ''), true);
