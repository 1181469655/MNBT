<?php

namespace MNBT\Security;

/**
 * 当前登录用户访问器（R2）
 *
 * 登录态由 src/Security/Member.php 通过 Cookie 解密后写入全局变量
 * （$islogin / $islogins / $user / $yhid / $zjid / $yhc），本访问器只读。
 * 写操作（登录、注销）仍走 src/Security/Member.php / ajax 分支，保持 A8 契约不变。
 */
final class CurrentUser
{
	/** 管理员是否已登录 */
	public static function isAdmin(): bool
	{
		return !empty($GLOBALS['islogin']);
	}

	/** 主机用户是否已登录 */
	public static function isUser(): bool
	{
		return !empty($GLOBALS['islogins']);
	}

	/** 当前登录名（管理员或用户名，未登录返回 null） */
	public static function username(): ?string
	{
		$user = $GLOBALS['user'] ?? null;
		return (is_string($user) && $user !== '') ? $user : null;
	}

	/** 当前用户主机记录（MN_zj 行），未登录或数据缺失返回 null */
	public static function host(): ?array
	{
		$host = $GLOBALS['yhc'] ?? null;
		return is_array($host) ? $host : null;
	}

	/** 当前用户主机记录 id（MN_zj.id） */
	public static function hostId(): ?int
	{
		$id = $GLOBALS['yhid'] ?? null;
		return ($id !== null && (int)$id > 0) ? (int)$id : null;
	}

	/** 当前主机所属宝塔节点 id（MN_zj.btid） */
	public static function nodeId(): ?int
	{
		$id = $GLOBALS['zjid'] ?? null;
		return ($id !== null && (int)$id > 0) ? (int)$id : null;
	}
}
