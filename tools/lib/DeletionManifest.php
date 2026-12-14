<?php
/**
 * 发布包删除清单（S15）解析与校验库（P4-0）
 *
 * 由 tools/check-structure.php 调用；不直接执行。
 *
 * 清单来源（均位于仓库/发布包根目录，条目为站点根相对路径，目录条目以 / 结尾）：
 *   - update_manifest.json：JSON 对象，deleted 字段为字符串数组（必选）
 *   - deleted.txt：一行一条，# 开头为注释（可选）
 *
 * 校验范围：
 *   1. 格式合法：JSON 对象 + deleted 字符串数组；条目非空、相对路径、无反斜杠/盘符/.. 遍历
 *   2. 受保护路径：config.php、install/install.lock、.git/、runtime/upload/、runtime/config/、
 *      mail/vendor/、vendor/ 及其目录前缀不得出现在清单中
 *   3. 仓库残留：清单条目仍存在于仓库（文件存在或目录下仍有文件）→ 发布包会误删随包下发的文件
 *   4. 基线登记：旧基线 baseline_files 中已消失的文件必须被清单覆盖，防止静默从基线丢弃文件
 */

declare(strict_types=1);

final class DeletionManifest
{
	public const MANIFEST_FILE = 'update_manifest.json';
	public const TXT_FILE = 'deleted.txt';

	/** 受保护的本地文件（条目等于它，或为其上级目录时拒绝） */
	private const PROTECTED_EXACT = ['config.php', 'install/install.lock'];

	/** 受保护的目录前缀（条目等于/位于其下/为其上级目录时拒绝） */
	private const PROTECTED_PREFIXES = ['.git/', 'runtime/upload/', 'runtime/config/', 'mail/vendor/', 'vendor/'];

	/**
	 * 执行完整 S15 校验：加载清单 + 格式/安全 + 仓库残留 + 基线已删除文件登记。
	 *
	 * @param array<int,string>|null $oldBaselineFiles 旧基线 baseline_files（无基线时为 null）
	 * @param array<int,string> $currentFiles 当前仓库 PHP 文件列表
	 * @return array<int,string>
	 */
	public static function check(string $root, ?array $oldBaselineFiles, array $currentFiles): array
	{
		$loaded = self::load($root);
		$errors = $loaded['errors'];
		$errors = array_merge($errors, self::repositoryErrors($root, $loaded['entries']));
		if ($oldBaselineFiles !== null) {
			$errors = array_merge($errors, self::unregisteredDeletionErrors($loaded['entries'], $oldBaselineFiles, $currentFiles));
		}
		return array_values(array_unique($errors));
	}

	/**
	 * 读取仓库根目录删除清单并完成条目归一化与安全校验。
	 *
	 * @return array{entries: array<int,string>, errors: array<int,string>}
	 */
	public static function load(string $root): array
	{
		$errors = [];
		$raw = [];
		$manifestPath = $root . '/' . self::MANIFEST_FILE;
		if (!is_file($manifestPath)) {
			$errors[] = 'S15 缺少根目录 ' . self::MANIFEST_FILE . '（需为 {"deleted": [...]}）';
		} else {
			$raw = array_merge($raw, self::parseManifest((string)@file_get_contents($manifestPath), $errors));
		}
		$txtPath = $root . '/' . self::TXT_FILE;
		if (is_file($txtPath)) {
			$raw = array_merge($raw, self::parseDeletedTxt((string)@file_get_contents($txtPath)));
		}

		$entries = [];
		foreach ($raw as $item) {
			$entry = self::normalizeEntry($item, $errors);
			if ($entry !== null) {
				$entries[] = $entry;
			}
		}
		return ['entries' => array_values(array_unique($entries)), 'errors' => $errors];
	}

	/**
	 * 解析 update_manifest.json 文本。
	 *
	 * @param array<int,string> $errors
	 * @return array<int,mixed>
	 */
	public static function parseManifest(string $raw, array &$errors): array
	{
		$obj = json_decode($raw, false);
		if (json_last_error() !== JSON_ERROR_NONE || !($obj instanceof stdClass)) {
			$errors[] = 'S15 ' . self::MANIFEST_FILE . ' 格式错误（需为合法 JSON 对象）';
			return [];
		}
		if (!property_exists($obj, 'deleted') || !is_array($obj->deleted)) {
			$errors[] = 'S15 ' . self::MANIFEST_FILE . ' 缺少 deleted 数组';
			return [];
		}
		$out = [];
		foreach ($obj->deleted as $idx => $item) {
			if (!is_string($item)) {
				$errors[] = 'S15 ' . self::MANIFEST_FILE . ' deleted[' . $idx . '] 必须为字符串';
				continue;
			}
			$out[] = $item;
		}
		return $out;
	}

