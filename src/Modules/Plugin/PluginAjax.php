<?php

namespace MNBT\Modules\Plugin;

use MNBT\Modules\User\NodeContext;

/**
 * 插件 AJAX 分发（R7：原 admin/ajax.php / user/ajax.php 的唯一职责）
 *
 * 系统级 AJAX 已全部迁入 /v1 模块路由，这里只剩插件注册的 ajax 处理器；物理入口与
 * /v1/{scope}/ajax 共用本分发，保证鉴权与响应只有一处实现。
 */
final class PluginAjax
{
	/**
	 * 分发一次插件 AJAX 请求，内部直接输出并终止。
	 *
	 * @param string $side      admin|user
	 * @param string $gn        插件注册的动作名
	 * @param bool   $checkAuth 物理入口需要自行校验登录态；路由通道由 scope 网关已校验
	 */
	public static function dispatch(string $side, string $gn, bool $checkAuth = true): void
	{
		$side = $side === 'admin' ? 'admin' : 'user';
		if (!headers_sent()) {
			header('Content-Type: text/html; charset=UTF-8');
		}
		if ($checkAuth) {
			mnbt_csrf_validate_request();
			if ($side === 'admin') {
				if ((int)($GLOBALS['islogin'] ?? 0) !== 1) {
					json_exit('请登陆');
				}
			} elseif ((int)($GLOBALS['islogins'] ?? 0) !== 1) {
				exit('{"code":"请登陆"}');
			}
		}
		if ($side === 'user') {
			self::prepareUserGlobals();
		}
		if (function_exists('mnbt_plugin_dispatch_ajax') && mnbt_plugin_dispatch_ajax($side, $gn)) {
			return;
		}
		if ($side === 'admin') {
			json_exit('系统指令不存在！');
		}
		exit('{"code":"请求错误！"}');
	}

	/**
	 * 沿用旧 user/ajax.php 预置的全局主机上下文：部分插件（如 mobile_bridge）直接读取
	 * $yhc / $os_xt / $ssbt / $zjid / $l_ler_a，这里按当前登录用户补齐。
	 */
	private static function prepareUserGlobals(): void
	{
		$host = NodeContext::host();
		if ($host === null) {
			return;
		}
		$node = NodeContext::node();
		$GLOBALS['yhc'] = $host;
		$GLOBALS['zjid'] = (int)($host['btid'] ?? 0);
		$GLOBALS['ssbt'] = (string)($host['ssbt'] ?? '');
		$GLOBALS['os_xt'] = NodeContext::osPrefix();
		$GLOBALS['l_ler_a'] = ($node !== null && (string)($node['btos'] ?? '') === '1')
			? 'C:\\Windows\\System32\\drivers\\etc\\hosts'
			: '/etc/hosts';
	}
}
