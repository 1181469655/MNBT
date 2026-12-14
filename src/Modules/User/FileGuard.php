<?php

namespace MNBT\Modules\User;

/**
 * 用户端文件管理的路径与响应校验（R7：原 user/api/file.php 里的 mnbt_file_* 函数）
 *
 * 路径一律是"站点相对路径"（以 / 开头，站点根为 /）：规范化时拒绝 .. 穿越、
 * 反斜杠与空字节，保证用户只能操作自己站点目录内的文件。
 */
final class FileGuard
{
	/** 规范化站点相对路径；非法输入返回 null，根目录返回 '/' */
	public static function normPath(mixed $path): ?string
	{
		if (!is_string($path) || $path === '') {
			return null;
		}
		if (strpos($path, "\0") !== false || strpos($path, '\\') !== false) {
			return null;
		}
		if (substr($path, 0, 1) !== '/') {
			return null;
		}
		$segments = explode('/', substr((string)preg_replace('#/+#', '/', $path), 1));
		$out = [];
		foreach ($segments as $segment) {
			if ($segment === '' || $segment === '.') {
				continue;
			}
			if ($segment === '..') {
				return null;
			}
			$out[] = $segment;
		}
		return '/' . implode('/', $out);
	}

	/** 校验单级文件/目录名：禁止空名、路径分隔符、穿越段与控制字符 */
	public static function checkName(mixed $name): bool
	{
		if (!is_string($name) || $name === '' || $name === '.' || $name === '..') {
			return false;
		}
		if (strpos($name, '/') !== false || strpos($name, '\\') !== false) {
			return false;
		}
		if (strpos($name, "\0") !== false) {
			return false;
		}
		return !preg_match('/[\x00-\x1f\x7f]/', $name);
	}

	/** 站点在节点上的绝对根目录（不含尾部斜杠） */
	public static function base(): string
	{
		return rtrim(NodeContext::osPrefix() . NodeContext::site(), '/');
	}

	/** 站点相对路径 → 节点绝对路径（normPath 校验通过后调用） */
	public static function abs(string $rel): string
	{
		return self::base() . ($rel === '/' ? '' : $rel);
	}

	/** 目录相对路径 + 单级文件名 → 相对路径 */
	public static function child(string $dir, string $name): string
	{
		return ($dir === '/' ? '' : $dir) . '/' . $name;
	}

	/** 宝塔接口成功判定（兼容 status 布尔/字符串与 msg='success' 两种风格） */
	public static function isOk(mixed $result): bool
	{
		if (!is_array($result)) {
			return false;
		}
		if (isset($result['status'])) {
			return $result['status'] === true || $result['status'] === 'true' || $result['status'] === 1 || $result['status'] === '1';
		}
		return ($result['msg'] ?? '') === 'success';
	}

	/**
	 * 读取文件名数组参数（支持数组与 JSON 字符串），非法返回 null。
	 */
	public static function names(mixed $raw): ?array
	{
		if (is_string($raw)) {
			$raw = json_decode($raw, true);
		}
		if (!is_array($raw)) {
			return null;
		}
		$names = [];
		foreach ($raw as $value) {
			if (!is_string($value)) {
				return null;
			}
			$value = trim($value);
			if ($value !== '') {
				$names[] = $value;
			}
		}
		return array_values(array_unique($names));
	}

	/** 宝塔返回的错误文案 */
	public static function errorOf(mixed $result, string $fallback): string
	{
		return is_array($result) ? (string)($result['msg'] ?? $fallback) : $fallback;
	}
}
