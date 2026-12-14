<?php

namespace MNBT\Modules\User;

use MNBT\Database\Db;
use MNBT\Http\ErrorCode;
use MNBT\Http\Response;
use MNBT\Security\CurrentUser;

/**
 * 用户端节点上下文（R7：原 user/ajax.php 顶部预置的 $cert / $btipe / $btkeye / $os_xt）
 *
 * 一个主机账号绑定一个宝塔节点（MN_zj.ssbt → MN_bt.btdh）。控制器不再依赖入口预置的
 * 全局变量，统一从这里取主机行、节点行、API 客户端与系统路径前缀。
 */
final class NodeContext
{
	/** @var callable|null 内部子请求中止消息拦截器（如插件桥接转换为旧响应形态） */
	private static $messageHandler = null;

	/** 设置消息拦截器；传 null 恢复默认「直接输出并终止」行为 */
	public static function setMessageHandler(?callable $handler): void
	{
		self::$messageHandler = $handler;
	}

	public static function messageHandler(): ?callable
	{
		return self::$messageHandler;
	}

	/** 当前登录用户的主机行（MN_zj），未登录返回 null */
	public static function host(): ?array
	{
		return CurrentUser::host();
	}

	/** 主机名（套餐站点名，宝塔侧的站点标识） */
	public static function site(): string
	{
		return (string)(self::host()['sqldz'] ?? '');
	}

	/** 主机绑定的宝塔节点行（MN_bt），未绑定或未登录返回 null */
	public static function node(): ?array
	{
		$host = self::host();
		if ($host === null) {
			return null;
		}
		$row = Db::row('SELECT * FROM MN_bt WHERE btdh=? limit 1', [(string)($host['ssbt'] ?? '')]);
		return is_array($row) ? $row : null;
	}

	/** 操作系统路径前缀（Linux/Windows 由节点 btos 决定，含结尾斜杠） */
	public static function osPrefix(): string
	{
		$node = self::node();
		$conf = (array)($GLOBALS['conf'] ?? []);
		$isWindows = $node !== null && (string)($node['btos'] ?? '') === '1';
		$base = $isWindows ? (string)($conf['hxi'] ?? '') : (string)($conf['hxo'] ?? '');
		return $base . '/';
	}

	/**
	 * 当前主机的宝塔 API 客户端；节点缺失时按旧行为直接输出错误并终止。
	 */
	public static function api(): object
	{
		$node = self::node();
		if ($node === null) {
			self::message('宝塔服务器配置错误，请联系管理员', ErrorCode::SERVER_ERROR);
		}
		require_once dirname(__DIR__, 3) . '/src/Support/BtApi.php';
		$protocol = (string)($node['ptl'] ?? '') === 'true' ? 'https' : 'http';
		return new \bt_api(
			$protocol . '://' . ($node['btip'] ?? '') . ':' . ($node['btdk'] ?? ''),
			(string)($node['btmy'] ?? '')
		);
	}

	/**
	 * 直接输出统一失败包络并终止（用于无法继续的节点/配置中止场景）。
	 * 新代码优先由控制器返回 Response；保留该方法兼容既有调用点。
	 */
	public static function message(string $message, int $code = ErrorCode::BUSINESS_REJECTED): void
	{
		if (self::$messageHandler !== null) {
			(self::$messageHandler)($message, $code);
		}
		Response::fail($code, $message)->send();
		exit;
	}
}
