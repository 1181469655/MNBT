<?php
/**
 * 结构门禁 S17/S18 命名与旧兼容层规则（P4-0）
 *
 * 由 tools/check-structure.php 调用；不直接执行。
 */

declare(strict_types=1);

final class StructureRules
{
	/** S17：禁止的拼音/泛名目录段（精确匹配，避免 Settings/tests 等误报） */
	public const BANNED_DIR_NAMES = ['sy', 'wjxz', 'idcdl', 'fn', 'cx', 'zj', 'dd', 'gg', 'sqlgl', 'webgl', 'cjgl', 'yhgl', 'glyh', 'list', 'add', 'set', 'test', 'tmp'];

	/** S18：已知旧兼容壳/遗留文件（PRD §4.2/§4.4 C 类），只减不增 */
	public const COMPAT_LEGACY_FILES = [
		'_router.php',
		'admin/class.php',
		'admin/mail.php',
		'api/api.class.php',
		'bash.conf.php',
		'cf_up.php',
		'class.php',
		'config.bak.php',
		'mail.php',
		'update_forbidden_scan.sql',
		'user/class.php',
		'xy.html',
	];

	/** S18：src/Legacy 仅允许 A1(外部 API)/A2(移动端)/A9(插件公开路由) 适配目录 */
	public const LEGACY_ADAPTER_PREFIXES = ['src/Legacy/Api/', 'src/Legacy/Mobile/', 'src/Legacy/Plugin/'];

	/**
	 * S18：枚举仓库中当前仍存在的旧兼容壳/遗留文件。
	 *
	 * @return array<int,string>
	 */
	public static function compatFiles(string $root): array
	{
		$out = [];
		foreach (self::COMPAT_LEGACY_FILES as $rel) {
			if (is_file($root . '/' . $rel)) {
				$out[] = $rel;
			}
		}
		sort($out);
		return $out;
	}

	/**
	 * S17：src/ 文件白名单、全仓禁止 _new/_old/_bak 后缀、禁止拼音/泛名目录段。
	 *
	 * @param array<int,string> $files 仓库相对路径（phpFiles() 结果）
	 * @return array<int,string>
	 */
	public static function namingViolations(array $files): array
	{
		$out = [];
		foreach ($files as $rel) {
			if (str_starts_with($rel, 'src/') && !preg_match('#^([A-Z][A-Za-z0-9]*|routes|bootstrap)\\.php$#', basename($rel))) {
				$out[] = "S17 src/ 文件命名不规范: $rel";
			}
			if (preg_match('#(_new|_old|_bak)#i', $rel)) {
				$out[] = "S17 禁止 _new/_old/_bak 后缀: $rel";
			}
			foreach (explode('/', dirname($rel)) as $seg) {
				if (in_array(strtolower($seg), self::BANNED_DIR_NAMES, true)) {
					$out[] = "S17 目录命名使用拼音/泛名: $rel";
					break;
				}
			}
		}
		return $out;
	}

	/**
	 * S18：src/Legacy/ 下 PHP 文件必须归属 A1/A2/A9 适配目录，禁止新增其他 shim/兼容实现。
	 *
	 * @param array<int,string> $files 仓库相对路径（phpFiles() 结果）
	 * @return array<int,string>
	 */
	public static function legacyLayoutViolations(array $files): array
	{
		$out = [];
		foreach ($files as $rel) {
			if (!str_starts_with($rel, 'src/Legacy/')) {
				continue;
			}
			$allowed = false;
			foreach (self::LEGACY_ADAPTER_PREFIXES as $prefix) {
				if (str_starts_with($rel, $prefix)) {
					$allowed = true;
					break;
				}
			}
			if (!$allowed) {
				$out[] = "S18 src/Legacy 仅允许 A1/A2/A9 适配目录(Api/Mobile/Plugin): $rel";
			}
		}
		return $out;
	}
}
