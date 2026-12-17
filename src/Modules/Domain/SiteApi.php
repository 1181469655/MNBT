<?php

namespace MNBT\Modules\Domain;

use MNBT\Modules\User\NodeContext;

/**
 * 域名绑定用到的宝塔面板访问与站点上下文
 *
 * NodeContext 只提供 bt_api（普通 API），域名绑定需要 bt_api_set 的站点方法；
 * 这里统一实例化，避免各控制器重复拼面板地址与站点路径。
 */
final class SiteApi
{
	/** 带站点能力的宝塔 API 客户端 */
	public static function client(): object
	{
		require_once dirname(__DIR__, 2) . '/Support/BtApi.php';
		$node = (array)(NodeContext::node() ?? []);
		$protocol = (string)($node['ptl'] ?? '') === 'true' ? 'https' : 'http';
		return new \bt_api_set(
			$protocol . '://' . ($node['btip'] ?? '') . ':' . ($node['btdk'] ?? ''),
			(string)($node['btmy'] ?? '')
		);
	}

	/** 宝塔站点 ID */
	public static function siteId(): int
	{
		return (int)(self::host()['btid'] ?? 0);
	}

	/** 站点主域名（套餐站点名） */
	public static function site(): string
	{
		return (string)(self::host()['sqldz'] ?? '');
	}

	/** 站点根目录（含操作系统前缀，无结尾斜杠） */
	public static function sitePath(): string
	{
		return NodeContext::osPrefix() . self::site();
	}

	/** 当前用户名 */
	public static function user(): string
	{
		return (string)(self::host()['user'] ?? '');
	}

	/** 当前主机行（MN_zj） */
	public static function host(): array
	{
		return (array)(NodeContext::host() ?? []);
	}

	/** 宝塔响应状态：true / 'true' / 1 / '1' 视为成功 */
	public static function isOn($data): bool
	{
		if (!is_array($data)) {
			return false;
		}
		$status = $data['status'] ?? false;
		return $status === true || $status === 'true' || $status === 1 || $status === '1';
	}

	/** 宝塔响应里的错误信息（拼成「：xxx」，无则空串） */
	public static function msgOf($data): string
	{
		return is_array($data) && isset($data['msg']) && $data['msg'] !== '' ? '：' . $data['msg'] : '';
	}

	/**
	 * 子目录参数归一：'' 与 '/' 表示整站绑定；其余只允许单层目录名
	 *
	 * @return string|false 归一后的目录名，非法返回 false
	 */
	public static function normalizeDir(string $path)
	{
		$dir = trim($path);
		if ($dir === '' || $dir === '/') {
			return '';
		}
		$dir = trim($dir, '/');
		if ($dir === '' || !preg_match('/^[A-Za-z0-9_\-.]+$/', $dir)) {
			return false;
		}
		return $dir;
	}
}
