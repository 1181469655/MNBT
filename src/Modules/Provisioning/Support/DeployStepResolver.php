<?php

namespace MNBT\Modules\Provisioning\Support;

use InvalidArgumentException;

/**
 * 一键部署步骤解析与参数组装（P3-4：原 user/fn.php 的 xjwj 等步骤函数）
 *
 * 程序包 MN_bs.pz 的 cz 仍是历史配置键（xjwj/setwj/gettj...）；本类通过白名单
 * 映射到内部方法，未知步骤返回 null 或抛出异常，不执行任意字符串函数/回调。
 */
final class DeployStepResolver
{
	/** 配置键 → 内部方法（保留 MN_bs.pz 既有配置键不变） */
	private const STEPS = [
		'xjwj' => 'createFile',
		'xjwjj' => 'createDirectory',
		'delwj' => 'deleteFile',
		'delwjj' => 'deleteDirectory',
		'setwj' => 'writeFile',
		'drsql' => 'importDatabase',
		'gettj' => 'getUrl',
		'cxname' => 'rename',
		'setyxml' => 'setRunDirectory',
		'setwjt' => 'setRewrite',
		'setphp' => 'setPhpVersion',
	];

	/** 是否为受支持的部署步骤配置键 */
	public static function supports(string $name): bool
	{
		return array_key_exists($name, self::STEPS);
	}

	/** 按白名单返回步骤处理器；未知步骤返回 null（调用方须拒绝而非动态调用） */
	public static function resolve(string $name): ?callable
	{
		$method = self::STEPS[$name] ?? null;
		if ($method === null) {
			return null;
		}
		return static fn (array $val, array $yhc, string $osPrefix, mixed $userbd = []): mixed => self::$method($val, $yhc, $osPrefix, $userbd);
	}

	/** 解析并执行白名单内的步骤；未知步骤抛出 InvalidArgumentException */
	public static function run(string $name, array $val, array $yhc, string $osPrefix, mixed $userbd = []): mixed
	{
		$handler = self::resolve($name);
		if ($handler === null) {
			throw new InvalidArgumentException('未知的部署步骤：' . $name);
		}
		return $handler($val, $yhc, $osPrefix, $userbd);
	}

	/** 目录路径规范化：保证前后都有斜杠（根目录 '/' 保持原样） */
	private static function slashDir(string $dir): string
	{
		if ($dir !== '/') {
			$first = substr($dir, 0, 1);
			$last = substr($dir, -1);
			if ($first !== '/') {
				$dir = '/' . $dir;
			}
			if ($last !== '/') {
				$dir .= '/';
			}
		}
		return $dir;
	}

	/** 运行目录路径规范化：只保证以斜杠开头（不补结尾斜杠） */
	private static function prefixDir(string $dir): string
	{
		if ($dir !== '/' && substr($dir, 0, 1) !== '/') {
			$dir = '/' . $dir;
		}
		return $dir;
	}

	/** 站点绝对路径：$osPrefix . $yhc['sqldz'] . 规范化目录 . 名称 */
	private static function sitePath(array $val, array $yhc, string $osPrefix): string
	{
		return $osPrefix . (string)($yhc['sqldz'] ?? '') . self::slashDir((string)($val['ml'] ?? '')) . (string)($val['name'] ?? '');
	}

	/** 读取模板文件并替换占位符（读取失败按空串处理，保持旧行为） */
	private static function readTemplate(string $file, mixed $userbd, array $yhc): string
	{
		$raw = file_get_contents($file);
		if ($raw === false) {
			$raw = '';
		}
		return FormBuilder::replacePlaceholders($raw, $userbd, $yhc);
	}

	private static function createFile(array $val, array $yhc, string $osPrefix, mixed $userbd): string
	{
		return self::sitePath($val, $yhc, $osPrefix);
	}

	private static function createDirectory(array $val, array $yhc, string $osPrefix, mixed $userbd): string
	{
		return self::sitePath($val, $yhc, $osPrefix);
	}

	private static function deleteFile(array $val, array $yhc, string $osPrefix, mixed $userbd): string
	{
		return self::sitePath($val, $yhc, $osPrefix);
	}

	private static function deleteDirectory(array $val, array $yhc, string $osPrefix, mixed $userbd): string
	{
		return self::sitePath($val, $yhc, $osPrefix);
	}

	private static function writeFile(array $val, array $yhc, string $osPrefix, mixed $userbd): array
	{
		$content = self::readTemplate((string)($val['nr'] ?? ''), $userbd, $yhc);
		return [$content, self::sitePath($val, $yhc, $osPrefix)];
	}

	private static function importDatabase(array $val, array $yhc, string $osPrefix, mixed $userbd): array
	{
		return [self::sitePath($val, $yhc, $osPrefix), $yhc['sqluser'] ?? ''];
	}

	private static function getUrl(array $val, array $yhc, string $osPrefix, mixed $userbd): string|false
	{
		$query = FormBuilder::replacePlaceholders((string)($val['get'] ?? ''), $userbd, $yhc);
		return file_get_contents('http://' . (string)($val['url'] ?? '') . '?' . $query);
	}

	private static function rename(array $val, array $yhc, string $osPrefix, mixed $userbd): array
	{
		$dir = self::slashDir((string)($val['lj'] ?? ''));
		return [$osPrefix . (string)($yhc['sqldz'] ?? ''), $dir, $val['jne'] ?? '', $val['xne'] ?? ''];
	}

	private static function setRunDirectory(array $val, array $yhc, string $osPrefix, mixed $userbd): array
	{
		$dir = self::prefixDir((string)($val['lj'] ?? ''));
		return [$yhc['btid'] ?? '', $dir, $osPrefix . (string)($yhc['sqldz'] ?? '')];
	}

	private static function setRewrite(array $val, array $yhc, string $osPrefix, mixed $userbd): array
	{
		$content = self::readTemplate((string)($val['nr'] ?? ''), $userbd, $yhc);
		return [$content, '/www/server/panel/vhost/rewrite/' . (string)($yhc['sqldz'] ?? '') . '.conf'];
	}

	private static function setPhpVersion(array $val, array $yhc, string $osPrefix, mixed $userbd): array
	{
		$php = FormBuilder::replacePlaceholders((string)($val['php'] ?? ''), $userbd, $yhc);
		$php = (string)preg_replace('/[^0-9]/', '', $php);
		if ($php === '') {
			return ['', ''];
		}
		return [$yhc['sqldz'] ?? '', $php];
	}
}
