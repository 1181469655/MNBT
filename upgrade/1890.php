<?php
/**
 * 升级钩子 V1.89（P4-1b）：把旧 cf_up.php 的 $mn_conf 合并进 config.php。
 *
 * 由 mnbt_updater_run_hook() 在解压后、删除清单前 include 执行，可见 $root（带尾斜杠）与 $version。
 * 自包含、不依赖自动加载：cf_up.php 缺失时直接返回（新站/已迁移，幂等）；
 * 配置异常时抛 RuntimeException 中止升级并回滚，避免丢失数据库配置或密钥。
 * 不删除 cf_up.php：由后续删除清单步骤备份后删除。
 */
(static function (string $root): void {
	$base = rtrim(str_replace('\\', '/', $root), '/') . '/';
	$legacyFile = $base . 'cf_up.php';
	if (!is_file($legacyFile)) {
		return;
	}
	$configFile = $base . 'config.php';
	if (!is_file($configFile)) {
		throw new RuntimeException('V1.89 配置迁移失败：config.php 不存在，无法保留数据库配置与密钥');
	}
	if (!is_writable($configFile)) {
		throw new RuntimeException('V1.89 配置迁移失败：config.php 不可写，请检查文件权限');
	}

	$readVars = static function (string $file, string $label): array {
		try {
			$vars = (static function (string $__mnbt_config_file): array {
				include $__mnbt_config_file;
				return get_defined_vars();
			})($file);
		} catch (Throwable $e) {
			throw new RuntimeException('V1.89 配置迁移失败：读取 ' . $label . ' 出错：' . $e->getMessage(), 0, $e);
		}
		unset($vars['__mnbt_config_file']);
		return $vars;
	};

	$legacyVars = $readVars($legacyFile, 'cf_up.php');
	$legacy = $legacyVars['mn_conf'] ?? null;
	if (!is_array($legacy) || $legacy === []) {
		throw new RuntimeException('V1.89 配置迁移失败：cf_up.php 中未读取到有效的 $mn_conf');
	}
	$configVars = $readVars($configFile, 'config.php');

	// 只保留合法变量名，跳过超全局/保留名，避免把运行期状态写进 config.php
	$reserved = [
		'GLOBALS' => 1, '_SERVER' => 1, '_GET' => 1, '_POST' => 1, '_COOKIE' => 1,
		'_FILES' => 1, '_ENV' => 1, '_REQUEST' => 1, '_SESSION' => 1,
	];
	$vars = [];
	foreach ($configVars as $name => $value) {
		if (!is_string($name) || isset($reserved[$name])) {
			continue;
		}
		if (!preg_match('/^[A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*$/', $name)) {
			continue;
		}
		$vars[$name] = $value;
	}

	// config 已有 $mn_conf 时以现有键优先，同时补齐旧 cf_up.php 中缺失的键
	$existing = isset($vars['mn_conf']) && is_array($vars['mn_conf']) ? $vars['mn_conf'] : [];
	$vars['mn_conf'] = $existing === [] ? $legacy : array_replace_recursive($legacy, $existing);

	$content = "<?php\n";
	foreach ($vars as $name => $value) {
		if ($name === 'dbconfig') {
			$content .= "/*数据库配置*/\n";
		} elseif ($name === 'mnbt_secret_key') {
			$content .= "/*加密密钥（64位hex），请勿泄露*/\n";
		} elseif ($name === 'mn_conf') {
			$content .= "/*站点配置*/\n";
		}
		$content .= '$' . $name . '=' . var_export($value, true) . ";\n";
	}
	if (@file_put_contents($configFile, $content) === false) {
		throw new RuntimeException('V1.89 配置迁移失败：写入 config.php 失败，请检查文件权限');
	}
})($root ?? '');
