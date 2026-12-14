<?php

namespace MNBT\Modules\Plugin\Http;

use MNBT\Http\Request;
use MNBT\Modules\Plugin\PluginAjax;

/**
 * 插件 AJAX 路由入口（R7/P1-8：替代 SPA 直接打物理 ajax.php）
 *
 * 物理入口 admin/ajax.php、user/ajax.php 仍保留（A 类兼容），但两者与本路由
 * 共用 PluginAjax::dispatch()，鉴权与兜底响应对齐。
 */
final class PluginAjaxController
{
	/** POST /v1/admin/ajax 管理端插件 AJAX */
	public function admin(array $params, array $ctx): bool
	{
		$request = $ctx['request'] ?? Request::current();
		PluginAjax::dispatch('admin', (string)$request->input('gn', ''), false);
		return true;
	}

	/** POST /v1/user/ajax 用户端插件 AJAX */
	public function user(array $params, array $ctx): bool
	{
		$request = $ctx['request'] ?? Request::current();
		PluginAjax::dispatch('user', (string)$request->input('gn', ''), false);
		return true;
	}
}
