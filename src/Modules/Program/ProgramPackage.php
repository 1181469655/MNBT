<?php

namespace MNBT\Modules\Program;

/**
 * 一键部署程序包的文件操作（R7：原 admin/api/cx.php 里散落的目录拼接/删除）
 *
 * 程序包存放在站点根 runtime/upload/ 下（P4-2 由 filecx/ 迁入），目录名为随机 8 位。
 * 数据库里的 cxwz 新值形如 "runtime/upload/<目录>/cxym.zip"；
 * 历史值可能是 "../filecx/<目录>/cxym.zip" 或旧绝对路径，统一经 resolvePath() 映射到当前文件系统。
 */
final class ProgramPackage
{
	/** 程序包根目录（带尾斜杠，不存在时递归创建） */
	public static function baseDir(): string
	{
		$dir = rtrim(str_replace('\\', '/', ROOT), '/') . '/runtime/upload/';
		if (!is_dir($dir)) {
			@mkdir($dir, 0755, true);
		}
		return $dir;
	}

	/**
	 * 把数据库中存储的程序包路径映射为当前站点文件系统路径。
	 *
	 * 兼容历史存储：相对 "../filecx/<x>"、"filecx/<x>"，绝对 ".../filecx/<x>"；
	 * 当前存储：根相对 "runtime/upload/<x>"、"./runtime/upload/<x>"、绝对 ".../runtime/upload/<x>"。
	 * URL（scheme://）与其他普通路径原样返回，避免破坏非程序包路径。
	 */
	public static function resolvePath(string $path): string
	{
		if ($path === '') {
			return '';
		}
		if (preg_match('#^[a-zA-Z][a-zA-Z0-9+.\-]*://#', $path)) {
			return $path;
		}
		$norm = str_replace('\\', '/', $path);

		// 相对存储路径：../filecx/<x>、./filecx/<x>、filecx/<x>、runtime/upload/<x>、../runtime/upload/<x>
		if (preg_match('#^(?:\.\./|\./)?filecx/(.+)$#', $norm, $m)) {
			return self::baseDir() . ltrim($m[1], '/');
		}
		if (preg_match('#^(?:\.\./|\./)?runtime/upload/(.+)$#', $norm, $m)) {
			$rest = ltrim($m[1], '/');
			if ($rest !== '') {
				return self::baseDir() . $rest;
			}
		}

		// 绝对路径（含 Windows 盘符）：取 filecx/ 或 runtime/upload/ 之后的部分映射到当前根
		if ($norm[0] === '/' || preg_match('#^[A-Za-z]:/#', $norm) === 1) {
			$needle = '/filecx/';
			$pos = strpos($norm, $needle);
			if ($pos !== false) {
				$rest = ltrim(substr($norm, $pos + strlen($needle)), '/');
				if ($rest !== '') {
					return self::baseDir() . $rest;
				}
			}
			$needle = '/runtime/upload/';
			$pos = strpos($norm, $needle);
			if ($pos !== false) {
				$rest = ltrim(substr($norm, $pos + strlen($needle)), '/');
				if ($rest !== '') {
					return self::baseDir() . $rest;
				}
			}
		}

		return $path;
	}

	/**
	 * 从 cxwz 中取出程序目录名（不合法的返回空串）。
	 *
	 * 先把存储路径经 resolvePath() 归一为当前根下的绝对路径，再取程序包根目录后的第一段目录名，
	 * 兼容旧相对路径、旧绝对路径与新相对/绝对路径，不再依赖固定 explode 下标。
	 */
	public static function dirName(string $cxwz): string
	{
		$resolved = str_replace('\\', '/', self::resolvePath($cxwz));
		$base = str_replace('\\', '/', self::baseDir());
		if (strpos($resolved, $base) === 0) {
			$rel = substr($resolved, strlen($base));
			$segments = explode('/', $rel, 2);
			$name = (string)($segments[0] ?? '');
			return self::isValidName($name) ? $name : '';
		}
		return '';
	}

	/** 目录名只允许字母数字，避免删除时逃逸到程序包根目录之外 */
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

	/**
	 * 程序截图存储路径 → 可公开访问的 URL。
	 *
	 * 程序包截图实际落在 runtime/upload/<dir>/tp/<file>（runtime/ 被 Web 拒绝直连），
	 * 因此统一改走公开只读路由 GET /v1/public/program-images/{dir}/{file}。
	 * 外部 http(s) URL 原样返回；无法识别的存储路径也原样返回，避免影响历史数据。
	 */
	public static function srcUrl(string $stored): string
	{
		$stored = trim($stored);
		if ($stored === '') {
			return '';
		}
		if (preg_match('#^https?://#i', $stored)) {
			return $stored;
		}
		$resolved = str_replace('\\', '/', self::resolvePath($stored));
		$base = str_replace('\\', '/', self::baseDir());
		if (strpos($resolved, $base) === 0) {
			$rel = substr($resolved, strlen($base));
			if (preg_match('#^([a-zA-Z0-9]+)/tp/([A-Za-z0-9_-]+\.(?:png|jpe?g|gif|webp|ico))$#i', $rel, $m)) {
				$prefix = function_exists('mnbt_home_base') ? mnbt_home_base() : '';
				return $prefix . '/v1/public/program-images/' . rawurlencode($m[1]) . '/' . rawurlencode($m[2]);
			}
		}
		return $stored;
	}
}
