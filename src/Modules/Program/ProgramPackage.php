<?php

namespace MNBT\Modules\Program;

/**
 * 一键部署程序包的文件操作（R7：原 admin/api/cx.php 里散落的目录拼接/删除）
 *
 * 程序包存放在站点根 filecx/ 下，目录名为随机 8 位；数据库里的 cxwz 形如
 * "../filecx/<目录>/cxym.zip"，第三段才是目录名。
 */
final class ProgramPackage
{
	/** 程序包根目录（带尾斜杠） */
	public static function baseDir(): string
	{
		return ROOT . 'filecx/';
	}

	/** 从 cxwz 中取出程序目录名（不合法的返回空串） */
	public static function dirName(string $cxwz): string
	{
		$parts = explode('/', $cxwz);
		$name = (string)($parts[2] ?? '');
		return self::isValidName($name) ? $name : '';
	}

	/** 目录名只允许字母数字，避免删除时逃逸到 filecx 之外 */
	public static function isValidName(string $name): bool
	{
		return $name !== '' && preg_match('/^[a-zA-Z0-9]+$/', $name) === 1;
	}

	/** 删除程序目录（不合法或不存在时静默跳过） */
	public static function remove(string $name): void
	{
		if (!self::isValidName($name)) {
			return;
		}
		$path = self::baseDir() . $name;
		if (is_dir($path)) {
			deldir($path);
		}
	}
}
