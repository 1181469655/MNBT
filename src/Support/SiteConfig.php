<?php

namespace MNBT\Support;

/**
 * 站点配置 $mn_conf 唯一访问/持久化入口（P4-1b：原 cf_up.php 并入 config.php）
 *
 * config.php 同时保存 $dbconfig、$mnbt_secret_key 与 $mn_conf：读写统一走本类，
 * 运行时代码不再 include cf_up.php，旧站迁移只由升级钩子一次性完成。
 */
final class SiteConfig
{
	/** 超全局与保留变量名：持久化时必须跳过，避免把运行期状态写进配置文件 */
	private const RESERVED_VARS = ['GLOBALS', '_SERVER', '_GET', '_POST', '_COOKIE', '_FILES', '_ENV', '_REQUEST', '_SESSION'];

	/** 原 cf_up.php 的默认结构（新装 / 缺键兜底） */
	public static function defaults(): array
	{
		return [
			'url' => 'mf.mengnai.top',
			'aet' => 'http',
			'port' => 80,
			'install_wj' => 'api',
			'xf' => ['qk' => 0, 'gne' => '1,2,3'],
			'gs' => ['qk' => 0, 'gs' => '无告示'],
		];
	}

	/** 读取全部配置：优先已加载的 $GLOBALS['mn_conf']，否则从 config.php 隔离读取并缓存 */
	public static function all(): array
	{
		if (isset($GLOBALS['mn_conf']) && is_array($GLOBALS['mn_conf'])) {
			return $GLOBALS['mn_conf'];
		}
		$vars = self::readConfigVars(self::resolveConfigFile());
		if (isset($vars['mn_conf']) && is_array($vars['mn_conf'])) {
			$GLOBALS['mn_conf'] = $vars['mn_conf'];
			return $GLOBALS['mn_conf'];
		}
		return self::defaults();
	}

	/** 读取点路径配置（如 xf.qk），缺失返回默认值 */
	public static function get(string $path, mixed $default = null): mixed
	{
		$cur = self::all();
		foreach (explode('.', $path) as $seg) {
			if (!is_array($cur) || !array_key_exists($seg, $cur)) {
				return $default;
			}
			$cur = $cur[$seg];
		}
		return $cur;
	}

	/**
	 * 把 $mn_conf 写回 config.php：保留文件中其余全部变量，用 var_export 重新生成，
	 * 不做 cf_up.php 回退（配置已统一到 config.php）。
	 */
	public static function save(array $mn_conf, ?string &$error = null, ?string $root = null): bool
	{
		$error = null;
		$file = self::resolveConfigFile($root);
		if (!is_file($file)) {
			$error = 'config.php 不存在，请先完成安装';
			return false;
		}
		if (!is_writable($file)) {
			$error = 'config.php 不可写，请检查文件权限';
			return false;
		}
		$readErr = null;
		$vars = self::readConfigVars($file, $readErr);
		if ($readErr !== null) {
			$error = $readErr;
			return false;
		}
		$vars['mn_conf'] = $mn_conf;
		$content = "<?php\n";
		foreach ($vars as $name => $value) {
			$content .= '$' . $name . '=' . var_export($value, true) . ";\n";
		}
		if (@file_put_contents($file, $content) === false) {
			$error = '配置文件写入失败';
			return false;
		}
		$GLOBALS['mn_conf'] = $mn_conf;
		return true;
	}

	/** config.php 绝对路径：$root 缺省用 ROOT，否则回退项目根 */
	private static function resolveConfigFile(?string $root = null): string
	{
		if ($root === null || $root === '') {
			$root = defined('ROOT') ? ROOT : dirname(__DIR__, 2) . '/';
		}
		return rtrim(str_replace('\\', '/', $root), '/') . '/config.php';
	}

	/**
	 * 隔离作用域 include 配置文件并收集其中变量，避免配置内容改写调用方局部变量。
	 * 文件不存在返回空数组；解析异常写 $error（调用方决定是否报错）。
	 */
	private static function readConfigVars(string $file, ?string &$error = null): array
	{
		$error = null;
		if (!is_file($file)) {
			return [];
		}
		try {
			$vars = (static function (string $__mnbt_config_file): array {
				include $__mnbt_config_file;
				return get_defined_vars();
			})($file);
		} catch (\Throwable $e) {
			$error = 'config.php 解析失败：' . $e->getMessage();
			return [];
		}
		unset($vars['__mnbt_config_file']);
		$out = [];
		foreach ($vars as $name => $value) {
			if (!is_string($name) || in_array($name, self::RESERVED_VARS, true)) {
				continue;
			}
			if (!preg_match('/^[A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*$/', $name)) {
				continue;
			}
			$out[$name] = $value;
		}
		return $out;
	}
}
