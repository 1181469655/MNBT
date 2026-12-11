<?php

namespace MNBT\Support;

/**
 * 站点配置访问器（R2）
 *
 * 内部读写现有全局变量 $conf（MN_config 行 + 解密后的邮箱授权码），
 * 双向同步 $GLOBALS，不做数据副本；新代码禁止 global $conf。
 */
final class Config
{
	/** 读取配置项，不存在时返回 $default */
	public static function get(string $key, mixed $default = null): mixed
	{
		$conf = $GLOBALS['conf'] ?? null;
		if (!is_array($conf) || !array_key_exists($key, $conf)) {
			return $default;
		}
		return $conf[$key];
	}

	/** 写入配置项（仅运行期内存值，持久化仍走 MN_config 表写入路径） */
	public static function set(string $key, mixed $value): void
	{
		if (!isset($GLOBALS['conf']) || !is_array($GLOBALS['conf'])) {
			$GLOBALS['conf'] = [];
		}
		$GLOBALS['conf'][$key] = $value;
	}

	/** 是否存在该配置项 */
	public static function has(string $key): bool
	{
		return is_array($GLOBALS['conf'] ?? null) && array_key_exists($key, $GLOBALS['conf']);
	}

	/** 返回全部配置（只读语义，调用方不得修改后回写） */
	public static function all(): array
	{
		$conf = $GLOBALS['conf'] ?? [];
		return is_array($conf) ? $conf : [];
	}
}
