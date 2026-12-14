<?php

namespace MNBT\Installer;

/**
 * 环境检测（R23）：PHP 版本、扩展、目录可写、PHP 安全版本状态
 *
 * 首步硬校验的唯一事实来源：缺哪个、怎么装都在这里给结论，不进入下一步。
 * 安装向导与更新器升级前预检共用同一份 summary()。
 */
final class EnvironmentCheck
{
	/** 最低 PHP 版本（8.2 是仍受安全支持的版本下限，见 PRD §8） */
	public const MIN_PHP_ID = 80200;
	public const MIN_PHP_TEXT = '8.2';

	/** 硬性扩展：缺任何一个不允许进入下一步；文案即"怎么装"的提示 */
	public static function requiredExtensions(): array
	{
		return [
			'pdo_mysql' => '数据库连接（php-pdo_mysql，通常随 php-mysql 包提供）',
			'curl' => '与宝塔 API 通信（php-curl）',
			'mbstring' => '多字节字符串处理（php-mbstring）',
			'openssl' => '加密密钥与 HTTPS 通信（php-openssl，通常内置）',
			'json' => 'JSON 编解码（PHP 8 内置）',
			'fileinfo' => '上传文件类型识别（php-fileinfo）',
		];
	}

	/** 建议扩展：缺失只提醒不阻断 */
	public static function advisoryExtensions(): array
	{
		return [
			'zip' => '在线更新与压缩包处理（php-zip）',
			'gd' => '验证码与图片处理（php-gd）',
		];
	}

	public static function phpVersionOk(): bool
	{
		return PHP_VERSION_ID >= self::MIN_PHP_ID;
	}

	/** 目录可写性：站点根（写 config.php）、runtime、install（写 install.lock） */
	public static function writablePaths(): array
	{
		$root = dirname(__DIR__, 2);
		$runtime = $root . '/runtime';
		if (!is_dir($runtime)) @mkdir($runtime, 0755, true);
		return [
			'站点根目录（写 config.php）' => is_writable($root),
			'runtime/（日志缓存与安装状态）' => is_dir($runtime) && is_writable($runtime),
			'install/（写 install.lock）' => is_writable($root . '/install'),
		];
	}

	/**
	 * PHP 安全版本状态（php2shell 门）。文案与判定表的唯一来源是 src/Kernel/Version.php 的
	 * mnbt_php_security_status()（由入口加载）；BL 未加载时返回 unknown。
	 * 只做"告知"不做"拒绝"：装不装由用户勾选风险确认后决定。
	 */
	public static function security(): array
	{
		if (!function_exists('mnbt_php_security_status')) {
			return ['status' => 'unknown', 'msg' => '', 'text' => ''];
		}
		$sec = mnbt_php_security_status();
		return ['status' => $sec['status'], 'msg' => $sec['msg'], 'text' => $sec['text']];
	}

	/** 全量环境摘要：can_proceed=false 即首步硬校验不通过，向导不允许进入下一步 */
	public static function summary(): array
	{
		$extensions = [];
		foreach (self::requiredExtensions() as $name => $purpose) {
			$extensions[$name] = ['ok' => extension_loaded($name), 'purpose' => $purpose, 'required' => true];
		}
		foreach (self::advisoryExtensions() as $name => $purpose) {
			$extensions[$name] = ['ok' => extension_loaded($name), 'purpose' => $purpose, 'required' => false];
		}
		$writable = self::writablePaths();
		$requiredMissing = false;
		foreach ($extensions as $ext) {
			if ($ext['required'] && !$ext['ok']) $requiredMissing = true;
		}
		$canProceed = self::phpVersionOk()
			&& !$requiredMissing
			&& !in_array(false, array_values($writable), true);
		return [
			'php_ok' => self::phpVersionOk(),
			'php_version' => PHP_VERSION,
			'php_required' => '>= ' . self::MIN_PHP_TEXT,
			'extensions' => $extensions,
			'writable' => $writable,
			'security' => self::security(),
			'can_proceed' => $canProceed,
		];
	}
}