	/**
	 * 解析 deleted.txt 文本（# 开头为注释，空行忽略）。
	 *
	 * @return array<int,string>
	 */
	public static function parseDeletedTxt(string $raw): array
	{
		$out = [];
		$lines = preg_split('/\r\n|\r|\n/', $raw);
		if (!is_array($lines)) {
			return [];
		}
		foreach ($lines as $line) {
			$line = trim($line);
			if ($line === '' || $line[0] === '#') {
				continue;
			}
			$out[] = $line;
		}
		return $out;
	}

	/**
	 * 校验并归一化单条清单路径；非法条目写入 $errors 并返回 null。
	 *
	 * @param array<int,string> $errors
	 */
	public static function normalizeEntry(string $raw, array &$errors): ?string
	{
		$item = trim($raw);
		if ($item === '') {
			$errors[] = 'S15 删除清单包含空条目';
			return null;
		}
		if (strpos($item, "\0") !== false || strpos($item, '\\') !== false) {
			$errors[] = 'S15 删除清单条目含非法字符: ' . $raw;
			return null;
		}
		if ($item[0] === '/' || preg_match('#^[A-Za-z]:#', $item)) {
			$errors[] = 'S15 删除清单条目必须为相对路径: ' . $raw;
			return null;
		}
		$isDir = str_ends_with($item, '/');
		$bare = rtrim($item, '/');
		if ($bare === '') {
			$errors[] = 'S15 删除清单条目非法: ' . $raw;
			return null;
		}
		$segments = explode('/', $bare);
		foreach ($segments as $seg) {
			if ($seg === '' || $seg === '.' || $seg === '..') {
				$errors[] = 'S15 删除清单条目含非法路径段: ' . $raw;
				return null;
			}
		}
		$rel = implode('/', $segments) . ($isDir ? '/' : '');
		$protected = self::protectedReason($rel);
		if ($protected !== null) {
			$errors[] = 'S15 删除清单条目命中受保护路径 ' . $protected . ': ' . $raw;
			return null;
		}
		return $rel;
	}

	/**
	 * 判断路径是否被清单条目覆盖（目录条目按前缀匹配）。
	 *
	 * @param array<int,string> $entries
	 */
	public static function covers(string $rel, array $entries): bool
	{
		foreach ($entries as $entry) {
			if (str_ends_with($entry, '/')) {
				if (str_starts_with($rel, $entry)) {
					return true;
				}
			} elseif ($rel === $entry) {
				return true;
			}
		}
		return false;
	}

	/**
	 * 仓库残留校验：清单条目在仓库中仍存在则失败（发布包会删除仍随包下发的文件）。
	 * 目录条目仅当目录下仍有文件时视为存在（git 不跟踪空目录）。
	 *
	 * @param array<int,string> $entries
	 * @return array<int,string>
	 */
	public static function repositoryErrors(string $root, array $entries): array
	{
		$errors = [];
		foreach ($entries as $entry) {
			$path = $root . '/' . rtrim($entry, '/');
			if (str_ends_with($entry, '/')) {
				if (!is_dir($path)) {
					continue;
				}
				$found = false;
				$it = new RecursiveIteratorIterator(
					new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
					RecursiveIteratorIterator::LEAVES_ONLY
				);
				foreach ($it as $f) {
					/** @var SplFileInfo $f */
					if ($f->isFile()) {
						$found = true;
						break;
					}
				}
				if ($found) {
					$errors[] = 'S15 删除清单目录条目仍存在于仓库: ' . $entry;
				}
			} elseif (is_file($path)) {
				$errors[] = 'S15 删除清单文件条目仍存在于仓库: ' . $entry;
			}
		}
		return $errors;
	}

	/**
	 * 基线登记校验：旧基线存在但当前仓库已不存在的文件必须被清单覆盖。
	 *
	 * @param array<int,string> $entries
	 * @param array<int,string> $oldFiles
	 * @param array<int,string> $currentFiles
	 * @return array<int,string>
	 */
	public static function unregisteredDeletionErrors(array $entries, array $oldFiles, array $currentFiles): array
	{
		$errors = [];
		foreach (array_diff($oldFiles, $currentFiles) as $rel) {
			if (!self::covers((string)$rel, $entries)) {
				$errors[] = 'S15 已删除文件未登记到删除清单: ' . $rel;
			}
		}
		return $errors;
	}

	/** 返回命中的受保护路径说明；未命中返回 null */
	private static function protectedReason(string $rel): ?string
	{
		$bare = rtrim($rel, '/');
		foreach (self::PROTECTED_EXACT as $exact) {
			if ($bare === $exact || str_starts_with($exact, $bare . '/')) {
				return $exact;
			}
		}
		foreach (self::PROTECTED_PREFIXES as $prefix) {
			$barePrefix = rtrim($prefix, '/');
			if ($bare === $barePrefix || str_starts_with($bare, $prefix) || str_starts_with($barePrefix, $bare . '/')) {
				return $prefix;
			}
		}
		return null;
	}
}
