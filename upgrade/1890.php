<?php
/**
 * 升级钩子 V1.89（P4-1b）：把旧 cf_up.php 的 $mn_conf 合并进 config.php。
 *
 * 由 mnbt_updater_run_hook() 在解压后、删除清单前 include 执行，可见 $root（带尾斜杠）与 $version。
 * 自包含、不依赖自动加载：cf_up.php 缺失时直接返回（新站/已迁移，幂等）；
 * 配置异常时抛 RuntimeException 中止升级并回滚，避免丢失数据库配置或密钥。
 * 不删除 cf_up.php：由后续删除清单步骤备份后删除。
 *
 * P4-2（同版本追加，独立于 cf_up.php 是否存在）：
 * - filecx/ 递归迁入 runtime/upload/（目标同名同内容去重，同名不同内容预检即抛错中止，保留源目录交给删除清单）
 * - imsetes/upload_logo/ 递归覆盖复制到 assets/upload_logo/（旧自定义 Logo 优先于包内默认）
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

/**
 * P4-2 目录迁移：filecx/ -> runtime/upload/（独立闭包，不受 cf_up.php 是否存在影响）
 */
(static function (string $root): void {
	$base = rtrim(str_replace('\\', '/', $root), '/') . '/';
	$srcRoot = $base . 'filecx';
	if (!is_dir($srcRoot)) {
		return;
	}
	$dstRoot = $base . 'runtime/upload';

	$collect = static function (string $dir, string $rel = '') use (&$collect): array {
		$out = [];
		$items = @scandir($dir);
		if ($items === false) {
			throw new RuntimeException('V1.89 目录迁移失败：无法读取目录 ' . $dir);
		}
		foreach ($items as $item) {
			if ($item === '.' || $item === '..') {
				continue;
			}
			$path = $dir . '/' . $item;
			$relPath = $rel === '' ? $item : $rel . '/' . $item;
			$isDir = is_dir($path) && !is_link($path);
			$out[] = [$path, $relPath, $isDir];
			if ($isDir) {
				$out = array_merge($out, $collect($path, $relPath));
			}
		}
		return $out;
	};

	$entries = $collect($srcRoot);

	// 预检：全部冲突在搬动任何文件前判定，避免半迁移或覆盖/丢失数据
	foreach ($entries as $entry) {
		[$path, $rel, $isDir] = $entry;
		$dest = $dstRoot . '/' . $rel;
		if ($isDir) {
			if (file_exists($dest) && !is_dir($dest)) {
				throw new RuntimeException('V1.89 目录迁移冲突：' . $rel . ' 目标已存在同名文件，已中止升级');
			}
			continue;
		}
		if (is_dir($dest)) {
			throw new RuntimeException('V1.89 目录迁移冲突：' . $rel . ' 目标已存在同名目录，已中止升级');
		}
		if (is_file($dest)) {
			$h1 = @hash_file('sha256', $path);
			$h2 = @hash_file('sha256', $dest);
			if (!is_string($h1) || !is_string($h2) || !hash_equals($h1, $h2)) {
				throw new RuntimeException('V1.89 目录迁移冲突：' . $rel . ' 目标已存在且内容不同，已中止升级以保护数据');
			}
		}
	}

	$ensureDir = static function (string $dir): void {
		if (is_dir($dir)) {
			return;
		}
		if (!@mkdir($dir, 0755, true) && !is_dir($dir)) {
			throw new RuntimeException('V1.89 目录迁移失败：无法创建目录 ' . $dir);
		}
	};
	$ensureDir($dstRoot);

	foreach ($entries as $entry) {
		[$path, $rel, $isDir] = $entry;
		$dest = $dstRoot . '/' . $rel;
		if ($isDir) {
			$ensureDir($dest);
			continue;
		}
		$ensureDir(dirname($dest));
		if (is_file($dest)) {
			// 预检已确认与目标内容一致：移除重复源文件，保留目标
			if (!@unlink($path)) {
				throw new RuntimeException('V1.89 目录迁移失败：无法移除重复源文件 ' . $rel);
			}
			continue;
		}
		if (@rename($path, $dest)) {
			continue;
		}
		if (!@copy($path, $dest)) {
			throw new RuntimeException('V1.89 目录迁移失败：复制文件失败 ' . $rel);
		}
		if (!@unlink($path)) {
			throw new RuntimeException('V1.89 目录迁移失败：移除源文件失败 ' . $rel);
		}
	}

	// 清空已搬空的子目录，保留 filecx/ 本身交给删除清单备份后删除
	$cleanup = static function (string $dir) use (&$cleanup): void {
		$items = @scandir($dir);
		if ($items === false) {
			return;
		}
		foreach ($items as $item) {
			if ($item === '.' || $item === '..') {
				continue;
			}
			$path = $dir . '/' . $item;
			if (is_dir($path) && !is_link($path)) {
				$cleanup($path);
				@rmdir($path);
			}
		}
	};
	$cleanup($srcRoot);
})($root ?? '');

/**
 * P4-2 目录迁移：imsetes/upload_logo/ -> assets/upload_logo/（旧自定义文件覆盖包内默认，失败抛错中止）
 */
(static function (string $root): void {
	$base = rtrim(str_replace('\\', '/', $root), '/') . '/';
	$oldDir = $base . 'imsetes/upload_logo';
	if (!is_dir($oldDir)) {
		return;
	}
	$newDir = $base . 'assets/upload_logo';

	$copyDir = static function (string $src, string $dst) use (&$copyDir): void {
		if (!is_dir($dst) && !@mkdir($dst, 0755, true) && !is_dir($dst)) {
			throw new RuntimeException('V1.89 Logo 迁移失败：无法创建目录 ' . $dst);
		}
		$items = @scandir($src);
		if ($items === false) {
			throw new RuntimeException('V1.89 Logo 迁移失败：无法读取目录 ' . $src);
		}
		foreach ($items as $item) {
			if ($item === '.' || $item === '..') {
				continue;
			}
			$s = $src . '/' . $item;
			$d = $dst . '/' . $item;
			if (is_dir($s) && !is_link($s)) {
				$copyDir($s, $d);
				continue;
			}
			if (is_dir($d)) {
				throw new RuntimeException('V1.89 Logo 迁移失败：目标存在同名目录 ' . $d);
			}
			if (!@copy($s, $d)) {
				throw new RuntimeException('V1.89 Logo 迁移失败：复制文件失败 ' . $s);
			}
		}
	};
	$copyDir($oldDir, $newDir);
})($root ?? '');
